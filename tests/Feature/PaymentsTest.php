<?php

namespace Tests\Feature;

use App\Enums\PaymentStatuses;
use App\Enums\PaymentTypes;
use App\Models\Lesson;
use App\Models\LessonRegistration;
use App\Models\LessonSchedule;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\DatabaseTestCase;

/**
 * Оплата записи: вывод состояния в кабинетах и запрет отмены оплаченной записи.
 */
class PaymentsTest extends DatabaseTestCase
{
    /**
     * Плательщик хранится у оплаты отдельно от записи.
     */
    public function test_payment_keeps_its_own_payer(): void
    {
        $registration = $this->registration();
        $payment = Payment::factory()->forRegistration($registration)->paid()->create();

        $this->assertSame($registration->user_id, $payment->user_id);
        $this->assertSame($registration->id, $payment->registration_id);
        $this->assertSame($registration->schedule->price, $payment->amount);
        $this->assertTrue($payment->isPaid());
    }

    /**
     * Запись показывает успешную оплату, даже если до неё была неудачная попытка.
     */
    public function test_paid_payment_wins_over_pending(): void
    {
        $registration = $this->registration();

        Payment::factory()->forRegistration($registration)->create();
        Payment::factory()->forRegistration($registration)->paid()->create();

        $this->assertTrue($registration->fresh()->isPaid());
        $this->assertSame(PaymentStatuses::paid, $registration->fresh()->displayedPayment()->status);
    }

    /**
     * Возвращённая оплата запись больше не держит.
     */
    public function test_refunded_payment_does_not_hold_registration(): void
    {
        $registration = $this->registration();
        Payment::factory()->forRegistration($registration)->refunded()->create();

        $this->assertNull($registration->fresh()->holdingPayment());
    }

    /**
     * В кабинете посетителя видно состояние оплаты и ссылка «Оплатить».
     */
    public function test_user_dashboard_shows_payment_state_and_link(): void
    {
        $student = User::factory()->create(['phone' => '+79070001100', 'password' => 'secret-pass']);

        $paidSchedule = $this->schedule('Оплаченное занятие');
        $unpaidSchedule = $this->schedule('Неоплаченное занятие');

        $paid = LessonRegistration::factory()->create([
            'scheduled_lesson_id' => $paidSchedule->id,
            'user_id' => $student->id,
        ]);
        Payment::factory()->forRegistration($paid)->paid(PaymentTypes::cash)->create();

        LessonRegistration::factory()->create([
            'scheduled_lesson_id' => $unpaidSchedule->id,
            'user_id' => $student->id,
        ]);

        $response = $this->withCookies($this->loginAs($student))->get('/dashboard');

        $response->assertOk()
            ->assertSee('Оплачено')
            ->assertSee('На месте')
            ->assertSee('Не оплачено')
            // Ссылка «Оплатить» ведёт на уже готовую публичную страницу оплаты.
            ->assertSee(route('public.schedule.payment', $unpaidSchedule->uuid), escape: false);
    }

    /**
     * В кабинете администратора состояние оплаты видно, а ссылки «Оплатить» нет:
     * платит посетитель, а не администратор.
     */
    public function test_admin_dashboard_shows_payment_state_without_link(): void
    {
        $admin = User::factory()->groupAdmin()->create([
            'phone' => '+79070002200',
            'password' => 'secret-pass',
        ]);
        $lesson = Lesson::factory()->administeredBy($admin)->create(['name' => 'Занятие с оплатой']);
        $schedule = LessonSchedule::factory()->ofLesson($lesson)
            ->startingAt(Carbon::now()->addWeek())
            ->create();

        $registration = LessonRegistration::factory()->create([
            'scheduled_lesson_id' => $schedule->id,
            'user_id' => User::factory()->create(['phone' => '+79070003300'])->id,
        ]);
        Payment::factory()->forRegistration($registration)->paid()->create();

        $this->withCookies($this->loginAs($admin))
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Оплачено')
            ->assertSee('Онлайн')
            ->assertDontSee(route('public.schedule.payment', $schedule->uuid), escape: false);
    }

    /**
     * Оплаченную запись посетитель отменить не может.
     */
    public function test_paid_registration_cannot_be_cancelled(): void
    {
        $student = User::factory()->create(['phone' => '+79070004400', 'password' => 'secret-pass']);
        $schedule = $this->schedule('Оплаченное занятие');

        $registration = LessonRegistration::factory()->create([
            'scheduled_lesson_id' => $schedule->id,
            'user_id' => $student->id,
        ]);
        Payment::factory()->forRegistration($registration)->paid()->create();

        $cookies = $this->loginAs($student);

        // Кнопки отмены на странице нет.
        $this->withCookies($cookies)
            ->get(route('schedule.show', $schedule))
            ->assertOk()
            ->assertSee('Отмена записи недоступна')
            ->assertDontSee('Да, выписаться');

        // И прямой запрос тоже не проходит.
        $this->withCookies($cookies)
            ->delete(route('schedule.unregister', $schedule))
            ->assertRedirect(route('schedule.show', $schedule))
            ->assertSessionHas('warning', fn (string $m) => str_contains($m, 'Отменить запись нельзя'));

        $this->assertDatabaseHas('lesson_users_registrations', ['id' => $registration->id]);
    }

    /**
     * После возврата запись снова можно отменить.
     */
    public function test_registration_can_be_cancelled_after_refund(): void
    {
        $student = User::factory()->create(['phone' => '+79070005500', 'password' => 'secret-pass']);
        $schedule = $this->schedule('Возвращённое занятие');

        $registration = LessonRegistration::factory()->create([
            'scheduled_lesson_id' => $schedule->id,
            'user_id' => $student->id,
        ]);
        $payment = Payment::factory()->forRegistration($registration)->refunded()->create();

        $this->withCookies($this->loginAs($student))
            ->delete(route('schedule.unregister', $schedule))
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseMissing('lesson_users_registrations', ['id' => $registration->id]);

        // Денежный след переживает отмену: оплата отвязана, но плательщик
        // и сумма остались.
        $payment->refresh();

        $this->assertNull($payment->registration_id);
        $this->assertSame($student->id, $payment->user_id);
        $this->assertSame(PaymentStatuses::refunded, $payment->status);
    }

    /**
     * Неоплаченную запись отменить можно, как и раньше.
     */
    public function test_unpaid_registration_is_still_cancellable(): void
    {
        $student = User::factory()->create(['phone' => '+79070006600', 'password' => 'secret-pass']);
        $schedule = $this->schedule('Обычное занятие');

        $registration = LessonRegistration::factory()->create([
            'scheduled_lesson_id' => $schedule->id,
            'user_id' => $student->id,
        ]);

        $this->withCookies($this->loginAs($student))
            ->delete(route('schedule.unregister', $schedule))
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseMissing('lesson_users_registrations', ['id' => $registration->id]);
    }

    /**
     * Демо-данные показывают оба состояния: понедельник Анны оплачен, среда нет.
     */
    public function test_demo_data_contains_paid_and_unpaid_registrations(): void
    {
        $anna = User::where('email', 'anna@svsft.com')->sole();

        $states = $anna->registrations()
            ->with(['payments', 'schedule'])
            ->get()
            ->map(fn (LessonRegistration $registration) => $registration->isPaid());

        $this->assertTrue($states->contains(true), 'Должна быть оплаченная запись');
        $this->assertTrue($states->contains(false), 'И неоплаченная тоже');
    }

    /**
     * Опубликованное занятие с проведением в будущем.
     */
    private function schedule(string $name): LessonSchedule
    {
        return LessonSchedule::factory()
            ->ofLesson(Lesson::factory()->create(['name' => $name]))
            ->startingAt(Carbon::now()->addWeek())
            ->create();
    }

    /**
     * Запись на такое проведение.
     */
    private function registration(): LessonRegistration
    {
        return LessonRegistration::factory()->create([
            'scheduled_lesson_id' => $this->schedule('Занятие для оплаты')->id,
            'user_id' => User::factory()->create(['phone' => '+79070007700'])->id,
        ]);
    }
}
