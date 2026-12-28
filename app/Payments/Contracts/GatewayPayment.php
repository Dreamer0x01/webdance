<?php

namespace App\Payments\Contracts;

/**
 * Платёж глазами платёжной системы — то, что она вернула в ответ.
 */
readonly class GatewayPayment
{
    /**
     * @param  string  $id  Идентификатор платежа в платёжной системе
     * @param  string|null  $confirmationUrl  Куда отправить плательщика; null, если подтверждение не требуется
     * @param  array<string, string>  $metadata  Свои идентификаторы, присланные при создании
     * @param  array<string, mixed>  $raw  Исходный ответ целиком — на случай разбора частностей
     */
    public function __construct(
        public string $id,
        public GatewayPaymentStatus $status,
        public string $amount,
        public string $currency,
        public ?string $confirmationUrl = null,
        public array $metadata = [],
        public array $raw = [],
    ) {}

    /**
     * Деньги получены.
     */
    public function isPaid(): bool
    {
        return $this->status->isPaid();
    }

    /**
     * Значение метаданных по ключу.
     */
    public function metadata(string $key): ?string
    {
        return $this->metadata[$key] ?? null;
    }
}
