<?php

declare(strict_types=1);

namespace App\Contracts\Repositories;

interface AdminClassRepositoryPort
{
    /**
     * @param list<int> $seasonIds
     * @return array<int, list<array<string, mixed>>>
     */
    public function findGroupedBySeasonIds(array $seasonIds): array;

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array;

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function create(int $seasonId, int $tenantId, array $data): array;

    /** @param array<string, mixed> $data @return array<string, mixed>|null */
    public function update(int $id, array $data): ?array;

    public function seedDefaultsForSeason(int $seasonId, int $tenantId): void;
}
