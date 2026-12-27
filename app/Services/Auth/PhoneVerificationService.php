<?php

namespace App\Services\Auth;

use App\Services\Sms\SmsCodeProvider;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Session;

/**
 * Подтверждение телефона кодом из СМС на этапе регистрации.
 *
 * Пользователь создаётся только после ввода верного кода, поэтому анкета ждёт
 * своего часа в серверной сессии. Пароль туда кладётся уже хэшированным:
 * сессии хранятся в базе, и открытому паролю там делать нечего.
 */
class PhoneVerificationService
{
    private const SESSION_KEY = 'phone_verification';

    private const TTL_MINUTES = 10;

    public function __construct(private readonly SmsCodeProvider $codes) {}

    /**
     * Запомнить анкету и выдать код подтверждения.
     */
    public function start(string $phone, array $registration): string
    {
        $code = $this->codes->codeFor($phone);

        Session::put(self::SESSION_KEY, [
            'phone' => $phone,
            'code' => $code,
            'registration' => $registration,
            'expires_at' => Carbon::now()->addMinutes(self::TTL_MINUTES)->getTimestamp(),
        ]);

        return $code;
    }

    /**
     * Анкета, ожидающая подтверждения, если срок ещё не вышел.
     */
    public function pending(): ?array
    {
        $data = Session::get(self::SESSION_KEY);

        if (! is_array($data)) {
            return null;
        }

        if (Carbon::createFromTimestamp($data['expires_at'])->isPast()) {
            $this->forget();

            return null;
        }

        return $data;
    }

    /**
     * Сверить введённый код с ожидаемым.
     */
    public function check(string $code): bool
    {
        $pending = $this->pending();

        return $pending !== null && hash_equals($pending['code'], $code);
    }

    /**
     * Забыть анкету — после успешной регистрации или отказа от неё.
     */
    public function forget(): void
    {
        Session::forget(self::SESSION_KEY);
    }
}
