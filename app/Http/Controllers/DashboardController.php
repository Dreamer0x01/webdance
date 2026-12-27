<?php

namespace App\Http\Controllers;

use App\Enums\UserTypes;
use App\Models\LessonRegistration;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Личный кабинет. Доступен всем: гостю сообщает, что он не авторизован.
 */
class DashboardController extends Controller
{
    /**
     * Данные кабинета — свои для пользователя и для администратора.
     */
    public function index(): View
    {
        $user = Auth::user();

        if ($user === null) {
            return view('dashboard', ['user' => null]);
        }

        $data = [
            'user' => $user,
            // Название занятия лежит на самом занятии, время и комната — на проведении.
            'registrations' => $user->registrations()
                ->with('schedule.lesson')
                ->get()
                ->sortBy(fn (LessonRegistration $registration) => $registration->schedule->start_time),
        ];

        if ($user->user_type === UserTypes::group_admin) {
            $data['administeredLessons'] = $user->administeredLessons()
                ->withCount('schedules')
                ->orderBy('name')
                ->get();

            $data['createdSchedules'] = $user->createdSchedules()
                ->with('lesson')
                ->withCount('registrations')
                ->orderBy('start_time')
                ->get();

            // Записи посетителей на занятия, за которые отвечает этот администратор.
            $data['lessonRegistrations'] = LessonRegistration::query()
                ->whereHas('schedule.lesson', fn ($query) => $query->where('administrator_id', $user->id))
                ->with(['user', 'schedule.lesson'])
                ->get()
                ->sortBy(fn (LessonRegistration $registration) => $registration->schedule->start_time);
        }

        return view('dashboard', $data);
    }
}
