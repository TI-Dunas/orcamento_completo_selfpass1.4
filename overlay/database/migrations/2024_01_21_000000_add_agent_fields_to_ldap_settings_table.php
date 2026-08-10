<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ldap_settings', function (Blueprint $table) {
            // Metodo alternativo de troca de senha: em vez de falar direto
            // com o AD via LDAPS, o CIT chama um agente PowerShell rodando
            // numa maquina Windows do dominio, que troca a senha via
            // Kerberos/RPC (nao exige LDAPS). Util quando o AD nao tem
            // certificado configurado para LDAPS.
            $table->boolean('use_windows_agent')->default(false)->after('account_domain');
            $table->string('agent_url')->nullable()->after('use_windows_agent');
            $table->text('agent_token')->nullable()->after('agent_url'); // criptografado
            $table->boolean('agent_verify_ssl')->default(true)->after('agent_token');
        });
    }

    public function down(): void
    {
        Schema::table('ldap_settings', function (Blueprint $table) {
            $table->dropColumn(['use_windows_agent', 'agent_url', 'agent_token', 'agent_verify_ssl']);
        });
    }
};
