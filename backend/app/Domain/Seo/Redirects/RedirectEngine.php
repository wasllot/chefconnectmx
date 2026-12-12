<?php

declare(strict_types=1);

namespace App\Domain\Seo\Redirects;

/**
 * Motor de redirecciones (el mismo orden que debe seguir el `proxy.ts` del front): primero coincidencia exacta, luego el
 * prefijo más largo y por último las expresiones regulares en el orden dado. Sirve para resolver, para el probador de cadenas
 * y para rechazar bucles antes de guardar.
 */
final readonly class RedirectEngine
{
    /** @var array<string, RedirectRule> */
    private array $exact;

    /** @var list<RedirectRule> */
    private array $prefixes;

    /** @var list<RedirectRule> */
    private array $regexes;

    /**
     * @param  list<RedirectRule>  $rules  Las inactivas se ignoran.
     * @param  list<string>  $siteHosts  Hosts propios: un destino absoluto a ellos se sigue como ruta interna.
     */
    public function __construct(private array $rules, private array $siteHosts = [])
    {
        $exact = [];
        $prefixes = [];
        $regexes = [];
        foreach ($rules as $rule) {
            if (! $rule->isActive) {
                continue;
            }
            match ($rule->matchType) {
                RedirectMatchType::Exact => $exact[$rule->sourcePath] = $rule,
                RedirectMatchType::Prefix => $prefixes[] = $rule,
                RedirectMatchType::Regex => $regexes[] = $rule,
            };
        }
        usort($prefixes, static fn (RedirectRule $a, RedirectRule $b): int => strlen($b->sourcePath) <=> strlen($a->sourcePath));
        $this->exact = $exact;
        $this->prefixes = $prefixes;
        $this->regexes = $regexes;
    }

    /** Motor con la regla agregada (o reemplazada, si ya existe una con su id). */
    public function withRule(RedirectRule $rule): self
    {
        $rules = array_values(array_filter($this->rules, static fn (RedirectRule $r): bool => $r->id !== $rule->id));
        $rules[] = $rule;

        return new self($rules, $this->siteHosts);
    }

    public function match(string $path): ?RedirectHop
    {
        $path = RedirectRules::normalizePath($path);
        $candidates = [];
        if (isset($this->exact[$path])) {
            $candidates[] = $this->exact[$path];
        }
        foreach ([...$candidates, ...$this->prefixes, ...$this->regexes] as $rule) {
            $target = $rule->apply($path);
            if ($target !== null) {
                return new RedirectHop($path, $target, $rule->statusCode, $rule->id);
            }
        }

        return null;
    }

    /** Sigue las redirecciones desde `$path` hasta una ruta sin regla, un destino externo, un 410/451 o un bucle. */
    public function trace(string $path, int $maxHops = RedirectRules::MAX_HOPS): RedirectTrace
    {
        $current = RedirectRules::normalizePath($path);
        $visited = [$current => true];
        $chain = [];
        while (($hop = $this->match($current)) !== null) {
            $chain[] = $hop;
            if ($hop->to === '') {
                break;
            }
            $next = $this->internalPath($hop->to);
            if ($next === null) {
                break;
            }
            if (isset($visited[$next]) || count($chain) >= $maxHops) {
                return new RedirectTrace($chain, true);
            }
            $visited[$next] = true;
            $current = $next;
        }

        return new RedirectTrace($chain, false);
    }

    /**
     * ¿Guardar esta regla crearía un bucle? Se sigue la cadena desde su origen (exacta/prefijo) y desde su destino, y se rechaza
     * también la regla cuyo destino vuelve a caer en ella misma (un prefijo que redirige dentro de sí crece sin fin).
     */
    public function createsLoop(RedirectRule $candidate): bool
    {
        if (! $candidate->isActive || $candidate->isGone()) {
            return false;
        }
        $engine = $this->withRule($candidate);
        if ($candidate->matchType !== RedirectMatchType::Regex && $engine->trace($candidate->sourcePath)->loop) {
            return true;
        }
        $target = str_contains($candidate->target, '$') ? null : $this->internalPath($candidate->target);
        if ($target === null) {
            return false;
        }

        return $candidate->apply($target) !== null || $engine->trace($target)->loop;
    }

    /** Ruta interna normalizada de un destino (relativo o absoluto a un host propio), o null si es externo. */
    public function internalPath(string $target): ?string
    {
        if (str_starts_with($target, '/') && ! str_starts_with($target, '//')) {
            return RedirectRules::normalizePath($target);
        }
        $host = strtolower((string) parse_url($target, PHP_URL_HOST));
        if ($host !== '' && in_array($host, $this->siteHosts, true)) {
            return RedirectRules::normalizePath((string) (parse_url($target, PHP_URL_PATH) ?? '/'));
        }

        return null;
    }
}
