<?php

namespace App\Services\Payments;

use App\Models\Payment;

/**
 * Результат запуска оплаты: наша запись об оплате и адрес страницы кассы.
 *
 * Ссылка не хранится в базе — она живёт ровно до перехода пользователя,
 * а при повторной попытке касса выдаёт её заново по тому же ключу повтора.
 */
readonly class StartedPayment
{
    public function __construct(
        public Payment $payment,
        public ?string $confirmationUrl,
    ) {}
}
