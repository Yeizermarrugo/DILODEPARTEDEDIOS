<?php

namespace Tests\Feature;

use App\Models\Devocional;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    /** Únicas rutas con sesión que no exigen rol: gestionan la cuenta propia. */
    private const ACCOUNT_ROUTES = '#^(settings|verify-email|email/verification-notification|confirm-password|logout)#';

    private const PANEL_PAGES = [
        '/dashboard', '/devocionales-edit', '/devocionalesAgregar', '/postImage', '/storage-cleanup',
    ];

    // ── Rol ──────────────────────────────────────────────────────────────────

    public function test_every_authenticated_route_outside_the_account_area_requires_admin(): void
    {
        $unprotected = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => in_array('auth', $route->gatherMiddleware(), true))
            ->reject(fn ($route) => preg_match(self::ACCOUNT_ROUTES, $route->uri()))
            ->reject(fn ($route) => ! array_diff(['verified', 'admin'], $route->gatherMiddleware()))
            ->map(fn ($route) => $route->uri())
            ->values()
            ->all();

        $this->assertSame([], $unprotected);
    }

    public function test_panel_access_depends_on_role_and_verification(): void
    {
        $member = User::factory()->create();
        $unverifiedAdmin = User::factory()->admin()->unverified()->create();
        $admin = User::factory()->admin()->create();

        foreach (self::PANEL_PAGES as $page) {
            $this->get($page)->assertRedirect('/login');
        }

        foreach (self::PANEL_PAGES as $page) {
            $this->actingAs($member)->get($page)->assertForbidden();
            $this->actingAs($unverifiedAdmin)->get($page)->assertRedirect('/verify-email');
        }

        $this->actingAs($admin)->get('/dashboard')->assertOk();
    }

    public function test_member_cannot_modify_content(): void
    {
        $devocional = Devocional::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->postJson('/devocionalesadd', [])->assertForbidden();
        $this->putJson("/devocionales/{$devocional->id}", [])->assertForbidden();
        $this->deleteJson('/storage-cleanup', ['paths' => ['imagenes/x.webp']])->assertForbidden();
        $this->postJson('/api/bulk-upload', [])->assertForbidden();
    }

    public function test_only_admins_preview_hidden_content(): void
    {
        $hidden = Devocional::factory()->create();
        $hidden->forceFill(['hidden' => true])->save();

        $this->actingAs(User::factory()->create())->get("/devocional/{$hidden->id}")->assertNotFound();
        $this->actingAs(User::factory()->admin()->create())->get("/devocional/{$hidden->id}")->assertOk();
    }

    public function test_role_cannot_be_self_assigned_from_the_profile(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member)->patch('/settings/profile', [
            'name' => 'X', 'email' => $member->email, 'is_admin' => true,
        ]);

        $this->assertFalse($member->fresh()->is_admin);
    }

    // ── Registro y sesión ────────────────────────────────────────────────────

    public function test_public_registration_is_closed(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'X', 'email' => 'x@example.com', 'password' => 'password', 'password_confirmation' => 'password',
        ])->assertStatus(405);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_login_sends_each_role_to_an_accessible_page(): void
    {
        $member = User::factory()->create();
        $this->post('/login', ['email' => $member->email, 'password' => 'password'])->assertRedirect('/settings/profile');
        $this->post('/logout');

        $admin = User::factory()->admin()->create();
        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])->assertRedirect('/dashboard');
    }

    public function test_changing_email_sends_a_link_and_does_not_lock_the_account_out(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->patch('/settings/profile', ['name' => 'X', 'email' => 'nuevo@example.com', 'current_password' => 'password']);
        Notification::assertSentTo($admin, VerifyEmail::class);

        $this->post('/logout');
        $this->post('/login', ['email' => 'nuevo@example.com', 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertAuthenticated();
        $this->get('/dashboard')->assertRedirect('/verify-email');
        $this->get('/settings/profile')->assertOk();
    }

    public function test_last_admin_cannot_delete_their_account(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->create();

        $this->actingAs($admin)->delete('/settings/profile', ['password' => 'password'])->assertSessionHasErrors('password');
        $this->assertNotNull($admin->fresh());

        User::factory()->admin()->create();
        $this->actingAs($admin)->delete('/settings/profile', ['password' => 'password'])->assertRedirect('/');
        $this->assertNull($admin->fresh());
    }

    // ── Comandos ─────────────────────────────────────────────────────────────

    public function test_command_creates_an_account_and_emails_a_password_link(): void
    {
        Notification::fake();

        $this->artisan('usuario:crear', ['email' => 'Ana@Example.com', '--nombre' => 'Ana'])->assertSuccessful();

        $user = User::where('email', 'ana@example.com')->firstOrFail();
        $this->assertFalse($user->is_admin);
        $this->assertTrue($user->hasVerifiedEmail());
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_command_creates_an_admin_only_when_requested(): void
    {
        Notification::fake();

        $this->artisan('usuario:crear', ['email' => 'jefe@example.com', '--admin' => true])->assertSuccessful();

        $this->assertTrue(User::where('email', 'jefe@example.com')->firstOrFail()->is_admin);
    }

    public function test_command_rejects_invalid_or_duplicate_emails(): void
    {
        User::factory()->create(['email' => 'ana@example.com']);

        $this->artisan('usuario:crear', ['email' => 'ana@example.com'])->assertFailed();
        $this->artisan('usuario:crear', ['email' => 'no-es-correo'])->assertFailed();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_command_grants_and_revokes_the_role(): void
    {
        User::factory()->admin()->create();
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->artisan('usuario:admin', ['email' => 'ana@example.com'])->assertSuccessful();
        $this->assertTrue($user->fresh()->is_admin);

        $this->artisan('usuario:admin', ['email' => 'ana@example.com', '--quitar' => true])->assertSuccessful();
        $this->assertFalse($user->fresh()->is_admin);
    }

    public function test_command_never_removes_the_last_admin(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'ana@example.com']);

        $this->artisan('usuario:admin', ['email' => 'ana@example.com', '--quitar' => true])->assertFailed();
        $this->artisan('usuario:admin', ['email' => 'nadie@example.com'])->assertFailed();
        $this->assertTrue($admin->fresh()->is_admin);
    }
}
