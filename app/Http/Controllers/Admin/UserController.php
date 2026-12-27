<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserTypes;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Управление пользователями. Доступ — только администраторам группы.
 */
class UserController extends Controller
{
    /**
     * Таблица всех пользователей.
     */
    public function index(): View
    {
        return view('admin.users.index', [
            'users' => User::query()
                ->orderBy('lastname')
                ->orderBy('firstname')
                ->paginate(20),
        ]);
    }

    /**
     * Форма редактирования пользователя.
     */
    public function edit(User $user): View
    {
        return view('admin.users.edit', ['user' => $user]);
    }

    /**
     * Сохранить контакты и роль пользователя.
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        $request->merge(['phone' => Phone::normalize($request->input('phone'))]);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => [
                'required', 'string', 'regex:/^\+7\d{10}$/',
                Rule::unique('users', 'phone')->ignore($user->id),
            ],
            'is_admin' => ['nullable', 'boolean'],
        ], [
            'phone.regex' => 'Телефон должен быть российским: +7 и десять цифр.',
        ]);

        // user_type намеренно отсутствует в #[Fillable] модели: массовое назначение
        // роли из запроса открыло бы путь к повышению привилегий. Здесь значение
        // ставится явно и только после проверки прав в middleware group.admin.
        $user->forceFill([
            'email' => $data['email'],
            'phone' => $data['phone'],
            'user_type' => $request->boolean('is_admin')
                ? UserTypes::group_admin
                : UserTypes::simple_user,
        ])->save();

        return redirect()
            ->route('admin.users.index')
            ->with('status', "Данные пользователя «{$user->name}» сохранены.");
    }
}
