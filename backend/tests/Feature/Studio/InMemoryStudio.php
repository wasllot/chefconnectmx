<?php

declare(strict_types=1);

namespace Tests\Feature\Studio;

use App\Application\Ports\AllyStudioRepository;
use App\Application\Ports\DishDraft;
use App\Application\Ports\PackageDraft;
use App\Application\Ports\ProfilePatch;
use App\Application\Ports\StudioView;
use LogicException;

/** Panel en memoria: solo se lee (`GET /ally/studio`). */
final class InMemoryStudio implements AllyStudioRepository
{
    public function __construct(private readonly StudioView $view) {}

    public function getByUserId(string $userId): ?StudioView
    {
        return $userId === $this->view->userId ? $this->view : null;
    }

    public function updateProfile(string $allyId, ProfilePatch $patch): void
    {
        throw new LogicException('solo lectura');
    }

    public function setZones(string $allyId, array $zoneIds): void
    {
        throw new LogicException('solo lectura');
    }

    public function setCuisines(string $allyId, array $cuisineIds): void
    {
        throw new LogicException('solo lectura');
    }

    public function setPayoutAccount(string $allyId, string $clabe): void
    {
        throw new LogicException('solo lectura');
    }

    public function upsertDish(string $allyId, DishDraft $dish, string $newId): ?string
    {
        throw new LogicException('solo lectura');
    }

    public function archiveDish(string $allyId, string $dishId): bool
    {
        throw new LogicException('solo lectura');
    }

    public function savePackage(string $allyId, PackageDraft $draft): ?string
    {
        throw new LogicException('solo lectura');
    }

    public function archivePackage(string $allyId, string $packageId): bool
    {
        throw new LogicException('solo lectura');
    }

    public function setAvailability(string $allyId, array $windows, array $blockedDates): void
    {
        throw new LogicException('solo lectura');
    }

    public function setMedia(string $allyId, ?string $avatarPath = null, ?array $galleryPaths = null): void
    {
        throw new LogicException('solo lectura');
    }
}
