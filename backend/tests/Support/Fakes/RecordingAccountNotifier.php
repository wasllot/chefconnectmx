<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Application\Ports\AccountNotifier;
use App\Application\Ports\AuthLinkNotifier;
use App\Application\Ports\Recipient;
use App\Domain\Booking\ClaimType;
use App\Domain\Shared\Money;
use RuntimeException;

/** Registra los avisos de cuenta y los enlaces de acceso enviados. Con `fail = true` simula el correo caído. */
final class RecordingAccountNotifier implements AccountNotifier, AuthLinkNotifier
{
    /** @var list<array{type: string, input: array<string, mixed>}> */
    public array $sent = [];

    public bool $fail = false;

    public function allyApplicationReceived(string $allyName, string $applicantEmail): void
    {
        $this->record('allyApplicationReceived', compact('allyName', 'applicantEmail'));
    }

    public function allyApplicationReviewed(Recipient $to, bool $approved, ?string $note): void
    {
        $this->record('allyApplicationReviewed', compact('to', 'approved', 'note'));
    }

    public function allyWarned(Recipient $to, bool $removed, string $reason): void
    {
        $this->record('allyWarned', compact('to', 'removed', 'reason'));
    }

    public function payoutRegistered(Recipient $to, Money $amount, string $reference, int $bookingCount): void
    {
        $this->record('payoutRegistered', compact('to', 'amount', 'reference', 'bookingCount'));
    }

    public function claimOpened(string $folio, ClaimType $type, string $description, Recipient $diner, Recipient $ally): void
    {
        $this->record('claimOpened', compact('folio', 'type', 'description', 'diner', 'ally'));
    }

    public function claimResolved(string $folio, string $resolution, Recipient $diner, Recipient $ally): void
    {
        $this->record('claimResolved', compact('folio', 'resolution', 'diner', 'ally'));
    }

    public function sendEmailVerification(Recipient $to, string $url): void
    {
        $this->record('emailVerification', compact('to', 'url'));
    }

    public function sendPasswordReset(Recipient $to, string $url): void
    {
        $this->record('passwordReset', compact('to', 'url'));
    }

    /** @return list<string> */
    public function types(): array
    {
        return array_map(static fn (array $n): string => $n['type'], $this->sent);
    }

    /** El último aviso de un tipo, o null. @return array<string, mixed>|null */
    public function last(string $type): ?array
    {
        foreach (array_reverse($this->sent) as $notification) {
            if ($notification['type'] === $type) {
                return $notification['input'];
            }
        }

        return null;
    }

    /** @param  array<string, mixed>  $input */
    private function record(string $type, array $input): void
    {
        if ($this->fail) {
            throw new RuntimeException('correo caído');
        }
        $this->sent[] = ['type' => $type, 'input' => $input];
    }
}
