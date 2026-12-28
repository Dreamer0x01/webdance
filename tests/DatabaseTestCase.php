<?php

namespace Tests;

use App\Models\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use RuntimeException;

/**
 * Базовый класс для тестов, которым нужна база данных.
 *
 * Вынесен отдельно от Tests\TestCase намеренно: если подключить RefreshDatabase там,
 * то и юнит-тесты, которым база не нужна, начнут гонять migrate:fresh.
 */
abstract class DatabaseTestCase extends TestCase
{
    use RefreshDatabase;

    /**
     * Сидер прогоняется один раз за весь прогон — сразу после migrate:fresh
     * и до начала транзакций, поэтому его данные видны всем тестам
     * и между тестами не откатываются.
     */
    protected string $seeder = TestingSeeder::class;

    /**
     * Защита от прогона миграций по боевой базе.
     *
     * Это хук самого RefreshDatabase, он вызывается до migrate:fresh. Одноимённый
     * метод класса имеет приоритет над методом трейта, поэтому пустая заглушка
     * из RefreshDatabase подменяется этой проверкой.
     */
    protected function beforeRefreshingDatabase(): void
    {
        $connection = config('database.default');
        $database = config("database.connections.{$connection}.database");

        if (! str_ends_with((string) $database, '_testing'))
        {
            throw new RuntimeException(
                "Тесты подключены к базе «{$database}» через подключение «{$connection}», "
                .'а ожидалась база с суффиксом _testing: migrate:fresh удалил бы все её таблицы. '
                .'Проверьте DB_CONNECTION в phpunit.xml и переменные DB_TEST_* в .env.'
            );
        }
    }

    /**
     * Токены из ответа в том виде, в каком их примет следующий запрос.
     *
     * Значения берутся расшифрованными: withCookies() зашифрует их самостоятельно,
     * как это делает EncryptCookies для настоящего браузера.
     */
    protected function tokenCookiesFrom(TestResponse $response): array
    {
        $cookies = [];

        foreach ([config('jwt.cookies.access'), config('jwt.cookies.refresh')] as $name)
        {
            $cookie = $response->getCookie($name);

            if ($cookie !== null && $cookie->getValue() !== '')
            {
                $cookies[$name] = $cookie->getValue();
            }
        }

        return $cookies;
    }

    /**
     * Войти под пользователем и получить его токены.
     */
    protected function loginAs(User $user, string $password = 'secret-pass'): array
    {
        return $this->tokenCookiesFrom($this->post('/login', [
            'phone' => $user->phone,
            'password' => $password,
        ]));
    }

    /**
     * Забыть опознанного пользователя между запросами одного теста.
     *
     * Приложение в тесте одно на весь метод, поэтому guard помнит того, кого
     * установил предыдущий запрос, — и проверка «а пустят ли с негодным токеном»
     * без этого сброса всегда проходила бы. В бою каждый запрос обрабатывает
     * свой процесс, и такой памяти нет.
     */
    protected function forgetAuthenticatedUser(): void
    {
        $this->app['auth']->forgetGuards();
    }
}
