<?php

namespace Tests\Feature;

use App\Enums\UserTypes;
use App\Models\User;
use Tests\DatabaseTestCase;

/**
 * Раздел администратора: список пользователей и назначение роли.
 */
class AdminUsersTest extends DatabaseTestCase
{
    /**
     * Гостя на страницу не пускают.
     */
    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/users')->assertRedirect(route('login'));
    }

    /**
     * Обычного пользователя уводит в кабинет с пояснением, а не на голый 403.
     */
    public function test_simple_user_is_sent_back_to_dashboard(): void
    {
        $cookies = $this->loginAs(User::factory()->create([
            'phone' => '+79110000011',
            'password' => 'secret-pass',
        ]));

        $this->withCookies($cookies)
            ->get('/admin/users')
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('warning', 'Этот раздел доступен только администраторам.');
    }

    /**
     * Администратор видит список пользователей.
     */
    public function test_group_admin_sees_user_list(): void
    {
        $admin = User::factory()->groupAdmin()->create([
            'phone' => '+79120000012',
            'password' => 'secret-pass',
        ]);

        $this->withCookies($this->loginAs($admin))
            ->get('/admin/users')
            ->assertOk()
            ->assertSee('admin')          // обязательная учётка из RequiredDataSeeder
            ->assertSee('Редактировать');
    }

    /**
     * Галочка «назначить администратором» меняет тип учётной записи.
     */
    public function test_checkbox_promotes_user_to_group_admin(): void
    {
        $admin = User::factory()->groupAdmin()->create([
            'phone' => '+79130000013',
            'password' => 'secret-pass',
        ]);

        $target = User::factory()->create(['phone' => '+79140000014']);

        $this->withCookies($this->loginAs($admin))
            ->put("/admin/users/{$target->id}", [
                'email' => $target->email,
                'phone' => $target->phone,
                'is_admin' => '1',
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->assertSame(UserTypes::group_admin, $target->fresh()->user_type);
    }

    /**
     * Снятая галочка возвращает обычную роль.
     */
    public function test_unchecked_box_demotes_group_admin(): void
    {
        $admin = User::factory()->groupAdmin()->create([
            'phone' => '+79150000015',
            'password' => 'secret-pass',
        ]);

        $target = User::factory()->groupAdmin()->create(['phone' => '+79160000016']);

        $this->withCookies($this->loginAs($admin))
            ->put("/admin/users/{$target->id}", [
                'email' => $target->email,
                'phone' => $target->phone,
                'is_admin' => '0',
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->assertSame(UserTypes::simple_user, $target->fresh()->user_type);
    }

    /**
     * Контакты пользователя обновляются, телефон нормализуется.
     */
    public function test_admin_updates_contacts(): void
    {
        $admin = User::factory()->groupAdmin()->create([
            'phone' => '+79170000017',
            'password' => 'secret-pass',
        ]);

        $target = User::factory()->create(['phone' => '+79180000018']);

        $this->withCookies($this->loginAs($admin))
            ->put("/admin/users/{$target->id}", [
                'email' => 'updated@svsft.com',
                'phone' => '8 (919) 000-00-19',
                'is_admin' => '0',
            ]);

        $target->refresh();

        $this->assertSame('updated@svsft.com', $target->email);
        $this->assertSame('+79190000019', $target->phone);
    }
}
