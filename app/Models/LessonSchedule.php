<?php

namespace App\Models;

use Database\Factories\LessonScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Table('lessons_schedules')]
#[WithoutTimestamps]
#[Fillable(['uuid', 'lesson_id', 'created_by_user_id', 'start_time', 'end_time', 'room_id', 'max_students', 'price'])]
class LessonSchedule extends Model
{
    /** @use HasFactory<LessonScheduleFactory> */
    use HasFactory;

    /**
     * Метка для публичной ссылки проставляется сама: её не должно быть
     * ни в формах, ни в #[Fillable] — иначе её можно было бы подменить запросом.
     */
    protected static function booted(): void
    {
        static::creating(function (LessonSchedule $schedule): void {
            $schedule->uuid ??= (string) Str::uuid();
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_time' => 'datetime',
            'end_time' => 'datetime',
            'max_students' => 'integer',
            'price' => 'decimal:2',
        ];
    }

    /**
     * Зал, в котором проходит занятие.
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * Занятие из каталога, которое проводится.
     */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    /**
     * Пользователь, поставивший занятие в расписание.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * Записи на это проведение занятия.
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(LessonRegistration::class, 'scheduled_lesson_id');
    }

    /**
     * Записавшиеся пользователи.
     */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'lesson_users_registrations', 'scheduled_lesson_id', 'user_id')
            ->withPivot(['comment', 'created_at']);
    }
}
