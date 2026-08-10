<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LdapSetting extends Model
{
    protected $fillable = [
        'host',
        'port',
        'use_ldaps',
        'ignore_cert_validation',
        'base_dn',
        'bind_dn',
        'bind_password',
        'account_domain',
        'use_windows_agent',
        'agent_url',
        'agent_token',
        'agent_verify_ssl',
        'active',
    ];

    protected $casts = [
        'use_ldaps' => 'boolean',
        'ignore_cert_validation' => 'boolean',
        'use_windows_agent' => 'boolean',
        'agent_verify_ssl' => 'boolean',
        'active' => 'boolean',
        // Criptografado automaticamente usando a APP_KEY da aplicacao
        'bind_password' => 'encrypted',
        'agent_token' => 'encrypted',
    ];
}
