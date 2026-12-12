<?php

declare(strict_types=1);

namespace Tests\Integration\Studio;

use App\Application\Actor;
use App\Application\Ports\AllyStudioRepository;
use App\Application\Ports\StudioTier;
use App\Application\Ports\StudioView;
use App\Application\Uploads\UploadedFile;
use App\Application\UseCases\Studio\AddGalleryPhoto;
use App\Application\UseCases\Studio\AddGalleryPhotoInput;
use App\Application\UseCases\Studio\PackageCourseInput;
use App\Application\UseCases\Studio\SaveDish;
use App\Application\UseCases\Studio\SaveDishInput;
use App\Application\UseCases\Studio\SavePackage;
use App\Application\UseCases\Studio\SavePackageInput;
use App\Application\UseCases\Studio\SetPayoutAccount;
use App\Application\UseCases\Studio\SetPayoutAccountInput;
use App\Application\UseCases\Studio\UpdateAllyProfile;
use App\Application\UseCases\Studio\UpdateAllyProfileInput;
use App\Domain\Ally\DishCategory;
use App\Domain\Catalog\CourseMode;
use App\Domain\Shared\Locale;
use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\Result;
use Illuminate\Support\Facades\DB;
use Tests\IntegrationTestCase;
use Tests\Support\Fakes\ExternalFakes;
use Tests\Support\World;

/**
 * Base de las pruebas del panel del aliado (equivale a la preparación de `tests/integration/ally-studio.test.ts`): el escenario
 * base con Diego (el segundo aliado) como "aliado nuevo" — aprobado pero sin publicar y sin paquetes —, MySQL real y los dobles
 * de lo externo (almacenamiento en memoria y traductor que antepone `[en] `).
 */
abstract class StudioTestCase extends IntegrationTestCase
{
    /** Firma real de un PNG y de un PDF (lo que verifica `UploadValidator`). */
    protected const PNG = "\x89PNG\r\n\x1a\n";

    protected const PDF = '%PDF-';

    protected const CLABE = '002010077777777771';

    protected World $world;

    protected ExternalFakes $fakes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakes = ExternalFakes::bind($this->app);
        $this->world = $this->seedWorld();
        // Diego (el segundo aliado del escenario) es el "aliado nuevo": aprobado pero sin publicar y sin paquetes.
        DB::table('ally_profiles')->where('id', $this->world->otherAllyId)->update(['published_at' => null]);
    }

    protected function actor(): Actor
    {
        return $this->world->actors['otherAlly'];
    }

    /** El panel de Diego (o del usuario dado) tal como lo guarda la base. */
    protected function studio(?string $userId = null): StudioView
    {
        $view = $this->app->make(AllyStudioRepository::class)->getByUserId($userId ?? $this->world->otherAllyUserId);
        $this->assertNotNull($view);

        return $view;
    }

    /**
     * `'ok'` o el código de error del resultado.
     *
     * @param  Result<mixed>  $result
     */
    protected static function code(Result $result): string
    {
        return $result->isOk() ? 'ok' : $result->error()->errorCode->value;
    }

    protected static function es(string $value): LocalizedText
    {
        return new LocalizedText($value, '');
    }

    protected static function words(int $count): string
    {
        return implode(' ', array_map(static fn (int $i): string => "palabra{$i}", range(0, $count - 1)));
    }

    protected static function photo(string $name = 'foto.png'): UploadedFile
    {
        return new UploadedFile($name, 'image/png', self::PNG);
    }

    /** @param  array<string, mixed>  $overrides  Nombres de propiedad de `UpdateAllyProfileInput`. */
    protected function profileInput(array $overrides = []): UpdateAllyProfileInput
    {
        return new UpdateAllyProfileInput(...[
            'actor' => $this->actor(),
            'sourceLocale' => Locale::Es,
            'headline' => self::es('Coctelería de autor'),
            'bio' => self::es(self::words(90)),
            'languages' => ['Español', 'English'],
            'transport' => 'Auto propio',
            'certifications' => null,
            'specialConditions' => null,
            'maxEventsPerWeek' => 3,
            'zoneIds' => [$this->world->zoneId],
            'cuisineIds' => [],
            ...$overrides,
        ]);
    }

    protected function saveDish(string $name, DishCategory $category = DishCategory::Main): string
    {
        $result = $this->app->make(SaveDish::class)->execute(new SaveDishInput(
            actor: $this->actor(),
            sourceLocale: Locale::Es,
            dishId: null,
            category: $category,
            name: self::es($name),
            description: self::es(''),
        ));
        $this->assertTrue($result->isOk(), 'el platillo debía guardarse: '.self::code($result));

        return $result->value()->dishId;
    }

    /**
     * Entrada, Fuerte A y Fuerte B de Diego.
     *
     * @return list<string>
     */
    protected function threeDishes(): array
    {
        return [
            $this->saveDish('Entrada', DishCategory::Starter),
            $this->saveDish('Fuerte A'),
            $this->saveDish('Fuerte B'),
        ];
    }

    /**
     * Paquete válido: entrada incluida y "elige 1 de 2" platos fuertes, de 2 a 8 personas con dos escalones.
     *
     * @param  list<string>  $dishIds
     * @param  array<string, mixed>  $overrides  Nombres de propiedad de `SavePackageInput`.
     */
    protected function packageInput(array $dishIds, array $overrides = []): SavePackageInput
    {
        return new SavePackageInput(...[
            'actor' => $this->actor(),
            'sourceLocale' => Locale::Es,
            'packageId' => null,
            'name' => self::es('Paquete clásico'),
            'description' => self::es('Tres tiempos'),
            'pairing' => self::es(''),
            'includedEquipment' => self::es('Equipo y montaje'),
            'durationMinutes' => 180,
            'minGuests' => 2,
            'maxGuests' => 8,
            'courses' => [
                new PackageCourseInput(self::es('Entrada'), CourseMode::AllIncluded, null, [$dishIds[0]]),
                new PackageCourseInput(self::es('Plato fuerte'), CourseMode::ChooseN, 1, [$dishIds[1], $dishIds[2]]),
            ],
            'tiers' => [new StudioTier(2, 4, 150_000), new StudioTier(5, 8, 130_000)],
            ...$overrides,
        ]);
    }

    /**
     * @param  list<string>  $dishIds
     * @param  array<string, mixed>  $overrides
     */
    protected function savePackage(array $dishIds, array $overrides = []): string
    {
        $result = $this->app->make(SavePackage::class)->execute($this->packageInput($dishIds, $overrides));
        $this->assertTrue($result->isOk(), 'el paquete debía guardarse: '.self::code($result));

        return $result->value()->packageId;
    }

    /**
     * Deja a Diego con todo lo necesario para publicar (salvo hacerlo).
     *
     * @return array{dishIds: list<string>, packages: list<string>}
     */
    protected function completeProfile(): array
    {
        $this->assertSame('ok', self::code($this->app->make(UpdateAllyProfile::class)->execute($this->profileInput())));
        $this->assertSame('ok', self::code($this->app->make(SetPayoutAccount::class)->execute(
            new SetPayoutAccountInput($this->actor(), self::CLABE),
        )));
        $dishIds = $this->threeDishes();
        $packages = [];
        foreach (['Uno', 'Dos', 'Tres'] as $name) {
            $packages[] = $this->savePackage($dishIds, ['name' => self::es("Paquete {$name}")]);
        }
        for ($i = 0; $i < 3; $i++) {
            $this->assertSame('ok', self::code($this->app->make(AddGalleryPhoto::class)->execute(
                new AddGalleryPhotoInput($this->actor(), self::photo("f{$i}.png")),
            )));
        }

        return ['dishIds' => $dishIds, 'packages' => $packages];
    }
}
