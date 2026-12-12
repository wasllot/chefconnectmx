<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\AllyStudioRepository;
use App\Application\Ports\Clock;
use App\Application\Ports\DishDraft;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\PackageDraft;
use App\Application\Ports\PackageDraftCourse;
use App\Application\Ports\ProfilePatch;
use App\Application\Ports\StudioCourse;
use App\Application\Ports\StudioDish;
use App\Application\Ports\StudioPackage;
use App\Application\Ports\StudioTier;
use App\Application\Ports\StudioView;
use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\AllyType;
use App\Domain\Ally\DishCategory;
use App\Domain\Catalog\AvailabilityPolicy;
use App\Domain\Catalog\CourseMode;
use App\Domain\Catalog\WeeklyWindow;
use App\Domain\Pricing\PriceGuideline;
use App\Domain\Shared\Locale;
use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\Money;
use App\Infrastructure\Persistence\Support\PackageInclusionsColumn;
use App\Infrastructure\Persistence\Support\SensitiveDataCipher;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Database\ConnectionInterface;

/**
 * Panel del aliado: perfil, zonas y cocinas, CLABE (CIFRADA en `ally_private_details`), platillos, paquetes versionados,
 * disponibilidad y fotos.
 *
 * Los métodos que escriben en varias tablas van en su propia transacción (un punto de guardado si el caso de uso ya abrió
 * una), para que nunca quede algo a medias.
 */
final class MySqlAllyStudioRepository implements AllyStudioRepository
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly Clock $clock,
        private readonly IdGenerator $ids,
        private readonly SensitiveDataCipher $cipher,
    ) {}

    public function getByUserId(string $userId): ?StudioView
    {
        $ally = $this->db->table('ally_profiles')->where('user_id', $userId)->first();
        if ($ally === null) {
            return null;
        }
        $allyId = (string) $ally->id;
        $type = AllyType::from((string) $ally->type);

        $clabe = $this->db->table('ally_private_details')->where('ally_id', $allyId)->value('clabe');
        $zoneIds = self::strings($this->db->table('ally_zones')->where('ally_id', $allyId)->pluck('zone_id')->all());
        $cuisineIds = self::strings($this->db->table('ally_cuisines')->where('ally_id', $allyId)->pluck('cuisine_id')->all());
        $blockedDates = self::strings($this->db->table('availability_blocks')
            ->where('ally_id', $allyId)
            ->orderBy('blocked_on')
            ->pluck('blocked_on')
            ->all());

        $dishes = [];
        foreach ($this->db->table('dishes')
            ->where('ally_id', $allyId)
            ->where('active', true)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get() as $dish) {
            $dishes[] = new StudioDish(
                id: (string) $dish->id,
                category: DishCategory::from((string) $dish->category),
                name: new LocalizedText((string) $dish->name_es, (string) $dish->name_en),
                description: new LocalizedText((string) $dish->description_es, (string) $dish->description_en),
                photoPath: self::stringOrNull($dish->photo_path),
            );
        }

        $guidelines = [];
        foreach ($this->db->table('price_guidelines')->where('ally_type', $type->value)->orderBy('package_kind')->get() as $row) {
            $guidelines[] = new PriceGuideline(
                allyType: AllyType::from((string) $row->ally_type),
                packageKind: (string) $row->package_kind,
                suggestedMin: Money::fromCents((int) $row->suggested_min_cents),
                suggestedMax: Money::fromCents((int) $row->suggested_max_cents),
            );
        }

        return new StudioView(
            allyId: $allyId,
            userId: (string) $ally->user_id,
            type: $type,
            slug: (string) $ally->slug,
            displayName: (string) $ally->display_name,
            status: AllyStatus::from((string) $ally->status),
            publishedAt: Sql::toDate($ally->published_at),
            reviewNote: self::stringOrNull($ally->review_note),
            sourceLocale: Locale::from((string) $ally->source_locale),
            headline: new LocalizedText((string) $ally->headline_es, (string) $ally->headline_en),
            bio: new LocalizedText((string) $ally->bio_es, (string) $ally->bio_en),
            experienceYears: (int) $ally->experience_years,
            languages: Sql::stringList($ally->languages),
            transport: self::stringOrNull($ally->transport),
            certifications: self::stringOrNull($ally->certifications),
            specialConditions: self::stringOrNull($ally->special_conditions),
            maxEventsPerWeek: (int) $ally->max_events_per_week,
            avatarPath: self::stringOrNull($ally->avatar_path),
            galleryPaths: Sql::stringList($ally->gallery_paths),
            clabe: $this->cipher->decrypt($clabe, 'clabe', ['allyId' => $allyId]),
            zoneIds: $zoneIds,
            cuisineIds: $cuisineIds,
            dishes: $dishes,
            packages: $this->activePackages($allyId, $type),
            windows: $this->windows($allyId),
            blockedDates: $blockedDates,
            guidelines: $guidelines,
        );
    }

    public function updateProfile(string $allyId, ProfilePatch $patch): void
    {
        $this->db->table('ally_profiles')->where('id', $allyId)->update([
            'source_locale' => $patch->sourceLocale->value,
            'headline_es' => $patch->headline->es,
            'headline_en' => $patch->headline->en,
            'bio_es' => $patch->bio->es,
            'bio_en' => $patch->bio->en,
            'languages' => Sql::json(array_values($patch->languages)),
            'transport' => $patch->transport,
            'certifications' => $patch->certifications,
            'special_conditions' => $patch->specialConditions,
            'max_events_per_week' => $patch->maxEventsPerWeek,
            'updated_at' => $this->now(),
        ]);
    }

    public function setZones(string $allyId, array $zoneIds): void
    {
        $this->replaceLinks('ally_zones', 'zone_id', $allyId, $zoneIds);
    }

    public function setCuisines(string $allyId, array $cuisineIds): void
    {
        $this->replaceLinks('ally_cuisines', 'cuisine_id', $allyId, $cuisineIds);
    }

    public function setPayoutAccount(string $allyId, string $clabe): void
    {
        $this->db->table('ally_private_details')->upsert(
            [[
                'ally_id' => $allyId,
                'curp' => null,
                'rfc' => null,
                'clabe' => $this->cipher->encrypt($clabe),
                'updated_at' => $this->now(),
            ]],
            ['ally_id'],
            ['clabe', 'updated_at'],
        );
    }

    public function upsertDish(string $allyId, DishDraft $dish, string $newId): ?string
    {
        $now = $this->now();
        $fields = [
            'category' => $dish->category->value,
            'name_es' => $dish->name->es,
            'name_en' => $dish->name->en,
            'description_es' => $dish->description->es,
            'description_en' => $dish->description->en,
            'updated_at' => $now,
        ];
        if ($dish->photoPath !== null) {
            $fields['photo_path'] = $dish->photoPath;
        }

        if ($dish->id !== null) {
            $own = fn () => $this->db->table('dishes')
                ->where('id', $dish->id)
                ->where('ally_id', $allyId)
                ->where('active', true);
            // MySQL cuenta filas CAMBIADAS: guardar el platillo sin cambios devuelve 0 aunque exista y sea del aliado.
            $updated = $own()->update($fields);

            return $updated > 0 || $own()->exists() ? $dish->id : null;
        }

        $this->db->table('dishes')->insert($fields + [
            'id' => $newId,
            'ally_id' => $allyId,
            'photo_path' => $dish->photoPath,
            'active' => true,
            'created_at' => $now,
        ]);

        return $newId;
    }

    public function archiveDish(string $allyId, string $dishId): bool
    {
        return $this->db->transaction(function () use ($allyId, $dishId): bool {
            $archived = $this->db->table('dishes')
                ->where('id', $dishId)
                ->where('ally_id', $allyId)
                ->where('active', true)
                ->update(['active' => false, 'updated_at' => $this->now()]);
            if ($archived === 0) {
                return false;
            }
            // Las reservas ya hechas conservan su selección (`booking_selections`); solo se quita de los tiempos.
            $this->db->table('course_options')->where('dish_id', $dishId)->delete();

            return true;
        });
    }

    public function savePackage(string $allyId, PackageDraft $draft): ?string
    {
        return $this->db->transaction(function () use ($allyId, $draft): ?string {
            $now = $this->now();

            if ($draft->existingId !== null) {
                // Candado del paquete: sus escalones y tiempos se reescriben completos (no hay `EXCLUDE` en MySQL) y una
                // reserva nueva de este paquete espera a que terminemos (la llave foránea pide un candado compartido).
                $existing = $this->db->table('packages')
                    ->select(['id', 'position', 'photo_path'])
                    ->where('id', $draft->existingId)
                    ->where('ally_id', $allyId)
                    ->lockForUpdate()
                    ->first();
                if ($existing === null) {
                    return null;
                }
                $existingId = (string) $existing->id;
                $position = (int) $existing->position;

                // Lectura con candado: ve las reservas que otras transacciones ya guardaron aunque esta haya leído antes una
                // foto anterior de la base (REPEATABLE READ).
                $booked = $this->db->table('bookings')
                    ->select('id')
                    ->where('package_id', $existingId)
                    ->limit(1)
                    ->sharedLock()
                    ->first();

                if ($booked !== null) {
                    // Lo contratado no se reescribe: se archiva la versión anterior intacta y se crea una nueva.
                    $this->db->table('packages')->where('id', $existingId)->update(['active' => false, 'updated_at' => $now]);
                    $packageId = $draft->replacementId;
                    $this->insertPackage(
                        $allyId,
                        $packageId,
                        $position,
                        $draft,
                        $draft->photoPath ?? self::stringOrNull($existing->photo_path),
                        $now,
                    );
                } else {
                    $this->db->table('package_price_tiers')->where('package_id', $existingId)->delete();
                    // Borra los tiempos (y, en cascada, sus opciones de platillo).
                    $this->db->table('package_courses')->where('package_id', $existingId)->delete();
                    $this->db->table('packages')->where('id', $existingId)->update(
                        self::packageColumns($draft) + ['updated_at' => $now],
                    );
                    $packageId = $existingId;
                }
            } else {
                $packageId = $draft->id;
                $last = $this->db->table('packages')->where('ally_id', $allyId)->max('position');
                $position = $last === null ? 0 : (int) $last + 1;
                $this->insertPackage($allyId, $packageId, $position, $draft, $draft->photoPath, $now);
            }

            if ($draft->tiers !== []) {
                $this->db->table('package_price_tiers')->insert(array_map(fn (StudioTier $tier): array => [
                    'id' => $this->ids->uuid(),
                    'package_id' => $packageId,
                    'min_guests' => $tier->minGuests,
                    'max_guests' => $tier->maxGuests,
                    'price_per_person_cents' => $tier->priceCents,
                ], array_values($draft->tiers)));
            }
            foreach (array_values($draft->courses) as $index => $course) {
                $this->insertCourse($packageId, $index + 1, $course);
            }

            return $packageId;
        });
    }

    public function archivePackage(string $allyId, string $packageId): bool
    {
        // Pasar de activo a archivado siempre cambia la fila, así que aquí sí basta con las filas afectadas.
        return $this->db->table('packages')
            ->where('id', $packageId)
            ->where('ally_id', $allyId)
            ->where('active', true)
            ->update(['active' => false, 'updated_at' => $this->now()]) > 0;
    }

    public function setAvailability(string $allyId, array $windows, array $blockedDates): void
    {
        $this->db->transaction(function () use ($allyId, $windows, $blockedDates): void {
            $this->db->table('availability_windows')->where('ally_id', $allyId)->delete();
            $this->db->table('availability_blocks')->where('ally_id', $allyId)->delete();
            if ($windows !== []) {
                $this->db->table('availability_windows')->insert(array_map(fn (WeeklyWindow $window): array => [
                    'id' => $this->ids->uuid(),
                    'ally_id' => $allyId,
                    'iso_weekday' => $window->isoWeekday,
                    'start_time' => AvailabilityPolicy::formatTimeOfDay($window->startMinute),
                    'end_time' => AvailabilityPolicy::formatTimeOfDay($window->endMinute),
                ], array_values($windows)));
            }
            if ($blockedDates !== []) {
                $this->db->table('availability_blocks')->insert(array_map(static fn (string $date): array => [
                    'ally_id' => $allyId,
                    'blocked_on' => $date,
                    'reason' => null,
                ], array_values(array_unique($blockedDates))));
            }
        });
    }

    public function setMedia(string $allyId, ?string $avatarPath = null, ?array $galleryPaths = null): void
    {
        $changes = [];
        if ($avatarPath !== null) {
            $changes['avatar_path'] = $avatarPath;
        }
        if ($galleryPaths !== null) {
            $changes['gallery_paths'] = Sql::json(array_values($galleryPaths));
        }
        if ($changes === []) {
            return;
        }
        $this->db->table('ally_profiles')->where('id', $allyId)->update($changes + ['updated_at' => $this->now()]);
    }

    /**
     * Paquetes vigentes con sus tiempos (y platillos de cada uno), escalones y si ya tienen reservas.
     *
     * @return list<StudioPackage>
     */
    private function activePackages(string $allyId, AllyType $type): array
    {
        $packages = $this->db->table('packages')
            ->where('ally_id', $allyId)
            ->where('active', true)
            ->orderBy('position')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
        if ($packages->isEmpty()) {
            return [];
        }
        $packageIds = self::strings($packages->pluck('id')->all());

        $courses = $this->db->table('package_courses')
            ->whereIn('package_id', $packageIds)
            ->orderBy('position')
            ->get();
        $tiers = $this->db->table('package_price_tiers')
            ->whereIn('package_id', $packageIds)
            ->orderBy('min_guests')
            ->get();
        $booked = array_fill_keys(self::strings($this->db->table('bookings')
            ->whereIn('package_id', $packageIds)
            ->distinct()
            ->pluck('package_id')
            ->all()), true);

        /** @var array<string, list<string>> $optionsByCourse */
        $optionsByCourse = [];
        $courseIds = self::strings($courses->pluck('id')->all());
        if ($courseIds !== []) {
            foreach ($this->db->table('course_options')->whereIn('course_id', $courseIds)->get() as $option) {
                $optionsByCourse[(string) $option->course_id][] = (string) $option->dish_id;
            }
        }

        /** @var array<string, list<StudioCourse>> $coursesByPackage */
        $coursesByPackage = [];
        foreach ($courses as $course) {
            $coursesByPackage[(string) $course->package_id][] = new StudioCourse(
                position: (int) $course->position,
                name: new LocalizedText((string) $course->name_es, (string) $course->name_en),
                mode: CourseMode::from((string) $course->mode),
                chooseCount: $course->choose_count === null ? null : (int) $course->choose_count,
                dishIds: $optionsByCourse[(string) $course->id] ?? [],
            );
        }

        /** @var array<string, list<StudioTier>> $tiersByPackage */
        $tiersByPackage = [];
        foreach ($tiers as $tier) {
            $tiersByPackage[(string) $tier->package_id][] = new StudioTier(
                minGuests: (int) $tier->min_guests,
                maxGuests: (int) $tier->max_guests,
                priceCents: (int) $tier->price_per_person_cents,
            );
        }

        $result = [];
        foreach ($packages as $package) {
            $id = (string) $package->id;
            $result[] = new StudioPackage(
                id: $id,
                position: (int) $package->position,
                name: new LocalizedText((string) $package->name_es, (string) $package->name_en),
                description: new LocalizedText((string) $package->description_es, (string) $package->description_en),
                pairing: new LocalizedText((string) ($package->pairing_es ?? ''), (string) ($package->pairing_en ?? '')),
                includedEquipment: new LocalizedText(
                    (string) ($package->included_equipment_es ?? ''),
                    (string) ($package->included_equipment_en ?? ''),
                ),
                durationMinutes: (int) $package->duration_minutes,
                minGuests: (int) $package->min_guests,
                maxGuests: (int) $package->max_guests,
                photoPath: self::stringOrNull($package->photo_path),
                hasBookings: isset($booked[$id]),
                courses: $coursesByPackage[$id] ?? [],
                tiers: $tiersByPackage[$id] ?? [],
                inclusions: PackageInclusionsColumn::read($package->inclusions, $type),
                inclusionsNote: PackageInclusionsColumn::note($package->inclusions_note_es, $package->inclusions_note_en),
            );
        }

        return $result;
    }

    /**
     * Horario semanal ordenado por día y hora de inicio (se descartan las horas ilegibles).
     *
     * @return list<WeeklyWindow>
     */
    private function windows(string $allyId): array
    {
        $windows = [];
        foreach ($this->db->table('availability_windows')->where('ally_id', $allyId)->get() as $row) {
            $start = AvailabilityPolicy::parseTimeOfDay((string) $row->start_time);
            $end = AvailabilityPolicy::parseTimeOfDay((string) $row->end_time);
            if ($start !== null && $end !== null) {
                $windows[] = new WeeklyWindow((int) $row->iso_weekday, $start, $end);
            }
        }
        usort(
            $windows,
            static fn (WeeklyWindow $a, WeeklyWindow $b): int => ($a->isoWeekday <=> $b->isoWeekday) ?: ($a->startMinute <=> $b->startMinute),
        );

        return $windows;
    }

    /**
     * Reemplaza los vínculos del aliado con zonas o cocinas.
     *
     * @param  list<string>  $ids
     */
    private function replaceLinks(string $table, string $column, string $allyId, array $ids): void
    {
        $this->db->transaction(function () use ($table, $column, $allyId, $ids): void {
            $this->db->table($table)->where('ally_id', $allyId)->delete();
            if ($ids !== []) {
                $this->db->table($table)->insert(array_map(
                    static fn (string $id): array => ['ally_id' => $allyId, $column => $id],
                    array_values(array_unique($ids)),
                ));
            }
        });
    }

    private function insertPackage(
        string $allyId,
        string $id,
        int $position,
        PackageDraft $draft,
        ?string $photoPath,
        string $now,
    ): void {
        $this->db->table('packages')->insert(['photo_path' => $photoPath] + self::packageColumns($draft) + [
            'id' => $id,
            'ally_id' => $allyId,
            'position' => $position,
            'active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function insertCourse(string $packageId, int $position, PackageDraftCourse $course): void
    {
        $this->db->table('package_courses')->insert([
            'id' => $course->id,
            'package_id' => $packageId,
            'position' => $position,
            'name_es' => $course->name->es,
            'name_en' => $course->name->en,
            'mode' => $course->mode->value,
            'choose_count' => $course->mode === CourseMode::ChooseN ? $course->chooseCount : null,
        ]);
        $dishIds = array_values(array_unique($course->dishIds));
        if ($dishIds !== []) {
            $this->db->table('course_options')->insert(array_map(
                static fn (string $dishId): array => ['course_id' => $course->id, 'dish_id' => $dishId],
                $dishIds,
            ));
        }
    }

    /**
     * Columnas editables del paquete. Los textos opcionales vacíos se guardan como `null`; la foto solo si cambia.
     *
     * @return array<string, string|int|null>
     */
    private static function packageColumns(PackageDraft $draft): array
    {
        $columns = [
            'name_es' => $draft->name->es,
            'name_en' => $draft->name->en,
            'description_es' => $draft->description->es,
            'description_en' => $draft->description->en,
            'pairing_es' => self::emptyToNull($draft->pairing->es),
            'pairing_en' => self::emptyToNull($draft->pairing->en),
            'included_equipment_es' => self::emptyToNull($draft->includedEquipment->es),
            'included_equipment_en' => self::emptyToNull($draft->includedEquipment->en),
            'inclusions' => PackageInclusionsColumn::write($draft->inclusions),
            'inclusions_note_es' => self::emptyToNull($draft->inclusionsNote->es),
            'inclusions_note_en' => self::emptyToNull($draft->inclusionsNote->en),
            'duration_minutes' => $draft->durationMinutes,
            'min_guests' => $draft->minGuests,
            'max_guests' => $draft->maxGuests,
        ];
        if ($draft->photoPath !== null) {
            $columns['photo_path'] = $draft->photoPath;
        }

        return $columns;
    }

    private static function emptyToNull(string $value): ?string
    {
        return $value === '' ? null : $value;
    }

    private static function stringOrNull(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return list<string>
     */
    private static function strings(array $values): array
    {
        return array_values(array_map(static fn (mixed $value): string => (string) $value, $values));
    }

    private function now(): string
    {
        return Sql::dateTime($this->clock->now());
    }
}
