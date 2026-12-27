<?php

namespace Database\Factories;

use App\Models\Room;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Room>
 */
class RoomFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->randomElement([
            'Большой', 'Малый', 'Зеркальный', 'Угловой', 'Балетный',
        ]);

        return [
            // Номера от сотни: единицы и десятки занимает справочник залов
            // из RequiredDataSeeder, а faker о его записях не знает и выдал бы дубль
            // при unique-индексе.
            'number' => fake()->unique()->numberBetween(100, 9999),
            'name' => $name,
            'description' => "{$name} зал студии: паркет, зеркала, звуковая система.",
            'capacity' => fake()->numberBetween(10, 30),
        ];
    }

    /**
     * Зал с конкретным номером — удобно для сидеров и тестов.
     */
    public function number(int $number): static
    {
        return $this->state(fn (array $attributes) => [
            'number' => $number,
            'name' => 'Зал №'.$number,
        ]);
    }

    /**
     * Зал заданной вместимости.
     */
    public function capacity(int $capacity): static
    {
        return $this->state(fn (array $attributes) => [
            'capacity' => $capacity,
        ]);
    }
}
