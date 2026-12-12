<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Ally;

use App\Domain\Ally\AllyApplication;
use App\Domain\Ally\AllyApplicationDraft;
use App\Domain\Ally\AllyDocumentType;
use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\AllyType;
use App\Domain\Ally\DishCategory;
use App\Domain\Ally\ExternalContractingConsequence;
use App\Domain\Ally\ExternalContractingPolicy;
use App\Domain\Ally\MexicanIds;
use App\Domain\Ally\PublishCandidate;
use App\Domain\Ally\PublishIssue;
use App\Domain\Ally\PublishReadiness;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Locale;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AllyTest extends TestCase
{
    private BusinessRules $rules;

    protected function setUp(): void
    {
        $this->rules = BusinessRules::defaults();
    }

    private static function words(int $n): string
    {
        return implode(' ', array_map(static fn (int $i): string => "palabra{$i}", range(0, $n - 1)));
    }

    // ---- CLABE ----

    #[Test]
    public function clabe_acepta_una_clabe_con_digito_verificador_correcto(): void
    {
        $this->assertTrue(MexicanIds::parseClabe('002010077777777771')->isOk());
        $this->assertSame('002010077777777771', MexicanIds::parseClabe('0020 1007 7777 7777 71')->unwrap());
        $this->assertSame('002010077777777771', MexicanIds::parseClabe('0020-1007-7777-7777-71')->unwrap());
    }

    #[Test]
    public function clabe_rechaza_digito_verificador_incorrecto_longitud_y_caracteres_invalidos(): void
    {
        $wrongCheckDigit = MexicanIds::parseClabe('002010077777777772');
        $this->assertTrue($wrongCheckDigit->isErr());
        $this->assertSame(ErrorCode::InvalidClabe, $wrongCheckDigit->error()->errorCode);
        $this->assertSame('El dígito verificador de la CLABE no coincide', $wrongCheckDigit->error()->getMessage());

        $tooShort = MexicanIds::parseClabe('00201007777777777');
        $this->assertTrue($tooShort->isErr());
        $this->assertSame('La CLABE debe tener 18 dígitos', $tooShort->error()->getMessage());

        $this->assertTrue(MexicanIds::parseClabe('00201007777777777A')->isErr());
        // Los dígitos que no son ASCII (p. ej. árabe-índicos) no valen
        $this->assertTrue(MexicanIds::parseClabe("00201007777777777\u{0661}")->isErr());
        // Como en el TS, todo espacio en blanco (incluido un salto de línea final) se descarta antes de validar
        $this->assertSame('002010077777777771', MexicanIds::parseClabe("002010077777777771\n")->unwrap());
    }

    // ---- CURP y RFC ----

    #[Test]
    public function curp_y_rfc_validan_formatos_correctos(): void
    {
        $this->assertSame('HEGG560427MVZRRL04', MexicanIds::parseCurp('hegg560427mvzrrl04')->unwrap());
        $this->assertTrue(MexicanIds::parseCurp('  HEGG560427MVZRRL04 ')->isOk());
        $this->assertTrue(MexicanIds::parseRfc('GODE561231GR8')->isOk()); // persona física
        $this->assertTrue(MexicanIds::parseRfc('ABC680524P76')->isOk()); // persona moral
        $this->assertSame('ABC680524P76', MexicanIds::parseRfc(' abc680524p76 ')->unwrap());
        $this->assertTrue(MexicanIds::parseRfc('ÑAB680524P76')->isOk());
        $this->assertSame('ÑAB680524P76', MexicanIds::parseRfc('ñab680524p76')->unwrap());
    }

    #[Test]
    public function curp_y_rfc_rechazan_formatos_incorrectos(): void
    {
        $this->assertTrue(MexicanIds::parseCurp('HEGG560427MVZRRL0')->isErr());
        $this->assertTrue(MexicanIds::parseCurp('HEGG561327MVZRRL04')->isErr()); // mes 13
        $this->assertTrue(MexicanIds::parseRfc('GODE561331GR8')->isErr()); // mes 13
        $this->assertTrue(MexicanIds::parseRfc('12345')->isErr());
        $this->assertSame(ErrorCode::InvalidCurp, MexicanIds::parseCurp('x')->error()->errorCode);
        $this->assertSame(ErrorCode::InvalidRfc, MexicanIds::parseRfc('x')->error()->errorCode);
    }

    // ---- estatus del aliado ----

    #[Test]
    public function solo_un_aliado_aprobado_es_reservable(): void
    {
        $this->assertTrue(AllyStatus::Approved->isBookable());
        foreach ([AllyStatus::Pending, AllyStatus::Rejected, AllyStatus::Hidden, AllyStatus::Removed] as $status) {
            $this->assertFalse($status->isBookable());
        }
    }

    #[Test]
    public function permite_el_flujo_de_aprobacion_y_oculta_da_de_baja(): void
    {
        $this->assertTrue(AllyStatus::Pending->transitionTo(AllyStatus::Approved)->isOk());
        $this->assertTrue(AllyStatus::Approved->transitionTo(AllyStatus::Hidden)->isOk());
        $this->assertTrue(AllyStatus::Hidden->transitionTo(AllyStatus::Approved)->isOk());
        $this->assertTrue(AllyStatus::Approved->transitionTo(AllyStatus::Removed)->isOk());
        $this->assertTrue(AllyStatus::Rejected->transitionTo(AllyStatus::Pending)->isOk());
        $this->assertSame(AllyStatus::Approved, AllyStatus::Pending->transitionTo(AllyStatus::Approved)->unwrap());
    }

    #[Test]
    public function rechaza_saltos_invalidos_y_la_baja_es_definitiva(): void
    {
        $this->assertTrue(AllyStatus::Pending->transitionTo(AllyStatus::Hidden)->isErr());

        $removed = AllyStatus::Removed->transitionTo(AllyStatus::Approved);
        $this->assertTrue($removed->isErr());
        $this->assertSame(ErrorCode::InvalidTransition, $removed->error()->errorCode);
        $this->assertSame('Un aliado removed no puede pasar a approved', $removed->error()->getMessage());
        $this->assertSame(['from' => 'removed', 'to' => 'approved'], $removed->error()->details);
        $this->assertSame([], AllyStatus::Removed->transitions());
    }

    // ---- solicitud de alta ----

    #[Test]
    public function solicitud_de_alta_exige_al_menos_2_anios_de_experiencia_y_todos_los_documentos(): void
    {
        $complete = new AllyApplicationDraft(2, AllyDocumentType::cases());
        $this->assertTrue(AllyApplication::validate($complete, $this->rules)->isOk());

        $lowExperience = AllyApplication::validate(new AllyApplicationDraft(1, AllyDocumentType::cases()), $this->rules);
        $this->assertTrue($lowExperience->isErr());
        $this->assertSame(ErrorCode::ExperienceBelowMinimum, $lowExperience->error()->errorCode);
        $this->assertSame('Se requieren al menos 2 años de experiencia', $lowExperience->error()->getMessage());

        $missing = AllyApplication::validate(
            new AllyApplicationDraft(2, [AllyDocumentType::Ine, AllyDocumentType::Cv]),
            $this->rules,
        );
        $this->assertTrue($missing->isErr());
        $this->assertSame(ErrorCode::AllyApplicationInvalid, $missing->error()->errorCode);
        $this->assertSame(['missing' => ['proof_of_address', 'professional_photo', 'tax_certificate']], $missing->error()->details);
    }

    // ---- perfil publicable ----

    private function ready(): PublishCandidate
    {
        return new PublishCandidate(
            bio: self::words(100),
            galleryPhotoCount: 3,
            activePackageCount: 3,
            zoneCount: 2,
            hasPayoutAccount: true,
            availabilityWindowCount: 2,
        );
    }

    private function with(PublishCandidate $base, string $property, mixed $value): PublishCandidate
    {
        $values = get_object_vars($base);
        $values[$property] = $value;

        return new PublishCandidate(...$values);
    }

    #[Test]
    public function perfil_publicable_no_tiene_pendientes_cuando_cumple_todo(): void
    {
        $this->assertSame([], PublishReadiness::evaluate($this->ready(), $this->rules));
    }

    #[Test]
    public function perfil_publicable_lista_todos_los_pendientes_juntos(): void
    {
        $issues = PublishReadiness::evaluate(
            new PublishCandidate(
                bio: self::words(10),
                galleryPhotoCount: 1,
                activePackageCount: 2,
                zoneCount: 0,
                hasPayoutAccount: false,
                availabilityWindowCount: 0,
            ),
            $this->rules,
        );

        $this->assertSame([
            PublishIssue::BioTooShort,
            PublishIssue::MissingGalleryPhotos,
            PublishIssue::PackageCountOutOfRange,
            PublishIssue::NoZones,
            PublishIssue::NoPayoutAccount,
            PublishIssue::NoAvailability,
        ], $issues);
        $this->assertSame(
            ['bio_too_short', 'missing_gallery_photos', 'package_count_out_of_range', 'no_zones', 'no_payout_account', 'no_availability'],
            array_map(static fn (PublishIssue $i): string => $i->value, $issues),
        );
    }

    #[Test]
    public function perfil_publicable_la_biografia_admite_de_80_a_120_palabras(): void
    {
        $ready = $this->ready();

        $this->assertSame([], PublishReadiness::evaluate($this->with($ready, 'bio', self::words(80)), $this->rules));
        $this->assertSame([], PublishReadiness::evaluate($this->with($ready, 'bio', self::words(120)), $this->rules));
        $this->assertContains(PublishIssue::BioTooLong, PublishReadiness::evaluate($this->with($ready, 'bio', self::words(121)), $this->rules));
        $this->assertContains(PublishIssue::BioTooShort, PublishReadiness::evaluate($this->with($ready, 'bio', self::words(79)), $this->rules));
        $this->assertSame(3, PublishReadiness::countWords("  uno   dos\ntres "));
        $this->assertSame(0, PublishReadiness::countWords(''));
        $this->assertSame(2, PublishReadiness::countWords("uno\u{00A0}dos"));
    }

    #[Test]
    public function perfil_publicable_de_3_a_4_paquetes_activos(): void
    {
        $ready = $this->ready();

        $this->assertSame([], PublishReadiness::evaluate($this->with($ready, 'activePackageCount', 4), $this->rules));
        $this->assertSame(
            [PublishIssue::PackageCountOutOfRange],
            PublishReadiness::evaluate($this->with($ready, 'activePackageCount', 5), $this->rules),
        );
    }

    // ---- contratación por fuera ----

    #[Test]
    public function contratacion_por_fuera_primera_falta_aviso_segunda_baja_de_la_comunidad(): void
    {
        $this->assertSame(ExternalContractingConsequence::Warn, ExternalContractingPolicy::consequence(0, $this->rules));
        $this->assertSame(ExternalContractingConsequence::Remove, ExternalContractingPolicy::consequence(1, $this->rules));
        $this->assertSame(ExternalContractingConsequence::Remove, ExternalContractingPolicy::consequence(2, $this->rules));
    }

    // ---- URLs por tipo de aliado ----

    #[Test]
    public function urls_usa_el_segmento_de_cada_idioma_y_resuelve_ambos(): void
    {
        $this->assertSame('mixologo', AllyType::Mixologist->urlSegment(Locale::Es));
        $this->assertSame('mixologist', AllyType::Mixologist->urlSegment(Locale::En));
        $this->assertSame(AllyType::Mixologist, AllyType::fromUrlSegment('mixologo'));
        $this->assertSame(AllyType::Mixologist, AllyType::fromUrlSegment('Mixologist'));
        $this->assertSame(AllyType::Sommelier, AllyType::fromUrlSegment('sommelier'));
        $this->assertSame(AllyType::Chef, AllyType::fromUrlSegment('CHEF'));
        $this->assertNull(AllyType::fromUrlSegment('plomero'));
    }

    #[Test]
    public function los_conjuntos_cerrados_conservan_los_valores_del_sistema_anterior(): void
    {
        $values = static fn (array $cases): array => array_map(static fn ($case): string => $case->value, $cases);

        $this->assertSame(['chef', 'mixologist', 'sommelier'], $values(AllyType::cases()));
        $this->assertSame(['starter', 'main', 'dessert', 'drink', 'wine'], $values(DishCategory::cases()));
        $this->assertSame(['pending', 'approved', 'rejected', 'hidden', 'removed'], $values(AllyStatus::cases()));
        $this->assertSame(['ine', 'proof_of_address', 'cv', 'professional_photo', 'tax_certificate'], $values(AllyDocumentType::cases()));
        $this->assertTrue(AllyType::isValid('chef'));
        $this->assertFalse(AllyType::isValid('plomero'));
        $this->assertFalse(AllyType::isValid(null));
    }
}
