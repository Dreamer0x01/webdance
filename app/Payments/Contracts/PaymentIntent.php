<?php

namespace App\Payments\Contracts;

/**
 * Намерение принять оплату: что и за сколько просим оплатить.
 *
 * Намеренно не знает ни о моделях приложения, ни о конкретной платёжной системе —
 * это общий вход для любого шлюза.
 */
readonly class PaymentIntent
{
    /**
     * @param  string  $amount  Сумма строкой с двумя знаками после точки: «1500.00»
     * @param  string  $currency  Код валюты по ISO-4217, например RUB
     * @param  string  $description  Назначение платежа, видно плательщику (не длиннее 128 символов)
     * @param  string  $returnUrl  Куда вернуть пользователя после оплаты
     * @param  array<string, string>  $metadata  Свои идентификаторы, возвращаются в уведомлении
     * @param  string|null  $idempotenceKey  Ключ повтора: с ним повторный запрос не создаст второй платёж
     * @param  bool  $capture  true — списать сразу, false — захолдировать до подтверждения
     */
    public function __construct(
        public string $amount,
        public string $currency,
        public string $description,
        public string $returnUrl,
        public array $metadata = [],
        public ?string $idempotenceKey = null,
        public bool $capture = true,
    ) {}

    /**
     * Сумма из числа — платёжные системы ждут строку с двумя знаками.
     */
    public static function amountFrom(float|int|string $amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }
}
