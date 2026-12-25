<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class AsignarAdmin extends Command
{
    protected $signature = 'usuario:admin {email} {--quitar : Retirar el rol en lugar de darlo}';

    protected $description = 'Da o retira el rol de administrador a una cuenta existente';

    public function handle(): int
    {
        $user = User::where('email', Str::lower(trim((string) $this->argument('email'))))->first();

        if (! $user) {
            $this->error('No existe una cuenta con ese correo.');

            return self::FAILURE;
        }

        $revoke = (bool) $this->option('quitar');

        $changed = User::withAdminsLocked(fn () => ! ($revoke && $user->isLastAdmin())
            && $user->forceFill(['is_admin' => ! $revoke])->save());

        if (! $changed) {
            $this->error('Es el único administrador: el panel quedaría sin acceso.');

            return self::FAILURE;
        }

        $this->info($revoke ? 'Rol de administrador retirado.' : 'Ahora es administrador.');

        if (! $user->hasVerifiedEmail()) {
            $this->warn('Su correo no está verificado: no entrará al panel hasta verificarlo.');
        }

        return self::SUCCESS;
    }
}
