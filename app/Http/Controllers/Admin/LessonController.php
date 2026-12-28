<?php

namespace App\Http\Controllers\Admin;

use App\Enums\LessonStatuses;
use App\Http\Controllers\Controller;
use App\Models\Lesson;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Занятия студии: создание, правка и удаление.
 *
 * Администратор распоряжается только теми занятиями, за которые отвечает сам —
 * сверка идёт по administrator_id.
 */
class LessonController extends Controller
{
    /**
     * Форма нового занятия.
     */
    public function create(): View
    {
        return view('admin.lessons.lesson-form', [
            'lesson' => new Lesson(['status' => LessonStatuses::published]),
            'statuses' => LessonStatuses::cases(),
        ]);
    }

    /**
     * Сохранить новое занятие.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $lesson = new Lesson;
        $lesson->forceFill([
            ...$data,
            'administrator_id' => Auth::id(),
        ])->save();

        return redirect()->route('dashboard')
            ->with('status', "Занятие «{$lesson->name}» создано.");
    }

    /**
     * Форма правки занятия.
     */
    public function edit(Lesson $lesson): View|RedirectResponse
    {
        if ($redirect = $this->denyForeign($lesson))
        {
            return $redirect;
        }

        return view('admin.lessons.lesson-form', [
            'lesson' => $lesson,
            'statuses' => LessonStatuses::cases(),
        ]);
    }

    /**
     * Сохранить изменения занятия.
     */
    public function update(Request $request, Lesson $lesson): RedirectResponse
    {
        if ($redirect = $this->denyForeign($lesson))
        {
            return $redirect;
        }

        $lesson->update($this->validated($request));

        return redirect()->route('dashboard')
            ->with('status', "Занятие «{$lesson->name}» сохранено.");
    }

    /**
     * Удалить занятие, если оно ещё не стоит в расписании.
     */
    public function destroy(Lesson $lesson): RedirectResponse
    {
        if ($redirect = $this->denyForeign($lesson))
        {
            return $redirect;
        }

        $schedules = $lesson->schedules()->count();

        if ($schedules > 0)
        {
            return redirect()->route('dashboard')->with(
                'warning',
                "Занятие «{$lesson->name}» стоит в расписании ({$schedules} шт.). "
                .'Сначала удалите проведения.'
            );
        }

        $name = $lesson->name;
        $lesson->delete();

        return redirect()->route('dashboard')->with('status', "Занятие «{$name}» удалено.");
    }

    /**
     * Проверка полей занятия.
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'status' => ['required', Rule::enum(LessonStatuses::class)],
        ], [
            'description.required' => 'Опишите занятие — это описание видят посетители.',
        ]);
    }

    /**
     * Отказ, если занятие ведёт другой администратор.
     */
    private function denyForeign(Lesson $lesson): ?RedirectResponse
    {
        if ($lesson->administrator_id === Auth::id())
        {
            return null;
        }

        return redirect()->route('dashboard')
            ->with('warning', 'Это занятие ведёт другой администратор.');
    }
}
