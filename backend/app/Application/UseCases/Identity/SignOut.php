<?php

declare(strict_types=1);

namespace App\Application\UseCases\Identity;

use App\Application\Ports\AccessTokenIssuer;

/** Cierra la sesión: revoca el token con el que llegó la petición (los de otros dispositivos siguen vigentes). */
final readonly class SignOut
{
    public function __construct(private AccessTokenIssuer $tokens) {}

    public function execute(SignOutInput $input): void
    {
        $this->tokens->revoke($input->actor->userId, $input->accessToken);
    }
}
