<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog;

use App\Domain\Booking\BookingSelection;
use App\Domain\Catalog\Course;
use App\Domain\Catalog\CourseMode;
use App\Domain\Catalog\MenuPackage;
use App\Domain\Catalog\MenuPackageValidator;
use App\Domain\Pricing\PriceTier;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Domain\Support\DomainBuilders as B;

final class MenuPackageValidatorTest extends TestCase
{
    private static function dish(int $n): string
    {
        return "dish-{$n}";
    }

    private static function courseId(int $n): string
    {
        return "course-{$n}";
    }

    private static function text(string $value): LocalizedText
    {
        return new LocalizedText($value, $value);
    }

    private static function starters(): Course
    {
        return new Course(self::courseId(1), 1, self::text('Entrada'), CourseMode::AllIncluded, null, [self::dish(1)]);
    }

    private static function desserts(?int $chooseCount = 1): Course
    {
        return new Course(
            self::courseId(3),
            3,
            self::text('Postre'),
            CourseMode::ChooseN,
            $chooseCount,
            [self::dish(7), self::dish(8), self::dish(9)],
        );
    }

    /**
     * @param  array<string, mixed>  $overrides  Nombres de propiedad de `MenuPackage`.
     */
    private static function aPackage(array $overrides = []): MenuPackage
    {
        $values = [
            'id' => B::PACKAGE,
            'allyId' => B::ALLY,
            'name' => self::text('Paquete VIP'),
            'description' => self::text('Entrada, plato fuerte y postre'),
            'durationMinutes' => 180,
            'minGuests' => 2,
            'maxGuests' => 10,
            'courses' => [self::starters(), self::desserts()],
            'tiers' => [new PriceTier(2, 10, Money::pesos(1800))],
            'active' => true,
            ...$overrides,
        ];

        return new MenuPackage(...$values);
    }

    private static function selection(int $course, int $dish): BookingSelection
    {
        return new BookingSelection(self::courseId($course), self::dish($dish));
    }

    // ---- validate ----

    #[Test]
    public function validate_acepta_un_paquete_completo(): void
    {
        $this->assertTrue(MenuPackageValidator::validate(self::aPackage())->isOk());
        $this->assertSame(B::PACKAGE, MenuPackageValidator::validate(self::aPackage())->unwrap()->id);
    }

    #[Test]
    public function validate_exige_al_menos_un_tiempo_y_platillos_en_cada_uno(): void
    {
        $this->assertTrue(MenuPackageValidator::validate(self::aPackage(['courses' => []]))->isErr());

        $noOptions = new Course(self::courseId(1), 1, self::text('Entrada'), CourseMode::AllIncluded, null, []);
        $result = MenuPackageValidator::validate(self::aPackage(['courses' => [$noOptions]]));
        $this->assertTrue($result->isErr());
        $this->assertSame(ErrorCode::PackageInvalid, $result->error()->errorCode);
        $this->assertSame(['course' => 'course-1'], $result->error()->details);
    }

    #[Test]
    public function validate_en_elige_n_n_debe_estar_entre_1_y_el_numero_de_opciones(): void
    {
        $this->assertTrue(MenuPackageValidator::validate(self::aPackage(['courses' => [self::desserts(0)]]))->isErr());
        $this->assertTrue(MenuPackageValidator::validate(self::aPackage(['courses' => [self::desserts(4)]]))->isErr());
        $this->assertTrue(MenuPackageValidator::validate(self::aPackage(['courses' => [self::desserts(null)]]))->isErr());
        $this->assertTrue(MenuPackageValidator::validate(self::aPackage(['courses' => [self::desserts(3)]]))->isOk());
    }

    #[Test]
    public function validate_exige_escalones_de_precio_que_cubran_el_rango_de_comensales(): void
    {
        $tiers = [new PriceTier(2, 6, Money::pesos(1800))];

        $result = MenuPackageValidator::validate(self::aPackage(['tiers' => $tiers]));

        $this->assertTrue($result->isErr());
        $this->assertSame(ErrorCode::PriceTiersInvalid, $result->error()->errorCode);
    }

    #[Test]
    public function validate_rechaza_duracion_y_rango_de_comensales_invalidos(): void
    {
        $this->assertTrue(MenuPackageValidator::validate(self::aPackage(['durationMinutes' => 0]))->isErr());
        $this->assertTrue(MenuPackageValidator::validate(self::aPackage(['minGuests' => 8, 'maxGuests' => 4]))->isErr());
        $this->assertSame(
            'La duración debe ser positiva',
            MenuPackageValidator::validate(self::aPackage(['durationMinutes' => -5]))->error()->getMessage(),
        );
    }

    // ---- validateCount ----

    /**
     * @return array<string, array{int, bool}>
     */
    public static function packageCounts(): array
    {
        return [
            '2 paquetes activos' => [2, false],
            '3 paquetes activos' => [3, true],
            '4 paquetes activos' => [4, true],
            '5 paquetes activos' => [5, false],
        ];
    }

    #[Test]
    #[DataProvider('packageCounts')]
    public function validate_count_exige_de_3_a_4_paquetes_activos(int $count, bool $valid): void
    {
        $result = MenuPackageValidator::validateCount($count, BusinessRules::defaults());

        $this->assertSame($valid, $result->isOk());
        if (! $valid) {
            $this->assertSame(ErrorCode::PackageCountOutOfRange, $result->error()->errorCode);
            $this->assertSame('Se requieren de 3 a 4 paquetes', $result->error()->getMessage());
            $this->assertSame(['activePackages' => $count, 'min' => 3, 'max' => 4], $result->error()->details);
        }
    }

    // ---- validateSelections ----

    #[Test]
    public function validate_selections_acepta_exactamente_n_platillos_validos_en_cada_tiempo_elige_n(): void
    {
        $result = MenuPackageValidator::validateSelections(self::aPackage(), [self::selection(3, 8)]);

        $this->assertTrue($result->isOk());
        $this->assertCount(1, $result->unwrap());
    }

    #[Test]
    public function validate_selections_exige_completar_todos_los_tiempos_elige_n(): void
    {
        $result = MenuPackageValidator::validateSelections(self::aPackage(), []);

        $this->assertTrue($result->isErr());
        $this->assertSame(ErrorCode::SelectionInvalid, $result->error()->errorCode);
        $this->assertSame('Debes elegir 1 platillo(s) en este tiempo', $result->error()->getMessage());
        $this->assertSame(['course' => 'course-3', 'expected' => 1, 'received' => 0], $result->error()->details);
    }

    #[Test]
    public function validate_selections_rechaza_mas_platillos_de_los_permitidos(): void
    {
        $result = MenuPackageValidator::validateSelections(self::aPackage(), [self::selection(3, 7), self::selection(3, 8)]);

        $this->assertTrue($result->isErr());
    }

    #[Test]
    public function validate_selections_rechaza_platillos_repetidos_o_ajenos_al_tiempo(): void
    {
        $this->assertTrue(MenuPackageValidator::validateSelections(self::aPackage(), [self::selection(3, 99)])->isErr());

        $twoChoose = self::aPackage(['courses' => [self::desserts(2)]]);
        $repeated = [self::selection(3, 7), self::selection(3, 7)];
        $this->assertTrue(MenuPackageValidator::validateSelections($twoChoose, $repeated)->isErr());
    }

    #[Test]
    public function validate_selections_rechaza_selecciones_sobre_tiempos_todo_incluido_o_inexistentes(): void
    {
        $extra = [self::selection(3, 7), self::selection(1, 1)];
        $this->assertTrue(MenuPackageValidator::validateSelections(self::aPackage(), $extra)->isErr());
        $this->assertTrue(MenuPackageValidator::validateSelections(self::aPackage(), [self::selection(42, 7)])->isErr());
    }

    // ---- validateGuestCount ----

    #[Test]
    public function validate_guest_count_respeta_el_minimo_y_maximo_del_paquete(): void
    {
        $package = self::aPackage();

        $this->assertTrue(MenuPackageValidator::validateGuestCount($package, 1)->isErr());
        $this->assertTrue(MenuPackageValidator::validateGuestCount($package, 2)->isOk());
        $this->assertTrue(MenuPackageValidator::validateGuestCount($package, 10)->isOk());
        $this->assertTrue(MenuPackageValidator::validateGuestCount($package, 11)->isErr());
        // 4.5 comensales: llega como float desde JSON y debe dar el error de negocio, no un TypeError
        $fractional = MenuPackageValidator::validateGuestCount($package, 4.5);
        $this->assertTrue($fractional->isErr());
        $this->assertSame(ErrorCode::GuestsOutOfRange, $fractional->error()->errorCode);
        $this->assertSame(['guests' => 4.5, 'min' => 2, 'max' => 10], $fractional->error()->details);
        // 4.0 es un entero válido (Number.isInteger(4))
        $this->assertSame(4, MenuPackageValidator::validateGuestCount($package, 4.0)->unwrap());
    }
}
