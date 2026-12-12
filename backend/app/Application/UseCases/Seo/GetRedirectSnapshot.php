<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Ports\Cms\RedirectRepository;
use App\Domain\Seo\Redirects\RedirectMatchType;
use App\Domain\Seo\Redirects\RedirectRule;

/** `GET /cms/redirects/snapshot`: las reglas activas ordenadas y una versión (SHA-1 de su contenido) para `If-None-Match`. */
final class GetRedirectSnapshot
{
    public function __construct(private readonly RedirectRepository $redirects) {}

    public function execute(): RedirectSnapshot
    {
        $rules = $this->redirects->active();
        $order = [RedirectMatchType::Exact->value => 0, RedirectMatchType::Prefix->value => 1, RedirectMatchType::Regex->value => 2];
        usort($rules, static fn (RedirectRule $a, RedirectRule $b): int => [$order[$a->matchType->value], $a->matchType === RedirectMatchType::Prefix ? -strlen($a->sourcePath) : 0]
            <=> [$order[$b->matchType->value], $b->matchType === RedirectMatchType::Prefix ? -strlen($b->sourcePath) : 0]);
        $fingerprint = array_map(
            static fn (RedirectRule $r): string => implode("\x1F", [$r->matchType->value, $r->sourcePath, $r->target, $r->statusCode, $r->preserveQuery ? 1 : 0]),
            $rules,
        );

        return new RedirectSnapshot(sha1(implode("\x1E", $fingerprint)), $rules);
    }
}
