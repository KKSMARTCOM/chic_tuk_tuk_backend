<?php

namespace App\Domains\Identity\Application\Data;

use App\Shared\Data\BaseData;

/** La réponse de `POST /auth/login` : le jeton en clair, montré une seule fois, et le compte. */
final class LoginResponseData extends BaseData
{
    public function __construct(
        public string $token,
        public UserData $user,
    ) {}
}
