<?php

namespace Database\Factories;

use App\Enums\UserTypes;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $gender = fake()->randomElement(['male', 'female']);
        $firstname = fake()->firstName($gender);
        $lastname = fake()->lastName($gender);

        return [
            'firstname' => $firstname,
            'lastname' => $lastname,
            // middleName() есть только у локали ru_RU — она задана в APP_FAKER_LOCALE.
            'patronymic' => fake()->middleName($gender),
            // name — это никнейм (у обязательных учёток это 'admin' и 'first_user'),
            // а не отображаемое ФИО: для него есть firstname/lastname/patronymic.
            'name' => fake()->unique()->userName(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            // Колонка varchar(16) с unique — формат +7XXXXXXXXXX укладывается в 12 символов.
            'phone' => '+7'.fake()->unique()->numerify('9#########'),
            'user_type' => UserTypes::simple_user,
            'organization_name' => null,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Администратор группы — ведёт занятия и ставит их в расписание.
     */
    public function groupAdmin(): static
    {
        return $this->state(fn (array $attributes) => [
            'user_type' => UserTypes::group_admin,
            'organization_name' => 'Студия танца «'.fake()->randomElement([
                'Ритм', 'Движение', 'Пульс', 'Грация', 'Тандем',
            ]).'»',
        ]);
    }

    /**
     * Обычный пользователь — записывается на занятия.
     */
    public function simpleUser(): static
    {
        return $this->state(fn (array $attributes) => [
            'user_type' => UserTypes::simple_user,
            'organization_name' => null,
        ]);
    }
}
