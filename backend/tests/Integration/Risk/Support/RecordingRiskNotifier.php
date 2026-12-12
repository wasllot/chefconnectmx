<?php

declare(strict_types=1);

namespace Tests\Integration\Risk\Support;

use App\Application\Ports\Recipient;
use App\Application\Ports\Risk\RiskNotifier;
use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Avisos de riesgo en memoria: cada llamada queda en `$calls` con su tipo y sus argumentos. */
final class RecordingRiskNotifier implements RiskNotifier
{
    /** @var list<array{type: string, args: array<string, mixed>}> */
    public array $calls = [];

    public function disputeOpened(?string $folio, Money $amount, DateTimeImmutable $deadline, ?Recipient $ally): void
    {
        $this->calls[] = ['type' => 'disputeOpened', 'args' => compact('folio', 'amount', 'deadline', 'ally')];
    }

    public function clabeChanged(Recipient $ally, string $last4, ?DateTimeImmutable $heldUntil, bool $blocked): void
    {
        $this->calls[] = ['type' => 'clabeChanged', 'args' => compact('ally', 'last4', 'heldUntil', 'blocked')];
    }

    public function claimAnswered(string $folio, string $allyName): void
    {
        $this->calls[] = ['type' => 'claimAnswered', 'args' => compact('folio', 'allyName')];
    }

    /** @return list<string> */
    public function types(): array
    {
        return array_map(static fn (array $call): string => $call['type'], $this->calls);
    }

    /** @return array<string, mixed>|null */
    public function last(string $type): ?array
    {
        $found = null;
        foreach ($this->calls as $call) {
            if ($call['type'] === $type) {
                $found = $call['args'];
            }
        }

        return $found;
    }
}
