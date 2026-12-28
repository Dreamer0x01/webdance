<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserTypes;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\JwtService;
use App\Services\Auth\PhoneVerificationService;
use App\Services\Auth\TokenCookies;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Регистрация в два шага: анкета, затем код из СМС.
 *
 * Пользователь появляется в базе только после верного кода, поэтому анкета
 * до подтверждения лежит в сессии. Успешное подтверждение сразу выдаёт токены —
 * отдельный вход после регистрации не нужен.
 */
class RegisterController extends Controller
{
    public function __construct(
        private readonly PhoneVerificationService $verification,
        private readonly JwtService $jwt,
        private readonly TokenCookies $cookies,
    ) {}

    /**
     * Форма регистрации.
     */
    public function create(): View
    {
        return view('auth.register');
    }

    /**
     * Принять анкету и отправить код подтверждения.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->merge(['phone' => Phone::normalize($request->input('phone'))]);

        $data = $request->validate([
            'lastname' => ['required', 'string', 'max:100'],
            'firstname' => ['required', 'string', 'max:100'],
            'patronymic' => ['nullable', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:255', 'unique:users,name'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'regex:/^\+7\d{10}$/', 'unique:users,phone'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [
            'phone.regex' => 'Телефон должен быть российским: +7 и десять цифр.',
            'name.unique' => 'Такой никнейм уже занят.',
        ]);

        // Пароль уходит в сессию уже хэшированным: сессии хранятся в базе.
        $data['password'] = Hash::make($data['password']);

        $this->verification->start(
            phone: $data['phone'],
            purpose: PhoneVerificationService::PURPOSE_REGISTRATION,
            payload: $data,
        );

        return redirect()->route('register.verify');
    }

    /**
     * Форма ввода кода из СМС.
     */
    public function showVerify(): View|RedirectResponse
    {
        $pending = $this->verification->pending(PhoneVerificationService::PURPOSE_REGISTRATION);

        if ($pending === null)
        {
            return redirect()->route('register')
                ->withErrors(['phone' => 'Срок подтверждения истёк, заполните анкету заново.']);
        }

        return view('auth.verify', ['phone' => $pending['phone']]);
    }

    /**
     * Проверить код, создать пользователя и сразу авторизовать его.
     */
    public function verify(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:10']]);

        $pending = $this->verification->pending(PhoneVerificationService::PURPOSE_REGISTRATION);

        if ($pending === null)
        {
            return redirect()->route('register')
                ->withErrors(['phone' => 'Срок подтверждения истёк, заполните анкету заново.']);
        }

        if (! $this->verification->check(
            PhoneVerificationService::PURPOSE_REGISTRATION,
            $request->string('code')->toString(),
        ))
        {
            return back()->withErrors(['code' => 'Неверный код подтверждения.']);
        }

        $user = new User;
        $user->forceFill([
            ...$pending['payload'],
            'user_type' => UserTypes::simple_user,
            'phone_verified_at' => now(),
        ])->save();

        $this->verification->forget(PhoneVerificationService::PURPOSE_REGISTRATION);

        $pair = $this->jwt->issuePair($user);

        $response = redirect()->route('dashboard')
            ->with('status', 'Регистрация завершена, добро пожаловать!');

        foreach ($this->cookies->forPair($pair) as $cookie)
        {
            $response->withCookie($cookie);
        }

        return $response;
    }
}
