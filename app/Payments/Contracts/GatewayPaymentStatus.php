<?php

namespace App\Payments\Contracts;

/**
 * Состояние платежа на стороне платёжной системы.
 *
 * Значения совпадают с жизненным циклом ЮKassa, но набор намеренно общий:
 * любая платёжная система различает ожидание, удержание, успех и отмену.
 */
enum GatewayPaymentStatus: string
{
    /** Платёж создан, пользователь ещё не подтвердил оплату. */
    case pending = 'pending';

    /** Деньги захолдированы и ждут подтверждения магазином. */
    case waitingForCapture = 'waiting_for_capture';

    /** Деньги получены. */
    case succeeded = 'succeeded';

    /** Платёж отменён или не состоялся. */
    case canceled = 'canceled';

    /**
     * Деньги действительно получены.
     */
    public function isPaid(): bool
    {
        return $this === self::succeeded;
    }

    /**
     * Платёж ещё в работе: исход пока неизвестен.
     */
    public function isPending(): bool
    {
        return $this === self::pending || $this === self::waitingForCapture;
    }

    /**
     * Платёж завершился и больше не изменится.
     */
    public function isFinal(): bool
    {
        return ! $this->isPending();
    }
}
