<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'is_admin',
        'is_operator',
        'is_viewer',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'is_admin' => 'boolean',
        'is_operator' => 'boolean',
        'is_viewer' => 'boolean',
    ];

    /**
     * Rótulo do papel do usuário, para exibir na tela de Usuários.
     */
    public function roleLabel(): string
    {
        if ($this->is_admin) {
            return 'Administrador';
        }

        if ($this->is_operator) {
            return 'Operador';
        }

        if ($this->is_viewer) {
            return 'Consulta';
        }

        return 'Usuário';
    }

    /**
     * Perfil de consulta: acesso somente leitura, não pode alterar nada no
     * sistema (cadastrar, editar, redefinir senha, excluir).
     */
    public function isReadOnly(): bool
    {
        return (bool) $this->is_viewer;
    }

    /**
     * Pode acessar a tela de Redefinir Senha (busca no AD + troca de senha)?
     * Administradores e operadores podem.
     */
    public function canResetPasswords(): bool
    {
        return $this->is_admin || $this->is_operator;
    }

    /**
     * Pode propor edições nos orçamentos (Nome/Serviço)? Administradores e
     * operadores podem; a diferença é que a edição do operador precisa de
     * aprovação (veja Document::canEditDirectly()).
     */
    public function canProposeDocumentEdits(): bool
    {
        return $this->is_admin || $this->is_operator;
    }

    /**
     * As edições desse usuário são aplicadas na hora, sem aprovação?
     * Só para administradores.
     */
    public function editsApplyImmediately(): bool
    {
        return (bool) $this->is_admin;
    }
}
