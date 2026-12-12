<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Ally;

use App\Application\Ports\AllyStudioRepository;
use App\Application\Ports\Clock;
use App\Application\ReadModels\Panels\AllyPanelReader;
use App\Application\UseCases\Studio\StudioReadinessEvaluator;
use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\PublishIssue;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Result;

/**
 * `GET /panel/ally/today`: lo urgente del aliado (solicitudes por vencer, pagos pendientes, próximos eventos) y sus tareas,
 * tomadas de la misma lista de verificación con la que se publica el perfil.
 */
final readonly class GetAllyToday
{
    /** Ventana de "próximos eventos". */
    public const UPCOMING_DAYS = 30;

    public function __construct(
        private AllyPanelAccess $access,
        private AllyPanelReader $panel,
        private AllyStudioRepository $studio,
        private BusinessRules $rules,
        private Clock $clock,
    ) {}

    /** @return Result<AllyToday> */
    public function execute(AllyPanelInput $input): Result
    {
        $resolved = $this->access->resolve($input->actor, $input->allyId);
        if ($resolved->isErr()) {
            return $resolved;
        }
        $ally = $resolved->value();
        $now = $this->clock->now();
        $horizon = MexicoTime::addDays($now, self::UPCOMING_DAYS);

        // Incluye en `upcoming` los eventos en curso (check-in sin «Terminé»), ver `AllyInbox`.
        $inbox = AllyInbox::load($this->panel, $ally->allyId, $now, $this->rules, $horizon);
        $pending = $inbox->pending;
        $awaiting = $inbox->awaitingPayment;
        $upcoming = $inbox->upcoming;

        $tasks = [];
        $view = $this->studio->getByUserId($ally->userId);
        if ($view !== null) {
            $readiness = StudioReadinessEvaluator::evaluate($view, $this->rules);
            $tasks = array_map(static fn (PublishIssue $issue): string => $issue->value, $readiness->issues);
            if ($readiness->invalidPackages !== []) {
                $tasks[] = 'invalid_packages';
            }
            if ($readiness->ready && $view->status === AllyStatus::Approved && $view->publishedAt === null) {
                $tasks[] = 'publish';
            }
        }
        if ($ally->status === AllyStatus::Hidden) {
            $tasks[] = 'hidden';
        }

        return Result::ok(new AllyToday($ally, $pending, $awaiting, $upcoming, $tasks));
    }
}
