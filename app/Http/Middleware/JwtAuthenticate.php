<?php

namespace App\Http\Middleware;

use App\Services\Auth\JwtService;
use App\Services\Auth\TokenCookies;
use App\Services\Auth\TokenPair;
use Closure;
use Firebase\JWT\ExpiredException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Опознаёт пользователя по токенам из cookie и обновляет их при необходимости.
 *
 * Когда access-токен истёк (или его cookie уже удалена браузером), происходит
 * ротация по refresh-токену: выдаётся новая пара, прежний refresh отзывается,
 * обе cookie перезаписываются в ответе. Для пользователя это незаметно —
 * страница просто открывается.
 *
 * Гостя middleware не отвергает: решение принимает страница, поэтому личный
 * кабинет может сам показать «вы не авторизованы».
 */
class JwtAuthenticate
{
    public function __construct(
        private readonly JwtService $jwt,
        private readonly TokenCookies $cookies,
    ) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $accessToken = $request->cookie(config('jwt.cookies.access'));
        $refreshToken = $request->cookie(config('jwt.cookies.refresh'));

        $user = null;
        $rotated = null;

        if (is_string($accessToken) && $accessToken !== '')
        {
            try
            {
                $user = $this->jwt->userFromAccessToken($accessToken);
            }
            catch (ExpiredException)
            {
                // Срок вышел — ниже попробуем обновить пару по refresh-токену.
            }
            catch (Throwable)
            {
                // Подделанный или испорченный токен: считаем посетителя гостем.
            }
        }

        if ($user === null && is_string($refreshToken) && $refreshToken !== '')
        {
            try
            {
                $rotated = $this->jwt->rotate($refreshToken);
                $user = $rotated->user;
            }
            catch (Throwable)
            {
                $user = null;
            }
        }

        if ($user !== null)
        {
            Auth::setUser($user);
        }

        $response = $next($request);

        return $this->withTokenCookies($response, $rotated, $user, $accessToken, $refreshToken);
    }

    /**
     * Положить в ответ обновлённые токены или стереть негодные.
     */
    private function withTokenCookies(
        Response $response,
        ?TokenPair $rotated,
        ?object $user,
        ?string $accessToken,
        ?string $refreshToken,
    ): Response {
        if ($rotated !== null)
        {
            foreach ($this->cookies->forPair($rotated) as $cookie)
            {
                $response->headers->setCookie($cookie);
            }

            return $response;
        }

        // Токены были, но ни один не сработал — убираем их, чтобы браузер
        // не присылал мусор на каждый следующий запрос.
        if ($user === null && ($accessToken || $refreshToken))
        {
            foreach ($this->cookies->forgotten() as $cookie)
            {
                $response->headers->setCookie($cookie);
            }
        }

        return $response;
    }
}
