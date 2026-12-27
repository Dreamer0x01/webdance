<?php

namespace App\Services\Auth;

use Illuminate\Support\Facades\Cookie;

/**
 * Перенос токенов в httpOnly-cookie.
 *
 * Фронтенд обходится без JavaScript, поэтому заголовок Authorization отправлять
 * некому — браузер сам приносит cookie с каждым запросом. Прочитать их скриптом
 * со страницы нельзя, в отличие от localStorage.
 */
class TokenCookies
{
    /**
     * Cookie с парой токенов. Срок жизни cookie совпадает со сроком токена.
     */
    public function forPair(TokenPair $pair): array
    {
        return [
            Cookie::make(
                name: config('jwt.cookies.access'),
                value: $pair->accessToken,
                minutes: config('jwt.access_ttl'),
                httpOnly: true,
            ),
            Cookie::make(
                name: config('jwt.cookies.refresh'),
                value: $pair->refreshToken,
                minutes: config('jwt.refresh_ttl'),
                httpOnly: true,
            ),
        ];
    }

    /**
     * Cookie, стирающие токены из браузера.
     */
    public function forgotten(): array
    {
        return [
            Cookie::forget(config('jwt.cookies.access')),
            Cookie::forget(config('jwt.cookies.refresh')),
        ];
    }
}
