<?php

namespace Database\Factories;

use App\Models\Lesson;
use App\Models\LessonSchedule;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<LessonSchedule>
 */
class LessonScheduleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = Carbon::instance(fake()->dateTimeBetween('-1 week', '+3 weeks'))
            ->setTime(fake()->numberBetween(9, 20), 0);

        return [
            'lesson_id' => Lesson::factory(),
            'created_by_user_id' => User::factory()->groupAdmin(),
            'start_time' => $start,
            'end_time' => $start->copy()->addHour(),
            'room_number' => fake()->numberBetween(1, 10),
            'max_students' => fake()->numberBetween(6, 20),
        ];
    }

    /**
     * Поставить проведение на конкретное время.
     */
    public function startingAt(DateTimeInterface|string $start, int $minutes = 60): static
    {
        $start = Carbon::parse($start);

        return $this->state(fn (array $attributes) => [
            'start_time' => $start,
            'end_time' => $start->copy()->addMinutes($minutes),
        ]);
    }

    /**
     * Провести занятие в конкретной комнате.
     */
    public function inRoom(int $number): static
    {
        return $this->state(fn (array $attributes) => [
            'room_number' => $number,
        ]);
    }

    /**
     * Привязать проведение к существующему занятию, унаследовав его администратора.
     *
     * Отличается от магического ->forLesson(): тот ставит только lesson_id.
     */
    public function ofLesson(Lesson $lesson): static
    {
        return $this->state(fn (array $attributes) => [
            'lesson_id' => $lesson->id,
            'created_by_user_id' => $lesson->administrator_id,
        ]);
    }

    /**
     * Ограничить вместимость проведения.
     */
    public function forStudents(int $max): static
    {
        return $this->state(fn (array $attributes) => [
            'max_students' => $max,
        ]);
    }
}
