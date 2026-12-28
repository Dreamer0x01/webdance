<?php

namespace App\Payments\Contracts\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Платёжная система отказала или оказалась недоступна.
 */
class PaymentGatewayException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $response  Ответ платёжной системы, если он был
     */
    public function __construct(
        string $message,
        public readonly array $response = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }
}
