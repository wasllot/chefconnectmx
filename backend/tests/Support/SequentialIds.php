<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application\Ports\IdGenerator;

/** Identificadores predecibles para poder afirmar sobre ellos. */
final class SequentialIds implements IdGenerator
{
    private int $counter = 0;

    public function uuid(): string
    {
        $this->counter++;

        return sprintf('00000000-0000-4000-8000-%012d', $this->counter);
    }

    public function folio(): string
    {
        return 'CCMX-TEST'.($this->counter + 1000);
    }
}
