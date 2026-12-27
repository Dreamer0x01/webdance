<?php

namespace Tests\Feature;

use App\Enums\UserTypes;
use App\Models\Lesson;
use App\Models\User;
use Tests\DatabaseTestCase;

/**
 * Выборки по связям занятий, проведений и записей на них.
 */
class LessonRelationsTest extends DatabaseTestCase
{
    /**
     * Обязательные учётные записи создаются сидером и доступны тестам.
     */
    public function test_required_seeder_creates_mandatory_accounts(): void
    {
        $admin = User::where('email', 'webdance@svsft.com')->sole();

        $this->assertSame('admin', $admin->name);
        $this->assertSame('+79010000001', $admin->phone);
        $this->assertSame(UserTypes::group_admin, $admin->user_type);

        $firstUser = User::where('email', 'dance_user@svsft.com')->sole();

        $this->assertSame('first_user', $firstUser->name);
        $this->assertSame('+79020000002', $firstUser->phone);
        $this->assertSame(UserTypes::simple_user, $firstUser->user_type);
    }

    /**
     * Вводное занятие стоит в расписании на 1 января 2027 года,
     * и на него записан first_user.
     */
    public function test_first_user_is_registered_for_the_intro_lesson(): void
    {
        $lesson = Lesson::where('name', 'Вводное занятие')->sole();
        $schedule = $lesson->schedules()->sole();

        $this->assertSame('2027-01-01 12:00:00', $schedule->start_time->toDateTimeString());
        $this->assertSame('2027-01-01 13:00:00', $schedule->end_time->toDateTimeString());
        $this->assertSame(1, $schedule->room->number);

        $firstUser = User::where('email', 'dance_user@svsft.com')->sole();

        $this->assertTrue($schedule->students->contains($firstUser));
    }

    /**
     * Главная тонкость модели: записи считаются по проведениям, а не по пользователям.
     *
     * Анна ходит на «Хип-хоп» дважды в неделю, поэтому в $lesson->registrations()
     * она встречается двумя строками — по одной на каждое проведение.
     */
    public function test_lesson_registrations_contain_one_row_per_schedule(): void
    {
        $hipHop = Lesson::where('name', 'Хип-хоп')->sole();
        $anna = User::where('email', 'anna@svsft.com')->sole();

        $registrations = $hipHop->registrations()->with(['user', 'schedule.room'])->get();

        $annaRows = $registrations->where('user_id', $anna->id);

        $this->assertCount(2, $annaRows, 'Анна должна встречаться по строке на каждое проведение');
        $this->assertEqualsCanonicalizing(
            [3, 5],
            $annaRows->pluck('schedule.room.number')->all(),
            'Два проведения Анны идут в разных комнатах',
        );

        $this->assertCount(5, $registrations, 'Всего записей на занятие — по строке на запись');
        $this->assertSame(
            4,
            $registrations->unique('user_id')->count(),
            'Уникальных пользователей меньше, чем строк, именно из-за дубля Анны',
        );
    }

    /**
     * Записи одного занятия не смешиваются с записями другого.
     */
    public function test_lesson_registrations_exclude_other_lessons(): void
    {
        $hipHop = Lesson::where('name', 'Хип-хоп')->sole();
        $intro = Lesson::where('name', 'Вводное занятие')->sole();

        $introRegistrationIds = $intro->registrations()->pluck('lesson_users_registrations.id');
        $hipHopRegistrationIds = $hipHop->registrations()->pluck('lesson_users_registrations.id');

        $this->assertCount(1, $introRegistrationIds);
        $this->assertEmpty(
            $introRegistrationIds->intersect($hipHopRegistrationIds),
            'Записи разных занятий не должны пересекаться',
        );
    }

    /**
     * Со стороны пользователя видно и занятие, и время с комнатой:
     * название лежит на занятии, время и комната — на проведении.
     */
    public function test_user_registrations_expose_schedule_and_lesson(): void
    {
        $anna = User::where('email', 'anna@svsft.com')->sole();

        $registrations = $anna->registrations()->with('schedule.lesson')->get();

        $this->assertCount(2, $registrations);
        $this->assertSame(['Хип-хоп'], $registrations->pluck('schedule.lesson.name')->unique()->all());
        $this->assertEqualsCanonicalizing(
            ['2027-01-04 19:00:00', '2027-01-06 19:00:00'],
            $registrations->pluck('schedule.start_time')
                ->map(fn ($time) => $time->toDateTimeString())
                ->all(),
        );
    }

    /**
     * Связь многие-ко-многим отдаёт проведения вместе с комментарием из таблицы записей.
     */
    public function test_scheduled_lessons_pivot_carries_comment(): void
    {
        $anna = User::where('email', 'anna@svsft.com')->sole();

        $schedules = $anna->scheduledLessons()->orderBy('start_time')->get();

        $this->assertCount(2, $schedules);
        $this->assertSame([3, 5], $schedules->pluck('room.number')->all());
        $this->assertSame(
            ['Хожу по понедельникам', 'И по средам тоже'],
            $schedules->pluck('pivot.comment')->all(),
        );
    }
}
