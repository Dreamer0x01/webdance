<?php

namespace App\Services\Auth;

use App\Services\Sms\SmsCodeProvider;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Session;

/**
 * Подтверждение телефона кодом из СМС.
 *
 * Обслуживает два сценария — регистрацию и вход, — и держит их порознь:
 * у каждого свой ключ в сессии, поэтому код, выданный для входа, не засчитается
 * за подтверждение регистрации и наоборот.
 *
 * Полезная нагрузка (у регистрации это анкета) хранится в серверной сессии;
 * пароль туда кладётся уже хэшированным, потому что сессии лежат в базе.
 */
class PhoneVerificationService
{
    public const PURPOSE_REGISTRATION = 'registration';

    public const PURPOSE_LOGIN = 'login';

    private const SESSION_KEY = 'phone_verification';

    private const TTL_MINUTES = 10;

    public function __construct(private readonly SmsCodeProvider $codes) {}

    /**
     * Запомнить телефон с полезной нагрузкой и выдать код подтверждения.
     */
    public function start(string $phone, string $purpose, array $payload = []): string
    {
        $code = $this->codes->codeFor($phone);

        Session::put($this->key($purpose), [
            'phone' => $phone,
            'code' => $code,
            'payload' => $payload,
            'expires_at' => Carbon::now()->addMinutes(self::TTL_MINUTES)->getTimestamp(),
        ]);

        return $code;
    }

    /**
     * Данные, ожидающие подтверждения, если срок ещё не вышел.
     */
    public function pending(string $purpose): ?array
    {
        $data = Session::get($this->key($purpose));

        if (! is_array($data))
        {
            return null;
        }

        if (Carbon::createFromTimestamp($data['expires_at'])->isPast())
        {
            $this->forget($purpose);

            return null;
        }

        return $data;
    }

    /**
     * Сверить введённый код с ожидаемым.
     */
    public function check(string $purpose, string $code): bool
    {
        $pending = $this->pending($purpose);

        return $pending !== null && hash_equals($pending['code'], $code);
    }

    /**
     * Забыть ожидание — после успешного подтверждения или отказа от него.
     */
    public function forget(string $purpose): void
    {
        Session::forget($this->key($purpose));
    }

    /**
     * Ключ сессии для конкретного сценария.
     */
    private function key(string $purpose): string
    {
        return self::SESSION_KEY.'.'.$purpose;
    }
}
