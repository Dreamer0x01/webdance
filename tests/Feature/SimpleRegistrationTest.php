<?php

namespace Tests\Feature;

use App\Enums\UserTypes;
use App\Models\User;
use App\Services\Sms\StubSmsCodeProvider;
use Tests\DatabaseTestCase;

/**
 * Основная форма регистрации: один телефон и, по желанию, логин.
 *
 * Подробная анкета живёт отдельно и проверяется в AuthFlowTest.
 */
class SimpleRegistrationTest extends DatabaseTestCase
{
    /**
     * Одного телефона достаточно: почта выдаётся техническая,
     * логин собирается из номера.
     */
    public function test_phone_alone_is_enough_to_register(): void
    {
        $this->post(route('register.store'), ['phone' => '+79210000021'])
            ->assertRedirect(route('register.verify'));

        // До подтверждения пользователя ещё нет.
        $this->assertDatabaseMissing('users', ['phone' => '+79210000021']);

        $response = $this->post(route('register.verify.store'), [
            'code' => StubSmsCodeProvider::STUB_CODE,
        ]);

        $response->assertRedirect(route('dashboard'));

        $user = User::where('phone', '+79210000021')->sole();

        $this->assertSame('79210000021', $user->name);
        $this->assertSame('79210000021@'.config('studio.auto_email_domain'), $user->email);
        $this->assertSame(UserTypes::simple_user, $user->user_type);

        // Токены выданы сразу — отдельный вход не нужен.
        $this->withCookies($this->tokenCookiesFrom($response))
            ->get('/dashboard')
            ->assertOk()
            ->assertSee($user->phone);
    }

    /**
     * Желаемый логин учитывается.
     */
    public function test_visitor_can_choose_a_login(): void
    {
        $this->post(route('register.store'), [
            'phone' => '+79220000022',
            'name' => 'plesovaya',
        ]);

        $this->post(route('register.verify.store'), ['code' => StubSmsCodeProvider::STUB_CODE]);

        $this->assertSame('plesovaya', User::where('phone', '+79220000022')->sole()->name);
    }

    /**
     * Телефон приводится к единому виду и здесь.
     */
    public function test_phone_is_normalized(): void
    {
        $this->post(route('register.store'), ['phone' => '8 (923) 000-00-23']);
        $this->post(route('register.verify.store'), ['code' => StubSmsCodeProvider::STUB_CODE]);

        $this->assertDatabaseHas('users', ['phone' => '+79230000023']);
    }

    /**
     * Уже занятый номер предлагают не регистрировать, а войти.
     */
    public function test_known_phone_is_sent_to_login(): void
    {
        User::factory()->create(['phone' => '+79240000024']);

        $this->post(route('register.store'), ['phone' => '+79240000024'])
            ->assertSessionHasErrors('phone');
    }

    /**
     * Занятый логин тоже отклоняется до отправки кода.
     */
    public function test_taken_login_is_rejected(): void
    {
        User::factory()->create(['name' => 'veteran', 'phone' => '+79250000025']);

        $this->post(route('register.store'), ['phone' => '+79260000026', 'name' => 'veteran'])
            ->assertSessionHasErrors('name');

        $this->assertDatabaseMissing('users', ['phone' => '+79260000026']);
    }

    /**
     * Неверный код не создаёт пользователя.
     */
    public function test_wrong_code_creates_nobody(): void
    {
        $this->post(route('register.store'), ['phone' => '+79270000027']);

        $this->post(route('register.verify.store'), ['code' => '9999'])
            ->assertSessionHasErrors('code');

        $this->assertDatabaseMissing('users', ['phone' => '+79270000027']);
    }

    /**
     * С основной формы есть ход к подробной анкете и к входу.
     */
    public function test_main_form_links_to_detailed_one(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('Достаточно номера телефона')
            ->assertSee(route('register.detailed'), escape: false)
            ->assertSee(route('login'), escape: false)
            // Полей подробной анкеты на основной форме нет.
            ->assertDontSee('name="lastname"', escape: false)
            ->assertDontSee('name="password"', escape: false);
    }

    /**
     * А с подробной — ход обратно.
     */
    public function test_detailed_form_links_back(): void
    {
        $this->get(route('register.detailed'))
            ->assertOk()
            ->assertSee('name="lastname"', escape: false)
            ->assertSee('name="password"', escape: false)
            ->assertSee(route('register'), escape: false);
    }
}
