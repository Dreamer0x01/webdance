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
        Schema::create('lesson_users_registrations', function (Blueprint $table) {
            $table->id();
            $table->timestamp('created_at')->useCurrent();
            $table->unsignedBigInteger('sheduled_lesson_id');
            $table->unsignedBigInteger('user_id');
            $table->text('comment')->nullable(true);
        });

        Schema::table('lesson_users_registrations', function (Blueprint $table) {
            $table->index(['sheduled_lesson_id']);
            $table->index(['user_id']);
            $table->foreign('sheduled_lesson_id')->references('id')->on('lessons_shedules');
            $table->foreign('user_id')->references('id')->on('users');
        });

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('lesson_users_registrations', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropForeign(['sheduled_lesson_id']);
            $table->dropIfExists();
        });
    }
};
