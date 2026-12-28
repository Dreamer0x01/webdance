<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\JwtService;
use App\Services\Auth\TokenCookies;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Вход по телефону и паролю.
 */
class LoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly JwtService $jwt,
        private readonly TokenCookies $cookies,
    ) {}

    /**
     * Форма входа.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Проверить пару телефон-пароль и выдать токены.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->merge(['phone' => Phone::normalize($request->input('phone'))]);

        $request->validate([
            'phone' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $throttleKey = $this->throttleKey($request);

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS))
        {
            throw ValidationException::withMessages([
                'phone' => 'Слишком много попыток входа. Повторите через '
                    .RateLimiter::availableIn($throttleKey).' с.',
            ]);
        }

        $user = User::where('phone', $request->string('phone')->toString())->first();

        // Hash::check и при отсутствии пользователя, и при неверном пароле даёт
        // один и тот же ответ: по форме входа нельзя узнать, есть ли такой номер.
        if ($user === null || ! Hash::check($request->string('password')->toString(), $user->password))
        {
            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages([
                'phone' => 'Неверный телефон или пароль.',
            ]);
        }

        RateLimiter::clear($throttleKey);

        $pair = $this->jwt->issuePair($user);

        $response = redirect()->route('dashboard');

        foreach ($this->cookies->forPair($pair) as $cookie)
        {
            $response->withCookie($cookie);
        }

        return $response;
    }

    /**
     * Выйти: отозвать refresh-токен и стереть cookie.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $refreshToken = $request->cookie(config('jwt.cookies.refresh'));

        if (is_string($refreshToken) && $refreshToken !== '')
        {
            $this->jwt->revokeRefreshToken($refreshToken);
        }

        $response = redirect()->route('login')->with('status', 'Вы вышли из системы.');

        foreach ($this->cookies->forgotten() as $cookie)
        {
            $response->withCookie($cookie);
        }

        return $response;
    }

    /**
     * Ключ ограничения попыток: номер телефона и адрес клиента.
     */
    private function throttleKey(Request $request): string
    {
        return Str::transliterate(
            Str::lower($request->string('phone')->toString()).'|'.$request->ip()
        );
    }
}
