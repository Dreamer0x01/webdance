<?php

namespace App\Models;

use Database\Factories\LessonRegistrationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('lesson_users_registrations')]
#[Fillable(['scheduled_lesson_id', 'user_id', 'comment'])]
class LessonRegistration extends Model
{
    /** @use HasFactory<LessonRegistrationFactory> */
    use HasFactory;

    /** В таблице нет updated_at — Eloquent заполняет только created_at. */
    const UPDATED_AT = null;

    /**
     * Проведение занятия, на которое сделана запись.
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(LessonSchedule::class, 'scheduled_lesson_id');
    }

    /**
     * Записавшийся пользователь.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
