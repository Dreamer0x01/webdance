<?php

namespace App\Services\Auth;

use App\Models\RefreshToken;
use App\Models\User;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Выпуск и проверка JWT.
 *
 * Access-токен живёт 30 минут и ничего о себе в базе не хранит — проверяется
 * одной лишь подписью. Refresh-токен живёт 10 дней и записан в refresh_tokens,
 * поэтому его можно отозвать: при ротации прежний помечается использованным.
 */
class JwtService
{
    public const TYPE_ACCESS = 'access';

    public const TYPE_REFRESH = 'refresh';

    /**
     * Выдать пользователю новую пару токенов.
     */
    public function issuePair(User $user): TokenPair
    {
        return new TokenPair(
            user: $user,
            accessToken: $this->issueAccessToken($user),
            refreshToken: $this->issueRefreshToken($user),
        );
    }

    /**
     * Короткоживущий токен доступа.
     */
    public function issueAccessToken(User $user): string
    {
        return $this->encode(
            user: $user,
            type: self::TYPE_ACCESS,
            expiresAt: Carbon::now()->addMinutes(config('jwt.access_ttl')),
            jti: (string) Str::uuid(),
        );
    }

    /**
     * Долгоживущий токен обновления; попадает в refresh_tokens.
     */
    public function issueRefreshToken(User $user): string
    {
        $jti = (string) Str::uuid();
        $expiresAt = Carbon::now()->addMinutes(config('jwt.refresh_ttl'));

        RefreshToken::create([
            'jti' => $jti,
            'user_id' => $user->id,
            'expires_at' => $expiresAt,
        ]);

        return $this->encode($user, self::TYPE_REFRESH, $expiresAt, $jti);
    }

    /**
     * Пользователь по действующему access-токену.
     *
     * @throws ExpiredException когда срок истёк и нужна ротация по refresh-токену
     * @throws RuntimeException когда токен подделан, испорчен или не того типа
     */
    public function userFromAccessToken(string $token): User
    {
        $payload = $this->decode($token, self::TYPE_ACCESS);

        return User::find($payload->sub) ?? throw new RuntimeException('Пользователь из токена не найден.');
    }

    /**
     * Обменять refresh-токен на новую пару, отозвав предъявленный.
     *
     * Меняется и refresh: один и тот же токен обновления нельзя использовать дважды.
     *
     * @throws RuntimeException когда токен просрочен, отозван или уже использован
     */
    public function rotate(string $refreshToken): TokenPair
    {
        try
        {
            $payload = $this->decode($refreshToken, self::TYPE_REFRESH);
        }
        catch (Throwable $e)
        {
            throw new RuntimeException('Токен обновления недействителен.', previous: $e);
        }

        $stored = RefreshToken::where('jti', $payload->jti)->first();

        /** @var RefreshToken $stored */
        if ($stored === null || ! $stored->isUsable())
        {
            throw new RuntimeException('Токен обновления отозван или уже использован.');
        }

        $user = User::find($stored->user_id)
            ?? throw new RuntimeException('Пользователь из токена не найден.');

        $pair = $this->issuePair($user);

        $stored->forceFill([
            'revoked_at' => Carbon::now(),
            'replaced_by_jti' => $this->decode($pair->refreshToken, self::TYPE_REFRESH)->jti,
        ])->save();

        return $pair;
    }

    /**
     * Отозвать предъявленный refresh-токен, например при выходе из системы.
     */
    public function revokeRefreshToken(string $refreshToken): void
    {
        try
        {
            $payload = $this->decode($refreshToken, self::TYPE_REFRESH);
        }
        catch (Throwable)
        {
            // Нечего отзывать: токен и так нерабочий.
            return;
        }

        RefreshToken::where('jti', $payload->jti)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => Carbon::now()]);
    }

    /**
     * Отозвать все токены обновления пользователя.
     */
    public function revokeAllForUser(User $user): void
    {
        RefreshToken::where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => Carbon::now()]);
    }

    /**
     * Разобрать токен и убедиться, что он нужного типа.
     *
     * @throws ExpiredException
     * @throws RuntimeException
     */
    private function decode(string $token, string $expectedType): object
    {
        // Срок проверяем по времени Carbon, а не по системному time(): так возраст
        // токена считается тем же источником, что и остальные даты приложения,
        // и подчиняется подмене времени в тестах.
        JWT::$timestamp = Carbon::now()->getTimestamp();

        try
        {
            $payload = JWT::decode($token, new Key($this->secret(), config('jwt.algorithm')));
        }
        catch (ExpiredException $e)
        {
            // Пробрасываем как есть: для access-токена это сигнал к ротации,
            // а не признак подделки.
            throw $e;
        }
        catch (Throwable $e)
        {
            throw new RuntimeException('Токен недействителен.', previous: $e);
        }

        if (($payload->type ?? null) !== $expectedType)
        {
            throw new RuntimeException("Ожидался токен типа «{$expectedType}».");
        }

        return $payload;
    }

    /**
     * Собрать и подписать токен.
     */
    private function encode(User $user, string $type, Carbon $expiresAt, string $jti): string
    {
        return JWT::encode(
            payload: [
                'sub' => $user->id,
                'type' => $type,
                'jti' => $jti,
                'iat' => Carbon::now()->getTimestamp(),
                'exp' => $expiresAt->getTimestamp(),
            ],
            key: $this->secret(),
            alg: config('jwt.algorithm'),
        );
    }

    /**
     * Ключ подписи.
     */
    private function secret(): string
    {
        return (string) (config('jwt.secret') ?: throw new RuntimeException(
            'Не задан ключ подписи токенов: проверьте JWT_SECRET или APP_KEY.'
        ));
    }
}
