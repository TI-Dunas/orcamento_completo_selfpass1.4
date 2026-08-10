<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('self_password_audits', function (Blueprint $table) {
            $table->id();
            $table->string('username');
            $table->text('cpf'); // armazenado criptografado (cast 'encrypted') - dado sensivel (LGPD)
            $table->string('email');
            $table->timestamp('used_at'); // data/hora em que a senha foi efetivamente alterada no AD
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('self_password_audits');
    }
};
