<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('self_password_resets', function (Blueprint $table) {
            // Guardado ate a confirmacao do codigo, so para poder registrar
            // no historico de auditoria (audit_self_pass) quando a troca de
            // senha for concluida com sucesso.
            $table->text('cpf')->nullable()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('self_password_resets', function (Blueprint $table) {
            $table->dropColumn('cpf');
        });
    }
};
