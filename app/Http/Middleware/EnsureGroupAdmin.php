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
 * Гостя отправляет на вход, обычного пользователя — в личный кабинет с пояснением:
 * голый 403 посреди работы выглядит как поломка, хотя дело всего лишь в роли.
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

        if ($user === null)
        {
            return redirect()->route('login')->with('status', 'Войдите, чтобы открыть эту страницу.');
        }

        if ($user->user_type !== UserTypes::group_admin)
        {
            return redirect()->route('dashboard')
                ->with('warning', 'Этот раздел доступен только администраторам.');
        }

        return $next($request);
    }
}
