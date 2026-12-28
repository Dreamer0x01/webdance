<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lesson;
use App\Models\LessonSchedule;
use App\Models\Room;
use App\Services\Qr\ScheduleQrCode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Постановка занятий в расписание: какое занятие, в каком зале,
 * на сколько человек, когда и за сколько.
 */
class LessonScheduleController extends Controller
{
    /**
     * Форма нового проведения.
     */
    public function create(): View|RedirectResponse
    {
        $lessons = $this->ownLessons();

        if ($lessons->isEmpty())
        {
            return redirect()->route('admin.lessons.create')
                ->with('warning', 'Сначала создайте занятие — его и будем ставить в расписание.');
        }

        return view('admin.schedules.schedule-form', [
            'schedule' => new LessonSchedule(['price' => config('studio.default_price')]),
            'lessons' => $lessons,
            'rooms' => Room::orderBy('number')->get(),
        ]);
    }

    /**
     * Сохранить новое проведение.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $schedule = new LessonSchedule;
        $schedule->forceFill([
            ...$data,
            'created_by_user_id' => Auth::id(),
        ])->save();

        return redirect()->route('dashboard')->with('status', $this->savedMessage($schedule, 'поставлено в расписание'));
    }

    /**
     * Форма правки проведения.
     */
    public function edit(LessonSchedule $schedule): View|RedirectResponse
    {
        if ($redirect = $this->denyForeign($schedule))
        {
            return $redirect;
        }

        return view('admin.schedules.schedule-form', [
            'schedule' => $schedule,
            'lessons' => $this->ownLessons(),
            'rooms' => Room::orderBy('number')->get(),
        ]);
    }

    /**
     * Сохранить изменения проведения.
     */
    public function update(Request $request, LessonSchedule $schedule): RedirectResponse
    {
        if ($redirect = $this->denyForeign($schedule))
        {
            return $redirect;
        }

        $schedule->update($this->validated($request, $schedule));

        return redirect()->route('dashboard')->with('status', $this->savedMessage($schedule->fresh(), 'сохранено'));
    }

    /**
     * Публичная ссылка на проведение и QR-код к ней.
     */
    public function qr(LessonSchedule $schedule, ScheduleQrCode $qr): View|RedirectResponse
    {
        if ($redirect = $this->denyForeign($schedule))
        {
            return $redirect;
        }

        $schedule->load(['lesson', 'room']);

        return view('admin.schedules.schedule-qr', [
            'schedule' => $schedule,
            'qrUrl' => $qr->url($schedule),
            'signupUrl' => route('public.schedule.show', $schedule->uuid),
            'paymentUrl' => route('public.schedule.payment', $schedule->uuid),
        ]);
    }

    /**
     * Удалить проведение, если на него никто не записан.
     */
    public function destroy(LessonSchedule $schedule, ScheduleQrCode $qr): RedirectResponse
    {
        if ($redirect = $this->denyForeign($schedule))
        {
            return $redirect;
        }

        $registrations = $schedule->registrations()->count();

        if ($registrations > 0)
        {
            return redirect()->route('dashboard')->with(
                'warning',
                "На это проведение записаны люди ({$registrations} чел.). "
                .'Сначала отмените их записи.'
            );
        }

        // Картинка QR-кода без проведения не нужна: её адрес больше никуда не ведёт.
        $qr->forget($schedule);

        $schedule->delete();

        return redirect()->route('dashboard')->with('status', 'Проведение удалено из расписания.');
    }

    /**
     * Проверка полей проведения.
     *
     * Помимо обычных правил проверяются две вещи, которых валидатор сам не знает:
     * зал не должен быть занят в это время другим занятием, а группа не должна
     * превышать вместимость зала.
     */
    private function validated(Request $request, ?LessonSchedule $current = null): array
    {
        $data = $request->validate([
            'lesson_id' => ['required', 'integer'],
            'room_id' => ['required', 'integer', 'exists:rooms,id'],
            'max_students' => ['required', 'integer', 'min:1', 'max:1000'],
            'price' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'start_time' => ['required', 'date'],
            'end_time' => ['required', 'date', 'after:start_time'],
        ], [
            'end_time.after' => 'Занятие должно заканчиваться позже, чем начинается.',
            'price.required' => 'Укажите стоимость занятия.',
        ]);

        // Занятие выбирается только из своих — чужое в расписание не поставить.
        if (! $this->ownLessons()->contains('id', (int) $data['lesson_id']))
        {
            throw ValidationException::withMessages([
                'lesson_id' => 'Выберите занятие из своего списка.',
            ]);
        }

        $room = Room::findOrFail($data['room_id']);

        if ($data['max_students'] > $room->capacity)
        {
            throw ValidationException::withMessages([
                'max_students' => "В зале «{$room->name}» помещается не больше {$room->capacity} человек.",
            ]);
        }

        $this->assertRoomIsFree($data, $current);

        return $data;
    }

    /**
     * Зал не занят другим занятием на пересекающееся время.
     */
    private function assertRoomIsFree(array $data, ?LessonSchedule $current): void
    {
        $start = Carbon::parse($data['start_time']);
        $end = Carbon::parse($data['end_time']);

        $conflict = LessonSchedule::query()
            ->where('room_id', $data['room_id'])
            ->when($current, fn ($query) => $query->whereKeyNot($current->getKey()))
            // Пересечение интервалов: чужое начинается до конца нашего
            // и заканчивается после начала нашего.
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start)
            ->with('lesson')
            ->first();

        if ($conflict !== null)
        {
            throw ValidationException::withMessages([
                'room_id' => 'Зал занят: «'.$conflict->lesson->name.'» с '
                    .$conflict->start_time->format('H:i').' до '.$conflict->end_time->format('H:i')
                    .' '.$conflict->start_time->format('d.m.Y').'.',
            ]);
        }
    }

    /**
     * Занятия текущего администратора.
     *
     * @return Collection<int, Lesson>
     */
    private function ownLessons()
    {
        return Lesson::where('administrator_id', Auth::id())->orderBy('name')->get();
    }

    /**
     * Отказ, если проведение относится к чужому занятию.
     */
    private function denyForeign(LessonSchedule $schedule): ?RedirectResponse
    {
        if ($schedule->lesson->administrator_id === Auth::id())
        {
            return null;
        }

        return redirect()->route('dashboard')
            ->with('warning', 'Это проведение относится к занятию другого администратора.');
    }

    /**
     * Сообщение об успешном сохранении.
     */
    private function savedMessage(LessonSchedule $schedule, string $action): string
    {
        $schedule->loadMissing(['lesson', 'room']);

        return "Занятие «{$schedule->lesson->name}» {$action}: "
            .$schedule->start_time->format('d.m.Y H:i')
            .", зал №{$schedule->room->number}, {$schedule->max_students} мест, "
            .(int) $schedule->price.' ₽.';
    }
}
