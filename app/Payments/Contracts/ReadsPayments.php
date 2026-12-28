<?php

namespace App\Payments\Contracts;

use App\Payments\Contracts\Exceptions\PaymentGatewayException;

/**
 * Умеет читать состояние платежа.
 *
 * Нужен обработчику уведомлений: телу входящего запроса доверять нельзя,
 * поэтому состояние всегда перезапрашивается у платёжной системы.
 */
interface ReadsPayments
{
    /**
     * Получить платёж по идентификатору платёжной системы.
     *
     * @throws PaymentGatewayException когда платёж не найден или система недоступна
     */
    public function findPayment(string $paymentId): GatewayPayment;
}
