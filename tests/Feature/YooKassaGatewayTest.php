<?php

namespace Tests\Feature;

use App\Payments\Contracts\Exceptions\PaymentGatewayException;
use App\Payments\Contracts\GatewayPaymentStatus;
use App\Payments\Contracts\PaymentIntent;
use App\Payments\Gateways\YooKassa\YooKassaGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Шлюз ЮKassa: запросы к кассе и разбор её ответов.
 *
 * База здесь не нужна — шлюз о моделях приложения ничего не знает, в этом
 * и смысл его отделения.
 */
class YooKassaGatewayTest extends TestCase
{
    /**
     * Создание платежа: авторизация, ключ повтора и тело запроса.
     */
    public function test_create_payment_sends_expected_request(): void
    {
        Http::fake([
            '*/payments' => Http::response([
                'id' => '2f1b1c6e-000f-5000-9000-1b68e7c15d01',
                'status' => 'pending',
                'paid' => false,
                'amount' => ['value' => '1500.00', 'currency' => 'RUB'],
                'confirmation' => [
                    'type' => 'redirect',
                    'confirmation_url' => 'https://yoomoney.ru/checkout/payments/v2/contract?orderId=2f1b',
                ],
                'metadata' => ['payment_id' => '42'],
            ]),
        ]);

        $payment = $this->gateway()->createPayment(new PaymentIntent(
            amount: '1500.00',
            currency: 'RUB',
            description: 'Занятие «Хип-хоп»',
            returnUrl: 'https://webdance.local/s/uuid/pay',
            metadata: ['payment_id' => '42'],
            idempotenceKey: 'registration-payment-42',
        ));

        $this->assertSame('2f1b1c6e-000f-5000-9000-1b68e7c15d01', $payment->id);
        $this->assertSame(GatewayPaymentStatus::pending, $payment->status);
        $this->assertStringStartsWith('https://yoomoney.ru/checkout/', $payment->confirmationUrl);
        $this->assertSame('42', $payment->metadata('payment_id'));

        Http::assertSent(function (Request $request): bool {
            $body = $request->data();

            return $request->url() === 'https://api.yookassa.ru/v3/payments'
                && $request->method() === 'POST'
                && $request->hasHeader('Idempotence-Key', 'registration-payment-42')
                // Basic-авторизация магазина: shopId и секретный ключ.
                && $request->hasHeader('Authorization', 'Basic '.base64_encode('1000000:test_secret'))
                && $body['amount'] === ['value' => '1500.00', 'currency' => 'RUB']
                && $body['capture'] === true
                && $body['confirmation']['type'] === 'redirect'
                && $body['confirmation']['return_url'] === 'https://webdance.local/s/uuid/pay'
                && $body['metadata'] === ['payment_id' => '42'];
        });
    }

    /**
     * Отказ кассы превращается в исключение с её пояснением.
     */
    public function test_failed_response_becomes_exception(): void
    {
        Http::fake([
            '*/payments' => Http::response([
                'type' => 'error',
                'code' => 'invalid_request',
                'description' => 'Amount is required',
            ], 400),
        ]);

        $this->expectException(PaymentGatewayException::class);
        $this->expectExceptionMessage('Amount is required');

        $this->gateway()->createPayment($this->intent());
    }

    /**
     * Недоступная касса — тоже исключение, а не исчезнувший платёж.
     */
    public function test_connection_failure_becomes_exception(): void
    {
        Http::fake(fn () => Http::failedConnection());

        $this->expectException(PaymentGatewayException::class);
        $this->expectExceptionMessage('касса недоступна');

        $this->gateway()->createPayment($this->intent());
    }

    /**
     * Без реквизитов магазина запрос даже не уходит.
     */
    public function test_missing_credentials_are_reported(): void
    {
        Http::fake();

        $gateway = new YooKassaGateway(['api_url' => 'https://api.yookassa.ru/v3']);

        $this->expectException(PaymentGatewayException::class);
        $this->expectExceptionMessage('YOOKASSA_SHOP_ID');

        $gateway->createPayment($this->intent());

        Http::assertNothingSent();
    }

    /**
     * Чтение платежа по идентификатору.
     */
    public function test_find_payment_reads_status(): void
    {
        Http::fake([
            '*/payments/2f1b*' => Http::response([
                'id' => '2f1b',
                'status' => 'succeeded',
                'amount' => ['value' => '1500.00', 'currency' => 'RUB'],
            ]),
        ]);

        $payment = $this->gateway()->findPayment('2f1b');

        $this->assertTrue($payment->isPaid());
        $this->assertSame('1500.00', $payment->amount);
    }

    /**
     * Уведомление разбирается в тот же объект платежа.
     */
    public function test_notification_is_parsed(): void
    {
        $payment = $this->gateway()->parseNotification([
            'type' => 'notification',
            'event' => 'payment.succeeded',
            'object' => [
                'id' => '2f1b',
                'status' => 'succeeded',
                'paid' => true,
                'amount' => ['value' => '1500.00', 'currency' => 'RUB'],
                'metadata' => ['payment_id' => '42'],
            ],
        ]);

        $this->assertNotNull($payment);
        $this->assertSame('2f1b', $payment->id);
        $this->assertTrue($payment->isPaid());
        $this->assertSame('42', $payment->metadata('payment_id'));
    }

    /**
     * Уведомления не о платеже пропускаются.
     */
    public function test_foreign_notification_is_ignored(): void
    {
        $gateway = $this->gateway();

        $this->assertNull($gateway->parseNotification([
            'type' => 'notification',
            'event' => 'refund.succeeded',
            'object' => ['id' => 'refund-1', 'status' => 'succeeded'],
        ]));

        $this->assertNull($gateway->parseNotification(['event' => 'payment.succeeded']));
        $this->assertNull($gateway->parseNotification([]));
    }

    /**
     * Отправитель уведомления проверяется по списку адресов кассы.
     */
    public function test_notification_sender_is_checked_by_ip(): void
    {
        $gateway = $this->gateway();

        $this->assertTrue($gateway->trustsNotificationFrom('185.71.76.1'));
        $this->assertTrue($gateway->trustsNotificationFrom('77.75.156.11'));
        $this->assertFalse($gateway->trustsNotificationFrom('203.0.113.7'));
    }

    /**
     * Проверку адреса можно отключить — например, для стенда.
     */
    public function test_ip_check_can_be_disabled(): void
    {
        $gateway = new YooKassaGateway([
            'shop_id' => '1000000',
            'secret_key' => 'test_secret',
            'verify_notification_ip' => false,
            'notification_ips' => ['185.71.76.0/27'],
        ]);

        $this->assertTrue($gateway->trustsNotificationFrom('203.0.113.7'));
    }

    /**
     * Шлюз с тестовыми реквизитами.
     */
    private function gateway(): YooKassaGateway
    {
        return new YooKassaGateway([
            'shop_id' => '1000000',
            'secret_key' => 'test_secret',
            'api_url' => 'https://api.yookassa.ru/v3',
            'currency' => 'RUB',
            'timeout' => 15,
            'capture' => true,
            'verify_notification_ip' => true,
            'notification_ips' => config('payments.gateways.yookassa.notification_ips'),
        ]);
    }

    /**
     * Простое намерение оплаты для проверок ошибок.
     */
    private function intent(): PaymentIntent
    {
        return new PaymentIntent(
            amount: '100.00',
            currency: 'RUB',
            description: 'Проверка',
            returnUrl: 'https://webdance.local/return',
        );
    }
}
