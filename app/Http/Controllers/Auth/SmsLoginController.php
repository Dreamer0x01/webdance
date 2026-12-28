<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\JwtService;
use App\Services\Auth\PhoneVerificationService;
use App\Services\Auth\TokenCookies;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Вход по коду из СМС — без пароля.
 *
 * Нужен прежде всего тем, кто записался по ссылке из QR-кода: таким посетителям
 * учётная запись заводится автоматически со случайным паролем, и пароля они
 * не знают. Телефон при успешном входе заодно отмечается подтверждённым.
 */
class SmsLoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly PhoneVerificationService $verification,
        private readonly JwtService $jwt,
        private readonly TokenCookies $cookies,
    ) {}

    /**
     * Форма ввода телефона.
     */
    public function create(): View
    {
        return view('auth.sms-login');
    }

    /**
     * Отправить код на указанный номер.
     *
     * Про несуществующий номер страница не сообщает: иначе форма превратилась бы
     * в способ проверять, зарегистрирован ли человек в студии. Код «уходит»
     * в любом случае, а отказ случится уже на сверке.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->merge(['phone' => Phone::normalize($request->input('phone'))]);

        $request->validate([
            'phone' => ['required', 'string', 'regex:/^\+7\d{10}$/'],
        ], [
            'phone.regex' => 'Телефон должен быть российским: +7 и десять цифр.',
        ]);

        $phone = $request->string('phone')->toString();
        $throttleKey = $this->throttleKey($phone, $request);

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS))
        {
            throw ValidationException::withMessages([
                'phone' => 'Слишком много попыток. Повторите через '
                    .RateLimiter::availableIn($throttleKey).' с.',
            ]);
        }

        RateLimiter::hit($throttleKey);

        $user = User::where('phone', $phone)->first();

        $this->verification->start(
            phone: $phone,
            purpose: PhoneVerificationService::PURPOSE_LOGIN,
            payload: ['user_id' => $user?->id],
        );

        return redirect()->route('login.code.verify');
    }

    /**
     * Форма ввода кода.
     */
    public function showVerify(): View|RedirectResponse
    {
        $pending = $this->verification->pending(PhoneVerificationService::PURPOSE_LOGIN);

        if ($pending === null)
        {
            return redirect()->route('login.code')
                ->withErrors(['phone' => 'Срок действия кода истёк, запросите новый.']);
        }

        return view('auth.sms-login-code', ['phone' => $pending['phone']]);
    }

    /**
     * Сверить код и впустить.
     */
    public function verify(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:10']]);

        $pending = $this->verification->pending(PhoneVerificationService::PURPOSE_LOGIN);

        if ($pending === null)
        {
            return redirect()->route('login.code')
                ->withErrors(['phone' => 'Срок действия кода истёк, запросите новый.']);
        }

        $codeMatches = $this->verification->check(
            PhoneVerificationService::PURPOSE_LOGIN,
            $request->string('code')->toString(),
        );

        $user = $pending['payload']['user_id'] === null
            ? null
            : User::find($pending['payload']['user_id']);

        // Один и тот же ответ на неверный код и на незарегистрированный номер —
        // чтобы по форме нельзя было перебирать номера.
        if (! $codeMatches || $user === null)
        {
            return back()->withErrors(['code' => 'Неверный код подтверждения.']);
        }

        $this->verification->forget(PhoneVerificationService::PURPOSE_LOGIN);
        RateLimiter::clear($this->throttleKey($pending['phone'], $request));

        if ($user->phone_verified_at === null)
        {
            $user->forceFill(['phone_verified_at' => now()])->save();
        }

        $pair = $this->jwt->issuePair($user);

        $response = redirect()->route('dashboard')->with('status', 'Вы вошли по коду из СМС.');

        foreach ($this->cookies->forPair($pair) as $cookie)
        {
            $response->withCookie($cookie);
        }

        return $response;
    }

    /**
     * Ключ ограничения попыток: номер телефона и адрес клиента.
     */
    private function throttleKey(string $phone, Request $request): string
    {
        return 'sms-login|'.Str::transliterate($phone.'|'.$request->ip());
    }
}
