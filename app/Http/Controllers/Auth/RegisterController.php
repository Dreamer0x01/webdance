<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserTypes;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\JwtService;
use App\Services\Auth\PhoneVerificationService;
use App\Services\Auth\TokenCookies;
use App\Services\Auth\VisitorRegistrar;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Регистрация в два шага: данные, затем код из СМС.
 *
 * Основная форма спрашивает только телефон — остальное студии для записи
 * на занятие не нужно: почта выдаётся техническая, логин собирается из номера,
 * входить можно по коду из СМС. Кому хочется заполнить ФИО, почту и пароль
 * сразу, доступна подробная анкета по ссылке с основной формы.
 *
 * Пользователь появляется в базе только после верного кода, поэтому введённое
 * до подтверждения лежит в сессии. Успешное подтверждение сразу выдаёт токены —
 * отдельный вход после регистрации не нужен.
 */
class RegisterController extends Controller
{
    public function __construct(
        private readonly PhoneVerificationService $verification,
        private readonly VisitorRegistrar $visitors,
        private readonly JwtService $jwt,
        private readonly TokenCookies $cookies,
    ) {}

    /**
     * Основная форма: один телефон и необязательный логин.
     */
    public function create(): View
    {
        return view('auth.register');
    }

    /**
     * Принять телефон и отправить код подтверждения.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->merge(['phone' => Phone::normalize($request->input('phone'))]);

        $data = $request->validate([
            'phone' => ['required', 'string', 'regex:/^\+7\d{10}$/', 'unique:users,phone'],
            'name' => ['nullable', 'string', 'max:255', 'unique:users,name'],
        ], $this->messages());

        $this->verification->start(
            phone: $data['phone'],
            purpose: PhoneVerificationService::PURPOSE_REGISTRATION,
            payload: $data,
        );

        return redirect()->route('register.verify');
    }

    /**
     * Подробная анкета — для тех, кто хочет заполнить всё сразу.
     */
    public function createDetailed(): View
    {
        return view('auth.register-detailed');
    }

    /**
     * Принять подробную анкету и отправить код подтверждения.
     */
    public function storeDetailed(Request $request): RedirectResponse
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
        ], $this->messages());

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
                ->withErrors(['phone' => 'Срок подтверждения истёк, начните регистрацию заново.']);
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
                ->withErrors(['phone' => 'Срок подтверждения истёк, начните регистрацию заново.']);
        }

        if (! $this->verification->check(
            PhoneVerificationService::PURPOSE_REGISTRATION,
            $request->string('code')->toString(),
        ))
        {
            return back()->withErrors(['code' => 'Неверный код подтверждения.']);
        }

        $user = $this->createUser($pending['payload']);

        $this->verification->forget(PhoneVerificationService::PURPOSE_REGISTRATION);

        $pair = $this->jwt->issuePair($user);

        $response = redirect()->route('dashboard')->with('status', $this->welcome($user));

        foreach ($this->cookies->forPair($pair) as $cookie)
        {
            $response->withCookie($cookie);
        }

        return $response;
    }

    /**
     * Создать пользователя по тому, что он успел заполнить.
     *
     * Подробную анкету отличаем по наличию почты: в основной форме её не просят.
     */
    private function createUser(array $payload): User
    {
        if (! isset($payload['email']))
        {
            return $this->visitors->register($payload['phone'], $payload['name'] ?? null);
        }

        $user = new User;
        $user->forceFill([
            ...$payload,
            'user_type' => UserTypes::simple_user,
            'phone_verified_at' => now(),
        ])->save();

        return $user;
    }

    /**
     * Приветствие: тем, кто регистрировался коротко, подсказываем про вход.
     */
    private function welcome(User $user): string
    {
        if (! $this->visitors->hasTechnicalEmail($user))
        {
            return 'Регистрация завершена, добро пожаловать!';
        }

        return "Регистрация завершена, добро пожаловать! Ваш логин — «{$user->name}», "
            .'входить можно по коду из СМС.';
    }

    /**
     * Пояснения к правилам, общие для обеих форм.
     */
    private function messages(): array
    {
        return [
            'phone.regex' => 'Телефон должен быть российским: +7 и десять цифр.',
            'phone.unique' => 'Этот номер уже зарегистрирован — войдите по паролю или по коду из СМС.',
            'name.unique' => 'Такой логин уже занят.',
        ];
    }
}
