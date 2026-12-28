<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Payments\Contracts\ParsesNotifications;
use App\Services\Payments\RegistrationPaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Приём уведомлений платёжной системы об изменении статуса платежа.
 *
 * Касса ждёт в ответ код 200 и игнорирует тело: при любом другом коде она будет
 * повторять доставку в течение суток. Поэтому всё, что не требует вмешательства
 * (чужой платёж, событие не о платеже), завершается тем же 200.
 */
class YooKassaWebhookController extends Controller
{
    public function __construct(
        private readonly ParsesNotifications $notifications,
        private readonly RegistrationPaymentService $payments,
    ) {}

    /**
     * Обработать входящее уведомление.
     */
    public function __invoke(Request $request): Response
    {
        $ip = (string) $request->ip();

        if (! $this->notifications->trustsNotificationFrom($ip))
        {
            Log::warning('Уведомление об оплате с постороннего адреса', ['ip' => $ip]);

            // Это не касса, поэтому и щадящий ответ ей не нужен.
            return response('', 403);
        }

        $gatewayPayment = $this->notifications->parseNotification($request->all());

        if ($gatewayPayment === null)
        {
            Log::info('Уведомление без платежа пропущено', [
                'event' => $request->input('event'),
            ]);

            return response('', 200);
        }

        $payment = $this->payments->applyNotification($gatewayPayment);

        Log::info('Уведомление об оплате обработано', [
            'external_id' => $gatewayPayment->id,
            'gateway_status' => $gatewayPayment->status->value,
            'payment_id' => $payment?->id,
            'status' => $payment?->status->value,
        ]);

        return response('', 200);
    }
}
