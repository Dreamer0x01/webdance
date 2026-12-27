<?php

namespace Tests\Feature;

use App\Enums\LessonStatuses;
use App\Models\Lesson;
use App\Models\LessonSchedule;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\DatabaseTestCase;

/**
 * Управление занятиями в кабинете администратора.
 */
class AdminLessonsTest extends DatabaseTestCase
{
    /**
     * Обычного посетителя в раздел не пускают.
     */
    public function test_simple_user_cannot_open_lesson_form(): void
    {
        $student = User::factory()->create(['phone' => '+79400000040', 'password' => 'secret-pass']);

        $this->withCookies($this->loginAs($student))
            ->get(route('admin.lessons.create'))
            ->assertRedirect(route('dashboard'));
    }

    /**
     * Администратор создаёт занятие и становится его ответственным.
     */
    public function test_admin_creates_lesson(): void
    {
        $admin = $this->admin('+79410000041');

        $this->withCookies($this->loginAs($admin))
            ->post(route('admin.lessons.store'), [
                'name' => 'Стретчинг',
                'description' => 'Растяжка для всех уровней подготовки.',
                'status' => LessonStatuses::published->value,
            ])
            ->assertRedirect(route('dashboard'));

        $lesson = Lesson::where('name', 'Стретчинг')->sole();

        $this->assertSame($admin->id, $lesson->administrator_id);
        $this->assertSame(LessonStatuses::published, $lesson->status);
    }

    /**
     * Без описания занятие не создаётся — его видят посетители.
     */
    public function test_description_is_required(): void
    {
        $admin = $this->admin('+79420000042');

        $this->withCookies($this->loginAs($admin))
            ->post(route('admin.lessons.store'), [
                'name' => 'Без описания',
                'status' => LessonStatuses::published->value,
            ])
            ->assertSessionHasErrors('description');

        $this->assertDatabaseMissing('lessons', ['name' => 'Без описания']);
    }

    /**
     * Правка занятия сохраняется.
     */
    public function test_admin_updates_own_lesson(): void
    {
        $admin = $this->admin('+79430000043');
        $lesson = Lesson::factory()->administeredBy($admin)->create(['name' => 'Старое название']);

        $this->withCookies($this->loginAs($admin))
            ->put(route('admin.lessons.update', $lesson), [
                'name' => 'Новое название',
                'description' => 'Обновлённое описание занятия.',
                'status' => LessonStatuses::hide_from_users->value,
            ])
            ->assertRedirect(route('dashboard'));

        $lesson->refresh();

        $this->assertSame('Новое название', $lesson->name);
        $this->assertSame(LessonStatuses::hide_from_users, $lesson->status);
    }

    /**
     * Чужое занятие редактировать нельзя.
     */
    public function test_admin_cannot_edit_foreign_lesson(): void
    {
        $admin = $this->admin('+79440000044');
        $foreign = Lesson::factory()->create(['name' => 'Чужое занятие']);

        $this->withCookies($this->loginAs($admin))
            ->get(route('admin.lessons.edit', $foreign))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('warning', 'Это занятие ведёт другой администратор.');
    }

    /**
     * Занятие без проведений удаляется.
     */
    public function test_admin_deletes_lesson_without_schedules(): void
    {
        $admin = $this->admin('+79450000045');
        $lesson = Lesson::factory()->administeredBy($admin)->create(['name' => 'Разовое занятие']);

        $this->withCookies($this->loginAs($admin))
            ->delete(route('admin.lessons.destroy', $lesson))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', 'Занятие «Разовое занятие» удалено.');

        $this->assertDatabaseMissing('lessons', ['id' => $lesson->id]);
    }

    /**
     * Занятие, стоящее в расписании, удалить нельзя — иначе упал бы внешний ключ.
     */
    public function test_lesson_with_schedules_is_not_deleted(): void
    {
        $admin = $this->admin('+79460000046');
        $lesson = Lesson::factory()->administeredBy($admin)->create(['name' => 'Занятие в расписании']);

        LessonSchedule::factory()->ofLesson($lesson)
            ->startingAt(Carbon::now()->addWeek())
            ->create();

        $this->withCookies($this->loginAs($admin))
            ->delete(route('admin.lessons.destroy', $lesson))
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('lessons', ['id' => $lesson->id]);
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
