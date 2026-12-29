<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('lessons_schedules', function (Blueprint $table) {
            $table->char('uuid', 36)
                ->nullable()
                ->after('id')
                ->comment('Метка для публичной ссылки и QR-кода');
        });

        // Проведениям, созданным до появления колонки, метки проставляем разом.
        DB::table('lessons_schedules')
            ->whereNull('uuid')
            ->orderBy('id')
            ->select('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row)
                {
                    DB::table('lessons_schedules')
                        ->where('id', $row->id)
                        ->update(['uuid' => (string) Str::uuid()]);
                }
            });

        Schema::table('lessons_schedules', function (Blueprint $table) {
            $table->char('uuid', 36)->nullable(false)->change();
            $table->unique('uuid');
        });

        // Значение по умолчанию на стороне MySQL — страховка для вставок мимо
        // событий Eloquent: сидеры используют WithoutModelEvents, и хук creating
        // в модели там не срабатывает. Выражения в DEFAULT доступны с MySQL 8.0.13.
        // DB::statement('ALTER TABLE `lessons_schedules` MODIFY `uuid` CHAR(36) NOT NULL DEFAULT (UUID())');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('lessons_schedules', function (Blueprint $table) {
            $table->dropUnique(['uuid']);
            $table->dropColumn('uuid');
        });
    }
};
