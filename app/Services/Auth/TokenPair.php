<?php

namespace App\Services\Auth;

use App\Models\User;

/**
 * Пара токенов, выданная пользователю.
 */
readonly class TokenPair
{
    public function __construct(
        public User $user,
        public string $accessToken,
        public string $refreshToken,
    ) {}
}
