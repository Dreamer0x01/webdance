<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Полный набор данных для тестов: обязательные записи плюс демонстрационные.
 *
 * Указывается в тестах через $seeder или #[Seeder(TestingSeeder::class)] —
 * RefreshDatabase прогоняет его один раз за весь прогон, сразу после migrate:fresh
 * и до начала транзакций, поэтому данные видны всем тестам и между ними не откатываются.
 */
class TestingSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RequiredDataSeeder::class,
            DemoSeeder::class,
        ]);
    }
}
