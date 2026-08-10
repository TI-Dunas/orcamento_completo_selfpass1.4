<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SelfPasswordReset extends Model
{
    protected $fillable = [
        'username',
        'email',
        'cpf',
        'new_password',
        'code',
        'attempts',
        'expires_at',
    ];

    protected $casts = [
        'cpf' => 'encrypted',
        // Criptografado automaticamente usando a APP_KEY da aplicacao. A nova
        // senha so fica guardada aqui pelo tempo necessario para validar o
        // codigo enviado por e-mail - o registro e apagado logo depois.
        'new_password' => 'encrypted',
        'expires_at' => 'datetime',
    ];

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
