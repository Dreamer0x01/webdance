<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserTypes;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'firstname',
    'lastname',
    'patronymic',
    'name',
    'email',
    'password',
    'phone',
    'organization_name',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'user_type' => UserTypes::class,
        ];
    }

    /**
     * Занятия, за которые пользователь отвечает как администратор.
     */
    public function administeredLessons(): HasMany
    {
        return $this->hasMany(Lesson::class, 'administrator_id');
    }

    /**
     * Проведения занятий, поставленные пользователем в расписание.
     */
    public function createdSchedules(): HasMany
    {
        return $this->hasMany(LessonSchedule::class, 'created_by_user_id');
    }

    /**
     * Записи пользователя на занятия.
     *
     * Урок, время и комнату подгружать через ->with('schedule.lesson'):
     * время и комната лежат на проведении, название урока — на самом уроке.
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(LessonRegistration::class);
    }

    /**
     * Проведения занятий, на которые пользователь записан.
     */
    public function scheduledLessons(): BelongsToMany
    {
        return $this->belongsToMany(LessonSchedule::class, 'lesson_users_registrations', 'user_id', 'scheduled_lesson_id')
            ->withPivot(['comment', 'created_at']);
    }
}
