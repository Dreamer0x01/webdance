<?php

namespace App\Providers;

use App\Payments\Contracts\CreatesPayments;
use App\Payments\Contracts\ParsesNotifications;
use App\Payments\Contracts\PaymentGateway;
use App\Payments\Contracts\ReadsPayments;
use App\Payments\Gateways\YooKassa\YooKassaGateway;
use App\Services\Sms\SmsCodeProvider;
use App\Services\Sms\StubSmsCodeProvider;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Пока код подтверждения выдаёт заглушка (всегда 1111). Настоящая отправка
        // СМС подключается подменой этой привязки — процесс регистрации не меняется.
        $this->app->bind(SmsCodeProvider::class, StubSmsCodeProvider::class);

        $this->registerPaymentGateway();
    }

    /**
     * Привязать контракты платёжного шлюза к реализации из config/payments.php.
     *
     * Узкие интерфейсы указывают на тот же объект: сервис оплаты просит
     * CreatesPayments, обработчик уведомлений — ParsesNotifications, и ни один
     * из них не знает, какая именно касса за ними стоит.
     */
    private function registerPaymentGateway(): void
    {
        $this->app->singleton(PaymentGateway::class, function (): PaymentGateway {
            $name = (string) config('payments.default');
            $settings = (array) config("payments.gateways.{$name}", []);

            return match ($name)
            {
                'yookassa' => new YooKassaGateway($settings),
                default => throw new InvalidArgumentException(
                    "Неизвестный платёжный шлюз «{$name}»: проверьте PAYMENTS_GATEWAY."
                ),
            };
        });

        $this->app->alias(PaymentGateway::class, CreatesPayments::class);
        $this->app->alias(PaymentGateway::class, ReadsPayments::class);
        $this->app->alias(PaymentGateway::class, ParsesNotifications::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Вёрстка на Bootstrap, поэтому и постраничная навигация должна быть его.
        Paginator::useBootstrapFive();
    }
}
