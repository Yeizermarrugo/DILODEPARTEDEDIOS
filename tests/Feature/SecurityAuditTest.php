<?php

namespace Tests\Feature;

use App\Models\Devocional;
use App\Models\User;
use App\Models\Visitor;
use App\Notifications\CorreoDeCuentaCambiado;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Mockery;
use NotificationChannels\WebPush\WebPushChannel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SecurityAuditTest extends TestCase
{
    use RefreshDatabase;

    private const VALID_PUSH = [
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc',
        'contentEncoding' => 'aesgcm',
    ];

    protected function tearDown(): void
    {
        unset($_ENV['LARAVEL_CLOUD'], $_SERVER['LARAVEL_CLOUD']);
        parent::tearDown();
    }

    private static function pushPayload(array $overrides = []): array
    {
        return [
            ...self::VALID_PUSH,
            'publicKey' => 'B'.str_repeat('A', 86),
            'authToken' => str_repeat('A', 22),
            ...$overrides,
        ];
    }

    private function hidden(array $attributes = []): Devocional
    {
        $devocional = Devocional::factory()->create($attributes);
        $devocional->forceFill(['hidden' => true])->save();

        return $devocional;
    }

    // ── 1. Enlace de recuperación ────────────────────────────────────────────

    public function test_reset_link_ignores_the_host_sent_by_the_client(): void
    {
        config(['app.url' => 'https://sitio.test']);
        $_ENV['LARAVEL_CLOUD'] = $_SERVER['LARAVEL_CLOUD'] = '1';
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email], ['X-Forwarded-Host' => 'atacante.test']);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $url = $notification->toMail($user)->actionUrl;

            return str_starts_with($url, 'https://sitio.test/reset-password/') && str_contains($url, urlencode($user->email));
        });
    }

    public function test_forwarded_host_is_never_trusted(): void
    {
        $_ENV['LARAVEL_CLOUD'] = $_SERVER['LARAVEL_CLOUD'] = '1';

        $this->get('/about', ['X-Forwarded-Host' => 'atacante.test', 'X-Forwarded-Proto' => 'https'])
            ->assertDontSee('atacante.test')
            ->assertHeader('Strict-Transport-Security');
    }

    // ── 2. Notificaciones push ───────────────────────────────────────────────

    public static function invalidPushPayloads(): array
    {
        return [
            'clave basura' => [['publicKey' => 'garbage'], 'publicKey'],
            'sin clave' => [['publicKey' => null], 'publicKey'],
            'token corto' => [['authToken' => 'x'], 'authToken'],
            'codificación desconocida' => [['contentEncoding' => 'zzz'], 'contentEncoding'],
            'sin https' => [['endpoint' => 'http://fcm.googleapis.com/x'], 'endpoint'],
        ];
    }

    #[DataProvider('invalidPushPayloads')]
    public function test_push_subscription_rejects_malformed_data(array $overrides, string $field): void
    {
        $this->withUnencryptedCookie('visitor_id', 'abc')->withCredentials()
            ->postJson('/api/push/subscribe', self::pushPayload($overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    }

    public function test_push_subscription_accepts_browser_keys(): void
    {
        $this->withUnencryptedCookie('visitor_id', 'abc')->withCredentials()
            ->postJson('/api/push/subscribe', self::pushPayload())
            ->assertCreated();
    }

    /** @return array<int, int> envíos que llegaron al canal */
    private function runDailyPush(int $visitors, callable $fails): array
    {
        for ($i = 0; $i < $visitors; $i++) {
            Visitor::create(['visitor_id' => "v{$i}"])->updatePushSubscription("https://fcm.googleapis.com/{$i}", 'k', 't', 'aesgcm');
        }

        $sent = [];
        $channel = Mockery::mock(WebPushChannel::class);
        $channel->shouldReceive('send')->andReturnUsing(function ($visitor) use (&$sent, $fails) {
            if ($fails($visitor)) {
                throw new \ValueError('suscripción rota');
            }
            $sent[] = $visitor->id;
        });
        $this->app->instance(WebPushChannel::class, $channel);

        $this->artisan('devocional:notificar-diario')->assertSuccessful();
        $this->artisan('devocional:notificar-diario')->assertSuccessful();

        return $sent;
    }

    public function test_one_broken_subscription_does_not_stop_or_repeat_the_daily_push(): void
    {
        $devocional = Devocional::factory()->create(['created_at' => now()]);

        $sent = $this->runDailyPush(3, fn ($visitor) => $visitor->visitor_id === 'v1');

        $this->assertCount(2, $sent);
        $this->assertCount(2, array_unique($sent));
        $this->assertNotNull($devocional->fresh()->notificado_at);
        $this->assertDatabaseCount('push_subscriptions', 3);
    }

    public function test_daily_push_stays_pending_when_every_delivery_fails(): void
    {
        $devocional = Devocional::factory()->create(['created_at' => now()]);

        $this->assertSame([], $this->runDailyPush(2, fn () => true));
        $this->assertNull($devocional->fresh()->notificado_at);
    }

    // ── 3. Sesiones ──────────────────────────────────────────────────────────

    public function test_changing_the_password_closes_other_sessions_but_not_this_one(): void
    {
        $user = User::factory()->create();
        $oldToken = $user->remember_token;
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->get('/settings/profile')->assertOk();
        $oldHash = session('password_hash_web');
        $this->assertNotNull($oldHash);

        $this->put('/settings/password', [
            'current_password' => 'password', 'password' => 'nueva-clave-1', 'password_confirmation' => 'nueva-clave-1',
        ])->assertSessionHasNoErrors();

        $this->get('/settings/profile')->assertOk();
        $this->assertTrue(Hash::check('nueva-clave-1', $user->fresh()->password));
        $this->assertNotSame($oldToken, $user->fresh()->remember_token);

        // Otra sesión, abierta con la contraseña anterior
        Auth::forgetGuards();
        $this->withSession(['password_hash_web' => $oldHash])->get('/settings/profile')->assertRedirect('/login');
    }

    // ── 4. Cambio de correo ──────────────────────────────────────────────────

    public function test_changing_the_email_requires_the_password_and_warns_the_old_address(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'viejo@example.com']);
        $this->actingAs($user);

        $this->patch('/settings/profile', ['name' => 'X', 'email' => 'nuevo@example.com'])->assertSessionHasErrors('current_password');
        $this->patch('/settings/profile', ['name' => 'X', 'email' => 'nuevo@example.com', 'current_password' => 'mala'])->assertSessionHasErrors('current_password');
        $this->assertSame('viejo@example.com', $user->fresh()->email);
        Notification::assertNothingSent();

        $this->patch('/settings/profile', ['name' => 'X', 'email' => 'nuevo@example.com', 'current_password' => 'password'])->assertSessionHasNoErrors();
        $this->assertSame('nuevo@example.com', $user->fresh()->email);
        Notification::assertSentOnDemand(CorreoDeCuentaCambiado::class, fn ($n, $channels, AnonymousNotifiable $to) => $to->routes['mail'] === 'viejo@example.com');
    }

    public function test_changing_only_the_name_does_not_ask_for_the_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch('/settings/profile', ['name' => 'Nuevo', 'email' => $user->email])->assertSessionHasNoErrors();
        $this->assertSame('Nuevo', $user->fresh()->name);
    }

    // ── 8. Enumeración de correos ────────────────────────────────────────────

    public function test_reset_errors_do_not_reveal_whether_the_account_exists(): void
    {
        $user = User::factory()->create();
        $errorFor = function (string $email): string {
            $this->post('/reset-password', [
                'token' => 'falso', 'email' => $email, 'password' => 'nueva-clave-1', 'password_confirmation' => 'nueva-clave-1',
            ])->assertSessionHasErrors('email');

            return session('errors')->first('email');
        };

        $this->assertSame($errorFor($user->email), $errorFor('nadie@example.com'));
    }

    // ── 10. Contenido oculto ─────────────────────────────────────────────────

    public function test_sitemap_excludes_hidden_content(): void
    {
        $visible = Devocional::factory()->create();
        $hidden = [
            $this->hidden(),
            $this->hidden(['is_devocional' => Devocional::TYPE_ESTUDIO]),
            $this->hidden(['is_devocional' => Devocional::TYPE_SERIE]),
        ];

        $response = $this->get('/sitemap.xml')->assertOk()->assertSee($visible->id);
        foreach ($hidden as $devocional) {
            $response->assertDontSee($devocional->id);
        }
    }

    public function test_category_and_author_counts_exclude_hidden_content(): void
    {
        $this->hidden(['categoria' => 'Secreta', 'autor' => 'Autor Secreto']);

        $this->getJson('/devocionales-searchCategories')->assertOk()->assertDontSee('Secret');
    }

    // ── 13. Limpieza de almacenamiento ───────────────────────────────────────

    public function test_storage_cleanup_rejects_path_traversal(): void
    {
        Storage::fake('s3');
        Storage::disk('s3')->put('imagenes/real.webp', 'x');

        $this->actingAs(User::factory()->admin()->create())
            ->delete('/storage-cleanup', ['paths' => ['imagenes/dev/../real.webp']])
            ->assertSessionHasErrors('paths');

        Storage::disk('s3')->assertExists('imagenes/real.webp');
    }
}
