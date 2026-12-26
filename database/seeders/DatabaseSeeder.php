<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Сидер по умолчанию: его запускает `php artisan db:seed`, в том числе на боевой базе.
 *
 * Поэтому здесь только обязательные данные. Демонстрационные подключаются
 * отдельно через TestingSeeder, чтобы не попасть в продакшен.
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RequiredDataSeeder::class);
    }
}
