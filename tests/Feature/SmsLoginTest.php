<?php

namespace Tests\Feature;

use App\Models\LessonSchedule;
use App\Models\User;
use App\Services\Sms\StubSmsCodeProvider;
use Illuminate\Support\Carbon;
use Tests\DatabaseTestCase;

/**
 * Вход по коду из СМС — для тех, у кого нет пароля.
 */
class SmsLoginTest extends DatabaseTestCase
{
    /**
     * Главный случай: посетитель записался по QR-ссылке, пароля не знает,
     * и входит по коду.
     */
    public function test_visitor_created_by_qr_signup_can_log_in_by_code(): void
    {
        $schedule = LessonSchedule::factory()->startingAt(Carbon::now()->addWeek())->create();

        // Запись по публичной ссылке заводит учётку со случайным паролем.
        $this->post(route('public.schedule.register', $schedule->uuid), ['login' => '+79061112233']);

        $user = User::where('phone', '+79061112233')->sole();
        $this->assertNull($user->phone_verified_at);

        $this->post(route('login.code.store'), ['phone' => '+79061112233'])
            ->assertRedirect(route('login.code.verify'));

        $response = $this->post(route('login.code.verify.store'), [
            'code' => StubSmsCodeProvider::STUB_CODE,
        ]);

        $response->assertRedirect(route('dashboard'));

        // Токены выданы — в кабинет пускает.
        $this->withCookies($this->tokenCookiesFrom($response))
            ->get('/dashboard')
            ->assertOk()
            ->assertSee($user->email);

        // Вход по коду подтверждает и сам телефон.
        $this->assertNotNull($user->fresh()->phone_verified_at);
    }

    /**
     * Телефон приводится к единому виду и на этой форме.
     */
    public function test_phone_is_normalized(): void
    {
        User::factory()->create(['phone' => '+79062223344']);

        $this->post(route('login.code.store'), ['phone' => '8 (906) 222-33-44'])
            ->assertRedirect(route('login.code.verify'));

        $this->post(route('login.code.verify.store'), ['code' => StubSmsCodeProvider::STUB_CODE])
            ->assertRedirect(route('dashboard'));
    }

    /**
     * Неверный код не пускает.
     */
    public function test_wrong_code_is_rejected(): void
    {
        User::factory()->create(['phone' => '+79063334455']);

        $this->post(route('login.code.store'), ['phone' => '+79063334455']);

        $response = $this->post(route('login.code.verify.store'), ['code' => '9999']);

        $response->assertSessionHasErrors('code');
        $this->assertEmpty($this->tokenCookiesFrom($response));
    }

    /**
     * Незарегистрированный номер не раскрывается: код принимается так же,
     * а отказ выглядит как неверный код.
     */
    public function test_unknown_phone_is_not_disclosed(): void
    {
        $this->post(route('login.code.store'), ['phone' => '+79064445566'])
            ->assertRedirect(route('login.code.verify'))
            ->assertSessionHasNoErrors();

        $response = $this->post(route('login.code.verify.store'), [
            'code' => StubSmsCodeProvider::STUB_CODE,
        ]);

        $response->assertSessionHasErrors('code');
        $this->assertEmpty($this->tokenCookiesFrom($response));
    }

    /**
     * Без запрошенного кода форма сверки отправляет назад.
     */
    public function test_verify_page_requires_a_requested_code(): void
    {
        $this->get(route('login.code.verify'))->assertRedirect(route('login.code'));
    }

    /**
     * Просроченный код не подходит.
     */
    public function test_expired_code_is_rejected(): void
    {
        User::factory()->create(['phone' => '+79065556677']);

        $this->post(route('login.code.store'), ['phone' => '+79065556677']);

        // Код живёт 10 минут.
        $this->travel(11)->minutes();

        $this->post(route('login.code.verify.store'), ['code' => StubSmsCodeProvider::STUB_CODE])
            ->assertRedirect(route('login.code'));
    }

    /**
     * Код, выданный для входа, не засчитывается за подтверждение регистрации.
     */
    public function test_login_code_does_not_confirm_registration(): void
    {
        User::factory()->create(['phone' => '+79066667788']);

        $this->post(route('login.code.store'), ['phone' => '+79066667788']);

        // Анкеты регистрации нет, значит шаг подтверждения вернёт к анкете.
        $this->post('/register/verify', ['code' => StubSmsCodeProvider::STUB_CODE])
            ->assertRedirect(route('register'));
    }

    /**
     * Формы входа ссылаются друг на друга.
     */
    public function test_login_forms_link_to_each_other(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Войти по коду из СМС')
            ->assertSee(route('login.code'), escape: false);

        $this->get(route('login.code'))
            ->assertOk()
            ->assertSee('Войти по паролю')
            ->assertSee(route('login'), escape: false);
    }
}
