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
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('number')->comment('Номер зала, виден посетителям');
            $table->string('name', 150)->comment('Название зала');
            $table->mediumText('description')->nullable();
            $table->unsignedInteger('capacity')->comment('Сколько человек помещается');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::table('rooms', function (Blueprint $table) {
            $table->unique('number');
            $table->index('capacity');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rooms');
    }
};
