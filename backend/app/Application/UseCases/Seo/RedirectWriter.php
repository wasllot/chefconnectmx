<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\AuditLog;
use App\Application\Ports\Clock;
use App\Application\Ports\Cms\RedirectRepository;
use App\Application\Ports\IdGenerator;
use App\Application\UseCases\Cms\CmsSettings;
use App\Domain\Cms\CmsError;
use App\Domain\Cms\PagePath;
use App\Domain\Seo\Redirects\RedirectEngine;
use App\Domain\Seo\Redirects\RedirectMatchType;
use App\Domain\Seo\Redirects\RedirectOrigin;
use App\Domain\Seo\Redirects\RedirectRule;
use App\Domain\Seo\Redirects\RedirectRules;
use App\Domain\Shared\Locale;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;
use Psr\Log\LoggerInterface;

/**
 * Escritura de redirecciones con todas sus reglas: normaliza y valida origen, destino y código; rechaza orígenes repetidos y
 * cualquier regla que forme un bucle (`422 redirect_loop`); audita. Lo usan el CRUD, la importación CSV, el monitor de 404 y el
 * cambio de ruta de las páginas. Se llama dentro de una transacción.
 */
final class RedirectWriter
{
    public function __construct(
        private readonly RedirectRepository $redirects,
        private readonly IdGenerator $ids,
        private readonly Clock $clock,
        private readonly CmsSettings $settings,
        private readonly AuditLog $audit,
        private readonly LoggerInterface $logger,
    ) {}

    /** Motor con las reglas activas de hoy (para revisar bucles y probar cadenas). */
    public function engine(): RedirectEngine
    {
        return new RedirectEngine($this->redirects->active(), $this->settings->siteHosts);
    }

    /**
     * @param  ?RedirectEngine  $engine  Motor ya cargado (la importación lo reutiliza fila tras fila).
     * @return Result<RedirectRule>
     */
    public function create(RedirectDraft $draft, RedirectOrigin $origin, ?string $actorId, ?RedirectEngine $engine = null): Result
    {
        $now = $this->clock->now();
        $rule = $this->build($draft, new RedirectRule($this->ids->uuid(), '', $draft->matchType, '', 301, true, true, $origin, null, 0, null, null, $actorId, $now, $now));
        if ($rule->isErr()) {
            return $rule;
        }
        $rule = $rule->value();
        $duplicate = $this->redirects->findBySource($rule->matchType, $rule->sourcePath);
        if ($duplicate !== null) {
            return CmsError::invalid('source', 'Ya hay una redirección con ese origen', 'duplicate_source', ['redirectId' => $duplicate->id]);
        }
        if (($engine ?? $this->engine())->createsLoop($rule)) {
            return CmsError::invalid('target', 'Esa redirección formaría un bucle con otras', 'redirect_loop');
        }
        $this->redirects->insert($rule);
        $this->audit->record(new AuditEntry($actorId, 'seo.redirect.created', 'redirect', $rule->id, self::detail($rule)));

        return Result::ok($rule);
    }

    /** @return Result<RedirectRule> */
    public function update(RedirectRule $current, RedirectDraft $draft, ?string $actorId): Result
    {
        $rule = $this->build($draft, $current);
        if ($rule->isErr()) {
            return $rule;
        }
        $rule = $rule->value()->with(['updatedAt' => $this->clock->now()]);
        $duplicate = $this->redirects->findBySource($rule->matchType, $rule->sourcePath);
        if ($duplicate !== null && $duplicate->id !== $rule->id) {
            return CmsError::invalid('source', 'Ya hay una redirección con ese origen', 'duplicate_source', ['redirectId' => $duplicate->id]);
        }
        if ($this->engine()->createsLoop($rule)) {
            return CmsError::invalid('target', 'Esa redirección formaría un bucle con otras', 'redirect_loop');
        }
        $this->redirects->update($rule);
        $this->audit->record(new AuditEntry($actorId, 'seo.redirect.updated', 'redirect', $rule->id, self::detail($rule)));

        return Result::ok($rule);
    }

    /**
     * Redirección automática 301 al cambiar la ruta de una página ya publicada: borra las redirecciones cuyo origen es la ruta
     * nueva (la página vive ahí), apunta a la nueva las que iban a la vieja (sin cadenas) y crea o actualiza la de la vieja.
     */
    public function autoSlugChange(Locale $locale, PagePath $from, PagePath $to, ?string $actorId): bool
    {
        $source = RedirectRules::normalizePath($from->localized($locale));
        $target = RedirectRules::normalizePath($to->localized($locale));
        $now = $this->clock->now();
        $this->redirects->deleteExactSource($target);
        $this->redirects->retarget($source, $target, $now);

        $existing = $this->redirects->findBySource(RedirectMatchType::Exact, $source);
        $rule = $existing !== null
            ? $existing->with(['target' => $target, 'statusCode' => 301, 'isActive' => true, 'updatedAt' => $now])
            : new RedirectRule($this->ids->uuid(), $source, RedirectMatchType::Exact, $target, 301, true, true, RedirectOrigin::AutoSlugChange, $locale, 0, null, 'Cambio de ruta de la página', $actorId, $now, $now);
        if ($this->engine()->createsLoop($rule)) {
            $this->logger->warning('No se creó la redirección automática: formaría un bucle', ['from' => $source, 'to' => $target]);

            return false;
        }
        if ($existing !== null) {
            $this->redirects->update($rule);
        } else {
            $this->redirects->insert($rule);
        }
        $this->audit->record(new AuditEntry($actorId, 'seo.redirect.created', 'redirect', $rule->id, self::detail($rule)));

        return true;
    }

    /** @return Result<RedirectRule> */
    private function build(RedirectDraft $draft, RedirectRule $base): Result
    {
        $status = RedirectRules::statusCode($draft->statusCode);
        if ($status->isErr()) {
            return $status;
        }
        $source = RedirectRules::source($draft->source, $draft->matchType);
        if ($source->isErr()) {
            return $source;
        }
        $target = RedirectRules::target($draft->target, $draft->statusCode);
        if ($target->isErr()) {
            return $target;
        }
        $note = $draft->note === null ? null : Text::trim($draft->note);
        if ($note !== null && mb_strlen($note) > 255) {
            return CmsError::invalid('note', 'La nota no puede pasar de 255 caracteres', 'too_long');
        }

        return Result::ok($base->with([
            'sourcePath' => $source->value(),
            'matchType' => $draft->matchType,
            'target' => $target->value(),
            'statusCode' => $status->value(),
            'preserveQuery' => $draft->preserveQuery,
            'isActive' => $draft->isActive,
            'locale' => RedirectRules::localeOf($source->value(), $draft->matchType),
            'note' => $note === '' ? null : $note,
        ]));
    }

    /** @return array<string, mixed> */
    private static function detail(RedirectRule $rule): array
    {
        return [
            'source' => $rule->sourcePath,
            'target' => $rule->target,
            'status' => $rule->statusCode,
            'type' => $rule->matchType->value,
            'origin' => $rule->origin->value,
            'active' => $rule->isActive,
        ];
    }
}
