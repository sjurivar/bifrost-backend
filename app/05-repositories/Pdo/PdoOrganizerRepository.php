<?php

declare(strict_types=1);

namespace App\Repositories\Pdo;

use App\Contracts\Repositories\OrganizerRepositoryPort;

final class PdoOrganizerRepository implements OrganizerRepositoryPort
{
    private readonly bool $legacyJaktfelt;
    private readonly string $seasonsTable;
    private readonly ?string $competitionsTable;

    public function __construct(private readonly \PDO $pdo)
    {
        $this->legacyJaktfelt = $this->tableExists('jaktfelt_seasons');
        $this->seasonsTable = $this->legacyJaktfelt ? 'jaktfelt_seasons' : 'seasons';
        $this->competitionsTable = $this->tableExists('jaktfelt_competitions')
            ? 'jaktfelt_competitions'
            : ($this->tableExists('competitions') ? 'competitions' : null);
    }

    public function listMembershipsForUser(int $authUserId): array
    {
        if (!$this->tableExists('organization_members')) {
            return [];
        }
        $stmt = $this->pdo->prepare(
            'SELECT m.organization_id, m.role, o.tenant_id, o.name AS organization_name, o.status AS organization_status,
                    t.slug AS tenant_slug, t.name AS tenant_name
             FROM organization_members m
             INNER JOIN organizations o ON o.id = m.organization_id
             INNER JOIN tenants t ON t.id = o.tenant_id
             WHERE m.auth_user_id = ?
             ORDER BY o.name'
        );
        $stmt->execute([$authUserId]);

        return array_map(static fn (array $row): array => [
            'organization_id' => (int) $row['organization_id'],
            'role' => (string) $row['role'],
            'tenant_id' => (int) $row['tenant_id'],
            'organization_name' => (string) $row['organization_name'],
            'organization_status' => (string) $row['organization_status'],
            'tenant_slug' => (string) $row['tenant_slug'],
            'tenant_name' => (string) $row['tenant_name'],
        ], $stmt->fetchAll() ?: []);
    }

    public function listSeasonAccessForUser(int $authUserId): array
    {
        if (!$this->tableExists('organization_season_approvals')) {
            return [];
        }
        $stmt = $this->pdo->prepare(
            'SELECT a.organization_id, a.season_id, a.status, s.name AS season_name, s.year AS season_year
             FROM organization_season_approvals a
             INNER JOIN organization_members m ON m.organization_id = a.organization_id AND m.auth_user_id = ?
             LEFT JOIN ' . $this->seasonsTable . ' s ON s.id = a.season_id
             ORDER BY a.organization_id, a.season_id DESC'
        );
        $stmt->execute([$authUserId]);

        return array_map(static fn (array $row): array => [
            'organization_id' => (int) $row['organization_id'],
            'season_id' => (int) $row['season_id'],
            'status' => (string) $row['status'],
            'season_name' => (string) ($row['season_name'] ?? ''),
            'season_year' => isset($row['season_year']) ? (int) $row['season_year'] : null,
        ], $stmt->fetchAll() ?: []);
    }

    public function findMembership(int $organizationId, int $authUserId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT m.id, m.organization_id, m.auth_user_id, m.role
             FROM organization_members m
             WHERE m.organization_id = ? AND m.auth_user_id = ? LIMIT 1'
        );
        $stmt->execute([$organizationId, $authUserId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function findActiveSeasonForTenant(int $tenantId): ?array
    {
        $orgModeSql = $this->organizerModeSelectSql('s');

        if ($this->legacyJaktfelt && $this->tableExists('tenant_legacy_bindings')) {
            $stmt = $this->pdo->prepare(
                'SELECT s.id, s.name, s.year, s.is_active, ' . $orgModeSql . '
                 FROM jaktfelt_seasons s
                 INNER JOIN tenant_legacy_bindings tlb
                    ON tlb.legacy_table = \'jaktfelt_seasons\' AND tlb.legacy_id = s.id AND tlb.tenant_id = ?
                 WHERE s.is_active = 1
                 ORDER BY s.year DESC, s.id DESC LIMIT 1'
            );
            $stmt->execute([$tenantId]);
            $row = $stmt->fetch();
            if ($row !== false) {
                return $this->hydrateSeason($row);
            }

            if ($this->columnExists('jaktfelt_seasons', 'domain_host') && $this->tableExists('tenant_domains')) {
                $stmt = $this->pdo->prepare(
                    'SELECT s.id, s.name, s.year, s.is_active, ' . $orgModeSql . '
                     FROM jaktfelt_seasons s
                     INNER JOIN tenant_domains td
                        ON td.tenant_id = ? AND td.purpose = \'public\'
                        AND LOWER(TRIM(s.domain_host)) = LOWER(TRIM(td.host))
                     WHERE s.is_active = 1
                     ORDER BY s.year DESC, s.id DESC LIMIT 1'
                );
                $stmt->execute([$tenantId]);
                $row = $stmt->fetch();
                if ($row !== false) {
                    return $this->hydrateSeason($row);
                }
            }

            if ($this->tableExists('tenants')) {
                $tenantStmt = $this->pdo->prepare(
                    'SELECT tenant_type FROM tenants WHERE id = ? LIMIT 1'
                );
                $tenantStmt->execute([$tenantId]);
                $tenantType = (string) ($tenantStmt->fetchColumn() ?: '');
                if ($tenantType === 'cup') {
                    $stmt = $this->pdo->prepare(
                        'SELECT s.id, s.name, s.year, s.is_active, ' . $orgModeSql . '
                         FROM jaktfelt_seasons s
                         WHERE s.is_active = 1
                         ORDER BY s.year DESC, s.id DESC LIMIT 1'
                    );
                    $stmt->execute();
                    $row = $stmt->fetch();
                    if ($row !== false) {
                        return $this->hydrateSeason($row);
                    }
                }
            }
        }

        if ($this->tableExists('seasons')) {
            $stmt = $this->pdo->prepare(
                'SELECT s.id, s.name, s.year, s.is_active, s.tenant_id, ' . $orgModeSql . '
                 FROM seasons s
                 WHERE s.tenant_id = ? AND s.is_active = 1
                 ORDER BY s.year DESC, s.id DESC LIMIT 1'
            );
            $stmt->execute([$tenantId]);
            $row = $stmt->fetch();

            return $row === false ? null : $this->hydrateSeason($row);
        }

        return null;
    }

    public function findSeasonById(int $seasonId): ?array
    {
        $orgModeSql = $this->organizerModeSelectSql();
        $stmt = $this->pdo->prepare(
            'SELECT id, name, year, is_active, ' . $orgModeSql . '
             FROM ' . $this->seasonsTable . ' WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$seasonId]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->hydrateSeason($row);
    }

    public function listRoundsForSeason(int $seasonId): array
    {
        if ($seasonId < 1) {
            return [];
        }

        $roundsTable = $this->tableExists('jaktfelt_rounds')
            ? 'jaktfelt_rounds'
            : ($this->tableExists('rounds') ? 'rounds' : null);
        if ($roundsTable === null) {
            return [];
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, season_id, round_number, name, start_date, end_date, result_deadline, is_active
             FROM ' . $roundsTable . '
             WHERE season_id = ?
             ORDER BY round_number ASC, id ASC'
        );
        $stmt->execute([$seasonId]);

        return array_map(fn (array $row): array => $this->hydrateRound($row), $stmt->fetchAll() ?: []);
    }

    public function findRoundById(int $roundId): ?array
    {
        if ($roundId < 1) {
            return null;
        }

        $roundsTable = $this->tableExists('jaktfelt_rounds')
            ? 'jaktfelt_rounds'
            : ($this->tableExists('rounds') ? 'rounds' : null);
        if ($roundsTable === null) {
            return null;
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, season_id, round_number, name, start_date, end_date, result_deadline, is_active
             FROM ' . $roundsTable . ' WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$roundId]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->hydrateRound($row);
    }

    public function resolveSeasonTenantId(int $seasonId): int
    {
        if ($seasonId < 1) {
            return 0;
        }

        if ($this->legacyJaktfelt && $this->tableExists('tenant_legacy_bindings')) {
            $stmt = $this->pdo->prepare(
                'SELECT tenant_id FROM tenant_legacy_bindings
                 WHERE legacy_table = \'jaktfelt_seasons\' AND legacy_id = ?
                 LIMIT 1'
            );
            $stmt->execute([$seasonId]);
            $tenantId = $stmt->fetchColumn();
            if ($tenantId !== false) {
                return (int) $tenantId;
            }
        }

        if ($this->tableExists('seasons')) {
            $stmt = $this->pdo->prepare('SELECT tenant_id FROM seasons WHERE id = ? LIMIT 1');
            $stmt->execute([$seasonId]);
            $tenantId = $stmt->fetchColumn();
            if ($tenantId !== false) {
                return (int) $tenantId;
            }
        }

        return 0;
    }

    public function createSeasonApproval(array $data): array
    {
        if (!$this->tableExists('organization_season_approvals')) {
            throw new \RuntimeException(
                'Mangler database-tabell organization_season_approvals. Kjør migrasjon bifrost_016_organizer_portal.sql.'
            );
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO organization_season_approvals
                (organization_id, season_id, status, requested_by_auth_user_id, reviewed_by_auth_user_id, reviewed_at, rejection_reason)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int) $data['organization_id'],
            (int) $data['season_id'],
            $data['status'] ?? 'pending',
            (int) $data['requested_by_auth_user_id'],
            $data['reviewed_by_auth_user_id'] ?? null,
            $data['reviewed_at'] ?? null,
            $data['rejection_reason'] ?? null,
        ]);

        return $this->findSeasonApproval((int) $data['organization_id'], (int) $data['season_id']) ?? [];
    }

    public function findSeasonApproval(int $organizationId, int $seasonId): ?array
    {
        if (!$this->tableExists('organization_season_approvals')) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT id, organization_id, season_id, status, requested_by_auth_user_id,
                    reviewed_by_auth_user_id, reviewed_at, rejection_reason, created_at
             FROM organization_season_approvals
             WHERE organization_id = ? AND season_id = ? LIMIT 1'
        );
        $stmt->execute([$organizationId, $seasonId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function findSeasonApprovalById(int $id): ?array
    {
        if (!$this->tableExists('organization_season_approvals')) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM organization_season_approvals WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function listPendingApprovals(?int $tenantId = null, ?int $seasonId = null): array
    {
        if (!$this->tableExists('organization_season_approvals')) {
            return [];
        }
        $sql = 'SELECT a.id, a.organization_id, a.season_id, a.status, a.requested_by_auth_user_id,
                       a.created_at, o.name AS organization_name, o.tenant_id,
                       u.name AS requester_name, u.email AS requester_email,
                       s.name AS season_name, s.year AS season_year
                FROM organization_season_approvals a
                INNER JOIN organizations o ON o.id = a.organization_id
                INNER JOIN auth_users u ON u.id = a.requested_by_auth_user_id
                LEFT JOIN ' . $this->seasonsTable . ' s ON s.id = a.season_id
                WHERE a.status = \'pending\'';
        $params = [];
        if ($tenantId !== null && $tenantId > 0) {
            $sql .= ' AND o.tenant_id = ?';
            $params[] = $tenantId;
        }
        if ($seasonId !== null && $seasonId > 0) {
            $sql .= ' AND a.season_id = ?';
            $params[] = $seasonId;
        }
        $sql .= ' ORDER BY a.created_at ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    public function updateSeasonApproval(int $id, array $data): ?array
    {
        $stmt = $this->pdo->prepare(
            'UPDATE organization_season_approvals
             SET status = ?, reviewed_by_auth_user_id = ?, reviewed_at = ?, rejection_reason = ?
             WHERE id = ?'
        );
        $stmt->execute([
            $data['status'],
            $data['reviewed_by_auth_user_id'] ?? null,
            $data['reviewed_at'] ?? null,
            $data['rejection_reason'] ?? null,
            $id,
        ]);
        $find = $this->pdo->prepare('SELECT * FROM organization_season_approvals WHERE id = ? LIMIT 1');
        $find->execute([$id]);
        $row = $find->fetch();

        return $row === false ? null : $row;
    }

    public function approveOrganizationForNewSeason(int $organizationId, int $seasonId): void
    {
        if (!$this->tableExists('organization_season_approvals')) {
            return;
        }
        $existing = $this->findSeasonApproval($organizationId, $seasonId);
        if ($existing !== null) {
            return;
        }
        $prev = $this->pdo->prepare(
            'SELECT requested_by_auth_user_id FROM organization_season_approvals
             WHERE organization_id = ? AND status = \'approved\'
             ORDER BY season_id DESC LIMIT 1'
        );
        $prev->execute([$organizationId]);
        $prevRow = $prev->fetch();
        if ($prevRow === false) {
            return;
        }
        $this->createSeasonApproval([
            'organization_id' => $organizationId,
            'season_id' => $seasonId,
            'status' => 'approved',
            'requested_by_auth_user_id' => (int) ($prevRow['requested_by_auth_user_id'] ?? 0),
            'reviewed_by_auth_user_id' => null,
            'reviewed_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function listCompetitionsForOrganizer(int $legacyOrganizerId, int $seasonId): array
    {
        if ($this->competitionsTable === null || $legacyOrganizerId < 1) {
            return [];
        }
        $stmt = $this->pdo->prepare(
            'SELECT id, name, location, competition_date, is_published, round_id, organizer_id
             FROM ' . $this->competitionsTable . '
             WHERE organizer_id = ? AND season_id = ?
             ORDER BY competition_date ASC, name ASC'
        );
        $stmt->execute([$legacyOrganizerId, $seasonId]);

        return $stmt->fetchAll() ?: [];
    }

    public function findCompetitionById(int $id): ?array
    {
        if ($this->competitionsTable === null) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM ' . $this->competitionsTable . ' WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function createCompetition(array $data): array
    {
        if ($this->competitionsTable === null) {
            throw new \RuntimeException('Competitions table not available');
        }
        $columns = [
            'season_id', 'round_id', 'organizer_id', 'name', 'description', 'location', 'competition_date',
            'registration_start', 'registration_end', 'advance_registration_enabled',
            'antall_skyttere_per_lag', 'antall_lag', 'minutter_mellom_lag', 'is_published', 'scoring_mode',
        ];
        $values = [
            (int) $data['season_id'],
            $data['round_id'] ?? null,
            (int) $data['organizer_id'],
            $data['name'],
            $data['description'] ?? null,
            $data['location'] ?? null,
            $data['competition_date'] ?? null,
            $data['registration_start'] ?? null,
            $data['registration_end'] ?? null,
            !empty($data['advance_registration_enabled']) ? 1 : 0,
            (int) ($data['shooters_per_slot'] ?? 6),
            (int) ($data['slot_count'] ?? 4),
            (int) ($data['minutes_between_slots'] ?? 60),
            !empty($data['is_published']) ? 1 : 0,
            $data['scoring_mode'] ?? 'njff',
        ];
        if ($this->columnExists($this->competitionsTable, 'invitation_text')) {
            $columns[] = 'invitation_text';
            $values[] = $data['invitation_text'] ?? null;
        }
        if ($this->columnExists($this->competitionsTable, 'tiebreaker_figure_order')) {
            $columns[] = 'tiebreaker_figure_order';
            $order = $data['tiebreaker_figure_order'] ?? null;
            $values[] = is_array($order) ? json_encode(array_values($order), JSON_THROW_ON_ERROR) : null;
        }
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $stmt = $this->pdo->prepare(
            'INSERT INTO ' . $this->competitionsTable . ' (' . implode(', ', $columns) . ') VALUES (' . $placeholders . ')'
        );
        $stmt->execute($values);
        $id = (int) $this->pdo->lastInsertId();

        return $this->findCompetitionById($id) ?? [];
    }

    public function updateCompetition(int $id, array $data): ?array
    {
        if ($this->competitionsTable === null) {
            return null;
        }
        $fields = [];
        $params = [];
        $map = [
            'name' => 'name',
            'description' => 'description',
            'location' => 'location',
            'competition_date' => 'competition_date',
            'registration_start' => 'registration_start',
            'registration_end' => 'registration_end',
            'round_id' => 'round_id',
            'shooters_per_slot' => 'antall_skyttere_per_lag',
            'slot_count' => 'antall_lag',
            'minutes_between_slots' => 'minutter_mellom_lag',
            'scoring_mode' => 'scoring_mode',
        ];
        foreach ($map as $key => $col) {
            if (array_key_exists($key, $data)) {
                $fields[] = $col . ' = ?';
                $params[] = $data[$key];
            }
        }
        if (array_key_exists('is_published', $data)) {
            $fields[] = 'is_published = ?';
            $params[] = !empty($data['is_published']) ? 1 : 0;
        }
        if (array_key_exists('advance_registration_enabled', $data)) {
            $fields[] = 'advance_registration_enabled = ?';
            $params[] = !empty($data['advance_registration_enabled']) ? 1 : 0;
        }
        if (array_key_exists('invitation_text', $data) && $this->columnExists($this->competitionsTable, 'invitation_text')) {
            $fields[] = 'invitation_text = ?';
            $params[] = $data['invitation_text'] !== '' ? $data['invitation_text'] : null;
        }
        if (array_key_exists('tiebreaker_figure_order', $data) && $this->columnExists($this->competitionsTable, 'tiebreaker_figure_order')) {
            $fields[] = 'tiebreaker_figure_order = ?';
            $order = $data['tiebreaker_figure_order'];
            $params[] = is_array($order) ? json_encode(array_values($order), JSON_THROW_ON_ERROR) : null;
        }
        if ($fields === []) {
            return $this->findCompetitionById($id);
        }
        $params[] = $id;
        $stmt = $this->pdo->prepare(
            'UPDATE ' . $this->competitionsTable . ' SET ' . implode(', ', $fields) . ' WHERE id = ?'
        );
        $stmt->execute($params);

        return $this->findCompetitionById($id);
    }

    public function resolveLegacyOrganizerId(int $organizationId): ?int
    {
        $stmt = $this->pdo->prepare(
            'SELECT legacy_jaktfelt_organizer_id FROM organizations WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$organizationId]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        $legacyId = (int) ($row['legacy_jaktfelt_organizer_id'] ?? 0);

        return $legacyId > 0 ? $legacyId : null;
    }

    public function generateSlots(int $competitionId, int $slotCount, int $shootersPerSlot, int $minutesBetween, string $firstStartTime): void
    {
        if (!$this->tableExists('jaktfelt_competition_signup_slots')
            || !$this->tableExists('jaktfelt_competition_signup_figures')) {
            return;
        }
        $delFig = $this->pdo->prepare(
            'DELETE f FROM jaktfelt_competition_signup_figures f
             INNER JOIN jaktfelt_competition_signup_slots s ON s.id = f.slot_id
             WHERE s.competition_id = ?'
        );
        $delFig->execute([$competitionId]);
        $delSlots = $this->pdo->prepare('DELETE FROM jaktfelt_competition_signup_slots WHERE competition_id = ?');
        $delSlots->execute([$competitionId]);

        $time = \DateTime::createFromFormat('H:i', $firstStartTime) ?: new \DateTime('09:00');
        for ($slot = 1; $slot <= $slotCount; $slot++) {
            $slotStmt = $this->pdo->prepare(
                'INSERT INTO jaktfelt_competition_signup_slots (competition_id, slot_number, start_time, is_reserved, is_roster_locked, is_locked)
                 VALUES (?, ?, ?, 0, 0, 0)'
            );
            $slotStmt->execute([$competitionId, $slot, $time->format('H:i:s')]);
            $slotId = (int) $this->pdo->lastInsertId();
            for ($fig = 1; $fig <= $shootersPerSlot; $fig++) {
                $figStmt = $this->pdo->prepare(
                    'INSERT INTO jaktfelt_competition_signup_figures (slot_id, figure_number, is_reserved)
                     VALUES (?, ?, 0)'
                );
                $figStmt->execute([$slotId, $fig]);
            }
            if ($slot < $slotCount) {
                $time->modify('+' . $minutesBetween . ' minutes');
            }
        }
    }

    public function deleteSlotRegistration(int $competitionId, int $slotNumber, int $figureNumber): bool
    {
        if (!$this->tableExists('jaktfelt_competition_signup_figures')) {
            return false;
        }
        $stmt = $this->pdo->prepare(
            'UPDATE jaktfelt_competition_signup_figures f
             INNER JOIN jaktfelt_competition_signup_slots s ON s.id = f.slot_id
             SET f.participant_id = NULL, f.registered_via = NULL, f.registered_by_user_id = NULL
             WHERE s.competition_id = ? AND s.slot_number = ? AND f.figure_number = ? AND f.is_reserved = 0'
        );
        $stmt->execute([$competitionId, $slotNumber, $figureNumber]);

        return $stmt->rowCount() > 0;
    }

    public function searchParticipants(string $query, int $limit = 20): array
    {
        if (!$this->tableExists('jaktfelt_participants')) {
            return [];
        }
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], trim($query)) . '%';
        $stmt = $this->pdo->prepare(
            'SELECT p.id, p.first_name, p.last_name, p.phone, pi.value AS jaktfelt_id
             FROM jaktfelt_participants p
             LEFT JOIN jaktfelt_participant_identifiers pi ON pi.participant_id = p.id AND pi.identifier_type = \'jaktfelt_id\'
             WHERE p.first_name LIKE ? OR p.last_name LIKE ? OR CONCAT(p.first_name, \' \', p.last_name) LIKE ?
                OR p.phone LIKE ? OR pi.value LIKE ?
             ORDER BY p.last_name, p.first_name LIMIT ' . max(1, min(50, $limit))
        );
        $stmt->execute([$like, $like, $like, $like, $like]);

        return $stmt->fetchAll() ?: [];
    }

    public function listOrgParticipants(int $organizationId): array
    {
        if (!$this->tableExists('jaktfelt_participants')) {
            return [];
        }
        $stmt = $this->pdo->prepare(
            'SELECT p.id, p.first_name, p.last_name, p.phone, p.date_of_birth, p.source,
                    pi.value AS jaktfelt_id
             FROM jaktfelt_participants p
             LEFT JOIN jaktfelt_participant_identifiers pi ON pi.participant_id = p.id AND pi.identifier_type = \'jaktfelt_id\'
             WHERE p.owner_organization_id = ?
             ORDER BY p.last_name, p.first_name'
        );
        $stmt->execute([$organizationId]);

        return $stmt->fetchAll() ?: [];
    }

    public function createOrgParticipant(int $organizationId, array $data): array
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO jaktfelt_participants (first_name, last_name, phone, date_of_birth, owner_organization_id, source)
             VALUES (?, ?, ?, ?, ?, \'organizer_registered\')'
        );
        $stmt->execute([
            $data['first_name'],
            $data['last_name'],
            $data['phone'] ?? null,
            $data['date_of_birth'] ?? null,
            $organizationId,
        ]);
        $id = (int) $this->pdo->lastInsertId();
        $find = $this->pdo->prepare('SELECT * FROM jaktfelt_participants WHERE id = ?');
        $find->execute([$id]);

        return $find->fetch() ?: [];
    }

    public function updateOrgParticipant(int $participantId, int $organizationId, array $data): ?array
    {
        $stmt = $this->pdo->prepare(
            'UPDATE jaktfelt_participants SET first_name = ?, last_name = ?, phone = ?, date_of_birth = ?
             WHERE id = ? AND owner_organization_id = ?'
        );
        $stmt->execute([
            $data['first_name'],
            $data['last_name'],
            $data['phone'] ?? null,
            $data['date_of_birth'] ?? null,
            $participantId,
            $organizationId,
        ]);
        if ($stmt->rowCount() < 1) {
            return null;
        }
        $find = $this->pdo->prepare('SELECT * FROM jaktfelt_participants WHERE id = ?');
        $find->execute([$participantId]);

        return $find->fetch() ?: null;
    }

    public function listCompetitionResults(int $competitionId): array
    {
        if (!$this->tableExists('jaktfelt_competition_results')) {
            return [];
        }

        $table = 'jaktfelt_competition_results';
        if ($this->columnExists($table, 'total_score')) {
            $orderBy = 'total_score DESC';
        } elseif ($this->columnExists($table, 'slot_id') && $this->columnExists($table, 'figure_number')) {
            $orderBy = 'slot_id ASC, figure_number ASC';
        } else {
            $orderBy = 'id ASC';
        }

        $stmt = $this->pdo->prepare(
            'SELECT * FROM ' . $table . ' WHERE competition_id = ? ORDER BY ' . $orderBy
        );
        $stmt->execute([$competitionId]);

        return $stmt->fetchAll() ?: [];
    }

    public function mapParticipantClassLabels(array $participantIds): array
    {
        $participantIds = array_values(array_unique(array_filter(array_map(
            static fn (mixed $id): int => (int) $id,
            $participantIds
        ), static fn (int $id): bool => $id > 0)));

        if ($participantIds === []
            || !$this->tableExists('jaktfelt_participant_classes')
            || !$this->tableExists('jaktfelt_classes')) {
            return [];
        }

        $today = date('Y-m-d');
        $placeholders = implode(',', array_fill(0, count($participantIds), '?'));
        $stmt = $this->pdo->prepare(
            'SELECT pc.participant_id, pc.class_id, c.name AS class_name '
            . 'FROM jaktfelt_participant_classes pc '
            . 'INNER JOIN jaktfelt_classes c ON c.id = pc.class_id '
            . 'WHERE pc.participant_id IN (' . $placeholders . ') '
            . 'AND pc.from_date <= ? AND (pc.to_date IS NULL OR pc.to_date >= ?) '
            . 'ORDER BY pc.participant_id ASC, pc.from_date DESC'
        );
        $stmt->execute([...$participantIds, $today, $today]);

        $out = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $pid = (int) ($row['participant_id'] ?? 0);
            if ($pid < 1 || isset($out[$pid])) {
                continue;
            }
            $classId = (int) ($row['class_id'] ?? 0);
            if ($classId < 1) {
                continue;
            }
            $out[$pid] = [
                'class_id' => $classId,
                'class_name' => trim((string) ($row['class_name'] ?? '')),
            ];
        }

        return $out;
    }

    public function saveCompetitionResult(int $competitionId, int $participantId, array $scores): void
    {
        if (!$this->tableExists('jaktfelt_competition_results')) {
            return;
        }

        $table = 'jaktfelt_competition_results';
        $holds = is_array($scores['holds_normalized'] ?? null) ? $scores['holds_normalized'] : [];
        $envelope = ['holds_normalized' => $holds];
        if (array_key_exists('tiebreaker_poeng', $scores) && $scores['tiebreaker_poeng'] !== null) {
            $envelope['tiebreaker_poeng'] = $scores['tiebreaker_poeng'];
        }
        $json = json_encode($envelope, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $slotId = (int) ($scores['slot_id'] ?? 0);
        $figureNumber = (int) ($scores['figure_number'] ?? 0);

        $existing = $this->pdo->prepare(
            'SELECT id FROM ' . $table . ' WHERE competition_id = ? AND participant_id = ? LIMIT 1'
        );
        $existing->execute([$competitionId, $participantId]);
        $row = $existing->fetch();
        if ($row !== false) {
            if ($this->columnExists($table, 'slot_id') && $this->columnExists($table, 'figure_number')) {
                $upd = $this->pdo->prepare(
                    'UPDATE ' . $table . ' SET score_breakdown = ?, slot_id = ?, figure_number = ? WHERE id = ?'
                );
                $upd->execute([$json, $slotId > 0 ? $slotId : null, $figureNumber > 0 ? $figureNumber : null, (int) $row['id']]);
            } else {
                $upd = $this->pdo->prepare(
                    'UPDATE ' . $table . ' SET score_breakdown = ? WHERE id = ?'
                );
                $upd->execute([$json, (int) $row['id']]);
            }

            return;
        }

        if ($slotId <= 0 || $figureNumber <= 0) {
            return;
        }

        $ins = $this->pdo->prepare(
            'INSERT INTO ' . $table . ' (competition_id, slot_id, figure_number, participant_id, score_breakdown)
             VALUES (?, ?, ?, ?, ?)'
        );
        $ins->execute([$competitionId, $slotId, $figureNumber, $participantId, $json]);
    }

    public function setCompetitionApproved(int $competitionId, bool $approved, int $userId): void
    {
        if ($this->competitionsTable === null) {
            return;
        }
        if ($this->tableExists('jaktfelt_competitions')) {
            $stmt = $this->pdo->prepare(
                'UPDATE jaktfelt_competitions SET stevneadmin_approved = ?, stevneadmin_approved_at = ?, stevneadmin_approved_by = ? WHERE id = ?'
            );
            $stmt->execute([
                $approved ? 1 : 0,
                $approved ? date('Y-m-d H:i:s') : null,
                $approved ? $userId : null,
                $competitionId,
            ]);
        }
    }

    public function createInvitation(array $data): array
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO organization_member_invitations
                (organization_id, email, role, token, invited_by_auth_user_id, status, expires_at)
             VALUES (?, ?, ?, ?, ?, \'pending\', ?)'
        );
        $stmt->execute([
            (int) $data['organization_id'],
            strtolower(trim((string) $data['email'])),
            $data['role'],
            $data['token'],
            (int) $data['invited_by_auth_user_id'],
            $data['expires_at'],
        ]);
        $id = (int) $this->pdo->lastInsertId();
        $find = $this->pdo->prepare('SELECT * FROM organization_member_invitations WHERE id = ?');
        $find->execute([$id]);

        return $find->fetch() ?: [];
    }

    public function findInvitationByToken(string $token): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT i.*, o.name AS organization_name
             FROM organization_member_invitations i
             INNER JOIN organizations o ON o.id = i.organization_id
             WHERE i.token = ? LIMIT 1'
        );
        $stmt->execute([$token]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function listInvitations(int $organizationId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM organization_member_invitations
             WHERE organization_id = ? AND status = \'pending\'
             ORDER BY created_at DESC'
        );
        $stmt->execute([$organizationId]);

        return $stmt->fetchAll() ?: [];
    }

    public function revokeInvitation(int $invitationId): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE organization_member_invitations SET status = \'revoked\' WHERE id = ? AND status = \'pending\''
        );
        $stmt->execute([$invitationId]);

        return $stmt->rowCount() > 0;
    }

    public function acceptInvitation(int $invitationId, int $authUserId): ?array
    {
        $find = $this->pdo->prepare('SELECT * FROM organization_member_invitations WHERE id = ? LIMIT 1');
        $find->execute([$invitationId]);
        $inv = $find->fetch();
        if ($inv === false || ($inv['status'] ?? '') !== 'pending') {
            return null;
        }
        $orgId = (int) $inv['organization_id'];
        $role = (string) $inv['role'];
        $memberStmt = $this->pdo->prepare(
            'INSERT INTO organization_members (organization_id, auth_user_id, role)
             VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE role = VALUES(role)'
        );
        $memberStmt->execute([$orgId, $authUserId, $role]);
        $upd = $this->pdo->prepare(
            'UPDATE organization_member_invitations SET status = \'accepted\', accepted_at = NOW() WHERE id = ?'
        );
        $upd->execute([$invitationId]);

        return $inv;
    }

    public function updateMemberRole(int $memberId, string $role): ?array
    {
        $stmt = $this->pdo->prepare('UPDATE organization_members SET role = ? WHERE id = ?');
        $stmt->execute([$role, $memberId]);
        $find = $this->pdo->prepare(
            'SELECT m.*, u.name AS user_name, u.email AS user_email
             FROM organization_members m INNER JOIN auth_users u ON u.id = m.auth_user_id
             WHERE m.id = ?'
        );
        $find->execute([$memberId]);
        $row = $find->fetch();

        return $row === false ? null : $row;
    }

    public function listCupAdminEmails(int $tenantId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT DISTINCT u.email FROM auth_tenant_admin_access ata
             INNER JOIN auth_users u ON u.id = ata.auth_user_id
             WHERE ata.tenant_id = ? AND ata.role = \'CupAdmin\' AND u.is_active = 1'
        );
        $stmt->execute([$tenantId]);
        $emails = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $email = trim((string) ($row['email'] ?? ''));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $emails[] = $email;
            }
        }

        return array_values(array_unique($emails));
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function hydrateRound(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'season_id' => (int) ($row['season_id'] ?? 0),
            'round_number' => (int) ($row['round_number'] ?? 0),
            'name' => (string) ($row['name'] ?? ''),
            'start_date' => (string) ($row['start_date'] ?? ''),
            'end_date' => (string) ($row['end_date'] ?? ''),
            'result_deadline' => (string) ($row['result_deadline'] ?? ''),
            'is_active' => !empty($row['is_active']),
        ];
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function hydrateSeason(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) ($row['name'] ?? ''),
            'year' => isset($row['year']) ? (int) $row['year'] : null,
            'is_active' => !empty($row['is_active']),
            'tenant_id' => isset($row['tenant_id']) ? (int) $row['tenant_id'] : null,
            'organizer_registration_mode' => (string) ($row['organizer_registration_mode'] ?? 'auto'),
        ];
    }

    private function tableExists(string $table): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
        );
        $stmt->execute([$table]);

        return (int) $stmt->fetchColumn() > 0;
    }

    private function columnExists(string $table, string $column): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $stmt->execute([$table, $column]);

        return (int) $stmt->fetchColumn() > 0;
    }

    private function organizerModeSelectSql(?string $alias = null): string
    {
        $table = $this->seasonsTable;
        if (!$this->columnExists($table, 'organizer_registration_mode')) {
            return '\'auto\' AS organizer_registration_mode';
        }

        $prefix = $alias !== null && $alias !== '' ? $alias . '.' : '';

        return 'COALESCE(' . $prefix . 'organizer_registration_mode, \'auto\') AS organizer_registration_mode';
    }
}
