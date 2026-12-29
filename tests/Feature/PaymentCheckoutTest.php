<?php

namespace Tests\Feature;

use App\Enums\PaymentStatuses;
use App\Models\Lesson;
use App\Models\LessonRegistration;
use App\Models\LessonSchedule;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\DatabaseTestCase;

/**
 * Оплата занятия через кассу: переход на страницу оплаты и приём уведомлений.
 */
class PaymentCheckoutTest extends DatabaseTestCase
{
    /**
     * Адрес кассы, на который она просит отправить плательщика.
     */
    private const CONFIRMATION_URL = 'https://yoomoney.ru/checkout/payments/v2/contract?orderId=2f1b';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'payments.gateways.yookassa.shop_id' => '1000000',
            'payments.gateways.yookassa.secret_key' => 'test_secret',
        ]);
    }

    /**
     * Кнопка оплаты создаёт платёж и уводит на страницу кассы.
     */
    public function test_payment_button_redirects_to_gateway(): void
    {
        $this->fakeGateway();

        $registration = $this->registration('+79080001122');
        $schedule = $registration->schedule;

        $response = $this->post(route('public.schedule.pay', $schedule->uuid), [
            'login' => '+79080001122',
        ]);

        $response->assertRedirect(self::CONFIRMATION_URL);

        $payment = Payment::where('registration_id', $registration->id)->sole();

        $this->assertSame(PaymentStatuses::pending, $payment->status);
        $this->assertSame('2f1b1c6e-000f-5000-9000-1b68e7c15d01', $payment->external_id);
        $this->assertSame($registration->user_id, $payment->user_id);
        $this->assertSame((string) $schedule->price, $payment->amount);
    }

    /**
     * Повторное нажатие не создаёт второй платёж: начатый перечитывается.
     *
     * Постоянный ключ повтора для этого не годится — касса отвергает его,
     * как только по нему уже создан платёж.
     */
    public function test_second_attempt_resumes_the_same_payment(): void
    {
        $this->fakeGateway();

        $registration = $this->registration('+79080002233');
        $url = route('public.schedule.pay', $registration->schedule->uuid);

        $this->post($url, ['login' => '+79080002233'])->assertRedirect(self::CONFIRMATION_URL);
        $this->post($url, ['login' => '+79080002233'])->assertRedirect(self::CONFIRMATION_URL);

        $this->assertSame(1, Payment::where('registration_id', $registration->id)->count());

        // Создание — один раз, второе нажатие лишь перечитало платёж.
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://api.yookassa.ru/v3/payments');
        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && str_contains($request->url(), '/payments/2f1b1c6e'));
    }

    /**
     * Если уведомление не дошло, состояние подтянется при следующем нажатии.
     *
     * Это обычное дело на локальной машине: касса до неё не достучится.
     */
    public function test_payment_state_is_synced_from_gateway(): void
    {
        $registration = $this->registration('+79080001199');
        $payment = Payment::factory()->forRegistration($registration)->create([
            'external_id' => '2f1b1c6e-000f-5000-9000-1b68e7c15d01',
        ]);

        Http::fake([
            'https://api.yookassa.ru/v3/payments/*' => Http::response([
                'id' => '2f1b1c6e-000f-5000-9000-1b68e7c15d01',
                'status' => 'succeeded',
                'paid' => true,
                'amount' => ['value' => '1000.00', 'currency' => 'RUB'],
            ]),
        ]);

        $this->post(route('public.schedule.pay', $registration->schedule->uuid), ['login' => '+79080001199'])
            ->assertRedirect(route('public.schedule.payment', $registration->schedule))
            ->assertSessionHas('status', 'Это занятие уже оплачено.');

        $payment->refresh();

        $this->assertSame(PaymentStatuses::paid, $payment->status);
        $this->assertNotNull($payment->paid_at);
    }

    /**
     * Отменённый кассой платёж заменяется новым.
     */
    public function test_canceled_payment_is_replaced_with_a_new_one(): void
    {
        $registration = $this->registration('+79080001188');
        $payment = Payment::factory()->forRegistration($registration)->create([
            'external_id' => 'expired-payment',
        ]);

        Http::fake([
            'https://api.yookassa.ru/v3/payments/expired-payment' => Http::response([
                'id' => 'expired-payment',
                'status' => 'canceled',
                'amount' => ['value' => '1000.00', 'currency' => 'RUB'],
            ]),
            'https://api.yookassa.ru/v3/payments' => Http::response([
                'id' => 'fresh-payment',
                'status' => 'pending',
                'amount' => ['value' => '1000.00', 'currency' => 'RUB'],
                'confirmation' => ['type' => 'redirect', 'confirmation_url' => self::CONFIRMATION_URL],
            ]),
        ]);

        $this->post(route('public.schedule.pay', $registration->schedule->uuid), ['login' => '+79080001188'])
            ->assertRedirect(self::CONFIRMATION_URL);

        // Неудавшаяся попытка остаётся в истории, оплата идёт новой записью.
        $this->assertSame(PaymentStatuses::canceled, $payment->fresh()->status);
        $this->assertSame('expired-payment', $payment->fresh()->external_id);

        $fresh = Payment::where('registration_id', $registration->id)
            ->where('external_id', 'fresh-payment')
            ->sole();

        $this->assertSame(PaymentStatuses::pending, $fresh->status);
        $this->assertSame(2, Payment::where('registration_id', $registration->id)->count());
    }

    /**
     * Оплаченное занятие не предлагается оплатить ещё раз.
     */
    public function test_paid_schedule_shows_no_payment_button(): void
    {
        $registration = $this->registration('+79080001177');
        Payment::factory()->forRegistration($registration)->paid()->create();

        $this->withCookies($this->loginAs($registration->user))
            ->get(route('public.schedule.payment', $registration->schedule->uuid))
            ->assertOk()
            ->assertSee('Занятие оплачено')
            ->assertDontSee('Оплатить 1000 ₽')
            ->assertDontSee('Продолжить оплату');
    }

    /**
     * Начатая оплата предлагает продолжить, а не начать заново.
     */
    public function test_pending_payment_offers_to_continue(): void
    {
        $registration = $this->registration('+79080001166');
        Payment::factory()->forRegistration($registration)->create([
            'external_id' => 'started-payment',
        ]);

        $this->withCookies($this->loginAs($registration->user))
            ->get(route('public.schedule.payment', $registration->schedule->uuid))
            ->assertOk()
            ->assertSee('Продолжить оплату 1000 ₽')
            ->assertSee('Оплата уже начата');
    }

    /**
     * Вошедшему без записи сразу предлагают оплату: она же его и запишет.
     */
    public function test_authorized_visitor_without_registration_sees_payment_form(): void
    {
        $schedule = $this->schedule();
        $user = User::factory()->create(['phone' => '+79080001155', 'password' => 'secret-pass']);

        $this->withCookies($this->loginAs($user))
            ->get(route('public.schedule.payment', $schedule->uuid))
            ->assertOk()
            ->assertSee('Оплатить 1000 ₽')
            ->assertSee('Оплата включает запись на занятие')
            // Телефон у вошедшего не спрашивают — он известен.
            ->assertDontSee('name="login"', escape: false);
    }

    /**
     * Вошедшему страница записи предлагает записаться, не спрашивая телефон.
     */
    public function test_authorized_visitor_sees_signup_without_phone_field(): void
    {
        $schedule = $this->schedule();
        $user = User::factory()->create(['phone' => '+79080001133', 'password' => 'secret-pass']);

        $this->withCookies($this->loginAs($user))
            ->get(route('public.schedule.show', $schedule->uuid))
            ->assertOk()
            ->assertSee('Записаться на')
            ->assertDontSee('name="login"', escape: false);
    }

    /**
     * Гость на странице записи видит обычную форму с телефоном.
     */
    public function test_guest_still_sees_signup_form(): void
    {
        $schedule = $this->schedule();

        $this->get(route('public.schedule.show', $schedule->uuid))
            ->assertOk()
            ->assertSee('name="login"', escape: false);
    }

    /**
     * Гостю кнопка показывается: кто он — неизвестно, проверка будет при отправке.
     */
    public function test_guest_still_sees_payment_button(): void
    {
        $registration = $this->registration('+79080001144');
        Payment::factory()->forRegistration($registration)->paid()->create();

        $this->get(route('public.schedule.payment', $registration->schedule->uuid))
            ->assertOk()
            ->assertSee('Оплатить 1000 ₽')
            ->assertSee('Телефон или логин');
    }

    /**
     * Без записи на занятие оплачивать нечего.
     */
    public function test_payment_without_registration_is_refused(): void
    {
        $this->fakeGateway();

        $schedule = $this->schedule();
        $user = User::factory()->create(['phone' => '+79080003344']);

        // Пришедшего по ссылке на оплату записываем сами — отправлять его
        // сначала на форму записи незачем.
        $this->post(route('public.schedule.pay', $schedule->uuid), ['login' => '+79080003344'])
            ->assertRedirect(self::CONFIRMATION_URL);

        $this->assertDatabaseHas('lesson_users_registrations', [
            'scheduled_lesson_id' => $schedule->id,
            'user_id' => $user->id,
        ]);
    }

    /**
     * Незнакомый номер на странице оплаты заводит учётку и сразу авторизует её.
     */
    public function test_unknown_payer_is_registered_and_logged_in(): void
    {
        $this->fakeGateway();

        $schedule = $this->schedule();

        $response = $this->post(route('public.schedule.pay', $schedule->uuid), [
            'login' => '+79990001234',
        ]);

        $response->assertRedirect(self::CONFIRMATION_URL);

        $user = User::where('phone', '+79990001234')->sole();

        $this->assertSame('79990001234', $user->name);
        $this->assertDatabaseHas('lesson_users_registrations', [
            'scheduled_lesson_id' => $schedule->id,
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseHas('payments', ['user_id' => $user->id]);

        // Новую учётку сразу авторизуем: токены лежат в ответе.
        $this->assertNotEmpty($this->tokenCookiesFrom($response));
    }

    /**
     * Существующего посетителя страница оплаты не авторизует: иначе по чужому
     * номеру можно было бы попасть в чужой кабинет.
     */
    public function test_existing_payer_is_not_logged_in(): void
    {
        $this->fakeGateway();

        $registration = $this->registration('+79080003355');

        $response = $this->post(
            route('public.schedule.pay', $registration->schedule->uuid),
            ['login' => '+79080003355'],
        );

        $response->assertRedirect(self::CONFIRMATION_URL);
        $this->assertEmpty($this->tokenCookiesFrom($response));
    }

    /**
     * Недоступная касса не роняет страницу.
     */
    public function test_gateway_failure_is_reported_softly(): void
    {
        Http::fake(fn () => Http::failedConnection());

        $registration = $this->registration('+79080004455');

        $this->post(route('public.schedule.pay', $registration->schedule->uuid), ['login' => '+79080004455'])
            ->assertRedirect(route('public.schedule.payment', $registration->schedule))
            ->assertSessionHas('warning', fn (string $m) => str_contains($m, 'Касса сейчас недоступна'));
    }

    /**
     * Уведомление об успешной оплате переводит запись в оплаченные.
     */
    public function test_succeeded_notification_marks_payment_paid(): void
    {
        $payment = $this->pendingPayment('+79080005566');

        $this->notify('payment.succeeded', $payment->external_id, 'succeeded')
            ->assertOk();

        $payment->refresh();

        $this->assertSame(PaymentStatuses::paid, $payment->status);
        $this->assertNotNull($payment->paid_at);
        $this->assertTrue($payment->registration->fresh()->isPaid());
    }

    /**
     * Уведомление об отмене не оставляет запись заблокированной.
     */
    public function test_canceled_notification_releases_registration(): void
    {
        $payment = $this->pendingPayment('+79080006677');

        $this->notify('payment.canceled', $payment->external_id, 'canceled')
            ->assertOk();

        $payment->refresh();

        $this->assertSame(PaymentStatuses::canceled, $payment->status);
        $this->assertNull($payment->registration->fresh()->holdingPayment());
    }

    /**
     * Повторное уведомление об оплате ничего не портит.
     */
    public function test_repeated_notification_is_idempotent(): void
    {
        $payment = $this->pendingPayment('+79080007788');

        $this->notify('payment.succeeded', $payment->external_id, 'succeeded')->assertOk();
        $paidAt = $payment->fresh()->paid_at;

        $this->travel(5)->minutes();
        $this->notify('payment.succeeded', $payment->external_id, 'succeeded')->assertOk();

        $this->assertEquals($paidAt, $payment->fresh()->paid_at);
    }

    /**
     * Уведомление с постороннего адреса отвергается.
     */
    public function test_notification_from_foreign_ip_is_rejected(): void
    {
        $payment = $this->pendingPayment('+79080008899');

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->postJson(route('payments.yookassa.notify'), [
                'type' => 'notification',
                'event' => 'payment.succeeded',
                'object' => ['id' => $payment->external_id, 'status' => 'succeeded'],
            ])
            ->assertForbidden();

        $this->assertSame(PaymentStatuses::pending, $payment->fresh()->status);
    }

    /**
     * Уведомление о чужом платеже принимается, но ничего не меняет:
     * касса не должна повторять доставку сутки.
     */
    public function test_unknown_payment_notification_is_accepted(): void
    {
        $payment = $this->pendingPayment('+79080009900');

        $this->notify('payment.succeeded', 'someone-elses-payment', 'succeeded')
            ->assertOk();

        $this->assertSame(PaymentStatuses::pending, $payment->fresh()->status);
    }

    /**
     * Уведомление о возврате пока не трогает оплату, но принимается.
     */
    public function test_refund_notification_is_accepted(): void
    {
        $payment = $this->pendingPayment('+79080001111');

        $this->notify('refund.succeeded', $payment->external_id, 'succeeded')
            ->assertOk();

        $this->assertSame(PaymentStatuses::pending, $payment->fresh()->status);
    }

    /**
     * Ответ кассы на создание платежа.
     */
    private function fakeGateway(): void
    {
        $payment = [
            'id' => '2f1b1c6e-000f-5000-9000-1b68e7c15d01',
            'status' => 'pending',
            'paid' => false,
            'amount' => ['value' => '1000.00', 'currency' => 'RUB'],
            'confirmation' => [
                'type' => 'redirect',
                'confirmation_url' => self::CONFIRMATION_URL,
            ],
        ];

        Http::fake([
            // Порядок важен: точный адрес — создание, со звёздочкой — чтение.
            'https://api.yookassa.ru/v3/payments' => Http::response($payment),
            'https://api.yookassa.ru/v3/payments/*' => Http::response($payment),
        ]);
    }

    /**
     * Отправить уведомление с доверенного адреса кассы.
     */
    private function notify(string $event, string $paymentId, string $status): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '185.71.76.1'])
            ->postJson(route('payments.yookassa.notify'), [
                'type' => 'notification',
                'event' => $event,
                'object' => [
                    'id' => $paymentId,
                    'status' => $status,
                    'paid' => $status === 'succeeded',
                    'amount' => ['value' => '1000.00', 'currency' => 'RUB'],
                ],
            ]);
    }

    /**
     * Проведение занятия в будущем.
     */
    private function schedule(): LessonSchedule
    {
        return LessonSchedule::factory()
            ->ofLesson(Lesson::factory()->create(['name' => 'Занятие с оплатой']))
            ->startingAt(Carbon::now()->addWeek())
            ->price(1000)
            ->create();
    }

    /**
     * Запись посетителя с указанным телефоном.
     */
    private function registration(string $phone): LessonRegistration
    {
        $registration = LessonRegistration::factory()->create([
            'scheduled_lesson_id' => $this->schedule()->id,
            'user_id' => User::factory()->create([
                'phone' => $phone,
                'password' => 'secret-pass',
            ])->id,
        ]);

        return $registration->load(['user', 'schedule']);
    }

    /**
     * Запись с начатой, но ещё не подтверждённой оплатой.
     */
    private function pendingPayment(string $phone): Payment
    {
        $registration = $this->registration($phone);

        return Payment::factory()->forRegistration($registration)->create([
            'external_id' => 'yk-'.Str::random(12),
        ]);
    }
}
