<?php

namespace App\Models;

use App\Enums\LessonStatuses;
use Database\Factories\LessonFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

#[Fillable(['status', 'name', 'description', 'administrator_id'])]
class Lesson extends Model
{
    /** @use HasFactory<LessonFactory> */
    use HasFactory;

    /** В таблице нет updated_at — Eloquent заполняет только created_at. */
    const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => LessonStatuses::class,
        ];
    }

    /**
     * Администратор, ответственный за занятие.
     */
    public function administrator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'administrator_id');
    }

    /**
     * Запланированные проведения этого занятия.
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(LessonSchedule::class);
    }

    /**
     * Записи на занятие по всем его проведениям в расписании.
     *
     * Время и комнату подгружать через ->with('schedule'),
     * записавшихся пользователей — через ->with('user').
     */
    public function registrations(): HasManyThrough
    {
        return $this->hasManyThrough(
            LessonRegistration::class,
            LessonSchedule::class,
            'lesson_id',
            'scheduled_lesson_id',
            'id',
            'id',
        );
    }
}
