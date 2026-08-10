<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SelfPasswordAudit extends Model
{
    protected $fillable = [
        'username',
        'cpf',
        'email',
        'used_at',
    ];

    protected $casts = [
        // Criptografado automaticamente usando a APP_KEY da aplicacao (dado
        // sensivel - LGPD).
        'cpf' => 'encrypted',
        'used_at' => 'datetime',
    ];

    /**
     * CPF formatado para exibicao (000.000.000-00), decodificando o valor
     * ja criptografado/armazenado.
     */
    public function getCpfFormatadoAttribute(): string
    {
        $digits = preg_replace('/\D/', '', (string) $this->cpf);

        if (strlen($digits) !== 11) {
            return (string) $this->cpf;
        }

        return substr($digits, 0, 3) . '.' . substr($digits, 3, 3) . '.' . substr($digits, 6, 3) . '-' . substr($digits, 9, 2);
    }
}
