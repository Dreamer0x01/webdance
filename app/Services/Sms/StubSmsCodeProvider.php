<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;

/**
 * Заглушка на время разработки: код всегда 1111, СМС никуда не уходит.
 *
 * Настоящая реализация будет генерировать случайный код и отдавать его шлюзу,
 * а сюда вернёт то же самое значение для последующей сверки.
 */
class StubSmsCodeProvider implements SmsCodeProvider
{
    public const STUB_CODE = '1111';

    /**
     * Контрольное значение кода, который ожидается от пользователя.
     */
    public function codeFor(string $phone): string
    {
        Log::info('Код подтверждения выдан заглушкой', [
            'phone' => $phone,
            'code' => self::STUB_CODE,
        ]);

        return self::STUB_CODE;
    }
}
