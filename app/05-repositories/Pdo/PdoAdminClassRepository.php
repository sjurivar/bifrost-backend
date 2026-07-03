<?php

declare(strict_types=1);

namespace App\Repositories\Pdo;

use App\Contracts\Repositories\AdminClassRepositoryPort;
use App\Support\ClassDefaults;

final class PdoAdminClassRepository implements AdminClassRepositoryPort
{
    private readonly bool $legacyJaktfelt;

    private readonly string $classesTable;

    public function __construct(private readonly \PDO $pdo)
    {
        $this->legacyJaktfelt = $this->tableExists('jaktfelt_classes');
        $this->classesTable = $this->legacyJaktfelt ? 'jaktfelt_classes' : 'classes';
    }

    public function findGroupedBySeasonIds(array $seasonIds): array
    {
        $seasonIds = array_values(array_unique(array_filter(
            array_map('intval', $seasonIds),
            static fn (int $id): bool => $id > 0
        )));
        if ($seasonIds === [] || !$this->tableExists($this->classesTable) || !$this->hasSeasonIdColumn()) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($seasonIds), '?'));
        $stmt = $this->pdo->prepare(
            'SELECT * FROM ' . $this->classesTable . '
             WHERE season_id IN (' . $placeholders . ')
             ORDER BY sort_order ASC, name ASC'
        );
        $stmt->execute($seasonIds);

        $grouped = [];
        foreach ($stmt->fetchAll() as $row) {
            if (!is_array($row)) {
                continue;
            }
            $sid = (int) ($row['season_id'] ?? 0);
            if ($sid < 1) {
                continue;
            }
            $grouped[$sid][] = $this->hydrateClass($row);
        }

        return $grouped;
    }

    public function findById(int $id): ?array
    {
        if ($id < 1 || !$this->tableExists($this->classesTable) || !$this->hasSeasonIdColumn()) {
            return null;
        }

        $stmt = $this->pdo->prepare('SELECT * FROM ' . $this->classesTable . ' WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->hydrateClass($row);
    }

    public function create(int $seasonId, int $tenantId, array $data): array
    {
        if ($seasonId < 1) {
            throw new \InvalidArgumentException('Ugyldig sesong');
        }

        $code = $this->normalizeCode((string) ($data['code'] ?? ''));
        $name = trim((string) ($data['name'] ?? ''));
        $sortOrder = max(0, min(999, (int) ($data['sort_order'] ?? 0)));
        $publicListMode = $this->normalizePublicListMode((string) ($data['public_list_mode'] ?? 'scoring'));

        if ($this->legacyJaktfelt) {
            $stmt = $this->pdo->prepare(
                'INSERT INTO jaktfelt_classes (code, name, sort_order, public_list_mode, season_id)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$code, $name, $sortOrder, $publicListMode, $seasonId]);
        } else {
            $stmt = $this->pdo->prepare(
                'INSERT INTO classes (tenant_id, season_id, code, name, sort_order, public_list_mode)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$tenantId, $seasonId, $code, $name, $sortOrder, $publicListMode]);
        }

        $class = $this->findById((int) $this->pdo->lastInsertId());
        if ($class === null) {
            throw new \RuntimeException('Kunne ikke lese opprettet klasse');
        }

        return $class;
    }

    public function update(int $id, array $data): ?array
    {
        $existing = $this->findById($id);
        if ($existing === null) {
            return null;
        }

        $code = $this->normalizeCode((string) ($data['code'] ?? $existing['code'] ?? ''));
        $name = trim((string) ($data['name'] ?? $existing['name'] ?? ''));
        $sortOrder = max(0, min(999, (int) ($data['sort_order'] ?? $existing['sort_order'] ?? 0)));
        $publicListMode = $this->normalizePublicListMode(
            (string) ($data['public_list_mode'] ?? $existing['public_list_mode'] ?? 'scoring')
        );

        $stmt = $this->pdo->prepare(
            'UPDATE ' . $this->classesTable . '
             SET code = ?, name = ?, sort_order = ?, public_list_mode = ?
             WHERE id = ?'
        );
        $stmt->execute([$code, $name, $sortOrder, $publicListMode, $id]);

        return $this->findById($id);
    }

    public function seedDefaultsForSeason(int $seasonId, int $tenantId): void
    {
        if ($seasonId < 1 || !$this->tableExists($this->classesTable) || !$this->hasSeasonIdColumn()) {
            return;
        }

        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM ' . $this->classesTable . ' WHERE season_id = ?'
        );
        $stmt->execute([$seasonId]);
        if ((int) $stmt->fetchColumn() > 0) {
            return;
        }

        foreach (ClassDefaults::standardSet() as $def) {
            try {
                $this->create($seasonId, $tenantId, $def);
            } catch (\Throwable) {
                // Skip duplicates if race or partial seed.
            }
        }
    }

    private function normalizeCode(string $code): string
    {
        $code = strtolower(trim($code));
        $code = preg_replace('/[^a-z0-9_]+/', '_', $code) ?? '';
        $code = trim($code, '_');

        return $code;
    }

    private function normalizePublicListMode(string $mode): string
    {
        return strtolower(trim($mode)) === 'roster' ? 'roster' : 'scoring';
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function hydrateClass(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'season_id' => (int) ($row['season_id'] ?? 0),
            'tenant_id' => isset($row['tenant_id']) ? (int) $row['tenant_id'] : null,
            'code' => (string) ($row['code'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
            'sort_order' => (int) ($row['sort_order'] ?? 0),
            'public_list_mode' => $this->normalizePublicListMode((string) ($row['public_list_mode'] ?? 'scoring')),
        ];
    }

    private function hasSeasonIdColumn(): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND COLUMN_NAME = \'season_id\''
        );
        $stmt->execute([$this->classesTable]);

        return (int) $stmt->fetchColumn() > 0;
    }

    private function tableExists(string $table): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
        );
        $stmt->execute([$table]);

        return (int) $stmt->fetchColumn() > 0;
    }
}
