<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\ReadModels\AllyListItem;
use App\Application\ReadModels\AllyProfileView;
use App\Application\ReadModels\BookingContext;
use App\Application\ReadModels\BookingContextAlly;
use App\Application\ReadModels\CatalogFilters;
use App\Application\ReadModels\CatalogReader;
use App\Application\ReadModels\CourseView;
use App\Application\ReadModels\CuisineSummary;
use App\Application\ReadModels\DishView;
use App\Application\ReadModels\GuestEstimate;
use App\Application\ReadModels\PackageView;
use App\Application\ReadModels\ProfileVerification;
use App\Application\ReadModels\PublicSlug;
use App\Application\ReadModels\RatingSummary;
use App\Application\ReadModels\ReviewView;
use App\Application\ReadModels\ZoneSummary;
use App\Domain\Ally\AllyDocumentType;
use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\AllyType;
use App\Domain\Ally\AllyVerification;
use App\Domain\Ally\DishCategory;
use App\Domain\Ally\VerificationEvidence;
use App\Domain\Catalog\AvailabilityPolicy;
use App\Domain\Catalog\AvailabilityProfile;
use App\Domain\Catalog\Course;
use App\Domain\Catalog\CourseMode;
use App\Domain\Catalog\MenuPackage;
use App\Domain\Catalog\WeeklyWindow;
use App\Domain\Pricing\PriceRange;
use App\Domain\Pricing\PriceTier;
use App\Domain\Review\ReviewPolicy;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\Money;
use App\Infrastructure\Persistence\Support\PackageInclusionsColumn;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use stdClass;

/**
 * Lado de lectura del catálogo (equivale a `postgres-catalog-reader.ts`). Solo muestra aliados aprobados Y publicados (salvo
 * `getBookingContext`, que valida solicitudes). Rango de precios y calificación se calculan con subconsultas correlacionadas para
 * filtrar y ordenar en SQL sin traer todo; zonas, cocinas, tiempos, platillos y escalones se cargan por lotes (sin N+1).
 *
 * Con el filtro de invitados, cada tarjeta trae además el total estimado para ese grupo (P-01), calculado aquí con los
 * escalones publicados. El perfil trae qué se verificó del aliado (P-02): solo si existe la evidencia, nunca el dato.
 */
final class MySqlCatalogReader implements CatalogReader
{
    private const DEFAULT_LIMIT = 24;

    private const PRICE_FROM = '(select min(t.price_per_person_cents) from package_price_tiers t
        join packages p on p.id = t.package_id where p.ally_id = a.id and p.active = 1)';

    private const PRICE_TO = '(select max(t.price_per_person_cents) from package_price_tiers t
        join packages p on p.id = t.package_id where p.ally_id = a.id and p.active = 1)';

    /** `* 1e0` vuelve el promedio un DOUBLE (como `avg()::float8`); sin eso MySQL lo redondea a 4 decimales. */
    private const RATING_AVG = '(select avg(r.rating * 1e0) from reviews r where r.ally_id = a.id and r.visible = 1)';

    private const RATING_COUNT = '(select count(*) from reviews r where r.ally_id = a.id and r.visible = 1)';

    /**
     * Precio por persona que le toca a un grupo de N invitados en los paquetes activos que lo admiten (el escalón que contiene
     * a N). `%s` es `min` o `max`; los cuatro `?` son N.
     */
    private const GUEST_PRICE = '(select %s(t.price_per_person_cents) from package_price_tiers t
        join packages p on p.id = t.package_id where p.ally_id = a.id and p.active = 1
        and p.min_guests <= ? and p.max_guests >= ? and t.min_guests <= ? and t.max_guests >= ?)';

    /** Máximo de reseñas en el perfil público. */
    private const PROFILE_REVIEWS = 20;

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly BusinessRules $rules = new BusinessRules,
    ) {}

    public function search(CatalogFilters $filters): array
    {
        $query = $this->published()
            ->select(['a.id', 'a.slug', 'a.type', 'a.display_name', 'a.headline_es', 'a.headline_en', 'a.avatar_path']);
        $this->selectAggregates($query);

        if ($filters->type !== null) {
            $query->where('a.type', $filters->type->value);
        }
        if (self::filled($filters->excludeAllyId)) {
            $query->where('a.id', '<>', $filters->excludeAllyId);
        }

        $zoneSlug = $filters->zoneSlug;
        if (self::filled($zoneSlug)) {
            $query->whereExists(static fn (Builder $q) => $q->selectRaw('1')
                ->from('ally_zones as az')
                ->join('zones as z', 'z.id', '=', 'az.zone_id')
                ->whereColumn('az.ally_id', 'a.id')
                ->where('z.slug', $zoneSlug));
        }
        $cuisineSlug = $filters->cuisineSlug;
        if (self::filled($cuisineSlug)) {
            $query->whereExists(static fn (Builder $q) => $q->selectRaw('1')
                ->from('ally_cuisines as ac')
                ->join('cuisines as c', 'c.id', '=', 'ac.cuisine_id')
                ->whereColumn('ac.ally_id', 'a.id')
                ->where('c.slug', $cuisineSlug));
        }
        $guests = $filters->guests;
        if ($guests !== null) {
            $query
                ->selectRaw(sprintf(self::GUEST_PRICE, 'min').' as guest_price_from', [$guests, $guests, $guests, $guests])
                ->selectRaw(sprintf(self::GUEST_PRICE, 'max').' as guest_price_to', [$guests, $guests, $guests, $guests]);
            $query->whereExists(static fn (Builder $q) => $q->selectRaw('1')
                ->from('packages as p')
                ->whereColumn('p.ally_id', 'a.id')
                ->where('p.active', true)
                ->where('p.min_guests', '<=', $guests)
                ->where('p.max_guests', '>=', $guests));
        }
        $date = $filters->date;
        if (self::filled($date)) {
            // El filtro de fecha excluye a quien no trabaja ese día de la semana o bloqueó esa fecha.
            $weekday = self::isoWeekdayOf($date);
            $query
                ->whereExists(static fn (Builder $q) => $q->selectRaw('1')
                    ->from('availability_windows as w')
                    ->whereColumn('w.ally_id', 'a.id')
                    ->where('w.iso_weekday', $weekday))
                ->whereNotExists(static fn (Builder $q) => $q->selectRaw('1')
                    ->from('availability_blocks as bl')
                    ->whereColumn('bl.ally_id', 'a.id')
                    ->where('bl.blocked_on', $date));
        }
        if ($filters->maxPricePerPerson !== null) {
            $query->whereRaw(self::PRICE_FROM.' <= ?', [$filters->maxPricePerPerson->cents]);
        }
        if ($filters->minPricePerPerson !== null) {
            $query->whereRaw(self::PRICE_TO.' >= ?', [$filters->minPricePerPerson->cents]);
        }

        $rows = $query
            // En MySQL los NULL van al final con DESC (equivale a `desc nulls last`).
            ->orderByDesc('rating_avg')
            ->orderBy('a.display_name')
            ->orderBy('a.id')
            ->limit($filters->limit ?? self::DEFAULT_LIMIT)
            ->offset($filters->offset ?? 0)
            ->get();

        $list = [];
        foreach ($rows as $row) {
            $list[] = $row;
        }
        $ids = array_map(static fn (stdClass $row): string => (string) $row->id, $list);
        $zonesByAlly = $this->zonesFor($ids);
        $cuisinesByAlly = $this->cuisinesFor($ids);

        $items = [];
        foreach ($list as $row) {
            $id = (string) $row->id;
            $items[] = new AllyListItem(
                id: $id,
                slug: (string) $row->slug,
                type: AllyType::from((string) $row->type),
                displayName: (string) $row->display_name,
                headline: new LocalizedText((string) $row->headline_es, (string) $row->headline_en),
                avatarPath: self::nullableString($row->avatar_path),
                zones: $zonesByAlly[$id] ?? [],
                cuisines: $cuisinesByAlly[$id] ?? [],
                rating: self::rating($row),
                priceRange: self::priceRange($row),
                guestEstimate: $guests === null ? null : self::guestEstimate($row, $guests),
            );
        }

        return $items;
    }

    public function getProfile(AllyType $type, string $slug): ?AllyProfileView
    {
        $query = $this->published()
            ->where('a.type', $type->value)
            ->where('a.slug', $slug)
            ->select('a.*');
        $this->selectAggregates($query);
        $row = $query->first();
        if ($row === null) {
            return null;
        }

        $id = (string) $row->id;
        $type = AllyType::from((string) $row->type);

        return new AllyProfileView(
            id: $id,
            slug: (string) $row->slug,
            type: $type,
            displayName: (string) $row->display_name,
            headline: new LocalizedText((string) $row->headline_es, (string) $row->headline_en),
            avatarPath: self::nullableString($row->avatar_path),
            zones: $this->zonesFor([$id])[$id] ?? [],
            cuisines: $this->cuisinesFor([$id])[$id] ?? [],
            rating: self::rating($row),
            priceRange: self::priceRange($row),
            bio: new LocalizedText((string) $row->bio_es, (string) $row->bio_en),
            experienceYears: (int) $row->experience_years,
            languages: Sql::stringList($row->languages),
            galleryPaths: Sql::stringList($row->gallery_paths),
            packages: $this->packagesFor($id, $type),
            reviews: $this->reviewsFor($id),
            verification: $this->verificationFor($row),
        );
    }

    public function listPublicSlugs(): array
    {
        $rows = $this->db->table('ally_profiles')
            ->select(['type', 'slug', 'updated_at'])
            ->where('status', AllyStatus::Approved->value)
            ->whereNotNull('published_at')
            ->orderBy('slug')
            ->get();

        $slugs = [];
        foreach ($rows as $row) {
            $slugs[] = new PublicSlug(AllyType::from((string) $row->type), (string) $row->slug, Sql::requireDate($row->updated_at));
        }

        return $slugs;
    }

    public function getBookingContext(string $allyId, string $packageId): ?BookingContext
    {
        $ally = $this->db->table('ally_profiles')->where('id', $allyId)->first();
        if ($ally === null) {
            return null;
        }
        $package = $this->menuPackage($allyId, $packageId);
        if ($package === null) {
            return null;
        }

        $zoneIds = [];
        foreach ($this->db->table('ally_zones')->where('ally_id', $allyId)->orderBy('zone_id')->pluck('zone_id') as $zoneId) {
            $zoneIds[] = (string) $zoneId;
        }

        $windows = [];
        $windowRows = $this->db->table('availability_windows')
            ->where('ally_id', $allyId)
            ->orderBy('iso_weekday')
            ->orderBy('start_time')
            ->get();
        foreach ($windowRows as $w) {
            $start = AvailabilityPolicy::parseTimeOfDay((string) $w->start_time);
            $end = AvailabilityPolicy::parseTimeOfDay((string) $w->end_time);
            if ($start !== null && $end !== null) {
                $windows[] = new WeeklyWindow((int) $w->iso_weekday, $start, $end);
            }
        }

        $blockedDates = [];
        foreach ($this->db->table('availability_blocks')->where('ally_id', $allyId)->orderBy('blocked_on')->pluck('blocked_on') as $date) {
            // DATE llega como "YYYY-MM-DD".
            $blockedDates[] = substr((string) $date, 0, 10);
        }

        return new BookingContext(
            ally: new BookingContextAlly(
                id: $allyId,
                userId: (string) $ally->user_id,
                status: AllyStatus::from((string) $ally->status),
                published: $ally->published_at !== null,
                displayName: (string) $ally->display_name,
                zoneIds: $zoneIds,
                availability: new AvailabilityProfile($windows, $blockedDates, (int) $ally->max_events_per_week),
            ),
            package: $package,
        );
    }

    public function listZones(): array
    {
        $zones = [];
        foreach ($this->db->table('zones')->select(['id', 'slug', 'name'])->orderBy('name')->get() as $row) {
            $zones[] = new ZoneSummary((string) $row->id, (string) $row->slug, (string) $row->name);
        }

        return $zones;
    }

    public function listCuisines(): array
    {
        $cuisines = [];
        foreach ($this->db->table('cuisines')->orderBy('name_es')->get() as $row) {
            $cuisines[] = new CuisineSummary(
                (string) $row->id,
                (string) $row->slug,
                new LocalizedText((string) $row->name_es, (string) $row->name_en),
            );
        }

        return $cuisines;
    }

    // ---- Auxiliares ------------------------------------------------------------------------

    /** Aliados visibles: aprobados por el equipo y publicados por ellos. */
    private function published(): Builder
    {
        return $this->db->table('ally_profiles as a')
            ->where('a.status', AllyStatus::Approved->value)
            ->whereNotNull('a.published_at');
    }

    private function selectAggregates(Builder $query): void
    {
        $query
            ->selectRaw(self::PRICE_FROM.' as price_from')
            ->selectRaw(self::PRICE_TO.' as price_to')
            ->selectRaw(self::RATING_AVG.' as rating_avg')
            ->selectRaw(self::RATING_COUNT.' as rating_count');
    }

    private static function rating(stdClass $row): ?RatingSummary
    {
        $count = (int) $row->rating_count;

        return $count > 0 && $row->rating_avg !== null ? new RatingSummary((float) $row->rating_avg, $count) : null;
    }

    private static function priceRange(stdClass $row): ?PriceRange
    {
        return $row->price_from !== null && $row->price_to !== null
            ? new PriceRange(Money::fromCents((int) $row->price_from), Money::fromCents((int) $row->price_to))
            : null;
    }

    /** Total para `$guests` invitados con el precio por persona del escalón que les toca (centavos enteros). */
    private static function guestEstimate(stdClass $row, int $guests): ?GuestEstimate
    {
        if ($row->guest_price_from === null || $row->guest_price_to === null) {
            return null;
        }

        return new GuestEstimate(
            guests: $guests,
            from: Money::fromCents((int) $row->guest_price_from)->times($guests),
            to: Money::fromCents((int) $row->guest_price_to)->times($guests),
        );
    }

    /**
     * Qué se verificó (P-02) a partir de la evidencia guardada: documentos entregados (no rechazados), si hay CURP, RFC y CLABE
     * (sin leer ni descifrar su valor) y los años de experiencia; la fecha es la de la aprobación de la solicitud.
     */
    private function verificationFor(stdClass $ally): ProfileVerification
    {
        $allyId = (string) $ally->id;

        $documents = [];
        foreach ($this->db->table('ally_documents')
            ->where('ally_id', $allyId)
            ->where('review_status', '<>', 'rejected')
            ->distinct()
            ->pluck('type') as $type) {
            $document = AllyDocumentType::tryFrom((string) $type);
            if ($document !== null) {
                $documents[] = $document;
            }
        }

        $private = $this->db->table('ally_private_details')
            ->where('ally_id', $allyId)
            ->selectRaw("(curp is not null and curp <> '') as has_curp")
            ->selectRaw("(rfc is not null and rfc <> '') as has_rfc")
            ->selectRaw("(clabe is not null and clabe <> '') as has_clabe")
            ->first();

        $evidence = new VerificationEvidence(
            documents: $documents,
            hasCurp: (bool) ($private->has_curp ?? false),
            hasRfc: (bool) ($private->has_rfc ?? false),
            hasClabe: (bool) ($private->has_clabe ?? false),
            experienceYears: (int) $ally->experience_years,
        );

        return new ProfileVerification(
            reviewedAt: Sql::toDate($ally->approved_at),
            checks: AllyVerification::passedChecks($evidence, $this->rules),
        );
    }

    /**
     * @param  list<string>  $allyIds
     * @return array<string, list<ZoneSummary>>
     */
    private function zonesFor(array $allyIds): array
    {
        if ($allyIds === []) {
            return [];
        }
        $rows = $this->db->table('ally_zones as az')
            ->join('zones as z', 'z.id', '=', 'az.zone_id')
            ->select(['az.ally_id', 'z.id', 'z.slug', 'z.name'])
            ->whereIn('az.ally_id', $allyIds)
            ->orderBy('z.name')
            ->get();

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(string) $row->ally_id][] = new ZoneSummary((string) $row->id, (string) $row->slug, (string) $row->name);
        }

        return $grouped;
    }

    /**
     * @param  list<string>  $allyIds
     * @return array<string, list<CuisineSummary>>
     */
    private function cuisinesFor(array $allyIds): array
    {
        if ($allyIds === []) {
            return [];
        }
        $rows = $this->db->table('ally_cuisines as ac')
            ->join('cuisines as c', 'c.id', '=', 'ac.cuisine_id')
            ->select(['ac.ally_id', 'c.id', 'c.slug', 'c.name_es', 'c.name_en'])
            ->whereIn('ac.ally_id', $allyIds)
            ->orderBy('c.name_es')
            ->get();

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(string) $row->ally_id][] = new CuisineSummary(
                (string) $row->id,
                (string) $row->slug,
                new LocalizedText((string) $row->name_es, (string) $row->name_en),
            );
        }

        return $grouped;
    }

    /**
     * Reseñas visibles, las más recientes primero.
     *
     * @return list<ReviewView>
     */
    private function reviewsFor(string $allyId): array
    {
        $rows = $this->db->table('reviews as r')
            ->join('users as u', 'u.id', '=', 'r.reviewer_id')
            ->select(['r.rating', 'r.comment', 'r.created_at', 'u.full_name'])
            ->where('r.ally_id', $allyId)
            ->where('r.visible', true)
            ->orderByDesc('r.created_at')
            ->orderByDesc('r.id')
            ->limit(self::PROFILE_REVIEWS)
            ->get();

        $reviews = [];
        foreach ($rows as $row) {
            $reviews[] = new ReviewView(
                rating: (int) $row->rating,
                comment: self::nullableString($row->comment),
                reviewerName: ReviewPolicy::publicReviewerName((string) $row->full_name),
                createdAt: Sql::requireDate($row->created_at),
            );
        }

        return $reviews;
    }

    /**
     * Paquetes activos con tiempos, platillos y escalones, para el perfil público.
     *
     * @return list<PackageView>
     */
    private function packagesFor(string $allyId, AllyType $type): array
    {
        $packageRows = $this->db->table('packages')
            ->where('ally_id', $allyId)
            ->where('active', true)
            ->orderBy('position')
            ->orderBy('id')
            ->get();
        if ($packageRows->isEmpty()) {
            return [];
        }

        $packageIds = [];
        foreach ($packageRows as $p) {
            $packageIds[] = (string) $p->id;
        }
        $courseRows = $this->db->table('package_courses')->whereIn('package_id', $packageIds)->orderBy('position')->get();
        $tierRows = $this->db->table('package_price_tiers')->whereIn('package_id', $packageIds)->orderBy('min_guests')->get();

        $courseIds = [];
        foreach ($courseRows as $c) {
            $courseIds[] = (string) $c->id;
        }
        $dishesByCourse = [];
        if ($courseIds !== []) {
            $optionRows = $this->db->table('course_options as o')
                ->join('dishes as d', 'd.id', '=', 'o.dish_id')
                ->select(['o.course_id', 'd.id', 'd.category', 'd.name_es', 'd.name_en', 'd.description_es', 'd.description_en', 'd.photo_path'])
                ->whereIn('o.course_id', $courseIds)
                ->where('d.active', true)
                ->orderBy('d.name_es')
                ->get();
            foreach ($optionRows as $o) {
                $dishesByCourse[(string) $o->course_id][] = new DishView(
                    id: (string) $o->id,
                    category: DishCategory::from((string) $o->category),
                    name: new LocalizedText((string) $o->name_es, (string) $o->name_en),
                    description: new LocalizedText((string) $o->description_es, (string) $o->description_en),
                    photoPath: self::nullableString($o->photo_path),
                );
            }
        }

        $coursesByPackage = [];
        foreach ($courseRows as $c) {
            $coursesByPackage[(string) $c->package_id][] = new CourseView(
                id: (string) $c->id,
                position: (int) $c->position,
                name: new LocalizedText((string) $c->name_es, (string) $c->name_en),
                mode: CourseMode::from((string) $c->mode),
                chooseCount: $c->choose_count === null ? null : (int) $c->choose_count,
                dishes: $dishesByCourse[(string) $c->id] ?? [],
            );
        }
        $tiersByPackage = self::tiersByPackage($tierRows);

        $packages = [];
        foreach ($packageRows as $p) {
            $id = (string) $p->id;
            $packages[] = new PackageView(
                id: $id,
                name: new LocalizedText((string) $p->name_es, (string) $p->name_en),
                description: new LocalizedText((string) $p->description_es, (string) $p->description_en),
                pairing: self::optionalText($p->pairing_es, $p->pairing_en),
                includedEquipment: self::optionalText($p->included_equipment_es, $p->included_equipment_en),
                durationMinutes: (int) $p->duration_minutes,
                minGuests: (int) $p->min_guests,
                maxGuests: (int) $p->max_guests,
                photoPath: self::nullableString($p->photo_path),
                courses: $coursesByPackage[$id] ?? [],
                tiers: $tiersByPackage[$id] ?? [],
                inclusions: PackageInclusionsColumn::read($p->inclusions, $type),
                inclusionsNote: self::optionalText($p->inclusions_note_es, $p->inclusions_note_en),
            );
        }

        return $packages;
    }

    /** Paquete en la forma del dominio (aunque esté inactivo), para validar y cotizar una solicitud. */
    private function menuPackage(string $allyId, string $packageId): ?MenuPackage
    {
        $pkg = $this->db->table('packages')->where('id', $packageId)->where('ally_id', $allyId)->first();
        if ($pkg === null) {
            return null;
        }

        $courseRows = $this->db->table('package_courses')->where('package_id', $packageId)->orderBy('position')->get();
        $tierRows = $this->db->table('package_price_tiers')->where('package_id', $packageId)->orderBy('min_guests')->get();

        $courseIds = [];
        foreach ($courseRows as $c) {
            $courseIds[] = (string) $c->id;
        }
        $optionsByCourse = [];
        if ($courseIds !== []) {
            $optionRows = $this->db->table('course_options')
                ->whereIn('course_id', $courseIds)
                ->orderBy('course_id')
                ->orderBy('dish_id')
                ->get();
            foreach ($optionRows as $o) {
                $optionsByCourse[(string) $o->course_id][] = (string) $o->dish_id;
            }
        }

        $courses = [];
        foreach ($courseRows as $c) {
            $courses[] = new Course(
                id: (string) $c->id,
                position: (int) $c->position,
                name: new LocalizedText((string) $c->name_es, (string) $c->name_en),
                mode: CourseMode::from((string) $c->mode),
                chooseCount: $c->choose_count === null ? null : (int) $c->choose_count,
                options: $optionsByCourse[(string) $c->id] ?? [],
            );
        }

        return new MenuPackage(
            id: (string) $pkg->id,
            allyId: (string) $pkg->ally_id,
            name: new LocalizedText((string) $pkg->name_es, (string) $pkg->name_en),
            description: new LocalizedText((string) $pkg->description_es, (string) $pkg->description_en),
            durationMinutes: (int) $pkg->duration_minutes,
            minGuests: (int) $pkg->min_guests,
            maxGuests: (int) $pkg->max_guests,
            courses: $courses,
            tiers: self::tiersByPackage($tierRows)[$packageId] ?? [],
            active: (bool) $pkg->active,
        );
    }

    /**
     * @param  iterable<stdClass>  $rows  Filas de `package_price_tiers` ya ordenadas por `min_guests`.
     * @return array<string, list<PriceTier>>
     */
    private static function tiersByPackage(iterable $rows): array
    {
        $grouped = [];
        foreach ($rows as $t) {
            $grouped[(string) $t->package_id][] = new PriceTier(
                (int) $t->min_guests,
                (int) $t->max_guests,
                Money::fromCents((int) $t->price_per_person_cents),
            );
        }

        return $grouped;
    }

    /** Texto bilingüe opcional: `null` si ambos idiomas están vacíos (como `p.pairing_es || p.pairing_en` del TS). */
    private static function optionalText(mixed $es, mixed $en): ?LocalizedText
    {
        $es = $es === null ? '' : (string) $es;
        $en = $en === null ? '' : (string) $en;

        return $es !== '' || $en !== '' ? new LocalizedText($es, $en) : null;
    }

    /** Día de la semana ISO (1 = lunes) de una fecha local "YYYY-MM-DD"; 0 si la fecha no es válida (no coincide con nada). */
    private static function isoWeekdayOf(string $date): int
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));

        return $parsed === false || $parsed->format('Y-m-d') !== $date ? 0 : (int) $parsed->format('N');
    }

    /**
     * ¿Hay texto? (las cadenas vacías no filtran, como la veracidad de JavaScript).
     *
     * @phpstan-assert-if-true non-empty-string $value
     */
    private static function filled(?string $value): bool
    {
        return $value !== null && $value !== '';
    }

    private static function nullableString(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
