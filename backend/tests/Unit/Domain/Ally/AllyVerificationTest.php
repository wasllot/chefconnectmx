<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Ally;

use App\Domain\Ally\AllyDocumentType as Doc;
use App\Domain\Ally\AllyVerification;
use App\Domain\Ally\VerificationCheck as Check;
use App\Domain\Ally\VerificationEvidence;
use App\Domain\Rules\BusinessRules;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Qué se puede afirmar de la verificación de un aliado (P-02): cada punto solo con evidencia guardada. */
final class AllyVerificationTest extends TestCase
{
    /** @param  list<Doc>  $documents */
    private static function evidence(
        array $documents = [Doc::Ine, Doc::ProofOfAddress, Doc::Cv, Doc::ProfessionalPhoto, Doc::TaxCertificate],
        bool $curp = true,
        bool $rfc = true,
        bool $clabe = true,
        int $years = 5,
    ): VerificationEvidence {
        return new VerificationEvidence($documents, $curp, $rfc, $clabe, $years);
    }

    #[Test]
    public function un_alta_completa_respalda_los_cinco_puntos_en_orden(): void
    {
        $this->assertSame(
            [Check::Identity, Check::Address, Check::TaxIds, Check::Experience, Check::PayoutAccount],
            AllyVerification::passedChecks(self::evidence(), BusinessRules::defaults()),
        );
    }

    #[Test]
    public function sin_evidencia_no_se_afirma_nada(): void
    {
        $this->assertSame(
            [],
            AllyVerification::passedChecks(self::evidence([], false, false, false, 0), BusinessRules::defaults()),
        );
    }

    #[Test]
    public function cada_punto_depende_solo_de_su_evidencia(): void
    {
        $rules = BusinessRules::defaults();

        $this->assertNotContains(Check::Identity, AllyVerification::passedChecks(self::evidence([Doc::ProofOfAddress, Doc::Cv, Doc::TaxCertificate]), $rules));
        $this->assertNotContains(Check::Address, AllyVerification::passedChecks(self::evidence([Doc::Ine, Doc::Cv, Doc::TaxCertificate]), $rules));
        // CURP y RFC: los dos datos y la constancia fiscal.
        $this->assertNotContains(Check::TaxIds, AllyVerification::passedChecks(self::evidence(rfc: false), $rules));
        $this->assertNotContains(Check::TaxIds, AllyVerification::passedChecks(self::evidence(curp: false), $rules));
        $this->assertNotContains(Check::TaxIds, AllyVerification::passedChecks(self::evidence([Doc::Ine, Doc::ProofOfAddress, Doc::Cv]), $rules));
        // Experiencia: el mínimo de las reglas y el CV que lo respalda.
        $this->assertNotContains(Check::Experience, AllyVerification::passedChecks(self::evidence(years: 1), $rules));
        $this->assertNotContains(Check::Experience, AllyVerification::passedChecks(self::evidence([Doc::Ine, Doc::ProofOfAddress, Doc::TaxCertificate]), $rules));
        $this->assertNotContains(Check::PayoutAccount, AllyVerification::passedChecks(self::evidence(clabe: false), $rules));
    }

    #[Test]
    public function la_experiencia_minima_sale_de_las_reglas(): void
    {
        $stricter = BusinessRules::fromOverrides(['ally' => ['minExperienceYears' => 6]]);

        $this->assertFalse(AllyVerification::passes(Check::Experience, self::evidence(years: 5), $stricter));
        $this->assertTrue(AllyVerification::passes(Check::Experience, self::evidence(years: 6), $stricter));
        $this->assertTrue(AllyVerification::passes(Check::Experience, self::evidence(years: 2), BusinessRules::defaults()));
    }
}
