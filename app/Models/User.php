<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = ['is_admin' => false];

    /**
     * The attributes that are mass assignable. `is_admin` queda fuera a propósito.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
        ];
    }

    public function isLastAdmin(): bool
    {
        return $this->is_admin && static::where('is_admin', true)->whereKeyNot($this->getKey())->doesntExist();
    }

    /** Página a la que esta cuenta sí puede entrar tras iniciar sesión. */
    public function homePath(): string
    {
        return route($this->is_admin ? 'dashboard' : 'profile.edit', absolute: false);
    }
}
