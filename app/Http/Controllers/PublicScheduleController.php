<?php

namespace App\Http\Controllers;

use App\Enums\LessonStatuses;
use App\Models\LessonRegistration;
use App\Models\LessonSchedule;
use App\Models\User;
use App\Services\Auth\VisitorRegistrar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Страницы проведения занятия по публичной метке — для QR-кодов и пересылки ссылки.
 *
 * Вход в систему здесь не требуется: ссылка защищена тем, что её не подобрать.
 * Поэтому ни одна из этих страниц не показывает чужие персональные данные —
 * только сведения о самом занятии.
 */
class PublicScheduleController extends Controller
{
    public function __construct(private readonly VisitorRegistrar $visitors) {}

    /**
     * Страница записи на занятие.
     */
    public function show(LessonSchedule $schedule): View
    {
        return view('public.schedule-signup', $this->pageData($schedule));
    }

    /**
     * Записать посетителя: найти его по телефону или логину либо завести нового.
     */
    public function register(Request $request, LessonSchedule $schedule): RedirectResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'nickname' => ['nullable', 'string', 'max:255'],
            'comment' => ['nullable', 'string', 'max:500'],
        ], [
            'login.required' => 'Укажите телефон или логин.',
        ]);

        if ($error = $this->signupBlocker($schedule))
        {
            return redirect()->route('public.schedule.show', $schedule)->with('warning', $error);
        }

        $user = $this->resolveVisitor($data['login'], $data['nickname'] ?? null);

        $registration = LessonRegistration::firstOrCreate(
            [
                'scheduled_lesson_id' => $schedule->id,
                'user_id' => $user->id,
            ],
            ['comment' => $data['comment'] ?? null],
        );

        $message = $registration->wasRecentlyCreated
            ? 'Вы записаны на занятие. Осталось оплатить участие.'
            : 'Вы уже были записаны на это занятие.';

        return redirect()->route('public.schedule.payment', $schedule)->with('status', $message);
    }

    /**
     * Страница оплаты занятия.
     */
    public function payment(LessonSchedule $schedule): View
    {
        return view('public.schedule-payment', $this->pageData($schedule));
    }

    /**
     * Заглушка перехода к оплате.
     *
     * Здесь появится переадресация в платёжную систему, когда её подключим.
     */
    public function pay(LessonSchedule $schedule): RedirectResponse
    {
        return redirect()->route('public.schedule.payment', $schedule)->with(
            'warning',
            'Оплата пока не подключена: здесь будет переход в платёжную систему на сумму '
            .(int) $schedule->price.' ₽.'
        );
    }

    /**
     * Общие данные обеих страниц.
     */
    private function pageData(LessonSchedule $schedule): array
    {
        $schedule->load(['lesson', 'room'])->loadCount('registrations');

        return [
            'schedule' => $schedule,
            'seatsLeft' => max(0, $schedule->max_students - $schedule->registrations_count),
            'blocker' => $this->signupBlocker($schedule),
        ];
    }

    /**
     * Найти посетителя или завести нового.
     *
     * По логину нового не заводим: без телефона учётной записи не бывает,
     * а телефон в этом случае неизвестен.
     */
    private function resolveVisitor(string $login, ?string $nickname): User
    {
        if ($existing = $this->visitors->findExisting($login))
        {
            return $existing;
        }

        if (! $this->visitors->looksLikePhone($login))
        {
            throw ValidationException::withMessages([
                'login' => 'Такого логина нет. Укажите номер телефона — заведём учётную запись.',
            ]);
        }

        return $this->visitors->register($login, $nickname);
    }

    /**
     * Причина, по которой записаться нельзя, или null.
     */
    private function signupBlocker(LessonSchedule $schedule): ?string
    {
        if ($schedule->lesson->status !== LessonStatuses::published)
        {
            return 'Занятие недоступно для записи.';
        }

        if ($schedule->start_time->isPast())
        {
            return 'Это занятие уже прошло.';
        }

        if ($schedule->registrations()->count() >= $schedule->max_students)
        {
            return 'Свободных мест не осталось.';
        }

        return null;
    }
}
