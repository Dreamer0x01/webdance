<?php

namespace App\Payments\Contracts;

/**
 * Платёжный шлюз целиком: создание, чтение и разбор уведомлений.
 *
 * Собран из узких интерфейсов, чтобы зависеть можно было и от части:
 * сервису оплаты достаточно CreatesPayments, обработчику уведомлений —
 * ReadsPayments и ParsesNotifications.
 */
interface PaymentGateway extends CreatesPayments, ParsesNotifications, ReadsPayments
{
    /**
     * Название шлюза для логов и отчётности, например «yookassa».
     */
    public function name(): string;
}
