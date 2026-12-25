<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Password::defaults(fn () => Password::min(12));

        // El token viaja en este enlace: su dominio sale de APP_URL, nunca de la petición
        ResetPassword::createUrlUsing(fn ($user, string $token) => rtrim((string) config('app.url'), '/').route('password.reset', [
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ], false));

        Event::listen(MessageSending::class, function (MessageSending $event): bool {
            if ((bool) config('mail.enabled', true)) {
                return true;
            }

            Log::warning('Mail send blocked because MAIL_ENABLED is false', [
                'subject' => $event->message->getSubject(),
                'to_count' => count($event->message->getTo()),
            ]);

            return false;
        });
    }
}
