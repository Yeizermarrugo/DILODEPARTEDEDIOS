<?php

namespace Tests\Feature;

use App\Jobs\GenerateDevocionalAudio;
use App\Models\Devocional;
use App\Models\Donation;
use App\Models\Ensenanza;
use App\Models\User;
use App\Services\TextToSpeechService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private const DONATION_HASH = 'a1b2c3d4e5f6a7b8c9d0';

    private function hidden(array $attributes = []): Devocional
    {
        $devocional = Devocional::factory()->create([
            'contenido' => '<h2>Titulo</h2><p>TextoSecreto</p>',
            ...$attributes,
        ]);
        $devocional->hidden = true;
        $devocional->save();

        return $devocional;
    }

    private function epaycoPayload(array $overrides = []): array
    {
        return [
            'x_cust_id_cliente' => '777',
            'x_ref_payco' => '12345',
            'x_transaction_id' => 'T-1',
            'x_amount' => '5000',
            'x_currency_code' => 'COP',
            'x_transaction_state' => 'Aceptada',
            'x_description' => 'Donación',
            'x_bank_name' => 'Banco',
            'x_customer_name' => 'Ana',
            'x_customer_email' => 'ana@example.com',
            'x_customer_address' => 'Calle Privada 1',
            'x_cardnumber' => '457562******0326',
            'x_signature' => 'firma-secreta',
            ...$overrides,
        ];
    }

    // ── Contenido oculto ─────────────────────────────────────────────────────

    public function test_guests_cannot_open_hidden_content(): void
    {
        $id = $this->hidden()->id;

        foreach (['devocional', 'estudio-biblico', 'series'] as $path) {
            $this->get("/{$path}/{$id}")->assertNotFound();
        }
    }

    public function test_admin_can_preview_hidden_content(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach (['devocional' => 1, 'series' => 2, 'estudio-biblico' => 3] as $path => $type) {
            $id = $this->hidden(['is_devocional' => $type])->id;
            $this->get("/{$path}/{$id}")->assertOk();
        }
    }

    public function test_category_listing_excludes_hidden_content(): void
    {
        $this->hidden(['categoria' => 'Fe']);

        $this->getJson('/devocionales/categoria/Fe')
            ->assertOk()
            ->assertJsonPath('devocionales.total', 0);
    }

    public function test_series_listing_announces_hidden_episodes_without_their_content(): void
    {
        $serie = Ensenanza::create(['titulo' => 'Serie', 'descripcion' => 'x', 'imagen' => 'x', 'slug' => 'serie']);
        $this->hidden([
            'ensenanza_id' => $serie->id,
            'is_devocional' => Devocional::TYPE_SERIE,
            'pdf' => 'https://cdn.test/secreto.pdf',
        ]);

        $this->getJson('/series-search')
            ->assertOk()
            ->assertJsonPath('data.0.devocionales.0.hidden', true)
            ->assertJsonPath('data.0.devocionales.0.titulo', 'Titulo')
            ->assertDontSee('TextoSecreto')
            ->assertDontSee('secreto.pdf');
    }

    public function test_study_navigation_skips_hidden_studies(): void
    {
        $visible = Devocional::factory()->create(['is_devocional' => Devocional::TYPE_ESTUDIO, 'categoria' => 'JUAN', 'contenido' => '<h2>Juan 1:1</h2>']);
        $this->hidden(['is_devocional' => Devocional::TYPE_ESTUDIO, 'categoria' => 'JUAN', 'contenido' => '<h2>Juan 2:1</h2>']);

        $this->get("/estudio-biblico/{$visible->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('nav.next', null)->where('nav.total_in_book', 1));
    }

    // ── Audio ────────────────────────────────────────────────────────────────

    public function test_tts_rejects_arbitrary_text(): void
    {
        $this->mock(TextToSpeechService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('generate');
            $mock->shouldNotReceive('generateFromHtmlWithTimings');
        });

        $this->postJson('/api/tts', ['texto' => 'gasta mi cuota'])->assertUnprocessable();
        $this->postJson('/api/tts', ['texto' => 'gasta mi cuota', 'format' => 'html'])->assertUnprocessable();
        $this->get('/api/tts?texto=hola')->assertStatus(405);
    }

    public function test_tts_queues_audio_for_published_content_only(): void
    {
        Queue::fake();
        Storage::fake('s3');
        $visible = Devocional::factory()->create();

        $this->postJson('/api/tts', ['content_id' => $visible->id])->assertStatus(202)->assertJsonPath('ready', false);
        Queue::assertPushed(GenerateDevocionalAudio::class, 1);

        $this->postJson('/api/tts', ['content_id' => $this->hidden()->id])->assertNotFound();
        Queue::assertPushed(GenerateDevocionalAudio::class, 1);
    }

    public function test_tts_does_not_leak_internal_errors(): void
    {
        $this->mock(TextToSpeechService::class, fn (MockInterface $mock) => $mock
            ->shouldReceive('cachedFromHtmlWithTimings')->andThrow(new \RuntimeException('clave-interna')));

        $this->postJson('/api/tts', ['content_id' => Devocional::factory()->create()->id])
            ->assertStatus(500)
            ->assertDontSee('clave-interna');
    }

    // ── Donaciones ───────────────────────────────────────────────────────────

    public function test_donation_lookup_returns_only_receipt_fields(): void
    {
        Donation::create([
            'ref_payco' => '12345', 'ref_payco_hash' => self::DONATION_HASH, 'transaction_id' => 'T-1',
            'amount' => 5000, 'currency' => 'COP', 'status' => 'Aceptada', 'raw_response' => $this->epaycoPayload(),
        ]);

        $this->getJson('/donacion-by-params?ref_payco='.self::DONATION_HASH)
            ->assertOk()
            ->assertJsonPath('raw_response.x_amount', '5000')
            ->assertJsonPath('raw_response.x_transaction_state', 'Aceptada')
            ->assertJsonMissingPath('raw_response.x_customer_email')
            ->assertJsonMissingPath('raw_response.x_customer_address')
            ->assertJsonMissingPath('raw_response.x_cardnumber')
            ->assertJsonMissingPath('raw_response.x_signature');
    }

    public function test_donation_lookup_supports_legacy_string_payloads(): void
    {
        Donation::create([
            'ref_payco' => '12345', 'ref_payco_hash' => self::DONATION_HASH, 'transaction_id' => 'T-1',
            'amount' => 5000, 'currency' => 'COP', 'status' => 'Aceptada',
            'raw_response' => json_encode($this->epaycoPayload()),
        ]);

        $this->getJson('/donacion-by-params?ref_payco='.self::DONATION_HASH)
            ->assertOk()
            ->assertJsonPath('raw_response.x_amount', '5000')
            ->assertJsonMissingPath('raw_response.x_customer_email');
    }

    public function test_donations_cannot_be_enumerated_by_sequential_reference(): void
    {
        Http::fake();
        Donation::create([
            'ref_payco' => '12345', 'transaction_id' => '999', 'amount' => 5000, 'currency' => 'COP',
            'status' => 'Aceptada', 'raw_response' => $this->epaycoPayload(),
        ]);

        $this->getJson('/donacion-by-params?ref_payco=12345')->assertNotFound();
        $this->getJson('/donacion-by-params?ref_payco=999')->assertNotFound();
        $this->getJson('/donacion-by-params?ref_payco=..%2F..%2Fotro')->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_donation_lookup_stores_only_payments_from_this_merchant(): void
    {
        config(['services.epayco.customer_id' => '777']);
        Http::fake([
            '*/propia00000000000001' => Http::response(['success' => true, 'data' => $this->epaycoPayload()]),
            '*/ajena000000000000001' => Http::response(['success' => true, 'data' => $this->epaycoPayload(['x_cust_id_cliente' => '888', 'x_ref_payco' => '67890'])]),
        ]);

        $this->getJson('/donacion-by-params?ref_payco=ajena000000000000001')->assertNotFound();
        $this->assertDatabaseCount('donations', 0);

        $this->getJson('/donacion-by-params?ref_payco=propia00000000000001')->assertOk();
        $this->assertDatabaseHas('donations', ['ref_payco' => '12345', 'ref_payco_hash' => 'propia00000000000001']);
    }

    public function test_epayco_webhook_validates_signature(): void
    {
        config(['services.epayco.customer_id' => '777', 'services.epayco.p_key' => 'clave']);
        $payload = $this->epaycoPayload(['x_cod_transaction_state' => 1]);

        $this->postJson('/recaudo/confirmacion', $payload)->assertStatus(400);
        $this->assertDatabaseCount('donations', 0);

        $payload['x_signature'] = hash('sha256', '777^clave^12345^T-1^5000^COP');
        $this->postJson('/recaudo/confirmacion', $payload)->assertOk();
        $this->assertDatabaseHas('donations', ['ref_payco' => '12345', 'status' => 'Aceptada']);
    }

    public function test_epayco_webhook_rejects_everything_when_key_is_not_configured(): void
    {
        config(['services.epayco.customer_id' => null, 'services.epayco.p_key' => null]);
        $payload = $this->epaycoPayload(['x_signature' => hash('sha256', '^^12345^T-1^5000^COP')]);

        $this->postJson('/recaudo/confirmacion', $payload)->assertStatus(400);
        $this->assertDatabaseCount('donations', 0);
    }

    // ── Límites y superficie pública ─────────────────────────────────────────

    public function test_city_repair_route_no_longer_exists(): void
    {
        $this->get('/reparar-ciudades')->assertNotFound();
    }

    public function test_page_size_is_capped(): void
    {
        $this->getJson('/devocionales-search?per_page=100000')->assertJsonPath('devocionales.per_page', 50);
        $this->getJson('/devocionales-search?per_page=-1')->assertJsonPath('devocionales.per_page', 1);
        $this->getJson('/devocionales-searchCategories?per_page=100000')->assertJsonPath('devocionales.per_page', 50);
        $this->getJson('/devocionales/categoria/Fe?per_page=100000')->assertJsonPath('devocionales.per_page', 50);
        $this->getJson('/series-search?per_page=100000')->assertJsonPath('per_page', 50);
    }

    public function test_likes_are_rate_limited(): void
    {
        $id = Devocional::factory()->create()->id;

        for ($i = 0; $i < 30; $i++) {
            $this->postJson("/api/likes/devocional/{$id}")->assertOk();
        }

        $this->postJson("/api/likes/devocional/{$id}")->assertTooManyRequests();
    }

    public function test_rate_limits_do_not_share_a_counter(): void
    {
        $id = Devocional::factory()->create()->id;

        for ($i = 0; $i < 10; $i++) {
            $this->postJson("/api/share/devocional/{$id}")->assertOk();
        }

        $this->postJson('/api/contact', [])->assertUnprocessable();
        $this->post('/login', [])->assertSessionHasErrors('email');
    }

    public function test_hsts_is_sent_only_over_https(): void
    {
        $this->get('http://localhost/about')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/about')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_videos_are_always_stored_in_the_videos_folder(): void
    {
        Storage::fake('s3');

        $response = $this->actingAs(User::factory()->admin()->create())->post('/api/bulk-upload/video', [
            'file' => \Illuminate\Http\UploadedFile::fake()->create('v.mp4', 10, 'video/mp4'),
            'folder' => 'imagenes',
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertStringStartsWith('videos/', $response->json('path'));
    }
}
