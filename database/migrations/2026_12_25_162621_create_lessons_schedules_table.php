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
        Schema::create('lessons_schedules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by_user_id')->nullable(false);
            $table->unsignedBigInteger('lesson_id')->nullable(false);
            $table->timestamp('start_time')->nullable(false);
            $table->timestamp('end_time')->nullable(false);
            $table->integer('room_number')->nullable(false);
            $table->unsignedInteger('max_students')->nullable(false)->default(1);
        });

        Schema::table('lessons_schedules', function (Blueprint $table) {
            $table->index(['lesson_id']);
            $table->index(['created_by_user_id']);
            $table->index(['room_number']);
            $table->foreign('lesson_id')->references('id')->on('lessons');
            $table->foreign('created_by_user_id')->references('id')->on('users');
        });

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('lessons_schedules', function (Blueprint $table) {
            $table->dropForeign(['created_by_user_id']);
            $table->dropForeign(['lesson_id']);
            $table->dropIfExists();
        });

    }
};
