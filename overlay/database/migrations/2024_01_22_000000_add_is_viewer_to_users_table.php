<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Perfil de consulta: acesso somente leitura a todas as telas -
            // nao pode cadastrar, editar, redefinir senha nem excluir nada.
            $table->boolean('is_viewer')->default(false)->after('is_operator');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_viewer');
        });
    }
};
