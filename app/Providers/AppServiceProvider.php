<?php

namespace App\Providers;

use App\Services\Sms\SmsCodeProvider;
use App\Services\Sms\StubSmsCodeProvider;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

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
