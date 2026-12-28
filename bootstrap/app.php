<?php

use App\Http\Middleware\EnsureGroupAdmin;
use App\Http\Middleware\JwtAuthenticate;
use App\Services\Auth\JwtService;
use App\Services\Auth\TokenCookies;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Опознание по токенам нужно на каждой странице: и защищённые разделы,
        // и личный кабинет для гостя опираются на его результат.
        $middleware->web(append: [
            JwtAuthenticate::class,
        ]);

        /*
         * Без этого штатный auth проверяет пользователя раньше, чем JwtAuthenticate
         * успевает его опознать, и любой защищённый маршрут отвечает 401.
         *
         * Ориентир — контракт-маркер AuthenticatesRequests, а не класс Authenticate:
         * в списке приоритетов фреймворка стоит именно он, и указание конкретного
         * класса молча отправляет middleware в конец списка.
         */
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: JwtAuthenticate::class,
        );

        // Уведомления кассы приходят не из браузера и CSRF-токена не несут.
        $middleware->validateCsrfTokens(except: [
            'payments/*/notify',
        ]);

        $middleware->alias([
            'group.admin' => EnsureGroupAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        /*
         * Устаревший CSRF-токен — частый случай, а не сбой: сессия живёт 120 минут,
         * а refresh-токен 10 дней, поэтому на давно открытой вкладке страница ещё
         * считается авторизованной, но её скрытый токен уже мёртв. Без этого
         * обработчика пользователь получал голое исключение и застревал
         * на адресе отправки формы.
         *
         * Ловим по статусу, а не по TokenMismatchException: Handler::render()
         * прогоняет исключение через prepareException() раньше пользовательских
         * колбэков, и к этому моменту оно уже HttpException с кодом 419.
         */
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419 || $request->expectsJson())
            {
                return null;
            }

            // В журнал — чтобы устаревший токен можно было отличить от прочих
            // причин, по которым форма «не нажимается».
            Log::warning('Форма отправлена с устаревшим CSRF-токеном', [
                'method' => $request->method(),
                'path' => $request->path(),
                'referer' => $request->headers->get('referer'),
            ]);

            // Выход устаревшей формой — всё равно выход: отзываем токены и уводим на вход.
            if ($request->routeIs('logout'))
            {
                $refreshToken = $request->cookie(config('jwt.cookies.refresh'));

                if (is_string($refreshToken) && $refreshToken !== '')
                {
                    app(JwtService::class)->revokeRefreshToken($refreshToken);
                }

                $response = redirect()->route('login')
                    ->with('status', 'Сессия истекла, вы вышли из системы.');

                foreach (app(TokenCookies::class)->forgotten() as $cookie)
                {
                    $response->withCookie($cookie);
                }

                return $response;
            }

            // Остальные формы возвращаем пользователю с заполненными полями:
            // страница перерисуется со свежим токеном, и отправку можно повторить.
            //
            // Сообщение кладётся и в ошибки формы: общий блок вверху страницы
            // легко не заметить, особенно если страница прокручена к кнопке.
            return back()
                ->withInput($request->except(['password', 'password_confirmation']))
                ->withErrors(['form' => 'Страница была открыта слишком долго, и форма устарела. '
                    .'Проверьте данные и отправьте её ещё раз.'])
                ->with('warning', 'Страница была открыта слишком долго. Проверьте данные и отправьте форму ещё раз.');
        });
    })->create();
