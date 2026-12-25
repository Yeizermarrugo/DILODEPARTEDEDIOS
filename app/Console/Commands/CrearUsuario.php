<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CrearUsuario extends Command
{
    protected $signature = 'usuario:crear {email} {--nombre= : Nombre visible} {--admin : Dar acceso al panel}';

    protected $description = 'Crea una cuenta y envía por correo el enlace para elegir contraseña';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $validator = Validator::make(['email' => $email], ['email' => 'required|email|max:255|unique:users,email']);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        // Contraseña aleatoria que nadie conoce: solo sirve la que se elija desde el enlace
        $user = new User([
            'name' => $this->option('nombre') ?: Str::before($email, '@'),
            'email' => $email,
            'password' => Str::random(64),
        ]);
        $user->forceFill([
            'email_verified_at' => now(),
            'is_admin' => (bool) $this->option('admin'),
        ])->save();

        $this->info("Cuenta creada: {$email}".($user->is_admin ? ' (admin)' : ' (sin acceso al panel)'));

        return $this->sendPasswordLink($email);
    }

    private function sendPasswordLink(string $email): int
    {
        try {
            $sent = Password::sendResetLink(['email' => $email]) === Password::RESET_LINK_SENT;
        } catch (\Throwable $exception) {
            Log::error('No se pudo enviar el enlace de contraseña', ['message' => $exception->getMessage()]);
            $sent = false;
        }

        if (! $sent) {
            $this->error('El correo no se pudo enviar. Pide el enlace desde /forgot-password.');

            return self::FAILURE;
        }

        $this->line('Enlace para elegir contraseña enviado por correo.');

        return self::SUCCESS;
    }
}
