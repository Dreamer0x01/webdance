<?php

namespace Database\Seeders;

use App\Models\Lesson;
use App\Models\LessonRegistration;
use App\Models\LessonSchedule;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Демонстрационные данные для разработки и тестов. В боевой базе им не место —
 * из DatabaseSeeder этот сидер не вызывается, только из TestingSeeder.
 *
 * Главный кейс: Анна записана на два разных проведения одного и того же занятия,
 * поэтому в $lesson->registrations() она встречается дважды — по строке
 * на проведение, а не один раз как пользователь.
 */
class DemoSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (app()->isProduction())
        {
            throw new RuntimeException('DemoSeeder не предназначен для production.');
        }

        $admin = User::factory()->groupAdmin()->create([
            'name' => 'demo_admin',
            'firstname' => 'Ирина',
            'lastname' => 'Белова',
            'patronymic' => 'Сергеевна',
            'email' => 'demo.admin@svsft.com',
            'phone' => '+79030000003',
        ]);

        $hipHop = Lesson::factory()->administeredBy($admin)->create([
            'name' => 'Хип-хоп',
            'description' => 'Групповое занятие по направлению «Хип-хоп». Открытый уровень.',
        ]);

        // Два проведения одного занятия: разные день, время и комната.
        $monday = LessonSchedule::factory()
            ->ofLesson($hipHop)
            ->startingAt('2027-01-04 19:00:00')
            ->inRoom(3)
            ->forStudents(12)
            ->create();

        $wednesday = LessonSchedule::factory()
            ->ofLesson($hipHop)
            ->startingAt('2027-01-06 19:00:00')
            ->inRoom(5)
            ->forStudents(12)
            ->create();

        $anna = User::factory()->create([
            'name' => 'anna',
            'firstname' => 'Анна',
            'lastname' => 'Соколова',
            'patronymic' => 'Петровна',
            'email' => 'anna@svsft.com',
            'phone' => '+79040000004',
        ]);

        // Ключевая запись демо-данных: один пользователь на двух проведениях.
        $mondayRegistration = LessonRegistration::factory()->create([
            'scheduled_lesson_id' => $monday->id,
            'user_id' => $anna->id,
            'comment' => 'Хожу по понедельникам',
        ]);

        // Понедельник Анна уже оплатила, среда остаётся неоплаченной —
        // так в кабинете видны оба состояния сразу.
        Payment::factory()->forRegistration($mondayRegistration)->paid()->create();

        LessonRegistration::factory()->create([
            'scheduled_lesson_id' => $wednesday->id,
            'user_id' => $anna->id,
            'comment' => 'И по средам тоже',
        ]);

        // Фон: ещё трое записаны только на понедельник, чтобы выборки
        // по проведению отличались друг от друга.
        User::factory()->count(3)->create()->each(
            fn (User $student) => LessonRegistration::factory()->create([
                'scheduled_lesson_id' => $monday->id,
                'user_id' => $student->id,
            ]),
        );
    }
}
