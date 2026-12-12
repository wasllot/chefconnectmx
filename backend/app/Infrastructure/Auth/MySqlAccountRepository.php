<?php

declare(strict_types=1);

namespace App\Infrastructure\Auth;

use App\Application\Ports\AccountRepository;
use App\Application\Ports\NewAccount;
use App\Application\Ports\SessionUser;
use App\Application\Ports\StoredAccount;
use App\Application\UserRole;
use App\Domain\Shared\Locale;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Cuentas en la tabla `users` (query builder). La colación `utf8mb4_unicode_ci` del correo hace que la búsqueda y el índice
 * único no distingan mayúsculas, como el `lower(email)` de PostgreSQL.
 */
final readonly class MySqlAccountRepository implements AccountRepository
{
    private const COLUMNS = ['id', 'role', 'full_name', 'email', 'phone', 'locale', 'password', 'email_verified_at'];

    public function __construct(private ConnectionInterface $db) {}

    public function findByEmail(string $email): ?StoredAccount
    {
        $row = $this->db->table('users')->where('email', $email)->first(self::COLUMNS);

        return $row === null ? null : self::toAccount($row);
    }

    public function findById(string $id): ?StoredAccount
    {
        $row = $this->db->table('users')->where('id', $id)->first(self::COLUMNS);

        return $row === null ? null : self::toAccount($row);
    }

    public function create(NewAccount $account): bool
    {
        try {
            $this->db->table('users')->insert([
                'id' => $account->id,
                'role' => $account->role->value,
                'full_name' => $account->fullName,
                'email' => $account->email,
                'phone' => $account->phone,
                'locale' => $account->locale->value,
                'password' => $account->passwordHash,
                'email_verified_at' => null,
                'terms_version' => $account->termsVersion,
                'terms_accepted_at' => Sql::dateTime($account->termsAcceptedAt),
                'privacy_version' => $account->privacyVersion,
                'privacy_accepted_at' => Sql::dateTime($account->privacyAcceptedAt),
                'created_at' => Sql::dateTime($account->createdAt),
                'updated_at' => Sql::dateTime($account->createdAt),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    public function updatePassword(string $userId, string $passwordHash, DateTimeImmutable $at): void
    {
        $this->db->table('users')->where('id', $userId)->update([
            'password' => $passwordHash,
            'updated_at' => Sql::dateTime($at),
        ]);
    }

    public function markEmailVerified(string $userId, DateTimeImmutable $at): void
    {
        $this->db->table('users')->where('id', $userId)->whereNull('email_verified_at')->update([
            'email_verified_at' => Sql::dateTime($at),
            'updated_at' => Sql::dateTime($at),
        ]);
    }

    private static function toAccount(object $row): StoredAccount
    {
        /** @var object{id: string, role: string, full_name: string, email: string, phone: string, locale: string, password: string, email_verified_at: ?string} $row */
        return new StoredAccount(
            user: new SessionUser(
                id: (string) $row->id,
                role: UserRole::from((string) $row->role),
                fullName: (string) $row->full_name,
                email: (string) $row->email,
                phone: (string) $row->phone,
                locale: Locale::from((string) $row->locale),
            ),
            passwordHash: (string) $row->password,
            emailVerifiedAt: Sql::toDate($row->email_verified_at),
        );
    }
}
