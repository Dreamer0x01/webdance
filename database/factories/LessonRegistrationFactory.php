<?php

namespace Database\Factories;

use App\Models\LessonRegistration;
use App\Models\LessonSchedule;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LessonRegistration>
 */
class LessonRegistrationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * Связи удобно задавать магическими методами фабрики — ->forSchedule($schedule)
     * и ->forUser($user): они опираются на одноимённые belongsTo модели.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'scheduled_lesson_id' => LessonSchedule::factory(),
            'user_id' => User::factory(),
            'comment' => null,
        ];
    }

    /**
     * Запись с комментарием пользователя.
     */
    public function withComment(string $comment): static
    {
        return $this->state(fn (array $attributes) => [
            'comment' => $comment,
        ]);
    }
}
