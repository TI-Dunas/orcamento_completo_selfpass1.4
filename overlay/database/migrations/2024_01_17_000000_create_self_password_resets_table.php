<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('self_password_resets', function (Blueprint $table) {
            $table->id();
            $table->string('username'); // sAMAccountName do colaborador, ja validado contra o AD
            $table->string('email'); // e-mail informado pelo colaborador (NAO consultado no AD)
            // Nova senha ainda nao aplicada no AD - fica aqui, criptografada, so
            // ate a confirmacao do codigo (depois disso o registro e apagado).
            $table->text('new_password');
            $table->string('code'); // codigo de 4 digitos, armazenado com hash (bcrypt)
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('self_password_resets');
    }
};
