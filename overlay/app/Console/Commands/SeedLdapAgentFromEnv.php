<?php

namespace App\Console\Commands;

use App\Models\LdapSetting;
use Illuminate\Console\Command;

/**
 * Roda na inicializacao do container (veja docker/entrypoint.sh). Se o
 * banco estiver completamente vazio (projeto novo) E a variavel de
 * ambiente LDAP_AGENT_TOKEN estiver definida no docker-compose.yml, ja
 * deixa o agente Windows pre-configurado, sem precisar digitar o token de
 * novo na tela Config. LDAP/AD a cada reinstalacao.
 *
 * Se ja existir qualquer configuracao de LDAP salva (mesmo que incompleta),
 * este comando nao faz nada - nunca sobrescreve o que o administrador ja
 * configurou pela tela.
 */
class SeedLdapAgentFromEnv extends Command
{
    protected $signature = 'ldap:seed-agent-from-env';

    protected $description = 'Pré-configura o token/URL do agente Windows a partir de variáveis de ambiente, apenas se o banco ainda não tiver nenhuma configuração de LDAP salva.';

    public function handle(): int
    {
        if (LdapSetting::count() > 0) {
            $this->info('Já existe configuração de LDAP salva - nada a fazer.');

            return self::SUCCESS;
        }

        $agentToken = env('LDAP_AGENT_TOKEN');

        if (!$agentToken) {
            $this->info('LDAP_AGENT_TOKEN não definido - nada a pré-configurar.');

            return self::SUCCESS;
        }

        LdapSetting::create([
            'host' => env('LDAP_HOST', ''),
            'port' => (int) env('LDAP_PORT', 636),
            'use_ldaps' => filter_var(env('LDAP_USE_LDAPS', true), FILTER_VALIDATE_BOOL),
            'ignore_cert_validation' => filter_var(env('LDAP_IGNORE_CERT_VALIDATION', true), FILTER_VALIDATE_BOOL),
            'base_dn' => env('LDAP_BASE_DN', ''),
            'bind_dn' => env('LDAP_BIND_DN', ''),
            'bind_password' => env('LDAP_BIND_PASSWORD'),
            'account_domain' => env('LDAP_ACCOUNT_DOMAIN'),
            'use_windows_agent' => filter_var(env('LDAP_USE_WINDOWS_AGENT', true), FILTER_VALIDATE_BOOL),
            'agent_url' => env('LDAP_AGENT_URL'),
            'agent_token' => $agentToken,
            'agent_verify_ssl' => filter_var(env('LDAP_AGENT_VERIFY_SSL', true), FILTER_VALIDATE_BOOL),
            'active' => true,
        ]);

        $this->info('Configuração de LDAP/agente pré-preenchida a partir das variáveis de ambiente.');

        return self::SUCCESS;
    }
}
