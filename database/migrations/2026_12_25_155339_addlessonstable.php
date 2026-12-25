<?php

use App\Enums\LessonStatuses;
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
        Schema::create('lessons', function (Blueprint $table) {
            $table->id();
            $table->enum('status', LessonStatuses::cases());

            $table->timestamp('created_at')->useCurrent();
            $table->unsignedBigInteger('administrator_id')->nullable(false);
            $table->string('name')->nullable(false);
            $table->mediumText('description');
        });

        Schema::table('lessons', function (Blueprint $table) {
            $table->index(['administrator_id']);
            $table->index(['name']);
            $table->foreign('administrator_id')->references('id')->on('users');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->dropForeign(['administrator_id']);
            $table->dropIfExists();
        });
        //
    }
};
