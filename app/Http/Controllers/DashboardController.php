<?php

namespace App\Http\Controllers;

use App\Enums\UserTypes;
use App\Models\LessonRegistration;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Личный кабинет. Вид зависит от роли: посетителю — расписание и его записи,
 * администратору — управление занятиями и проведениями.
 */
class DashboardController extends Controller
{
    /**
     * Выбрать кабинет под роль посетителя.
     */
    public function index(): View
    {
        $user = Auth::user();

        if ($user === null)
        {
            return view('dashboard.guest');
        }

        return $user->user_type === UserTypes::group_admin
            ? view('dashboard.admin', $this->adminData($user))
            : view('dashboard.user', $this->userData($user));
    }

    /**
     * Данные кабинета посетителя: его записи плюс таблица доступных занятий,
     * которую страница подгружает отдельным запросом.
     */
    private function userData(User $user): array
    {
        return [
            'user' => $user,
            // Название занятия лежит на самом занятии, время и зал — на проведении.
            'registrations' => $user->registrations()
                ->with(['schedule.lesson', 'schedule.room', 'payments'])
                ->get()
                ->sortBy(fn (LessonRegistration $registration) => $registration->schedule->start_time),
        ];
    }

    /**
     * Данные кабинета администратора: его занятия, их проведения и записи на них.
     */
    private function adminData(User $user): array
    {
        return [
            'user' => $user,
            'administeredLessons' => $user->administeredLessons()
                ->withCount('schedules')
                ->orderBy('name')
                ->get(),
            'createdSchedules' => $user->createdSchedules()
                ->with(['lesson', 'room'])
                ->withCount('registrations')
                ->orderBy('start_time')
                ->get(),
            // Записи посетителей на занятия, за которые отвечает этот администратор.
            'lessonRegistrations' => LessonRegistration::query()
                ->whereHas('schedule.lesson', fn ($query) => $query->where('administrator_id', $user->id))
                ->with(['user', 'schedule.lesson', 'schedule.room', 'payments'])
                ->get()
                ->sortBy(fn (LessonRegistration $registration) => $registration->schedule->start_time),
        ];
    }
}
