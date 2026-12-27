<?php

namespace App\Http\Middleware;

use App\Enums\UserTypes;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Пускает дальше только администраторов группы.
 *
 * Гостя отправляет на вход, обычного пользователя — на 403: он уже опознан,
 * и повторный вход ничего не изменит.
 */
class EnsureGroupAdmin
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user === null) {
            return redirect()->route('login')->with('status', 'Войдите, чтобы открыть эту страницу.');
        }

        abort_if($user->user_type !== UserTypes::group_admin, 403, 'Страница доступна только администраторам.');

        return $next($request);
    }
}
