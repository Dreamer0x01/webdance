<?php

namespace App\Payments\Contracts;

use App\Payments\Contracts\Exceptions\PaymentGatewayException;

/**
 * Умеет создавать платежи.
 *
 * Отдельный узкий интерфейс: сервису, который только выставляет счёт,
 * незачем знать про чтение и уведомления.
 */
interface CreatesPayments
{
    /**
     * Создать платёж и получить ссылку на страницу оплаты.
     *
     * @throws PaymentGatewayException когда платёжная система отказала или недоступна
     */
    public function createPayment(PaymentIntent $intent): GatewayPayment;
}
