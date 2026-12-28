<?php

namespace App\Enums;

enum PaymentStatuses: string
{
    /** Оплата начата, подтверждения ещё нет. */
    case pending = 'pending';

    /** Деньги получены. */
    case paid = 'paid';

    /** Деньги возвращены — оплата больше не держит запись. */
    case refunded = 'refunded';

    /**
     * Название для вывода посетителю и администратору.
     */
    public function label(): string
    {
        return match ($this)
        {
            self::pending => 'Ожидает оплаты',
            self::paid => 'Оплачено',
            self::refunded => 'Возвращено',
        };
    }

    /**
     * Класс бейджа Bootstrap под этот статус.
     */
    public function badge(): string
    {
        return match ($this)
        {
            self::pending => 'text-bg-warning',
            self::paid => 'text-bg-success',
            self::refunded => 'text-bg-secondary',
        };
    }

    /**
     * Держит ли такая оплата запись от отмены.
     *
     * Возвращённая не держит: деньги уже у посетителя.
     */
    public function holdsRegistration(): bool
    {
        return $this !== self::refunded;
    }
}
