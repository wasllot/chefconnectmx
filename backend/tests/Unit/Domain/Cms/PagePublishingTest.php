<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Cms;

use App\Domain\Cms\Page;
use App\Domain\Cms\PagePath;
use App\Domain\Cms\PageStatus;
use App\Domain\Cms\PageTemplate;
use App\Domain\Cms\PublishPlan;
use App\Domain\Cms\VersionPolicy;
use App\Domain\Shared\Locale;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Ciclo de publicación de una página: programación, control de versiones y transiciones de estado. */
final class PagePublishingTest extends TestCase
{
    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2027-01-10T18:00:00Z');
    }

    private static function page(string $path = '/nosotros', PageTemplate $template = PageTemplate::Default): Page
    {
        return Page::create('p1', 'g1', Locale::Es, PagePath::parse($path)->unwrap(), $template, 'Nosotros', null, 'u1', self::now());
    }

    #[Test]
    public function una_fecha_pasada_o_vacia_es_publicar_ya_y_una_futura_programa(): void
    {
        $this->assertTrue(PublishPlan::decide(self::now(), null, null)->unwrap()->isImmediate());
        $this->assertTrue(PublishPlan::decide(self::now(), self::now()->modify('-1 hour'), null)->unwrap()->isImmediate());
        $plan = PublishPlan::decide(self::now(), self::now()->modify('+1 day'), null)->unwrap();

        $this->assertFalse($plan->isImmediate());
        $this->assertEquals(self::now()->modify('+1 day'), $plan->publishAt);
    }

    #[Test]
    public function la_despublicacion_debe_ser_posterior_y_nada_a_mas_de_dos_anos(): void
    {
        $this->assertSame('invalid_schedule', PublishPlan::decide(self::now(), null, self::now())->error()->details['reason']);
        $this->assertSame('invalid_schedule', PublishPlan::decide(self::now(), self::now()->modify('+2 days'), self::now()->modify('+1 day'))->error()->details['reason']);
        $this->assertSame('schedule_too_far', PublishPlan::decide(self::now(), self::now()->modify('+3 years'), null)->error()->details['reason']);
        $this->assertTrue(PublishPlan::decide(self::now(), null, self::now()->modify('+1 day'))->isOk());
    }

    #[Test]
    public function la_version_base_debe_ser_la_mas_reciente(): void
    {
        $this->assertTrue(VersionPolicy::checkBase(0, 0)->isOk());
        $this->assertTrue(VersionPolicy::checkBase(3, 3)->isOk());
        $conflict = VersionPolicy::checkBase(2, 3);

        $this->assertSame('concurrency_conflict', $conflict->error()->errorCode->value);
        $this->assertSame(['baseVersionNo' => 2, 'currentVersionNo' => 3], $conflict->error()->details);
    }

    #[Test]
    public function la_portada_y_las_legales_son_de_sistema(): void
    {
        $this->assertTrue(self::page('/')->isSystem);
        $this->assertTrue(self::page('/terminos', PageTemplate::Legal)->isSystem);
        $this->assertFalse(self::page()->isSystem);
    }

    #[Test]
    public function publicar_ya_limpia_la_programacion(): void
    {
        $scheduled = self::page()->schedule('v1', self::now()->modify('+1 day'), null, 'u1', self::now());
        $this->assertSame(PageStatus::Scheduled, $scheduled->status);

        $published = $scheduled->publish('v2', null, 'u1', self::now());
        $this->assertSame(PageStatus::Published, $published->status);
        $this->assertSame('v2', $published->publishedVersionId);
        $this->assertNull($published->scheduledVersionId);
        $this->assertNull($published->publishAt);
        $this->assertTrue($published->wasEverPublished());
    }

    #[Test]
    public function programar_una_pagina_publicada_la_deja_visible_con_su_version_actual(): void
    {
        $published = self::page()->publish('v1', null, 'u1', self::now());
        $rescheduled = $published->schedule('v2', self::now()->modify('+1 day'), null, 'u1', self::now());

        $this->assertSame(PageStatus::Published, $rescheduled->status);
        $this->assertSame('v1', $rescheduled->publishedVersionId);
        $this->assertSame('v2', $rescheduled->scheduledVersionId);
    }

    #[Test]
    public function despublicar_y_archivar(): void
    {
        $published = self::page()->publish('v1', self::now()->modify('+5 days'), 'u1', self::now());
        $draft = $published->unpublish('u1', self::now());

        $this->assertSame(PageStatus::Draft, $draft->status);
        $this->assertNull($draft->publishedVersionId);
        $this->assertNull($draft->unpublishAt);
        $this->assertTrue($draft->wasEverPublished());

        $archived = $published->archive('u1', self::now());
        $this->assertTrue($archived->isArchived());
        $this->assertNotNull($archived->deletedAt);
    }
}
