<?php

namespace App\Enums;

enum PaymentTypes: string
{
    /** Через платёжную систему на сайте. */
    case online = 'online';

    /** Наличными или картой на месте. */
    case cash = 'cash';

    /**
     * Название для вывода.
     */
    public function label(): string
    {
        return match ($this)
        {
            self::online => 'Онлайн',
            self::cash => 'На месте',
        };
    }
}
