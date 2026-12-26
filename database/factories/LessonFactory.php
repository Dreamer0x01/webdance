<?php

namespace Database\Factories;

use App\Enums\LessonStatuses;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lesson>
 */
class LessonFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->randomElement([
            'Хип-хоп', 'Бачата', 'Сальса', 'Контемпорари', 'Джаз-фанк',
            'Вог', 'Брейк-данс', 'Аргентинское танго', 'Хастл', 'Зумба',
        ]);

        return [
            'status' => LessonStatuses::published,
            'name' => $name,
            // Описание собираем шаблоном, а не fake()->paragraph(): локаль faker здесь
            // en_US, и английский текст рядом с русским названием выглядел бы мусором.
            'description' => 'Групповое занятие по направлению «'.$name.'». '
                .fake()->randomElement([
                    'Для начинающих.',
                    'Для продолжающих.',
                    'Средний уровень подготовки.',
                    'Открытый уровень, опыт не требуется.',
                ]),
            'administrator_id' => User::factory()->groupAdmin(),
        ];
    }

    /**
     * Занятие скрыто от пользователей, но видно администраторам.
     */
    public function hiddenFromUsers(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => LessonStatuses::hide_from_users,
        ]);
    }

    /**
     * Занятие скрыто ото всех.
     */
    public function hiddenFromAll(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => LessonStatuses::hide_from_all,
        ]);
    }

    /**
     * Назначить ответственного администратора вместо создания нового.
     */
    public function administeredBy(User $administrator): static
    {
        return $this->state(fn (array $attributes) => [
            'administrator_id' => $administrator->id,
        ]);
    }
}
