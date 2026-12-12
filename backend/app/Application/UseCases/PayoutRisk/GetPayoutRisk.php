<?php

declare(strict_types=1);

namespace App\Application\UseCases\PayoutRisk;

use App\Application\Actor;
use App\Application\Ports\Clock;
use App\Application\ReadModels\Risk\PayoutRiskCandidate;
use App\Application\ReadModels\Risk\PayoutRiskReader;
use App\Application\ReadModels\Risk\PayoutRiskView;
use App\Domain\Risk\ClabeChangePolicy;
use App\Domain\Risk\PayoutGate;
use App\Domain\Risk\PayoutRiskStatus;
use App\Domain\Rules\RiskRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/**
 * Estado de pagos de los aliados (M-06):
 *  - `forAlly`: el de un aliado; lo ve él mismo (aviso en su panel) o el administrador.
 *  - `flagged`: los aliados retenidos o bloqueados, para la pantalla de liquidaciones del administrador.
 */
final readonly class GetPayoutRisk
{
    public function __construct(
        private PayoutRiskReader $reader,
        private Clock $clock,
        private RiskRules $rules,
    ) {}

    /**
     * @param  ?string  $allyId  Solo el administrador lo indica; el aliado consulta el suyo.
     * @return Result<PayoutRiskView>
     */
    public function forAlly(Actor $actor, ?string $allyId = null): Result
    {
        if ($allyId !== null && ! $actor->isAdmin()) {
            $own = $this->reader->allyIdOfUser($actor->userId);
            if ($own !== $allyId) {
                return Result::fail(ErrorCode::Forbidden, 'Solo puedes ver tus propios pagos');
            }
        }
        $allyId ??= $this->reader->allyIdOfUser($actor->userId);
        if ($allyId === null) {
            return Result::fail(ErrorCode::NotFound, 'No tienes un perfil de aliado');
        }
        $now = $this->clock->now();
        $candidate = $this->reader->forAlly($allyId, ClabeChangePolicy::windowStart($now, $this->rules));

        return $candidate === null ? Result::fail(ErrorCode::NotFound, 'El aliado no existe') : Result::ok($this->view($candidate));
    }

    /** @return Result<list<PayoutRiskView>> */
    public function flagged(Actor $actor): Result
    {
        $admin = $actor->requireAdmin();
        if ($admin->isErr()) {
            return $admin;
        }
        $now = $this->clock->now();
        $views = [];
        foreach ($this->reader->candidates(ClabeChangePolicy::windowStart($now, $this->rules)) as $candidate) {
            $view = $this->view($candidate);
            if ($view->risk->status !== PayoutRiskStatus::Clear) {
                $views[] = $view;
            }
        }

        return Result::ok($views);
    }

    private function view(PayoutRiskCandidate $candidate): PayoutRiskView
    {
        return new PayoutRiskView(
            allyId: $candidate->allyId,
            allyName: $candidate->allyName,
            risk: PayoutGate::evaluate($candidate->holds, $candidate->blocklisted, $this->clock->now()),
            clabeLast4: $candidate->clabeLast4,
            changesInWindow: $candidate->changesInWindow,
            lastChangeAt: $candidate->lastChangeAt,
        );
    }
}
