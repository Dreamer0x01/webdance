<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\DatabaseTestCase;

/**
 * Личный кабинет: что видит гость, пользователь и администратор.
 */
class DashboardTest extends DatabaseTestCase
{
    /**
     * Гостю кабинет сообщает, что он не авторизован.
     */
    public function test_guest_sees_unauthorized_notice(): void
    {
        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Вы не авторизованы')
            ->assertDontSee('Данные учётной записи');
    }

    /**
     * Пользователь видит свои контакты и записи на занятия.
     *
     * Анна из демо-данных записана на два проведения «Хип-хопа», поэтому в её
     * кабинете обе строки — с разными датами и комнатами.
     */
    public function test_user_sees_contacts_and_own_lessons(): void
    {
        $anna = User::where('email', 'anna@svsft.com')->sole();

        $response = $this->withCookies($this->loginAs($anna, 'password'))->get('/dashboard');

        $response->assertOk()
            ->assertSee('Соколова')
            ->assertSee('Анна')
            ->assertSee('anna@svsft.com')
            ->assertSee($anna->phone)
            ->assertSee('Хип-хоп')
            ->assertSee('04.01.2027 19:00')
            ->assertSee('06.01.2027 19:00')
            ->assertDontSee('Расписание моих занятий');
    }

    /**
     * Администратор дополнительно видит свои занятия, проведения и записи на них.
     */
    public function test_group_admin_sees_lessons_schedules_and_registrations(): void
    {
        $admin = User::where('email', 'demo.admin@svsft.com')->sole();

        $this->withCookies($this->loginAs($admin, 'password'))
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Мои занятия')
            ->assertSee('Расписание моих занятий')
            ->assertSee('Записи на мои занятия')
            ->assertSee('Хип-хоп')
            // Анна записана дважды, поэтому в списке записей она встречается
            // по строке на каждое проведение.
            ->assertSeeInOrder(['Записи на мои занятия', 'Соколова']);
    }

    /**
     * У администратора нет ни таблицы доступных занятий, ни своих записей:
     * запись на занятия — дело посетителей.
     */
    public function test_group_admin_does_not_see_visitor_schedule_table(): void
    {
        $admin = User::where('email', 'demo.admin@svsft.com')->sole();

        $this->withCookies($this->loginAs($admin, 'password'))
            ->get('/dashboard')
            ->assertOk()
            ->assertDontSee('id="schedule-table"', escape: false)
            ->assertDontSee('Доступные занятия')
            ->assertDontSee('Мои записи на занятия')
            ->assertDontSee('js/schedule-table.js', escape: false);
    }

    /**
     * В кабинете есть таблица расписания и её источник данных,
     * а библиотеки подключены локально, без CDN.
     */
    public function test_dashboard_mounts_schedule_table(): void
    {
        $anna = User::where('email', 'anna@svsft.com')->sole();

        $this->withCookies($this->loginAs($anna, 'password'))
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('id="schedule-table"', escape: false)
            ->assertSee('data-url="'.route('schedule.data').'"', escape: false)
            ->assertSee('vendor/datatables/js/dataTables.min.js', escape: false)
            ->assertSee('js/schedule-table.js', escape: false)
            ->assertDontSee('cdn.jsdelivr.net');
    }

    /**
     * В меню администратора есть ссылка на управление пользователями,
     * а у обычного пользователя её нет.
     */
    public function test_only_admin_sees_users_link(): void
    {
        $anna = User::where('email', 'anna@svsft.com')->sole();
        $admin = User::where('email', 'demo.admin@svsft.com')->sole();

        $this->withCookies($this->loginAs($anna, 'password'))
            ->get('/dashboard')
            ->assertDontSee(route('admin.users.index'));

        $this->forgetAuthenticatedUser();

        $this->withCookies($this->loginAs($admin, 'password'))
            ->get('/dashboard')
            ->assertSee(route('admin.users.index'));
    }
}
