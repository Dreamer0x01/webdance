<?php

namespace App\Payments\Contracts;

/**
 * Умеет разбирать входящие уведомления платёжной системы.
 */
interface ParsesNotifications
{
    /**
     * Платёж из тела уведомления или null, если это уведомление не о платеже.
     *
     * @param  array<string, mixed>  $payload
     */
    public function parseNotification(array $payload): ?GatewayPayment;

    /**
     * Можно ли доверять отправителю уведомления по его IP-адресу.
     *
     * Уведомления приходят на открытый URL и ничем не подписаны, поэтому
     * адрес отправителя — единственная дешёвая проверка подлинности.
     */
    public function trustsNotificationFrom(string $ip): bool;
}
