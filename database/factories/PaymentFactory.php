<?php

namespace Database\Factories;

use App\Enums\PaymentStatuses;
use App\Enums\PaymentTypes;
use App\Models\LessonRegistration;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'registration_id' => LessonRegistration::factory(),
            'user_id' => fn (array $attributes) => LessonRegistration::find($attributes['registration_id'])?->user_id
                ?? LessonRegistration::factory()->create()->user_id,
            'status' => PaymentStatuses::pending,
            'type' => PaymentTypes::online,
            'amount' => fake()->randomElement([800, 1000, 1200, 1500]),
            'paid_at' => null,
            'external_id' => null,
        ];
    }

    /**
     * Оплата за конкретную запись: плательщик берётся из неё же.
     */
    public function forRegistration(LessonRegistration $registration): static
    {
        return $this->state(fn (array $attributes) => [
            'registration_id' => $registration->id,
            'user_id' => $registration->user_id,
            'amount' => $registration->schedule->price,
        ]);
    }

    /**
     * Деньги получены.
     */
    public function paid(?PaymentTypes $type = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatuses::paid,
            'type' => $type ?? PaymentTypes::online,
            'paid_at' => Carbon::now(),
        ]);
    }

    /**
     * Деньги возвращены — такая оплата запись больше не держит.
     */
    public function refunded(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatuses::refunded,
            'paid_at' => Carbon::now()->subDay(),
            'refunded_at' => Carbon::now(),
        ]);
    }
}
