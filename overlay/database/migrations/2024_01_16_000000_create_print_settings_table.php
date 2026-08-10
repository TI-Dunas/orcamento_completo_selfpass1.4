<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_settings', function (Blueprint $table) {
            $table->id();
            // Valor unico por pagina, aplicado a todas as impressoes (independente
            // de impressora ou de ser preto-e-branco/cor). Usado para calcular
            // automaticamente o valor total gasto nas estatisticas de impressao.
            $table->decimal('cost_per_page', 10, 4)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_settings');
    }
};
