<?php

namespace App\Payments\Gateways\YooKassa;

use App\Payments\Contracts\Exceptions\PaymentGatewayException;
use App\Payments\Contracts\GatewayPayment;
use App\Payments\Contracts\GatewayPaymentStatus;
use App\Payments\Contracts\PaymentGateway;
use App\Payments\Contracts\PaymentIntent;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

/**
 * Платёжный шлюз ЮKassa: сценарий «smart payment» со страницей оплаты
 * на стороне кассы.
 *
 * Зависит только от HTTP-клиента Laravel и контрактов из App\Payments\Contracts,
 * поэтому переносится в другой проект вместе с папкой контрактов — ни моделей,
 * ни таблиц этого приложения здесь нет.
 */
class YooKassaGateway implements PaymentGateway
{
    /**
     * @param  array<string, mixed>  $config  Раздел gateways.yookassa из config/payments.php
     */
    public function __construct(private readonly array $config) {}

    /**
     * Название шлюза для логов и отчётности.
     */
    public function name(): string
    {
        return 'yookassa';
    }

    /**
     * Создать платёж и получить ссылку на страницу оплаты.
     *
     * Ключ идемпотентности обязателен: по нему касса отличает повторную отправку
     * того же запроса от попытки создать второй платёж.
     */
    public function createPayment(PaymentIntent $intent): GatewayPayment
    {
        $payload = [
            'amount' => [
                'value' => $intent->amount,
                'currency' => $intent->currency,
            ],
            'capture' => $intent->capture,
            'description' => Str::limit($intent->description, 128, ''),
            'confirmation' => [
                'type' => 'redirect',
                'return_url' => $intent->returnUrl,
            ],
        ];

        if ($intent->metadata !== [])
        {
            $payload['metadata'] = $intent->metadata;
        }

        $response = $this->send(
            fn (PendingRequest $request) => $request
                ->withHeaders(['Idempotence-Key' => $intent->idempotenceKey ?? (string) Str::uuid()])
                ->post('/payments', $payload),
            'Не удалось создать платёж',
        );

        return $this->toPayment((array) $response->json());
    }

    /**
     * Получить платёж по идентификатору ЮKassa.
     *
     * Обработчику уведомлений не нужен — он берёт состояние из тела,
     * но метод полезен для сверки вручную и для будущих сценариев.
     */
    public function findPayment(string $paymentId): GatewayPayment
    {
        $response = $this->send(
            fn (PendingRequest $request) => $request->get('/payments/'.urlencode($paymentId)),
            "Не удалось получить платёж {$paymentId}",
        );

        return $this->toPayment((array) $response->json());
    }

    /**
     * Платёж из тела уведомления.
     *
     * Касса присылает {"type":"notification","event":"payment.succeeded","object":{...}},
     * где object — тот же объект платежа, что и в ответе API, поэтому разбирается
     * он тем же кодом.
     *
     * @param  array<string, mixed>  $payload
     */
    public function parseNotification(array $payload): ?GatewayPayment
    {
        $event = (string) data_get($payload, 'event');
        $object = data_get($payload, 'object');

        if (! str_starts_with($event, 'payment.') || ! is_array($object) || empty($object['id']))
        {
            return null;
        }

        return $this->toPayment($object);
    }

    /**
     * Пришло ли уведомление с адреса ЮKassa.
     */
    public function trustsNotificationFrom(string $ip): bool
    {
        if (! ($this->config['verify_notification_ip'] ?? true))
        {
            return true;
        }

        return IpUtils::checkIp($ip, $this->config['notification_ips'] ?? []);
    }

    /**
     * Выполнить запрос и убедиться, что касса ответила успехом.
     *
     * @param  callable(PendingRequest): Response  $call
     */
    private function send(callable $call, string $errorMessage): Response
    {
        $this->assertConfigured();

        try
        {
            $response = $call($this->request());
        }
        catch (Throwable $e)
        {
            throw new PaymentGatewayException($errorMessage.': касса недоступна.', previous: $e);
        }

        if ($response->failed())
        {
            // Касса описывает отказ полями type, id, code, description, parameter.
            $description = $response->json('description') ?? $response->body();

            throw new PaymentGatewayException(
                $errorMessage.': '.$description,
                response: (array) $response->json(),
            );
        }

        return $response;
    }

    /**
     * Заготовка запроса с авторизацией магазина.
     */
    private function request(): PendingRequest
    {
        return Http::baseUrl($this->config['api_url'])
            ->withBasicAuth((string) $this->config['shop_id'], (string) $this->config['secret_key'])
            ->timeout((int) ($this->config['timeout'] ?? 15))
            ->acceptJson()
            ->asJson();
    }

    /**
     * Объект платежа кассы в наш объект платежа.
     *
     * Одинаково разбирает и ответ API, и object из уведомления: это одна
     * и та же структура.
     *
     * @param  array<string, mixed>  $body
     */
    private function toPayment(array $body): GatewayPayment
    {
        $status = GatewayPaymentStatus::tryFrom((string) data_get($body, 'status'));

        if ($status === null)
        {
            throw new PaymentGatewayException(
                'Касса вернула неизвестный статус платежа: '.data_get($body, 'status', '—'),
                response: $body,
            );
        }

        return new GatewayPayment(
            id: (string) data_get($body, 'id'),
            status: $status,
            amount: (string) data_get($body, 'amount.value'),
            currency: (string) data_get($body, 'amount.currency'),
            confirmationUrl: data_get($body, 'confirmation.confirmation_url'),
            metadata: (array) data_get($body, 'metadata', []),
            raw: $body,
        );
    }

    /**
     * Без реквизитов магазина запрос бессмысленен — лучше сказать об этом прямо.
     */
    private function assertConfigured(): void
    {
        if (empty($this->config['shop_id']) || empty($this->config['secret_key']))
        {
            throw new PaymentGatewayException(
                'Не заданы реквизиты ЮKassa: проверьте YOOKASSA_SHOP_ID и YOOKASSA_API_KEY.'
            );
        }
    }
}
