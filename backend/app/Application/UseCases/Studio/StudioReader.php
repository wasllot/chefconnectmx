<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Ports\AllyStudioRepository;
use App\Application\Ports\StudioView;
use App\Domain\Rules\BusinessRules;

/**
 * Lado de lectura del panel del aliado (`StudioReader` de `read-models/studio.ts` + `PostgresStudioReader`): el panel de quien
 * pregunta junto con su lista de verificación para publicar, evaluada aquí con las mismas reglas que al publicar (el front no
 * las duplica).
 */
final readonly class StudioReader
{
    public function __construct(
        private AllyStudioRepository $studio,
        private BusinessRules $rules,
    ) {}

    /**
     * El panel de esa cuenta y su lista de verificación; ambos `null` si la cuenta no tiene perfil de aliado.
     *
     * @return array{studio: ?StudioView, readiness: ?StudioReadiness}
     */
    public function getWithReadiness(string $userId): array
    {
        $view = $this->studio->getByUserId($userId);

        return [
            'studio' => $view,
            'readiness' => $view === null ? null : StudioReadinessEvaluator::evaluate($view, $this->rules),
        ];
    }
}
