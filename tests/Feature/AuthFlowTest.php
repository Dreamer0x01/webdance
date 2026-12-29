<?php

namespace Tests\Feature;

use App\Enums\UserTypes;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\Sms\StubSmsCodeProvider;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Tests\DatabaseTestCase;

/**
 * Регистрация с подтверждением по СМС, вход и обновление токенов.
 */
class AuthFlowTest extends DatabaseTestCase
{
    /**
     * Подробная анкета не создаёт пользователя сразу — сначала код подтверждения.
     */
    public function test_registration_form_does_not_create_user_until_code_is_confirmed(): void
    {
        $response = $this->post(route('register.detailed.store'), $this->registrationPayload());

        $response->assertRedirect(route('register.verify'));
        $this->assertDatabaseMissing('users', ['email' => 'novice@svsft.com']);
    }

    /**
     * Верный код создаёт пользователя и сразу выдаёт токены.
     */
    public function test_valid_code_creates_user_and_logs_in(): void
    {
        $this->post(route('register.detailed.store'), $this->registrationPayload());

        $response = $this->post('/register/verify', ['code' => StubSmsCodeProvider::STUB_CODE]);

        $response->assertRedirect(route('dashboard'));

        $user = User::where('email', 'novice@svsft.com')->sole();

        $this->assertSame('+79050000005', $user->phone);
        $this->assertSame(UserTypes::simple_user, $user->user_type);
        $this->assertNotNull($user->phone_verified_at, 'Телефон должен быть отмечен подтверждённым');

        // Токены выданы, значит отдельный вход после регистрации не нужен.
        $cookies = $this->tokenCookiesFrom($response);
        $this->assertArrayHasKey(config('jwt.cookies.access'), $cookies);
        $this->assertArrayHasKey(config('jwt.cookies.refresh'), $cookies);

        $this->withCookies($cookies)->get('/dashboard')->assertSee('novice@svsft.com');
    }

    /**
     * Неверный код не создаёт пользователя.
     */
    public function test_wrong_code_does_not_create_user(): void
    {
        $this->post(route('register.detailed.store'), $this->registrationPayload());

        $response = $this->post('/register/verify', ['code' => '9999']);

        $response->assertSessionHasErrors('code');
        $this->assertDatabaseMissing('users', ['email' => 'novice@svsft.com']);
    }

    /**
     * Телефон в анкете приводится к единому виду.
     */
    public function test_phone_is_normalized_on_registration(): void
    {
        $this->post(route('register.detailed.store'), [...$this->registrationPayload(), 'phone' => '8 (905) 000-00-05']);
        $this->post('/register/verify', ['code' => StubSmsCodeProvider::STUB_CODE]);

        $this->assertDatabaseHas('users', ['phone' => '+79050000005']);
    }

    /**
     * Вход по телефону и паролю.
     */
    public function test_user_can_log_in_with_phone_and_password(): void
    {
        $user = User::factory()->create([
            'phone' => '+79060000006',
            'password' => 'secret-pass',
        ]);

        $response = $this->post('/login', [
            'phone' => '+79060000006',
            'password' => 'secret-pass',
        ]);

        $response->assertRedirect(route('dashboard'));

        $this->withCookies($this->tokenCookiesFrom($response))
            ->get('/dashboard')
            ->assertSee($user->email);
    }

    /**
     * Неверный пароль не пускает внутрь.
     */
    public function test_login_fails_with_wrong_password(): void
    {
        User::factory()->create([
            'phone' => '+79070000007',
            'password' => 'secret-pass',
        ]);

        $response = $this->post('/login', [
            'phone' => '+79070000007',
            'password' => 'wrong-pass',
        ]);

        $response->assertSessionHasErrors('phone');
        $this->assertEmpty($this->tokenCookiesFrom($response));
    }

    /**
     * Истёкший access-токен меняется на новую пару по refresh-токену,
     * а прежний refresh отзывается.
     */
    public function test_expired_access_token_is_rotated_by_refresh_token(): void
    {
        $user = User::factory()->create([
            'phone' => '+79080000008',
            'password' => 'secret-pass',
        ]);

        $login = $this->post('/login', ['phone' => '+79080000008', 'password' => 'secret-pass']);
        $oldCookies = $this->tokenCookiesFrom($login);

        $this->assertSame(1, RefreshToken::where('user_id', $user->id)->count());

        // Access живёт 30 минут, refresh — 10 дней.
        $this->travel(31)->minutes();

        $response = $this->withCookies($oldCookies)->get('/dashboard');

        $response->assertOk()->assertSee($user->email);

        $newCookies = $this->tokenCookiesFrom($response);

        $this->assertNotSame(
            $oldCookies[config('jwt.cookies.refresh')],
            $newCookies[config('jwt.cookies.refresh')],
            'Вместе с access должен меняться и refresh',
        );

        $this->assertSame(2, RefreshToken::where('user_id', $user->id)->count());
        $this->assertSame(1, RefreshToken::where('user_id', $user->id)->whereNotNull('revoked_at')->count());
    }

    /**
     * Повторно предъявленный refresh-токен не работает: его уже обменяли.
     */
    public function test_rotated_refresh_token_cannot_be_reused(): void
    {
        User::factory()->create([
            'phone' => '+79090000009',
            'password' => 'secret-pass',
        ]);

        $login = $this->post('/login', ['phone' => '+79090000009', 'password' => 'secret-pass']);
        $oldCookies = $this->tokenCookiesFrom($login);

        $this->travel(31)->minutes();
        $this->withCookies($oldCookies)->get('/dashboard')->assertOk();

        $this->forgetAuthenticatedUser();

        // Те же cookie второй раз — refresh уже отозван при первой ротации.
        $this->withCookies($oldCookies)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Вы не авторизованы');
    }

    /**
     * Выход отзывает refresh-токен.
     */
    public function test_logout_revokes_refresh_token(): void
    {
        $user = User::factory()->create([
            'phone' => '+79100000010',
            'password' => 'secret-pass',
        ]);

        $login = $this->post('/login', ['phone' => '+79100000010', 'password' => 'secret-pass']);

        $this->withCookies($this->tokenCookiesFrom($login))->post('/logout')
            ->assertRedirect(route('login'));

        $this->assertSame(
            0,
            RefreshToken::where('user_id', $user->id)->whereNull('revoked_at')->count(),
            'После выхода действующих токенов обновления быть не должно',
        );
    }

    /**
     * Выход устаревшей формой: CSRF-токен протух, но выйти всё равно нужно.
     *
     * Сквозным запросом эту ветку не проверить — PreventRequestForgery пропускает
     * проверку, когда приложение запущено тестами, поэтому исключение отдаём
     * штатному обработчику напрямую.
     */
    public function test_expired_csrf_on_logout_logs_user_out(): void
    {
        $user = User::factory()->create([
            'phone' => '+79200000020',
            'password' => 'secret-pass',
        ]);

        $this->loginAs($user);
        $this->startSession();

        $request = Request::create('/logout', 'POST');
        $request->setRouteResolver(fn () => app('router')->getRoutes()->match($request));

        $response = app(ExceptionHandler::class)
            ->render($request, new TokenMismatchException('CSRF token mismatch.'));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(route('login'), $response->headers->get('Location'));

        // Cookie с токенами стираются: значение пустое, срок в прошлом.
        $names = collect($response->headers->getCookies())->map(fn ($cookie) => $cookie->getName());
        $this->assertTrue($names->contains(config('jwt.cookies.access')));
        $this->assertTrue($names->contains(config('jwt.cookies.refresh')));
    }

    /**
     * Прочие формы возвращаются пользователю с данными и предупреждением,
     * чтобы отправку можно было повторить со свежим токеном.
     */
    public function test_expired_csrf_on_other_forms_returns_back(): void
    {
        $this->startSession();

        $request = Request::create('/register', 'POST', ['email' => 'kept@svsft.com']);
        $request->setRouteResolver(fn () => app('router')->getRoutes()->match($request));

        $response = app(ExceptionHandler::class)
            ->render($request, new TokenMismatchException('CSRF token mismatch.'));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(
            'Страница была открыта слишком долго. Проверьте данные и отправьте форму ещё раз.',
            session('warning'),
        );
        $this->assertSame('kept@svsft.com', session('_old_input')['email'] ?? null);
    }

    /**
     * Анкета для регистрации.
     */
    private function registrationPayload(): array
    {
        return [
            'lastname' => 'Новиков',
            'firstname' => 'Пётр',
            'patronymic' => 'Ильич',
            'name' => 'novice',
            'email' => 'novice@svsft.com',
            'phone' => '+79050000005',
            'password' => 'secret-pass',
            'password_confirmation' => 'secret-pass',
        ];
    }
}
