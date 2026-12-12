<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Pricing;

use App\Domain\Ally\AllyType;
use App\Domain\Pricing\GuidelineVerdict;
use App\Domain\Pricing\PriceGuideline;
use App\Domain\Pricing\PriceTier;
use App\Domain\Pricing\PriceTiers;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Domain\Support\DomainBuilders as B;

final class PriceTiersTest extends TestCase
{
    private BusinessRules $rules;

    /** @var list<PriceTier> */
    private array $tiers;

    protected function setUp(): void
    {
        $this->rules = BusinessRules::defaults();
        $this->tiers = [self::tier(2, 4, 1500), self::tier(5, 8, 1300), self::tier(9, 12, 1100)];
    }

    private static function tier(int $minGuests, int $maxGuests, int|float $pesos): PriceTier
    {
        return new PriceTier($minGuests, $maxGuests, Money::pesos($pesos));
    }

    // ---- validate ----

    #[Test]
    public function validate_acepta_escalones_contiguos_que_cubren_todo_el_rango(): void
    {
        $this->assertTrue(PriceTiers::validate($this->tiers, 2, 12)->isOk());
    }

    #[Test]
    public function validate_acepta_escalones_desordenados_y_los_devuelve_ordenados(): void
    {
        $result = PriceTiers::validate([$this->tiers[2], $this->tiers[0], $this->tiers[1]], 2, 12)->unwrap();

        $this->assertSame([2, 5, 9], array_map(static fn (PriceTier $t): int => $t->minGuests, $result));
    }

    #[Test]
    public function validate_rechaza_lista_vacia(): void
    {
        $result = PriceTiers::validate([], 2, 12);

        $this->assertTrue($result->isErr());
        $this->assertSame(ErrorCode::PriceTiersInvalid, $result->error()->errorCode);
    }

    #[Test]
    public function validate_rechaza_escalones_traslapados(): void
    {
        $result = PriceTiers::validate([self::tier(2, 5, 1500), self::tier(5, 12, 1300)], 2, 12);

        $this->assertTrue($result->isErr());
        $this->assertSame('Los escalones de precio se traslapan', $result->error()->getMessage());
    }

    #[Test]
    public function validate_rechaza_huecos_entre_escalones(): void
    {
        $result = PriceTiers::validate([self::tier(2, 4, 1500), self::tier(6, 12, 1300)], 2, 12);

        $this->assertTrue($result->isErr());
        $this->assertSame('Hay un hueco entre escalones de precio', $result->error()->getMessage());
    }

    #[Test]
    public function validate_rechaza_si_no_cubre_todo_el_rango_de_comensales_del_paquete(): void
    {
        $this->assertTrue(PriceTiers::validate([self::tier(2, 8, 1500)], 2, 12)->isErr());
        $this->assertTrue(PriceTiers::validate([self::tier(4, 12, 1500)], 2, 12)->isErr());
    }

    #[Test]
    public function validate_rechaza_precios_no_positivos_y_rangos_invertidos(): void
    {
        $this->assertTrue(PriceTiers::validate([self::tier(2, 12, 0)], 2, 12)->isErr());
        $this->assertTrue(PriceTiers::validate([self::tier(8, 2, 100)], 2, 12)->isErr());
    }

    // ---- pricePerPersonFor ----

    /**
     * @return array<string, array{int, int}>
     */
    public static function guestsAndPrices(): array
    {
        return [
            '2 invitados' => [2, 1500],
            '4 invitados' => [4, 1500],
            '5 invitados' => [5, 1300],
            '8 invitados' => [8, 1300],
            '9 invitados' => [9, 1100],
            '12 invitados' => [12, 1100],
        ];
    }

    #[Test]
    #[DataProvider('guestsAndPrices')]
    public function price_per_person_for_cobra_el_precio_del_escalon(int $guests, int $expected): void
    {
        $this->assertTrue(PriceTiers::pricePerPersonFor($this->tiers, $guests)->unwrap()->equals(Money::pesos($expected)));
    }

    #[Test]
    public function price_per_person_for_falla_fuera_de_los_escalones(): void
    {
        $result = PriceTiers::pricePerPersonFor($this->tiers, 1);

        $this->assertTrue($result->isErr());
        $this->assertSame(ErrorCode::PriceTierNotFound, $result->error()->errorCode);
        $this->assertTrue(PriceTiers::pricePerPersonFor($this->tiers, 13)->isErr());
    }

    // ---- quote ----

    #[Test]
    public function quote_multiplica_precio_por_persona_por_invitados_y_descuenta_el_18_al_aliado(): void
    {
        $quote = PriceTiers::quote($this->tiers, 6, $this->rules)->unwrap();

        $this->assertSame(130_000, $quote->pricePerPerson->cents);
        $this->assertSame(780_000, $quote->total->cents); // 6 × $1,300
        $this->assertSame(140_400, $quote->commission->cents); // 18% = $1,404
        $this->assertSame(639_600, $quote->allyPayout->cents); // $6,396
        $this->assertSame(6, $quote->guests);
    }

    #[Test]
    public function quote_el_escalon_cambia_el_precio_unitario_al_cambiar_los_invitados(): void
    {
        $four = PriceTiers::quote($this->tiers, 4, $this->rules)->unwrap();
        $five = PriceTiers::quote($this->tiers, 5, $this->rules)->unwrap();

        $this->assertSame(150_000, $four->pricePerPerson->cents);
        $this->assertSame(130_000, $five->pricePerPerson->cents);
    }

    #[Test]
    public function quote_el_comensal_paga_el_precio_publicado_la_comision_sale_del_aliado_no_suma_al_total(): void
    {
        $quote = PriceTiers::quote($this->tiers, 4, $this->rules)->unwrap();

        $this->assertTrue($quote->total->equals($quote->pricePerPerson->times(4)));
        $this->assertTrue($quote->commission->add($quote->allyPayout)->equals($quote->total));
    }

    #[Test]
    public function quote_rechaza_invitados_invalidos(): void
    {
        $this->assertTrue(PriceTiers::quote($this->tiers, 0, $this->rules)->isErr());
        // 2.5 invitados: un número no entero llega como float desde JSON y debe dar el error de negocio
        $fractional = PriceTiers::quote($this->tiers, 2.5, $this->rules);
        $this->assertTrue($fractional->isErr());
        $this->assertSame(ErrorCode::GuestsOutOfRange, $fractional->error()->errorCode);
        $this->assertSame(ErrorCode::PriceTierNotFound, PriceTiers::quote($this->tiers, 20, $this->rules)->error()->errorCode);
        // Un float entero (4.0) es válido, como Number.isInteger(4) en el TS
        $this->assertSame(4, PriceTiers::quote($this->tiers, 4.0, $this->rules)->unwrap()->guests);
    }

    #[Test]
    public function quote_respeta_una_comision_configurada_distinta(): void
    {
        $quote = PriceTiers::quote($this->tiers, 4, BusinessRules::create(commissionBps: 1500))->unwrap();

        $this->assertSame(90_000, $quote->commission->cents);
    }

    #[Test]
    public function propiedad_comision_mas_pago_al_aliado_es_igual_al_total_sin_perder_centavos(): void
    {
        $random = B::seededRandom(7);
        for ($i = 0; $i < 1000; $i++) {
            $total = Money::fromCents(1 + (int) floor($random() * 20_000_000));
            $split = PriceTiers::splitCommission($total, $this->rules->commissionBps);

            $this->assertTrue($split->commission->add($split->allyPayout)->equals($total));
            $this->assertFalse($split->commission->isNegative());
            $this->assertFalse($split->allyPayout->isNegative());
        }
    }

    // ---- priceRangeOf ----

    #[Test]
    public function price_range_of_toma_el_precio_mas_bajo_y_el_mas_alto_de_los_paquetes_del_aliado(): void
    {
        $range = PriceTiers::priceRangeOf([
            [self::tier(2, 4, 900), self::tier(5, 8, 800)],
            [self::tier(2, 8, 2100)],
        ]);

        $this->assertSame(80_000, $range?->from->cents);
        $this->assertSame(210_000, $range?->to->cents);
    }

    #[Test]
    public function price_range_of_acepta_objetos_con_una_propiedad_tiers(): void
    {
        $range = PriceTiers::priceRangeOf([
            (object) ['tiers' => [self::tier(2, 4, 900)]],
            (object) ['tiers' => [self::tier(2, 8, 2100)]],
        ]);

        $this->assertSame(90_000, $range?->from->cents);
        $this->assertSame(210_000, $range?->to->cents);
    }

    #[Test]
    public function price_range_of_devuelve_null_si_no_hay_precios(): void
    {
        $this->assertNull(PriceTiers::priceRangeOf([]));
        $this->assertNull(PriceTiers::priceRangeOf([[]]));
    }

    // ---- guía de precios ----

    #[Test]
    public function la_guia_de_precios_compara_sin_bloquear_nada(): void
    {
        $guideline = new PriceGuideline(AllyType::Chef, 'dinner', Money::pesos(800), Money::pesos(1500));

        $this->assertSame(GuidelineVerdict::Below, $guideline->compare(Money::pesos(799.99)));
        $this->assertSame(GuidelineVerdict::Within, $guideline->compare(Money::pesos(800)));
        $this->assertSame(GuidelineVerdict::Within, $guideline->compare(Money::pesos(1500)));
        $this->assertSame(GuidelineVerdict::Above, $guideline->compare(Money::pesos(1500.01)));
    }
}
