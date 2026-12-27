<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Колонка добавляется со значением по умолчанию, чтобы проведения,
        // созданные до её появления, разом получили 1000 рублей.
        Schema::table('lessons_schedules', function (Blueprint $table) {
            $table->decimal('price', 10, 2)
                ->default(config('studio.default_price'))
                ->after('max_students')
                ->comment('Стоимость занятия в рублях');
        });

        // Страховка на случай, если колонка создавалась без default:
        // стоимость не должна оставаться нулевой ни у одной записи.
        DB::table('lessons_schedules')
            ->where('price', '<=', 0)
            ->update(['price' => config('studio.default_price')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('lessons_schedules', function (Blueprint $table) {
            $table->dropColumn('price');
        });
    }
};
