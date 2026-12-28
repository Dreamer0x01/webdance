<?php

namespace App\Http\Controllers;

use App\Enums\LessonStatuses;
use App\Models\LessonRegistration;
use App\Models\LessonSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Расписание доступных занятий и запись на них.
 */
class ScheduleController extends Controller
{
    /**
     * Дни недели для колонки расписания: ISO-номер => название.
     */
    private const WEEKDAYS = [
        1 => 'понедельник',
        2 => 'вторник',
        3 => 'среда',
        4 => 'четверг',
        5 => 'пятница',
        6 => 'суббота',
        7 => 'воскресенье',
    ];

    /**
     * Данные таблицы расписания для DataTables.
     *
     * Каждая колонка отдаётся двумя значениями: видимым и сортировочным —
     * чтобы «04.01.2027» сортировалось по дате, а не как строка, и «понедельник»
     * шёл перед «вторником» по номеру дня, а не по алфавиту.
     */
    public function data(Request $request): JsonResponse
    {
        $user = $request->user();

        $registeredScheduleIds = LessonRegistration::query()
            ->where('user_id', $user->id)
            ->pluck('scheduled_lesson_id')
            ->all();

        $schedules = LessonSchedule::query()
            ->whereHas('lesson', fn ($query) => $query->where('status', LessonStatuses::published))
            ->where('start_time', '>=', Carbon::now())
            ->with(['lesson', 'room'])
            ->withCount('registrations')
            ->orderBy('start_time')
            ->get();

        $rows = $schedules->map(function (LessonSchedule $schedule) use ($registeredScheduleIds) {
            $isRegistered = in_array($schedule->id, $registeredScheduleIds, strict: true);
            $seatsLeft = max(0, $schedule->max_students - $schedule->registrations_count);

            return [
                'date_display' => $schedule->start_time->format('d.m.Y'),
                'date_sort' => $schedule->start_time->format('Y-m-d'),
                'weekday_display' => self::WEEKDAYS[$schedule->start_time->dayOfWeekIso],
                'weekday_sort' => $schedule->start_time->dayOfWeekIso,
                'time_display' => $schedule->start_time->format('H:i').'–'.$schedule->end_time->format('H:i'),
                'time_sort' => $schedule->start_time->format('H:i'),
                'room' => $schedule->room->number,
                'room_name' => $schedule->room->name,
                'lesson_name' => $schedule->lesson->name,
                'lesson_description' => $schedule->lesson->description,
                'price' => (float) $schedule->price,
                'is_registered' => $isRegistered,
                'seats_left' => $seatsLeft,
                'url' => route('schedule.show', $schedule),
            ];
        });

        return response()->json(['data' => $rows]);
    }

    /**
     * Страница конкретного проведения занятия.
     */
    public function show(Request $request, LessonSchedule $schedule): View
    {
        $schedule->load(['lesson', 'room'])->loadCount('registrations');

        $registration = $this->registrationOf($request, $schedule);

        return view('schedule.show', [
            'schedule' => $schedule,
            'registration' => $registration,
            'holdingPayment' => $registration?->holdingPayment(),
            'seatsLeft' => max(0, $schedule->max_students - $schedule->registrations_count),
            'weekday' => self::WEEKDAYS[$schedule->start_time->dayOfWeekIso],
        ]);
    }

    /**
     * Записать пользователя на проведение занятия.
     */
    public function register(Request $request, LessonSchedule $schedule): RedirectResponse
    {
        $request->validate(['comment' => ['nullable', 'string', 'max:500']]);

        if ($this->registrationOf($request, $schedule) !== null)
        {
            return redirect()->route('schedule.show', $schedule)
                ->with('warning', 'Вы уже записаны на это занятие.');
        }

        if ($error = $this->registrationBlocker($schedule))
        {
            return redirect()->route('schedule.show', $schedule)->with('warning', $error);
        }

        LessonRegistration::create([
            'scheduled_lesson_id' => $schedule->id,
            'user_id' => $request->user()->id,
            'comment' => $request->input('comment'),
        ]);

        return redirect()->route('dashboard')
            ->with('status', "Вы записаны: «{$schedule->lesson->name}», "
                .$schedule->start_time->format('d.m.Y H:i').'.');
    }

    /**
     * Отменить запись пользователя.
     */
    public function unregister(Request $request, LessonSchedule $schedule): RedirectResponse
    {
        $registration = $this->registrationOf($request, $schedule);

        if ($registration === null)
        {
            return redirect()->route('schedule.show', $schedule)
                ->with('warning', 'Вы не записаны на это занятие.');
        }

        // Пока на записи висит оплата, отменять её нельзя: сначала возврат
        // или перепривязка оплаты к другому занятию.
        if ($payment = $registration->holdingPayment())
        {
            return redirect()->route('schedule.show', $schedule)->with(
                'warning',
                'Отменить запись нельзя: по ней есть оплата — '
                .mb_strtolower($payment->status->label()).', '.(int) $payment->amount.' ₽. '
                .'Обратитесь к администратору для возврата.'
            );
        }

        // Возвращённые оплаты отвязываем, а не удаляем: денежный след должен
        // пережить отмену записи. Плательщик и сумма остаются в самой оплате.
        $registration->payments()->update(['registration_id' => null]);

        $registration->delete();

        return redirect()->route('dashboard')
            ->with('status', "Запись отменена: «{$schedule->lesson->name}», "
                .$schedule->start_time->format('d.m.Y H:i').'.');
    }

    /**
     * Запись текущего пользователя на это проведение, если она есть.
     */
    private function registrationOf(Request $request, LessonSchedule $schedule): ?LessonRegistration
    {
        return LessonRegistration::query()
            ->where('scheduled_lesson_id', $schedule->id)
            ->where('user_id', $request->user()->id)
            ->first();
    }

    /**
     * Причина, по которой записаться нельзя, или null, если можно.
     */
    private function registrationBlocker(LessonSchedule $schedule): ?string
    {
        if ($schedule->lesson->status !== LessonStatuses::published)
        {
            return 'Занятие недоступно для записи.';
        }

        if ($schedule->start_time->isPast())
        {
            return 'Это занятие уже прошло.';
        }

        $taken = $schedule->registrations()->count();

        if ($taken >= $schedule->max_students)
        {
            return 'Свободных мест не осталось.';
        }

        return null;
    }
}
