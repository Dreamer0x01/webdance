<?php

namespace Tests\Feature;

use App\Models\Lesson;
use App\Models\LessonRegistration;
use App\Models\LessonSchedule;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\DatabaseTestCase;

/**
 * Публичные страницы проведения: запись по QR-ссылке и оплата.
 *
 * Обе открываются без входа в систему, поэтому во всех проверках
 * запросы идут от гостя.
 */
class PublicScheduleTest extends DatabaseTestCase
{
    /**
     * У каждого проведения своя метка, и она проставляется сама.
     */
    public function test_every_schedule_gets_its_own_uuid(): void
    {
        $first = $this->futureSchedule('Сальса');
        $second = $this->futureSchedule('Бачата');

        $this->assertNotEmpty($first->uuid);
        $this->assertNotSame($first->uuid, $second->uuid);
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/',
            $first->uuid,
        );
    }

    /**
     * Страница записи открыта гостю и показывает сведения о занятии.
     */
    public function test_guest_sees_signup_page(): void
    {
        $schedule = $this->futureSchedule('Вог');

        $this->get(route('public.schedule.show', $schedule->uuid))
            ->assertOk()
            ->assertSee('Вог')
            ->assertSee($schedule->lesson->description)
            ->assertSee('Телефон или логин')
            ->assertSee((int) $schedule->price.' ₽', escape: false);
    }

    /**
     * Неизвестная метка — страница не найдена.
     */
    public function test_unknown_uuid_is_not_found(): void
    {
        $this->get('/s/00000000-0000-0000-0000-000000000000')->assertNotFound();
    }

    /**
     * Новый посетитель записывается по номеру телефона, учётка заводится сама.
     */
    public function test_new_visitor_is_registered_by_phone(): void
    {
        $schedule = $this->futureSchedule('Хастл');

        $this->post(route('public.schedule.register', $schedule->uuid), [
            'login' => '8 (905) 111-22-33',
            'comment' => 'Приду впервые',
        ])->assertRedirect(route('public.schedule.show', $schedule->uuid));

        $user = User::where('phone', '+79051112233')->sole();

        // Логин по умолчанию — цифры номера, почта техническая.
        $this->assertSame('79051112233', $user->name);
        $this->assertSame('79051112233@'.config('studio.auto_email_domain'), $user->email);
        $this->assertNull($user->phone_verified_at);

        $this->assertDatabaseHas('lesson_users_registrations', [
            'scheduled_lesson_id' => $schedule->id,
            'user_id' => $user->id,
            'comment' => 'Приду впервые',
        ]);
    }

    /**
     * Желаемый логин учитывается, если посетитель его указал.
     */
    public function test_visitor_can_choose_own_nickname(): void
    {
        $schedule = $this->futureSchedule('Зумба');

        $this->post(route('public.schedule.register', $schedule->uuid), [
            'login' => '+79052223344',
            'nickname' => 'dancer',
        ])->assertRedirect(route('public.schedule.show', $schedule->uuid));

        $this->assertSame('dancer', User::where('phone', '+79052223344')->sole()->name);
    }

    /**
     * Занятый логин не ломает запись — к нему добавляется номер.
     */
    public function test_taken_nickname_gets_a_suffix(): void
    {
        $schedule = $this->futureSchedule('Контемпорари');
        User::factory()->create(['name' => 'dancer', 'phone' => '+79053334455']);

        $this->post(route('public.schedule.register', $schedule->uuid), [
            'login' => '+79054445566',
            'nickname' => 'dancer',
        ]);

        $this->assertSame('dancer-2', User::where('phone', '+79054445566')->sole()->name);
    }

    /**
     * Существующий посетитель узнаётся по логину, второй учётки не появляется.
     */
    public function test_existing_visitor_is_found_by_nickname(): void
    {
        $schedule = $this->futureSchedule('Танго');
        $user = User::factory()->create(['name' => 'veteran', 'phone' => '+79055556677']);

        $before = User::count();

        $this->post(route('public.schedule.register', $schedule->uuid), ['login' => 'veteran'])
            ->assertRedirect(route('public.schedule.show', $schedule->uuid));

        $this->assertSame($before, User::count());
        $this->assertDatabaseHas('lesson_users_registrations', [
            'scheduled_lesson_id' => $schedule->id,
            'user_id' => $user->id,
        ]);
    }

    /**
     * Несуществующий логин не заводит учётку — у него нет телефона.
     */
    public function test_unknown_nickname_is_rejected(): void
    {
        $schedule = $this->futureSchedule('Брейк-данс');
        $before = User::count();

        $this->post(route('public.schedule.register', $schedule->uuid), ['login' => 'no-such-login'])
            ->assertSessionHasErrors('login');

        $this->assertSame($before, User::count());
    }

    /**
     * Повторная запись по той же ссылке не плодит дублей.
     */
    public function test_second_signup_does_not_duplicate_registration(): void
    {
        $schedule = $this->futureSchedule('Джаз-фанк');

        $this->post(route('public.schedule.register', $schedule->uuid), ['login' => '+79056667788']);
        $this->post(route('public.schedule.register', $schedule->uuid), ['login' => '+79056667788']);

        $this->assertSame(1, LessonRegistration::where('scheduled_lesson_id', $schedule->id)->count());
    }

    /**
     * На прошедшее занятие по ссылке не записаться.
     */
    public function test_past_schedule_cannot_be_signed_up(): void
    {
        $schedule = $this->futureSchedule('Прошедшее', Carbon::now()->subDay());

        $this->get(route('public.schedule.show', $schedule->uuid))
            ->assertOk()
            ->assertSee('Это занятие уже прошло.')
            ->assertDontSee('Телефон или логин');

        $this->post(route('public.schedule.register', $schedule->uuid), ['login' => '+79057778899'])
            ->assertRedirect(route('public.schedule.show', $schedule->uuid));

        $this->assertDatabaseMissing('lesson_users_registrations', [
            'scheduled_lesson_id' => $schedule->id,
        ]);
    }

    /**
     * Страница оплаты открыта гостю и предлагает оплатить нужную сумму.
     */
    public function test_guest_sees_payment_page(): void
    {
        $schedule = $this->futureSchedule('Пилатес');
        $schedule->forceFill(['price' => 1750])->save();

        $this->get(route('public.schedule.payment', $schedule->uuid))
            ->assertOk()
            ->assertSee('Пилатес')
            ->assertSee('Оплатить 1750 ₽', escape: false);
    }

    /**
     * Гость, не указавший плательщика, до кассы не доходит.
     *
     * Сама оплата проверяется в PaymentCheckoutTest — там подменяется касса.
     */
    public function test_payment_requires_payer_identification(): void
    {
        $schedule = $this->futureSchedule('Сальса-2');

        $this->post(route('public.schedule.pay', $schedule->uuid))
            ->assertSessionHasErrors('login');
    }

    /**
     * Администратор получает страницу с картинкой QR-кода, и файл появляется на диске.
     */
    public function test_admin_gets_qr_image(): void
    {
        $admin = User::factory()->groupAdmin()->create([
            'phone' => '+79058889900',
            'password' => 'secret-pass',
        ]);
        $lesson = Lesson::factory()->administeredBy($admin)->create(['name' => 'Стретчинг']);
        $schedule = LessonSchedule::factory()->ofLesson($lesson)
            ->startingAt(Carbon::now()->addWeek())
            ->create();

        Storage::disk('qr')->delete($schedule->uuid.'.png');

        $this->withCookies($this->loginAs($admin))
            ->get(route('admin.schedules.qr', $schedule))
            ->assertOk()
            ->assertSee($schedule->uuid.'.png', escape: false)
            ->assertSee(route('public.schedule.show', $schedule->uuid), escape: false)
            ->assertSee(route('public.schedule.payment', $schedule->uuid), escape: false);

        // Картинка нарисована на сервере и лежит файлом.
        $this->assertTrue(Storage::disk('qr')->exists($schedule->uuid.'.png'));
        $this->assertSame(
            'image/png',
            Storage::disk('qr')->mimeType($schedule->uuid.'.png'),
        );
    }

    /**
     * Чужое проведение администратору недоступно.
     */
    public function test_admin_cannot_open_foreign_qr(): void
    {
        $admin = User::factory()->groupAdmin()->create([
            'phone' => '+79059990011',
            'password' => 'secret-pass',
        ]);
        $foreign = LessonSchedule::factory()->startingAt(Carbon::now()->addWeek())->create();

        $this->withCookies($this->loginAs($admin))
            ->get(route('admin.schedules.qr', $foreign))
            ->assertRedirect(route('dashboard'));
    }

    /**
     * Записанному посетителю страница предлагает оплату и отмену.
     */
    public function test_registered_visitor_sees_payment_and_cancel_buttons(): void
    {
        $schedule = $this->futureSchedule('Танго-2');
        $user = User::factory()->create(['phone' => '+79330000033', 'password' => 'secret-pass']);

        LessonRegistration::factory()->create([
            'scheduled_lesson_id' => $schedule->id,
            'user_id' => $user->id,
        ]);

        $this->withCookies($this->loginAs($user))
            ->get(route('public.schedule.show', $schedule->uuid))
            ->assertOk()
            ->assertSee('Вы записаны на это занятие')
            ->assertSee('Участие пока не оплачено')
            ->assertSee('Перейти к оплате')
            ->assertSee('Отменить запись')
            ->assertSee(route('public.schedule.payment', $schedule->uuid), escape: false);
    }

    /**
     * Отмена записи с публичной страницы работает и возвращает на неё же.
     */
    public function test_visitor_can_cancel_registration(): void
    {
        $schedule = $this->futureSchedule('Вальс');
        $user = User::factory()->create(['phone' => '+79340000034', 'password' => 'secret-pass']);

        $registration = LessonRegistration::factory()->create([
            'scheduled_lesson_id' => $schedule->id,
            'user_id' => $user->id,
        ]);

        $this->withCookies($this->loginAs($user))
            ->delete(route('public.schedule.cancel', $schedule->uuid))
            ->assertRedirect(route('public.schedule.show', $schedule->uuid))
            ->assertSessionHas('status', 'Запись отменена.');

        $this->assertDatabaseMissing('lesson_users_registrations', ['id' => $registration->id]);
    }

    /**
     * Оплаченную запись отменить нельзя, и кнопки отмены на странице нет.
     */
    public function test_paid_registration_cannot_be_cancelled_here(): void
    {
        $schedule = $this->futureSchedule('Фокстрот');
        $user = User::factory()->create(['phone' => '+79350000035', 'password' => 'secret-pass']);

        $registration = LessonRegistration::factory()->create([
            'scheduled_lesson_id' => $schedule->id,
            'user_id' => $user->id,
        ]);
        Payment::factory()->forRegistration($registration)->paid()->create();

        $cookies = $this->loginAs($user);

        $this->withCookies($cookies)
            ->get(route('public.schedule.show', $schedule->uuid))
            ->assertOk()
            ->assertSee('Участие оплачено')
            // Формы отмены на странице нет — проверяем именно её, а не текст:
            // в пояснении ниже слова «отменить запись» всё равно встречаются.
            ->assertDontSee('name="_method" value="DELETE"', escape: false)
            ->assertSee('Отменить запись нельзя')
            // Оплаченному и платить больше незачем.
            ->assertDontSee('Перейти к оплате');

        $this->withCookies($cookies)
            ->delete(route('public.schedule.cancel', $schedule->uuid))
            ->assertSessionHas('warning', fn (string $m) => str_contains($m, 'Отменить запись нельзя'));

        $this->assertDatabaseHas('lesson_users_registrations', ['id' => $registration->id]);
    }

    /**
     * Гость чужую запись отменить не может: он не опознан.
     */
    public function test_guest_cannot_cancel(): void
    {
        $schedule = $this->futureSchedule('Самба');

        $this->delete(route('public.schedule.cancel', $schedule->uuid))
            ->assertRedirect(route('public.schedule.show', $schedule->uuid))
            ->assertSessionHas('warning', fn (string $m) => str_contains($m, 'войдите по коду'));
    }

    /**
     * Опубликованное занятие с одним проведением в будущем.
     */
    private function futureSchedule(string $name, ?Carbon $start = null): LessonSchedule
    {
        $lesson = Lesson::factory()->create([
            'name' => $name,
            'description' => "Описание занятия «{$name}» для публичной страницы.",
        ]);

        return LessonSchedule::factory()
            ->ofLesson($lesson)
            ->startingAt($start ?? Carbon::now()->addWeek())
            ->forStudents(10)
            ->create();
    }
}
