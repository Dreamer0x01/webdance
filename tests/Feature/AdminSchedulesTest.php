<?php

namespace Tests\Feature;

use App\Models\Lesson;
use App\Models\LessonRegistration;
use App\Models\LessonSchedule;
use App\Models\Room;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\DatabaseTestCase;

/**
 * Постановка занятий в расписание: зал, время, вместимость и стоимость.
 */
class AdminSchedulesTest extends DatabaseTestCase
{
    /**
     * Проведение создаётся со всеми полями, включая стоимость.
     */
    public function test_admin_puts_lesson_into_schedule(): void
    {
        $admin = $this->admin('+79500000050');
        $lesson = Lesson::factory()->administeredBy($admin)->create(['name' => 'Пилатес']);
        $room = Room::factory()->number(21)->capacity(15)->create();
        $start = Carbon::now()->addWeek()->setTime(18, 0);

        $this->withCookies($this->loginAs($admin))
            ->post(route('admin.schedules.store'), [
                'lesson_id' => $lesson->id,
                'room_id' => $room->id,
                'max_students' => 12,
                'price' => 1500,
                'start_time' => $start->format('Y-m-d\TH:i'),
                'end_time' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
            ])
            ->assertRedirect(route('dashboard'));

        $schedule = LessonSchedule::where('lesson_id', $lesson->id)->sole();

        $this->assertSame($room->id, $schedule->room_id);
        $this->assertSame(12, $schedule->max_students);
        $this->assertSame('1500.00', $schedule->price);
        $this->assertSame($admin->id, $schedule->created_by_user_id);
    }

    /**
     * Стоимость обязательна.
     */
    public function test_price_is_required(): void
    {
        $admin = $this->admin('+79510000051');
        $lesson = Lesson::factory()->administeredBy($admin)->create();
        $room = Room::factory()->number(22)->create();
        $start = Carbon::now()->addWeek()->setTime(18, 0);

        $this->withCookies($this->loginAs($admin))
            ->post(route('admin.schedules.store'), [
                'lesson_id' => $lesson->id,
                'room_id' => $room->id,
                'max_students' => 5,
                'start_time' => $start->format('Y-m-d\TH:i'),
                'end_time' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
            ])
            ->assertSessionHasErrors('price');

        $this->assertDatabaseMissing('lessons_schedules', ['lesson_id' => $lesson->id]);
    }

    /**
     * Два занятия в одном зале на пересекающееся время не ставятся.
     */
    public function test_busy_room_is_rejected(): void
    {
        $admin = $this->admin('+79520000052');
        $lesson = Lesson::factory()->administeredBy($admin)->create();
        $room = Room::factory()->number(23)->capacity(20)->create();
        $start = Carbon::now()->addWeek()->setTime(19, 0);

        LessonSchedule::factory()
            ->ofLesson(Lesson::factory()->create(['name' => 'Уже стоит']))
            ->inRoom($room)
            ->startingAt($start, 90)
            ->create();

        // Начинаем на полчаса позже — интервалы всё равно пересекаются.
        $this->withCookies($this->loginAs($admin))
            ->post(route('admin.schedules.store'), [
                'lesson_id' => $lesson->id,
                'room_id' => $room->id,
                'max_students' => 10,
                'price' => 1000,
                'start_time' => $start->copy()->addMinutes(30)->format('Y-m-d\TH:i'),
                'end_time' => $start->copy()->addMinutes(90)->format('Y-m-d\TH:i'),
            ])
            ->assertSessionHasErrors('room_id');

        $this->assertSame(1, LessonSchedule::where('room_id', $room->id)->count());
    }

    /**
     * Соседнее время в том же зале конфликтом не считается.
     */
    public function test_adjacent_time_in_same_room_is_allowed(): void
    {
        $admin = $this->admin('+79530000053');
        $lesson = Lesson::factory()->administeredBy($admin)->create();
        $room = Room::factory()->number(24)->capacity(20)->create();
        $start = Carbon::now()->addWeek()->setTime(19, 0);

        LessonSchedule::factory()
            ->ofLesson(Lesson::factory()->create())
            ->inRoom($room)
            ->startingAt($start, 60)
            ->create();

        $this->withCookies($this->loginAs($admin))
            ->post(route('admin.schedules.store'), [
                'lesson_id' => $lesson->id,
                'room_id' => $room->id,
                'max_students' => 10,
                'price' => 1000,
                'start_time' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
                'end_time' => $start->copy()->addHours(2)->format('Y-m-d\TH:i'),
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, LessonSchedule::where('room_id', $room->id)->count());
    }

    /**
     * Группа не может быть больше вместимости зала.
     */
    public function test_group_cannot_exceed_room_capacity(): void
    {
        $admin = $this->admin('+79540000054');
        $lesson = Lesson::factory()->administeredBy($admin)->create();
        $room = Room::factory()->number(25)->capacity(8)->create();
        $start = Carbon::now()->addWeek()->setTime(12, 0);

        $this->withCookies($this->loginAs($admin))
            ->post(route('admin.schedules.store'), [
                'lesson_id' => $lesson->id,
                'room_id' => $room->id,
                'max_students' => 20,
                'price' => 1000,
                'start_time' => $start->format('Y-m-d\TH:i'),
                'end_time' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
            ])
            ->assertSessionHasErrors('max_students');
    }

    /**
     * Окончание должно быть позже начала.
     */
    public function test_end_must_be_after_start(): void
    {
        $admin = $this->admin('+79550000055');
        $lesson = Lesson::factory()->administeredBy($admin)->create();
        $room = Room::factory()->number(26)->create();
        $start = Carbon::now()->addWeek()->setTime(12, 0);

        $this->withCookies($this->loginAs($admin))
            ->post(route('admin.schedules.store'), [
                'lesson_id' => $lesson->id,
                'room_id' => $room->id,
                'max_students' => 5,
                'price' => 1000,
                'start_time' => $start->format('Y-m-d\TH:i'),
                'end_time' => $start->copy()->subHour()->format('Y-m-d\TH:i'),
            ])
            ->assertSessionHasErrors('end_time');
    }

    /**
     * Чужое занятие в своё расписание не поставить.
     */
    public function test_foreign_lesson_cannot_be_scheduled(): void
    {
        $admin = $this->admin('+79560000056');
        $foreign = Lesson::factory()->create();
        $room = Room::factory()->number(27)->create();
        $start = Carbon::now()->addWeek()->setTime(12, 0);

        $this->withCookies($this->loginAs($admin))
            ->post(route('admin.schedules.store'), [
                'lesson_id' => $foreign->id,
                'room_id' => $room->id,
                'max_students' => 5,
                'price' => 1000,
                'start_time' => $start->format('Y-m-d\TH:i'),
                'end_time' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
            ])
            ->assertSessionHasErrors('lesson_id');
    }

    /**
     * Правка проведения меняет зал, время и стоимость.
     */
    public function test_admin_updates_schedule(): void
    {
        $admin = $this->admin('+79570000057');
        $lesson = Lesson::factory()->administeredBy($admin)->create();
        $schedule = LessonSchedule::factory()->ofLesson($lesson)
            ->startingAt(Carbon::now()->addWeek())
            ->create();
        $room = Room::factory()->number(28)->capacity(30)->create();
        $start = Carbon::now()->addWeeks(2)->setTime(20, 0);

        $this->withCookies($this->loginAs($admin))
            ->put(route('admin.schedules.update', $schedule), [
                'lesson_id' => $lesson->id,
                'room_id' => $room->id,
                'max_students' => 25,
                'price' => 2000,
                'start_time' => $start->format('Y-m-d\TH:i'),
                'end_time' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
            ])
            ->assertRedirect(route('dashboard'));

        $schedule->refresh();

        $this->assertSame($room->id, $schedule->room_id);
        $this->assertSame(25, $schedule->max_students);
        $this->assertSame('2000.00', $schedule->price);
        $this->assertSame($start->format('Y-m-d H:i:00'), $schedule->start_time->format('Y-m-d H:i:s'));
    }

    /**
     * Проведение без записей удаляется.
     */
    public function test_admin_deletes_schedule_without_registrations(): void
    {
        $admin = $this->admin('+79580000058');
        $lesson = Lesson::factory()->administeredBy($admin)->create();
        $schedule = LessonSchedule::factory()->ofLesson($lesson)
            ->startingAt(Carbon::now()->addWeek())
            ->create();

        $this->withCookies($this->loginAs($admin))
            ->delete(route('admin.schedules.destroy', $schedule))
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseMissing('lessons_schedules', ['id' => $schedule->id]);
    }

    /**
     * Проведение с записями не удаляется, пока записи не отменены.
     */
    public function test_schedule_with_registrations_is_not_deleted(): void
    {
        $admin = $this->admin('+79590000059');
        $lesson = Lesson::factory()->administeredBy($admin)->create();
        $schedule = LessonSchedule::factory()->ofLesson($lesson)
            ->startingAt(Carbon::now()->addWeek())
            ->create();

        LessonRegistration::factory()->create([
            'scheduled_lesson_id' => $schedule->id,
            'user_id' => User::factory()->create(['phone' => '+79600000060'])->id,
        ]);

        $this->withCookies($this->loginAs($admin))
            ->delete(route('admin.schedules.destroy', $schedule))
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('lessons_schedules', ['id' => $schedule->id]);
    }

    /**
     * Форма отправляет к созданию занятия, если у администратора их ещё нет.
     */
    public function test_schedule_form_requires_a_lesson_first(): void
    {
        $admin = $this->admin('+79610000061');

        $this->withCookies($this->loginAs($admin))
            ->get(route('admin.schedules.create'))
            ->assertRedirect(route('admin.lessons.create'));
    }

    /**
     * Администратор группы для проверок.
     */
    private function admin(string $phone): User
    {
        return User::factory()->groupAdmin()->create([
            'phone' => $phone,
            'password' => 'secret-pass',
        ]);
    }
}
