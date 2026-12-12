<?php

declare(strict_types=1);

namespace App\Application\UseCases\Identity;

final readonly class SignInInput
{
    public function __construct(
        public string $email,
        public string $password,
    ) {}
}
