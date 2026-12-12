<?php

declare(strict_types=1);

namespace App\Application\UseCases\Identity;

use App\Application\Actor;
use App\Application\Ports\AccountRepository;
use App\Application\Ports\SessionUser;

/** Los datos de negocio de la persona con sesión (`currentUser` del TS); null si la cuenta ya no existe. */
final readonly class GetCurrentUser
{
    public function __construct(private AccountRepository $accounts) {}

    public function execute(Actor $actor): ?SessionUser
    {
        return $this->accounts->findById($actor->userId)?->user;
    }
}
