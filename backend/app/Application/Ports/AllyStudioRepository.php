<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Catalog\WeeklyWindow;

/** Escritura y lectura del panel del aliado (perfil, platillos, paquetes, disponibilidad y fotos). */
interface AllyStudioRepository
{
    /** El panel completo del aliado dueño de esa cuenta, o `null` si el usuario no tiene perfil de aliado. */
    public function getByUserId(string $userId): ?StudioView;

    public function updateProfile(string $allyId, ProfilePatch $patch): void;

    /** @param  list<string>  $zoneIds */
    public function setZones(string $allyId, array $zoneIds): void;

    /** @param  list<string>  $cuisineIds */
    public function setCuisines(string $allyId, array $cuisineIds): void;

    /** Guarda la CLABE (ya validada, en claro; el repositorio la cifra). */
    public function setPayoutAccount(string $allyId, string $clabe): void;

    /**
     * Crea o actualiza un platillo y devuelve su id (`$newId` si se crea). `null` si el id no es de este aliado.
     */
    public function upsertDish(string $allyId, DishDraft $dish, string $newId): ?string;

    /** Archiva el platillo y lo quita de los tiempos de los paquetes. `false` si no es de este aliado. */
    public function archiveDish(string $allyId, string $dishId): bool;

    /**
     * Guarda el paquete completo (tiempos, platillos y escalones). Si el paquete ya tiene reservas, se conserva
     * intacto y archivado, y se crea uno nuevo (las reservas viejas siguen apuntando a lo que se contrató).
     * Los escalones se reescriben completos bajo el candado del paquete (no hay restricción `EXCLUDE` en MySQL).
     * Devuelve el id del paquete vigente, o `null` si el id existente no es de este aliado.
     */
    public function savePackage(string $allyId, PackageDraft $draft): ?string;

    /** Archiva el paquete. `false` si no es de este aliado. */
    public function archivePackage(string $allyId, string $packageId): bool;

    /**
     * Reemplaza el horario semanal y las fechas bloqueadas.
     *
     * @param  list<WeeklyWindow>  $windows
     * @param  list<string>  $blockedDates  Fechas locales (YYYY-MM-DD).
     */
    public function setAvailability(string $allyId, array $windows, array $blockedDates): void;

    /**
     * Guarda las rutas de las fotos. `null` = no cambiar ese campo (en el TS era `undefined`); `galleryPaths` reemplaza la
     * galería completa.
     *
     * @param  ?list<string>  $galleryPaths
     */
    public function setMedia(string $allyId, ?string $avatarPath = null, ?array $galleryPaths = null): void;
}
