<?php

namespace Tests\Feature;

use App\Mail\ContactFormMail;
use App\Models\ContentLike;
use App\Models\Devocional;
use App\Models\DevocionalView;
use App\Models\Donation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Vite;
use PHPUnit\Framework\Attributes\DataProvider;
use Stevebauman\Location\Facades\Location;
use Tests\TestCase;

class SecurityAuditPartTwoTest extends TestCase
{
    use RefreshDatabase;

    private const HASH = 'a1b2c3d4e5f6a7b8c9d0';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.epayco.customer_id' => '777', 'services.epayco.p_key' => 'clave']);
    }

    private function hidden(): Devocional
    {
        $devocional = Devocional::factory()->create();
        $devocional->forceFill(['hidden' => true])->save();

        return $devocional;
    }

    // ── 5. Webhook de ePayco ─────────────────────────────────────────────────

    private function webhook(int $state, array $overrides = []): array
    {
        return [
            'x_cust_id_cliente' => '777',
            'x_ref_payco' => '12345',
            'x_transaction_id' => 'T-1',
            'x_amount' => '5000',
            'x_currency_code' => 'COP',
            'x_cod_transaction_state' => $state,
            'x_transaction_state' => [1 => 'Aceptada', 2 => 'Rechazada', 3 => 'Pendiente', 6 => 'Reversada'][$state],
            'x_customer_name' => 'Ana',
            'x_signature' => hash('sha256', '777^clave^12345^T-1^5000^COP'),
            ...$overrides,
        ];
    }

    private function fakeEpayco(?array $data): void
    {
        Http::fake(['secure.epayco.co/*' => $data
            ? Http::response(['success' => true, 'data' => $data])
            : Http::response(['success' => false], 404)]);
    }

    public function test_webhook_trusts_epayco_over_the_unsigned_state(): void
    {
        $this->fakeEpayco($this->webhook(2, ['x_customer_name' => 'Real']));

        $this->postJson('/recaudo/confirmacion', $this->webhook(1, ['x_customer_name' => 'Falso']))->assertOk();

        $this->assertDatabaseHas('donations', ['ref_payco' => '12345', 'status' => 'Rechazada', 'customer_name' => 'Real']);
    }

    public function test_webhook_still_records_when_epayco_cannot_be_queried(): void
    {
        $this->fakeEpayco(null);

        $this->postJson('/recaudo/confirmacion', $this->webhook(1))->assertOk();

        $this->assertDatabaseHas('donations', ['ref_payco' => '12345', 'status' => 'Aceptada']);
    }

    public function test_unverified_webhook_cannot_turn_a_final_state_into_accepted(): void
    {
        $this->fakeEpayco(null);
        $this->postJson('/recaudo/confirmacion', $this->webhook(2, ['x_ref_payco_hash' => self::HASH]))->assertOk();

        $this->postJson('/recaudo/confirmacion', $this->webhook(1))->assertOk();

        $this->assertDatabaseHas('donations', ['status' => 'Rechazada', 'ref_payco_hash' => self::HASH]);
    }

    public function test_unverified_webhook_allows_pending_to_accepted_and_reversal(): void
    {
        $this->fakeEpayco(null);

        foreach ([3 => 'Pendiente', 1 => 'Aceptada', 6 => 'Reversada'] as $state => $status) {
            $this->postJson('/recaudo/confirmacion', $this->webhook($state))->assertOk();
            $this->assertDatabaseHas('donations', ['status' => $status]);
        }
    }

    public function test_webhook_keeps_the_stored_receipt_hash(): void
    {
        $this->fakeEpayco($this->webhook(1));
        Donation::create(['ref_payco' => '12345', 'ref_payco_hash' => self::HASH, 'amount' => 5000, 'currency' => 'COP', 'status' => 'Pendiente', 'raw_response' => []]);

        $this->postJson('/recaudo/confirmacion', $this->webhook(1))->assertOk();

        $this->assertDatabaseHas('donations', ['ref_payco_hash' => self::HASH, 'status' => 'Aceptada']);
    }

    // ── 6 y 12. Páginas privadas ─────────────────────────────────────────────

    public function test_analytics_script_only_loads_on_public_pages(): void
    {
        $this->get('/about')->assertSee('analytics.ahrefs.com/analytics.js', false);

        foreach (['/login', '/forgot-password', '/reset-password/token?email=a@b.co', '/gracias?ref_payco=x'] as $page) {
            $this->get($page)->assertOk()->assertDontSee('analytics.ahrefs.com/analytics.js', false);
        }

        $this->actingAs(User::factory()->admin()->create())->get('/dashboard')->assertDontSee('analytics.ahrefs.com/analytics.js', false);
    }

    public function test_private_pages_forbid_browser_storage(): void
    {
        $this->assertStringNotContainsString('no-store', $this->get('/about')->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $this->get('/reset-password/token')->headers->get('Cache-Control'));

        $this->actingAs(User::factory()->admin()->create());
        $this->assertStringContainsString('no-store', $this->get('/dashboard')->headers->get('Cache-Control'));
    }

    // ── 7. Geolocalización ───────────────────────────────────────────────────

    public static function visitorIps(): array
    {
        return [
            'IPv4' => ['190.10.20.30', '190.10.20.0'],
            'IPv6' => ['2800:e2:1:2:3:4:5:6', '2800:e2:1:2::'],
        ];
    }

    #[DataProvider('visitorIps')]
    public function test_only_anonymized_ips_leave_the_server_or_get_stored(string $real, string $anonymous): void
    {
        Location::shouldReceive('get')->once()->with($anonymous)->andReturn(false);
        $id = Devocional::factory()->create()->id;

        $this->call('POST', "/devocionales/{$id}/view", server: ['REMOTE_ADDR' => $real])->assertOk();

        $this->assertDatabaseHas('devocional_views', ['ip_address' => $anonymous]);
    }

    // ── 9. Contadores ────────────────────────────────────────────────────────

    public function test_views_ignore_the_client_clock(): void
    {
        Bus::fake();
        $id = Devocional::factory()->create()->id;
        DevocionalView::forceCreate(['devocional_id' => $id, 'ip_address' => '127.0.0.0', 'country' => 'X', 'city' => 'X', 'browser' => 'X', 'platform' => 'X', 'accepted_terms' => true, 'created_at' => now(), 'updated_at' => now()]);

        foreach (['2030-01-01 00:00:00', '2001-01-01 00:00:00', 'no-es-fecha'] as $clock) {
            $this->postJson("/devocionales/{$id}/view", ['local_time' => $clock])->assertOk()->assertJsonPath('status', 'throttled');
        }

        Bus::assertNothingDispatched();
    }

    public function test_view_date_comes_from_the_server(): void
    {
        Location::shouldReceive('get')->once()->andReturn(false);
        $id = Devocional::factory()->create()->id;

        $this->postJson("/devocionales/{$id}/view", ['local_time' => '2001-01-01 00:00:00'])->assertJsonPath('status', 'recorded');

        $this->assertTrue(DevocionalView::sole()->created_at->isToday());
        $this->assertSame(1, (int) Devocional::find($id)->views_count);
    }

    public function test_counters_reject_missing_or_hidden_content(): void
    {
        foreach ([$this->hidden()->id, 'no-existe'] as $id) {
            $this->postJson("/api/likes/devocional/{$id}")->assertNotFound();
            $this->postJson("/api/share/devocional/{$id}")->assertNotFound();
            $this->postJson("/devocionales/{$id}/view")->assertNotFound();
        }

        $this->assertSame(0, ContentLike::count());
    }

    public function test_like_date_comes_from_the_server(): void
    {
        $id = Devocional::factory()->create()->id;

        $this->postJson("/api/likes/devocional/{$id}", ['local_time' => '2001-01-01 00:00:00'])->assertOk();

        $this->assertStringStartsWith(now()->toDateString(), (string) DB::table('content_likes')->value('created_at'));
    }

    public function test_likes_from_one_address_are_capped_per_content(): void
    {
        [$first, $second] = Devocional::factory()->count(2)->create()->all();

        for ($i = 0; $i < 60; $i++) {
            if ($i === 30) {
                $this->travel(2)->minutes();
            }
            $this->postJson("/api/likes/devocional/{$first->id}")->assertOk();
        }

        $this->travel(2)->minutes();
        $this->postJson("/api/likes/devocional/{$first->id}")->assertTooManyRequests();
        $this->postJson("/api/likes/devocional/{$second->id}")->assertOk();
    }

    public function test_shares_count_once_per_address_and_hour(): void
    {
        $devocional = Devocional::factory()->create();

        $this->postJson("/api/share/devocional/{$devocional->id}")->assertOk();
        $this->postJson("/api/share/devocional/{$devocional->id}")->assertOk();
        $this->assertSame(1, (int) $devocional->fresh()->shares_count);

        $this->travel(61)->minutes();
        $this->postJson("/api/share/devocional/{$devocional->id}")->assertOk();
        $this->assertSame(2, (int) $devocional->fresh()->shares_count);
    }

    // ── 11. YouTube ──────────────────────────────────────────────────────────

    public function test_youtube_key_travels_in_a_header_and_failures_are_cached(): void
    {
        config(['services.youtube.key' => 'clave-yt', 'services.youtube.channel_id' => 'canal']);
        Http::fake(['www.googleapis.com/*' => Http::response([], 500)]);

        $this->getJson('/youtube/latest')->assertOk()->assertJsonPath('items', []);
        $this->getJson('/youtube/latest')->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => ! str_contains($request->url(), 'clave-yt') && $request->hasHeader('X-goog-api-key', 'clave-yt'));
    }

    // ── 14. Contraseñas ──────────────────────────────────────────────────────

    public function test_password_guessing_from_an_open_session_is_limited(): void
    {
        $this->actingAs(User::factory()->create());

        for ($i = 0; $i < 5; $i++) {
            $this->post('/confirm-password', ['password' => 'mala'])->assertSessionHasErrors('password');
            $this->put('/settings/password', ['current_password' => 'mala'])->assertSessionHasErrors('current_password');
            $this->delete('/settings/profile', ['password' => 'mala'])->assertSessionHasErrors('password');
        }

        $this->post('/confirm-password', ['password' => 'mala'])->assertTooManyRequests();
        $this->put('/settings/password', ['current_password' => 'mala'])->assertTooManyRequests();
        $this->delete('/settings/profile', ['password' => 'mala'])->assertTooManyRequests();
    }

    public function test_new_passwords_need_twelve_characters(): void
    {
        $this->actingAs(User::factory()->create());
        $change = fn (string $new) => $this->put('/settings/password', [
            'current_password' => 'password', 'password' => $new, 'password_confirmation' => $new,
        ]);

        $change('once-letras')->assertSessionHasErrors('password');
        $change('doce-letras1')->assertSessionHasNoErrors();
    }

    public function test_an_unverified_admin_does_not_count_as_a_backup(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->unverified()->create();

        $this->assertTrue($admin->isLastAdmin());
    }

    // ── 15. Recursos ─────────────────────────────────────────────────────────

    public function test_search_input_is_validated_and_limited(): void
    {
        $this->getJson('/devocionales-search?search[]=x')->assertUnprocessable();
        $this->getJson('/devocionales-search?search='.str_repeat('a', 101))->assertUnprocessable();

        for ($i = 0; $i < 58; $i++) {
            $this->getJson('/devocionales-search?search=fe')->assertOk();
        }
        $this->getJson('/devocionales-search?search=fe')->assertTooManyRequests();
    }

    public function test_contact_mail_has_a_daily_cap_but_messages_are_always_saved(): void
    {
        Mail::fake();
        Log::spy();

        for ($i = 0; $i < 52; $i++) {
            $this->travel(1)->minutes();
            $this->postJson('/api/contact', ['name' => 'Ana', 'email' => 'ana@example.com', 'subject' => 'Hola', 'body' => 'Texto'])->assertOk();
        }

        $this->assertDatabaseCount('contact_messages', 52);
        Mail::assertSent(ContactFormMail::class, 50);
    }

    // ── 16. CSP ──────────────────────────────────────────────────────────────

    public function test_csp_restricts_objects_base_forms_and_framing(): void
    {
        $csp = $this->get('/about')->headers->get('Content-Security-Policy');

        foreach (["object-src 'none'", "base-uri 'self'", "form-action 'self' https://*.epayco.co", "frame-ancestors 'self'"] as $directive) {
            $this->assertStringContainsString($directive, $csp);
        }
    }

    public function test_csp_allows_the_vite_dev_server_only_in_local(): void
    {
        $hotFile = tempnam(sys_get_temp_dir(), 'hot');
        file_put_contents($hotFile, 'http://localhost:5174');
        Vite::useHotFile($hotFile);

        try {
            $production = $this->get('/about')->headers->get('Content-Security-Policy');
            $this->app['env'] = 'local';
            $local = $this->get('/about')->headers->get('Content-Security-Policy');
        } finally {
            unlink($hotFile);
        }

        $this->assertStringNotContainsString('localhost:5174', $production);
        $this->assertMatchesRegularExpression('/script-src [^;]*http:\/\/localhost:5174/', $local);
        $this->assertMatchesRegularExpression('/connect-src [^;]*ws:\/\/localhost:5174/', $local);
    }
}
