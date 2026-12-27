<?php

namespace Tests\Feature;

use App\Models\Lesson;
use App\Models\LessonRegistration;
use App\Models\LessonSchedule;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\DatabaseTestCase;

/**
 * Расписание доступных занятий и запись на них.
 *
 * Время у проведений задаётся относительно «сейчас», а не фиксированными датами:
 * иначе тесты протухли бы вместе с демо-данными января 2027 года.
 */
class ScheduleTest extends DatabaseTestCase
{
    /**
     * Данные таблицы доступны только авторизованным.
     */
    public function test_guest_cannot_load_schedule_data(): void
    {
        $this->get('/schedule/data')->assertRedirect(route('login'));
    }

    /**
     * Строка расписания содержит и видимые, и сортировочные значения.
     */
    public function test_schedule_data_carries_display_and_sort_values(): void
    {
        $schedule = $this->futureSchedule('Сальса', Carbon::parse('next monday 19:00'));

        $response = $this->withCredentials()->withCookies($this->loginAs($this->student()))->getJson('/schedule/data');

        $response->assertOk()->assertJsonStructure([
            'data' => [[
                'date_display', 'date_sort',
                'weekday_display', 'weekday_sort',
                'time_display', 'time_sort',
                'room', 'lesson_name', 'lesson_description',
                'is_registered', 'seats_left', 'url',
            ]],
        ]);

        $row = collect($response->json('data'))->firstWhere('lesson_name', 'Сальса');

        $this->assertSame($schedule->start_time->format('d.m.Y'), $row['date_display']);
        $this->assertSame($schedule->start_time->format('Y-m-d'), $row['date_sort']);
        $this->assertSame('понедельник', $row['weekday_display']);
        $this->assertSame(1, $row['weekday_sort']);
        $this->assertSame('19:00–20:00', $row['time_display']);
        $this->assertSame('19:00', $row['time_sort']);
        $this->assertSame(route('schedule.show', $schedule), $row['url']);
    }

    /**
     * В расписание попадают только опубликованные и только будущие занятия.
     */
    public function test_schedule_data_hides_unpublished_and_past(): void
    {
        $this->futureSchedule('Открытое занятие', Carbon::now()->addWeek());

        $hidden = Lesson::factory()->hiddenFromUsers()->create(['name' => 'Скрытое занятие']);
        LessonSchedule::factory()->ofLesson($hidden)
            ->startingAt(Carbon::now()->addWeek())
            ->create();

        $past = Lesson::factory()->create(['name' => 'Прошедшее занятие']);
        LessonSchedule::factory()->ofLesson($past)
            ->startingAt(Carbon::now()->subWeek())
            ->create();

        $names = collect(
            $this->withCredentials()->withCookies($this->loginAs($this->student()))->getJson('/schedule/data')->json('data')
        )->pluck('lesson_name');

        $this->assertTrue($names->contains('Открытое занятие'));
        $this->assertFalse($names->contains('Скрытое занятие'));
        $this->assertFalse($names->contains('Прошедшее занятие'));
    }

    /**
     * Флаг записи считается для текущего пользователя.
     */
    public function test_schedule_data_marks_own_registrations(): void
    {
        $student = $this->student();
        $mine = $this->futureSchedule('Моё занятие', Carbon::now()->addWeek());
        $other = $this->futureSchedule('Чужое занятие', Carbon::now()->addWeek());

        LessonRegistration::factory()->create([
            'scheduled_lesson_id' => $mine->id,
            'user_id' => $student->id,
        ]);

        $rows = collect(
            $this->withCredentials()->withCookies($this->loginAs($student))->getJson('/schedule/data')->json('data')
        )->keyBy('lesson_name');

        $this->assertTrue($rows['Моё занятие']['is_registered']);
        $this->assertFalse($rows['Чужое занятие']['is_registered']);
        $this->assertSame($other->max_students, $rows['Чужое занятие']['seats_left']);
    }

    /**
     * Страница проведения показывает описание и предлагает записаться.
     */
    public function test_schedule_page_offers_registration(): void
    {
        $schedule = $this->futureSchedule('Бачата', Carbon::now()->addWeek());

        $this->withCookies($this->loginAs($this->student()))
            ->get(route('schedule.show', $schedule))
            ->assertOk()
            ->assertSee('Бачата')
            ->assertSee($schedule->lesson->description)
            ->assertSee('Записаться');
    }

    /**
     * Запись создаётся вместе с комментарием.
     */
    public function test_user_can_register_for_a_schedule(): void
    {
        $student = $this->student();
        $schedule = $this->futureSchedule('Вог', Carbon::now()->addWeek());

        $this->withCookies($this->loginAs($student))
            ->post(route('schedule.register', $schedule), ['comment' => 'Буду вовремя'])
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('lesson_users_registrations', [
            'scheduled_lesson_id' => $schedule->id,
            'user_id' => $student->id,
            'comment' => 'Буду вовремя',
        ]);
    }

    /**
     * Повторная запись не создаёт дубль — его запрещает и unique-пара в базе.
     */
    public function test_second_registration_is_rejected(): void
    {
        $student = $this->student();
        $schedule = $this->futureSchedule('Хастл', Carbon::now()->addWeek());

        $cookies = $this->loginAs($student);
        $this->withCookies($cookies)->post(route('schedule.register', $schedule));

        $this->withCookies($cookies)
            ->post(route('schedule.register', $schedule))
            ->assertRedirect(route('schedule.show', $schedule))
            ->assertSessionHas('warning', 'Вы уже записаны на это занятие.');

        $this->assertSame(1, LessonRegistration::where('scheduled_lesson_id', $schedule->id)->count());
    }

    /**
     * Без свободных мест запись не проходит.
     */
    public function test_registration_is_rejected_when_no_seats_left(): void
    {
        $schedule = $this->futureSchedule('Танго', Carbon::now()->addWeek(), maxStudents: 1);

        LessonRegistration::factory()->create([
            'scheduled_lesson_id' => $schedule->id,
            'user_id' => User::factory()->create(['phone' => '+79310000031'])->id,
        ]);

        $this->withCookies($this->loginAs($this->student()))
            ->post(route('schedule.register', $schedule))
            ->assertRedirect(route('schedule.show', $schedule))
            ->assertSessionHas('warning', 'Свободных мест не осталось.');

        $this->assertSame(1, LessonRegistration::where('scheduled_lesson_id', $schedule->id)->count());
    }

    /**
     * На прошедшее занятие записаться нельзя.
     */
    public function test_registration_is_rejected_for_past_schedule(): void
    {
        $schedule = $this->futureSchedule('Зумба', Carbon::now()->subDay());

        $this->withCookies($this->loginAs($this->student()))
            ->post(route('schedule.register', $schedule))
            ->assertSessionHas('warning', 'Это занятие уже прошло.');

        $this->assertDatabaseMissing('lesson_users_registrations', [
            'scheduled_lesson_id' => $schedule->id,
        ]);
    }

    /**
     * Выписаться можно, и запись исчезает.
     */
    public function test_user_can_unregister(): void
    {
        $student = $this->student();
        $schedule = $this->futureSchedule('Контемпорари', Carbon::now()->addWeek());

        LessonRegistration::factory()->create([
            'scheduled_lesson_id' => $schedule->id,
            'user_id' => $student->id,
        ]);

        $cookies = $this->loginAs($student);

        $this->withCookies($cookies)
            ->get(route('schedule.show', $schedule))
            ->assertSee('Да, выписаться');

        $this->withCookies($cookies)
            ->delete(route('schedule.unregister', $schedule))
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseMissing('lesson_users_registrations', [
            'scheduled_lesson_id' => $schedule->id,
            'user_id' => $student->id,
        ]);
    }

    /**
     * Отмена чужой несуществующей записи ничего не ломает.
     */
    public function test_unregister_without_registration_warns(): void
    {
        $schedule = $this->futureSchedule('Джаз-фанк', Carbon::now()->addWeek());

        $this->withCookies($this->loginAs($this->student()))
            ->delete(route('schedule.unregister', $schedule))
            ->assertRedirect(route('schedule.show', $schedule))
            ->assertSessionHas('warning', 'Вы не записаны на это занятие.');
    }

    /**
     * Обычный посетитель для этих проверок.
     */
    private function student(): User
    {
        return User::factory()->create([
            'phone' => '+79300000030',
            'password' => 'secret-pass',
        ]);
    }

    /**
     * Опубликованное занятие с одним проведением в заданное время.
     */
    private function futureSchedule(string $name, Carbon $start, int $maxStudents = 10): LessonSchedule
    {
        $lesson = Lesson::factory()->create([
            'name' => $name,
            'description' => "Описание занятия «{$name}» для проверки.",
        ]);

        return LessonSchedule::factory()
            ->ofLesson($lesson)
            ->startingAt($start)
            ->forStudents($maxStudents)
            ->create();
    }
}
