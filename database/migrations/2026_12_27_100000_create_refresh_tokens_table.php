<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('refresh_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('jti', 64)->comment('Идентификатор токена из полезной нагрузки JWT');
            $table->unsignedBigInteger('user_id');
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable()->comment('Отозван при ротации или выходе');
            $table->string('replaced_by_jti', 64)->nullable()->comment('Токен, выданный взамен этого');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::table('refresh_tokens', function (Blueprint $table) {
            $table->unique('jti');
            $table->index(['user_id']);
            $table->index(['expires_at']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('refresh_tokens', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropIfExists();
        });
    }
};
