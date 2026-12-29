<?php

namespace Database\Factories;

use App\Models\Lesson;
use App\Models\LessonSchedule;
use App\Models\Room;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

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
            // Метку проставляем здесь, а не полагаемся на хук модели: сидеры
            // используют WithoutModelEvents, и там события не срабатывают.
            'uuid' => (string) Str::uuid(),
            'lesson_id' => Lesson::factory(),
            'created_by_user_id' => User::factory()->groupAdmin(),
            'start_time' => $start,
            'end_time' => $start->copy()->addHour(),
            'room_id' => Room::factory(),
            'max_students' => fake()->numberBetween(6, 20),
            'price' => fake()->randomElement([800, 1000, 1200, 1500]),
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
     * Провести занятие в конкретном зале.
     *
     * Принимает и готовый зал, и его номер: по номеру зал подбирается
     * из справочника либо заводится, чтобы сидеры и тесты оставались краткими.
     */
    public function inRoom(Room|int $room): static
    {
        $room = $room instanceof Room ? $room : Room::firstOrCreate(
            ['number' => $room],
            ['name' => 'Зал №'.$room, 'capacity' => 20],
        );

        return $this->state(fn (array $attributes) => [
            'room_id' => $room->id,
        ]);
    }

    /**
     * Стоимость занятия.
     */
    public function price(float $price): static
    {
        return $this->state(fn (array $attributes) => [
            'price' => $price,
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
