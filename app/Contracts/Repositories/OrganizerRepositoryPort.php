<?php

declare(strict_types=1);

namespace App\Contracts\Repositories;

interface OrganizerRepositoryPort
{
    /** @return list<array<string, mixed>> */
    public function listMembershipsForUser(int $authUserId): array;

    /** @return list<array<string, mixed>> */
    public function listSeasonAccessForUser(int $authUserId): array;

    public function findMembership(int $organizationId, int $authUserId): ?array;

    /** @return array<string, mixed>|null */
    public function findActiveSeasonForTenant(int $tenantId): ?array;

    /** @return array<string, mixed>|null */
    public function findSeasonById(int $seasonId): ?array;

    /** @return list<array<string, mixed>> */
    public function listRoundsForSeason(int $seasonId): array;

    /** @return array<string, mixed>|null */
    public function findRoundById(int $roundId): ?array;

    public function resolveSeasonTenantId(int $seasonId): int;

    public function createSeasonApproval(array $data): array;

    /** @return array<string, mixed>|null */
    public function findSeasonApproval(int $organizationId, int $seasonId): ?array;

    /** @return array<string, mixed>|null */
    public function findSeasonApprovalById(int $id): ?array;

    /** @return list<array<string, mixed>> */
    public function listPendingApprovals(?int $tenantId = null, ?int $seasonId = null): array;

    public function updateSeasonApproval(int $id, array $data): ?array;

    public function approveOrganizationForNewSeason(int $organizationId, int $seasonId): void;

    /** @return list<array<string, mixed>> */
    public function listCompetitionsForOrganizer(int $legacyOrganizerId, int $seasonId): array;

    /** @return array<string, mixed>|null */
    public function findCompetitionById(int $id): ?array;

    public function createCompetition(array $data): array;

    public function updateCompetition(int $id, array $data): ?array;

    public function resolveLegacyOrganizerId(int $organizationId): ?int;

    public function generateSlots(int $competitionId, int $slotCount, int $shootersPerSlot, int $minutesBetween, string $firstStartTime): void;

    public function deleteSlotRegistration(int $competitionId, int $slotNumber, int $figureNumber): bool;

    /** @return list<array<string, mixed>> */
    public function searchParticipants(string $query, int $limit = 20): array;

    /** @return list<array<string, mixed>> */
    public function listOrgParticipants(int $organizationId): array;

    public function createOrgParticipant(int $organizationId, array $data): array;

    public function updateOrgParticipant(int $participantId, int $organizationId, array $data): ?array;

    /** @return list<array<string, mixed>> */
    public function listCompetitionResults(int $competitionId): array;

    /**
     * @param list<int> $participantIds
     * @return array<int, array{class_id: int, class_name: string}>
     */
    public function mapParticipantClassLabels(array $participantIds): array;

    public function saveCompetitionResult(int $competitionId, int $participantId, array $scores): void;

    public function setCompetitionApproved(int $competitionId, bool $approved, int $userId): void;

    public function createInvitation(array $data): array;

    /** @return array<string, mixed>|null */
    public function findInvitationByToken(string $token): ?array;

    /** @return list<array<string, mixed>> */
    public function listInvitations(int $organizationId): array;

    public function revokeInvitation(int $invitationId): bool;

    public function acceptInvitation(int $invitationId, int $authUserId): ?array;

    public function updateMemberRole(int $memberId, string $role): ?array;

    /** @return list<string> */
    public function listCupAdminEmails(int $tenantId): array;
}
