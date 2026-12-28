<?php

namespace App\Services\Auth;

use App\Enums\UserTypes;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Support\Str;

/**
 * Поиск и заведение посетителя по телефону или логину.
 *
 * Нужен для записи по ссылке из QR-кода: там человек не проходит регистрацию
 * и вводит только телефон либо свой логин, если учётная запись уже есть.
 */
class VisitorRegistrar
{
    /**
     * Найти посетителя по телефону или логину.
     */
    public function findExisting(string $value): ?User
    {
        $value = trim($value);

        if ($this->looksLikePhone($value))
        {
            return User::where('phone', Phone::normalize($value))->first();
        }

        return User::where('name', $value)->first();
    }

    /**
     * Завести посетителя по номеру телефона.
     *
     * Почта выдаётся техническая, логин — из номера, если человек не предложил
     * свой. Пароль ставится случайный: по ссылке из QR входа нет, а сменить
     * пароль можно будет через восстановление.
     */
    public function register(string $phone, ?string $nickname = null): User
    {
        $phone = Phone::normalize($phone);

        $user = new User;
        $user->forceFill([
            'firstname' => 'Гость',
            'lastname' => 'Студии',
            'patronymic' => null,
            'name' => $this->nicknameFor($phone, $nickname),
            'email' => $this->technicalEmail($phone),
            'phone' => $phone,
            'password' => Str::password(16),
            'user_type' => UserTypes::simple_user,
            'organization_name' => null,
        ])->save();

        return $user;
    }

    /**
     * Похоже ли введённое на телефон, а не на логин.
     */
    public function looksLikePhone(string $value): bool
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';

        return strlen($digits) >= 10 && preg_match('/^[\d\s+()\-]+$/', $value) === 1;
    }

    /**
     * Временный адрес: по домену видно, что его стоит заменить.
     */
    public function technicalEmail(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return $digits.'@'.config('studio.auto_email_domain');
    }

    /**
     * Признак того, что адрес выдан автоматически и ждёт замены.
     */
    public function hasTechnicalEmail(User $user): bool
    {
        return str_ends_with($user->email, '@'.config('studio.auto_email_domain'));
    }

    /**
     * Свободный логин: предложенный человеком либо собранный из номера.
     */
    public function nicknameFor(string $phone, ?string $preferred = null): string
    {
        $base = $preferred !== null && trim($preferred) !== ''
            ? trim($preferred)
            : (preg_replace('/\D+/', '', $phone) ?? '');

        $nickname = $base;
        $suffix = 1;

        while (User::where('name', $nickname)->exists())
        {
            $nickname = $base.'-'.(++$suffix);
        }

        return $nickname;
    }
}
