<?php

namespace Database\Seeders;

use App\Enums\LessonStatuses;
use App\Enums\UserTypes;
use App\Models\Lesson;
use App\Models\LessonRegistration;
use App\Models\LessonSchedule;
use App\Models\Room;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Обязательные данные, которые должны быть в любой базе проекта, включая боевую.
 *
 * Сидер идемпотентный: записи ищутся по естественным ключам (email пользователя,
 * название занятия, время проведения), поэтому повторный запуск не плодит дубли
 * и не падает на unique-индексах.
 */
class RequiredDataSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $admin = $this->upsertUser(
            email: 'webdance@svsft.com',
            nickname: 'admin',
            phone: '+79010000001',
            firstname: 'Главный',
            lastname: 'Администратор',
            type: UserTypes::group_admin,
            password: config('seeding.admin_password'),
            organizationName: 'Webdance',
        );

        $firstUser = $this->upsertUser(
            email: 'dance_user@svsft.com',
            nickname: 'first_user',
            phone: '+79020000002',
            firstname: 'Первый',
            lastname: 'Пользователь',
            type: UserTypes::simple_user,
            password: config('seeding.first_user_password'),
        );

        $lesson = Lesson::firstOrCreate(
            ['name' => 'Вводное занятие'],
            [
                'status' => LessonStatuses::published,
                'description' => 'Первое знакомство со студией: разминка, базовые движения '
                    .'и ответы на вопросы. Подготовка не требуется.',
                'administrator_id' => $admin->id,
            ],
        );

        $rooms = $this->upsertRooms();

        // Без unguarded метка не сохранится: uuid намеренно отсутствует
        // в #[Fillable] модели, а хук creating здесь молчит из-за WithoutModelEvents.
        $schedule = Model::unguarded(fn () => LessonSchedule::firstOrCreate(
            [
                'lesson_id' => $lesson->id,
                'start_time' => Carbon::parse('2027-01-01 12:00:00'),
            ],
            [
                'created_by_user_id' => $admin->id,
                'end_time' => Carbon::parse('2027-01-01 13:00:00'),
                'room_id' => $rooms->firstWhere('number', 1)->id,
                'max_students' => 20,
                'price' => config('studio.default_price'),
                'uuid' => (string) Str::uuid(),
            ],
        ));

        LessonRegistration::firstOrCreate([
            'scheduled_lesson_id' => $schedule->id,
            'user_id' => $firstUser->id,
        ]);
    }

    /**
     * Залы студии — справочник, без которого занятие некуда поставить.
     *
     * @return Collection<int, Room>
     */
    private function upsertRooms(): Collection
    {
        $rooms = [
            ['number' => 1, 'name' => 'Большой', 'capacity' => 25],
            ['number' => 2, 'name' => 'Малый', 'capacity' => 12],
            ['number' => 3, 'name' => 'Зеркальный', 'capacity' => 20],
            ['number' => 4, 'name' => 'Угловой', 'capacity' => 10],
            ['number' => 5, 'name' => 'Балетный', 'capacity' => 16],
        ];

        return collect($rooms)->map(fn (array $room) => Room::firstOrCreate(
            ['number' => $room['number']],
            [
                'name' => $room['name'],
                'capacity' => $room['capacity'],
                'description' => "{$room['name']} зал студии, вмещает {$room['capacity']} человек.",
            ],
        ));
    }

    /**
     * Создать пользователя или обновить его данные, не трогая пароль.
     *
     * forceFill вместо fill, потому что user_type намеренно отсутствует в #[Fillable]
     * модели: массовое назначение типа учётной записи из запроса открыло бы путь
     * к повышению привилегий. В сидере данные доверенные, поэтому ограничение снимаем.
     */
    private function upsertUser(
        string $email,
        string $nickname,
        string $phone,
        string $firstname,
        string $lastname,
        UserTypes $type,
        string $password,
        ?string $organizationName = null,
    ): User {
        $user = User::firstOrNew(['email' => $email]);

        $user->forceFill([
            'name' => $nickname,
            'firstname' => $firstname,
            'lastname' => $lastname,
            'phone' => $phone,
            'user_type' => $type,
            'organization_name' => $organizationName,
        ]);

        if (! $user->exists)
        {
            // Каст 'hashed' хэширует пароль при присваивании.
            $user->forceFill([
                'password' => $password,
                'email_verified_at' => now(),
            ]);
        }

        $user->save();

        return $user;
    }
}
