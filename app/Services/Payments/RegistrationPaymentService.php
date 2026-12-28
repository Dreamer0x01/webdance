<?php

namespace App\Services\Payments;

use App\Enums\PaymentStatuses;
use App\Enums\PaymentTypes;
use App\Models\LessonRegistration;
use App\Models\Payment;
use App\Payments\Contracts\CreatesPayments;
use App\Payments\Contracts\Exceptions\PaymentGatewayException;
use App\Payments\Contracts\GatewayPayment;
use App\Payments\Contracts\GatewayPaymentStatus;
use App\Payments\Contracts\PaymentIntent;
use App\Payments\Contracts\ReadsPayments;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Оплата записи на занятие.
 *
 * Сервис знает про модели этого приложения, но про платёжную систему — только
 * через интерфейсы: ему передаётся CreatesPayments, а кто за ним стоит,
 * ЮKassa или другой шлюз, неважно.
 */
class RegistrationPaymentService
{
    public function __construct(
        private readonly CreatesPayments $gateway,
        private readonly ReadsPayments $reader,
    ) {}

    /**
     * Запустить оплату записи и получить адрес страницы кассы.
     *
     * Повторное нажатие кнопки не создаёт второй платёж: если у начатой оплаты
     * уже есть номер в кассе, её состояние перезапрашивается и возвращается
     * прежняя ссылка. Новый платёж заводится, только когда прежний кассой
     * отменён или просрочен.
     */
    public function start(LessonRegistration $registration, string $returnUrl): StartedPayment
    {
        $registration->loadMissing(['schedule.lesson', 'payments']);

        if ($paid = $registration->payments->firstWhere('status', PaymentStatuses::paid))
        {
            return new StartedPayment($paid, null);
        }

        $payment = $registration->payments
            ->first(fn (Payment $candidate) => $candidate->status === PaymentStatuses::pending)
            ?? $this->createLocalPayment($registration);

        if ($payment->external_id !== null)
        {
            $resumed = $this->resume($payment);

            if ($resumed !== null)
            {
                return $resumed;
            }

            // Прежняя попытка кассой отменена: её запись остаётся в истории,
            // а оплата начинается заново.
            $payment = $this->createLocalPayment($registration);
        }

        $schedule = $registration->schedule;

        $gatewayPayment = $this->gateway->createPayment(new PaymentIntent(
            amount: PaymentIntent::amountFrom($payment->amount),
            currency: config('payments.gateways.yookassa.currency', 'RUB'),
            description: "«{$schedule->lesson->name}», ".$schedule->start_time->format('d.m.Y H:i'),
            returnUrl: $returnUrl,
            metadata: [
                'payment_id' => (string) $payment->id,
                'registration_id' => (string) $registration->id,
                'user_id' => (string) $registration->user_id,
            ],
            // Ключ повтора уникален для каждой попытки: касса отвергает прежний
            // ключ, как только по нему уже был создан платёж.
            idempotenceKey: (string) Str::uuid(),
            capture: (bool) config('payments.gateways.yookassa.capture', true),
        ));

        $payment->forceFill(['external_id' => $gatewayPayment->id])->save();

        return new StartedPayment($payment, $gatewayPayment->confirmationUrl);
    }

    /**
     * Применить уведомление платёжной системы к нашей записи об оплате.
     *
     * Возвращает null, если платёж нам незнаком: уведомление приходит
     * на открытый URL, и чужие или устаревшие идентификаторы здесь обычное дело.
     */
    public function applyNotification(GatewayPayment $gatewayPayment): ?Payment
    {
        $payment = Payment::where('external_id', $gatewayPayment->id)->first();

        if ($payment === null)
        {
            Log::warning('Уведомление об оплате для неизвестного платежа', [
                'external_id' => $gatewayPayment->id,
                'status' => $gatewayPayment->status->value,
            ]);

            return null;
        }

        $status = $this->mapStatus($gatewayPayment->status);

        // Уже оплаченную запись уведомление не меняет: касса может прислать
        // одно и то же событие несколько раз.
        if ($payment->status === PaymentStatuses::paid && $status !== PaymentStatuses::refunded)
        {
            return $payment;
        }

        $payment->forceFill([
            'status' => $status,
            'paid_at' => $status === PaymentStatuses::paid
                ? ($payment->paid_at ?? Carbon::now())
                : $payment->paid_at,
        ])->save();

        return $payment;
    }

    /**
     * Попробовать продолжить уже начатый платёж.
     *
     * Заодно подтягивает состояние из кассы: уведомление могло не дойти —
     * например, на локальной машине, куда касса достучаться не может.
     *
     * Возвращает null, если платёж больше не годится и нужен новый.
     */
    private function resume(Payment $payment): ?StartedPayment
    {
        try
        {
            $gatewayPayment = $this->reader->findPayment($payment->external_id);
        }
        catch (PaymentGatewayException $e)
        {
            Log::warning('Не удалось перечитать платёж в кассе', [
                'payment_id' => $payment->id,
                'external_id' => $payment->external_id,
                'message' => $e->getMessage(),
            ]);

            return null;
        }

        $status = $this->mapStatus($gatewayPayment->status);

        if ($status !== $payment->status)
        {
            $payment->forceFill([
                'status' => $status,
                'paid_at' => $status === PaymentStatuses::paid ? Carbon::now() : $payment->paid_at,
            ])->save();
        }

        if ($gatewayPayment->isPaid())
        {
            return new StartedPayment($payment, null);
        }

        if ($gatewayPayment->status->isPending() && $gatewayPayment->confirmationUrl !== null)
        {
            return new StartedPayment($payment, $gatewayPayment->confirmationUrl);
        }

        // Касса отменила платёж. Номер оставляем: по нему видно, какая именно
        // попытка не состоялась, а новая оплата заведётся отдельной записью.
        return null;
    }

    /**
     * Создать локальную запись об оплате на сумму проведения.
     */
    private function createLocalPayment(LessonRegistration $registration): Payment
    {
        $payment = new Payment;

        $payment->forceFill([
            'registration_id' => $registration->id,
            'user_id' => $registration->user_id,
            'status' => PaymentStatuses::pending,
            'type' => PaymentTypes::online,
            'amount' => $registration->schedule->price,
        ])->save();

        $registration->setRelation('payments', $registration->payments->push($payment));

        return $payment;
    }

    /**
     * Состояние платежа у кассы в наш статус оплаты.
     */
    private function mapStatus(GatewayPaymentStatus $status): PaymentStatuses
    {
        return match ($status)
        {
            GatewayPaymentStatus::succeeded => PaymentStatuses::paid,
            GatewayPaymentStatus::canceled => PaymentStatuses::canceled,
            GatewayPaymentStatus::pending,
            GatewayPaymentStatus::waitingForCapture => PaymentStatuses::pending,
        };
    }
}
