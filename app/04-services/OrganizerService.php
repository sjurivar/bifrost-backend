<?php

declare(strict_types=1);

namespace App\Service;

use App\Contracts\Repositories\AdminOrganizationRepositoryPort;
use App\Contracts\Repositories\OrganizerRepositoryPort;
use App\Contracts\Repositories\SignupRepositoryPort;
use App\Contracts\Repositories\TenantRepositoryPort;
use App\Contracts\Repositories\UserProfileRepositoryPort;
use App\Contracts\Repositories\UserRepositoryPort;
use App\Repositories\Pdo\PdoLegacyOrganizerRepository;
use App\Support\DistriktTagParser;
use App\Support\OrganizerAuth;
use App\Support\OrganizerPostalInput;
use App\Support\TenantUrlHelper;

final class OrganizerService
{
    public function __construct(
        private readonly OrganizerRepositoryPort $organizer,
        private readonly AdminOrganizationRepositoryPort $organizations,
        private readonly TenantRepositoryPort $tenants,
        private readonly UserProfileRepositoryPort $profiles,
        private readonly UserRepositoryPort $users,
        private readonly SignupRepositoryPort $signups,
        private readonly PdoLegacyOrganizerRepository $legacyOrganizers,
        private readonly MailService $mail,
    ) {
    }

    /** @param array<string, mixed> $user */
    public function context(
        array $user,
        int $organizationId = 0,
        int $seasonId = 0,
        int $portalTenantId = 0,
        string $portalHost = '',
    ): array {
        if ($portalTenantId <= 0 && $portalHost !== '') {
            $tenant = $this->tenants->findByHost($portalHost);
            $portalTenantId = $tenant !== null ? (int) ($tenant['id'] ?? 0) : 0;
        }

        $userId = (int) ($user['id'] ?? 0);
        $orgs = $this->listOrganizationsForUser($user);
        if ($portalTenantId > 0) {
            $orgs = array_values(array_filter(
                $orgs,
                static fn (array $org): bool => (int) ($org['tenant_id'] ?? 0) === $portalTenantId,
            ));
        }

        if ($organizationId > 0) {
            $orgOnPortal = false;
            foreach ($orgs as $candidate) {
                if ((int) ($candidate['id'] ?? 0) === $organizationId) {
                    $orgOnPortal = true;
                    break;
                }
            }
            if (!$orgOnPortal) {
                $organizationId = 0;
                $seasonId = 0;
            }
        }

        if ($organizationId <= 0 && $orgs !== []) {
            $organizationId = (int) ($orgs[0]['id'] ?? 0);
        }

        $org = null;
        $season = null;
        $approval = null;
        $tenant = null;
        $rounds = [];
        foreach ($orgs as $candidate) {
            if ((int) ($candidate['id'] ?? 0) === $organizationId) {
                $org = $candidate;
                break;
            }
        }

        $tenantIdForSeason = $portalTenantId > 0
            ? $portalTenantId
            : (int) ($org['tenant_id'] ?? 0);

        if ($tenantIdForSeason > 0) {
            $tenantRow = $this->tenants->findByIdWithDomains($tenantIdForSeason);
            if ($tenantRow !== null) {
                $tenant = [
                    'id' => $tenantIdForSeason,
                    'name' => (string) ($tenantRow['name'] ?? ''),
                    'slug' => (string) ($tenantRow['slug'] ?? ''),
                ];
            }
        }

        if ($seasonId <= 0 && $tenantIdForSeason > 0) {
            $season = $this->organizer->findActiveSeasonForTenant($tenantIdForSeason);
            $seasonId = $season !== null ? (int) $season['id'] : 0;
        } elseif ($seasonId > 0) {
            $season = $this->organizer->findSeasonById($seasonId);
            if ($season !== null && $tenantIdForSeason > 0) {
                $seasonTenantId = $this->organizer->resolveSeasonTenantId($seasonId);
                if ($seasonTenantId > 0 && $seasonTenantId !== $tenantIdForSeason) {
                    $season = $this->organizer->findActiveSeasonForTenant($tenantIdForSeason);
                    $seasonId = $season !== null ? (int) $season['id'] : 0;
                }
            }
        }

        if ($org !== null && $seasonId > 0) {
            $this->organizer->approveOrganizationForNewSeason($organizationId, $seasonId);
            $approval = $this->organizer->findSeasonApproval($organizationId, $seasonId);
        }

        if ($seasonId > 0) {
            $rounds = $this->organizer->listRoundsForSeason($seasonId);
        }

        return [
            'ok' => true,
            'data' => [
                'organization_id' => $organizationId,
                'season_id' => $seasonId,
                'organization' => $org,
                'season' => $season,
                'tenant' => $tenant,
                'rounds' => $rounds,
                'approval' => $approval,
                'organizations' => $orgs,
                'can_write' => $org !== null && $seasonId > 0
                    ? OrganizerAuth::canWrite($user, $organizationId, $seasonId)
                    : false,
            ],
        ];
    }

    /** @param array<string, mixed> $user */
    public function listOrganizations(array $user): array
    {
        return ['ok' => true, 'data' => ['organizations' => $this->listOrganizationsForUser($user)]];
    }

    /** @param array<string, mixed> $user @param array<string, mixed> $input */
    public function registerOrganization(array $user, array $input): array
    {
        $userId = (int) ($user['id'] ?? 0);
        $profile = $this->profiles->get((string) $userId) ?? [];
        if (empty($profile['organizer_agreement_version'])) {
            return ['ok' => false, 'error' => 'Du må godta arrangøravtalen før du kan opprette arrangør', 'status' => 422];
        }

        $tenantId = (int) ($input['tenant_id'] ?? 0);
        $host = trim((string) ($input['host'] ?? ''));
        $portalHost = trim((string) ($input['portal_host'] ?? ''));
        if ($tenantId <= 0 && $host !== '') {
            $tenant = $this->tenants->findByHost($host);
            $tenantId = $tenant !== null ? (int) ($tenant['id'] ?? 0) : 0;
        }
        if ($tenantId <= 0 && $portalHost !== '') {
            $tenant = $this->tenants->findByHost($portalHost);
            $tenantId = $tenant !== null ? (int) ($tenant['id'] ?? 0) : 0;
        }
        if ($tenantId <= 0) {
            return ['ok' => false, 'error' => 'Kunne ikke finne cup (tenant). Sjekk at arrangør-domene er konfigurert i admin.', 'status' => 422];
        }

        $season = $this->organizer->findActiveSeasonForTenant($tenantId);
        if ($season === null) {
            return ['ok' => false, 'error' => 'Ingen aktiv sesong for cupen', 'status' => 422];
        }

        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            return ['ok' => false, 'error' => 'Arrangørnavn er påkrevd', 'status' => 422];
        }

        $postalFields = OrganizerPostalInput::fromPost($input);
        if ($postalFields['error'] !== null) {
            return ['ok' => false, 'error' => $postalFields['error'], 'status' => 422];
        }
        $distriktFields = DistriktTagParser::fromPost($input);
        if ($distriktFields['error'] !== null) {
            return ['ok' => false, 'error' => $distriktFields['error'], 'status' => 422];
        }

        $legacyId = null;
        if ($this->legacyOrganizers->tableExists()) {
            $legacy = $this->legacyOrganizers->create(
                $name,
                trim((string) ($input['organization_number'] ?? '')) ?: null,
                trim((string) ($input['organization_type'] ?? 'skytterlag')) ?: 'skytterlag',
                trim((string) ($input['contact_person'] ?? '')) ?: null,
                trim((string) ($input['email'] ?? '')) ?: null,
                trim((string) ($input['phone'] ?? '')) ?: null,
                $postalFields['postal_code'],
                $postalFields['city'],
                $distriktFields['districts'],
            );
            $legacyId = (int) ($legacy['id'] ?? 0);
            if ($legacyId > 0) {
                $this->legacyOrganizers->addMember($legacyId, $userId, 'OWNER');
            }
        }

        $org = $this->organizations->create([
            'tenant_id' => $tenantId,
            'legacy_jaktfelt_organizer_id' => $legacyId > 0 ? $legacyId : null,
            'name' => $name,
            'organization_number' => trim((string) ($input['organization_number'] ?? '')) ?: null,
            'organization_type' => trim((string) ($input['organization_type'] ?? 'skytterlag')) ?: 'skytterlag',
            'contact_person' => trim((string) ($input['contact_person'] ?? '')) ?: null,
            'email' => trim((string) ($input['email'] ?? '')) ?: null,
            'phone' => trim((string) ($input['phone'] ?? '')) ?: null,
            'postal_code' => $postalFields['postal_code'],
            'city' => $postalFields['city'],
            'districts' => $distriktFields['districts'],
            'status' => 'active',
        ]);
        $orgId = (int) ($org['id'] ?? 0);
        if ($orgId > 0) {
            $this->organizations->addMember($orgId, $userId, 'OWNER');
        }

        $mode = (string) ($season['organizer_registration_mode'] ?? 'auto');
        $status = $mode === 'approval_required' ? 'pending' : 'approved';
        $approval = $this->organizer->createSeasonApproval([
            'organization_id' => $orgId,
            'season_id' => (int) $season['id'],
            'status' => $status,
            'requested_by_auth_user_id' => $userId,
            'reviewed_by_auth_user_id' => $status === 'approved' ? $userId : null,
            'reviewed_at' => $status === 'approved' ? date('Y-m-d H:i:s') : null,
        ]);

        if ($status === 'pending') {
            $adminUrl = trim((string) ($_ENV['ADMIN_PORTAL_URL'] ?? ''));
            foreach ($this->organizer->listCupAdminEmails($tenantId) as $email) {
                $this->mail->sendTemplate($email, 'organizer_application_pending', [
                    'tenant_name' => (string) ($org['tenant_name'] ?? ''),
                    'organization_name' => $name,
                    'requester_name' => (string) ($user['name'] ?? $user['email'] ?? ''),
                    'admin_url' => $adminUrl !== '' ? $adminUrl . '/platform/organizations/approvals' : '',
                ]);
            }
        }

        return [
            'ok' => true,
            'data' => [
                'organization' => $org,
                'approval' => $approval,
                'approval_status' => $status,
            ],
        ];
    }

    /** @param array<string, mixed> $user @param array<string, mixed> $input */
    public function updateProfile(array $user, array $input): array
    {
        $userId = (int) ($user['id'] ?? 0);
        if (!empty($input['organizer_agreement_version'])) {
            $this->profiles->save((string) $userId, [
                'organizer_agreement_version' => trim((string) $input['organizer_agreement_version']),
                'organizer_agreement_accepted_at' => date('Y-m-d H:i:s'),
            ]);
        }

        return ['ok' => true, 'data' => ['profile' => $this->profiles->get((string) $userId) ?? []]];
    }

    /** @param array<string, mixed> $user */
    public function listCompetitions(array $user, int $organizationId, int $seasonId): array
    {
        if (!$this->authorizeRead($user, $organizationId, $seasonId)) {
            return ['ok' => false, 'error' => 'Ingen tilgang', 'status' => 403];
        }
        $legacyId = $this->organizer->resolveLegacyOrganizerId($organizationId);
        if ($legacyId === null) {
            return ['ok' => true, 'data' => ['competitions' => []]];
        }

        return [
            'ok' => true,
            'data' => ['competitions' => $this->organizer->listCompetitionsForOrganizer($legacyId, $seasonId)],
        ];
    }

    /** @param array<string, mixed> $user @param array<string, mixed> $input */
    public function createCompetition(array $user, int $organizationId, array $input): array
    {
        $seasonId = (int) ($input['season_id'] ?? 0);
        if ($seasonId <= 0) {
            $org = null;
            foreach ($this->listOrganizationsForUser($user) as $candidate) {
                if ((int) ($candidate['id'] ?? 0) === $organizationId) {
                    $org = $candidate;
                    break;
                }
            }
            if ($org !== null) {
                $season = $this->organizer->findActiveSeasonForTenant((int) ($org['tenant_id'] ?? 0));
                $seasonId = $season !== null ? (int) ($season['id'] ?? 0) : 0;
            }
        }
        if (!$this->authorizeManageCompetitions($user, $organizationId, $seasonId)) {
            return ['ok' => false, 'error' => 'Ingen tilgang', 'status' => 403];
        }
        $legacyId = $this->organizer->resolveLegacyOrganizerId($organizationId);
        if ($legacyId === null) {
            return ['ok' => false, 'error' => 'Arrangør er ikke koblet til stevnesystem', 'status' => 422];
        }
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            return ['ok' => false, 'error' => 'Stevnenavn er påkrevd', 'status' => 422];
        }
        $roundId = (int) ($input['round_id'] ?? 0);
        if ($roundId <= 0) {
            return ['ok' => false, 'error' => 'Runde er påkrevd', 'status' => 422];
        }
        $round = $this->organizer->findRoundById($roundId);
        if ($round === null || (int) ($round['season_id'] ?? 0) !== $seasonId) {
            return ['ok' => false, 'error' => 'Ugyldig runde for sesongen', 'status' => 422];
        }
        $competitionDate = trim((string) ($input['competition_date'] ?? $input['event_date'] ?? '')) ?: null;
        $comp = $this->organizer->createCompetition([
            'season_id' => $seasonId,
            'round_id' => $roundId,
            'organizer_id' => $legacyId,
            'name' => $name,
            'description' => trim((string) ($input['description'] ?? '')) ?: null,
            'location' => trim((string) ($input['location'] ?? '')) ?: null,
            'competition_date' => $competitionDate,
            'registration_start' => trim((string) ($input['registration_start'] ?? '')) ?: null,
            'registration_end' => trim((string) ($input['registration_end'] ?? '')) ?: null,
            'advance_registration_enabled' => !empty($input['advance_registration_enabled']),
            'shooters_per_slot' => (int) ($input['shooters_per_slot'] ?? $input['antall_skyttere_per_lag'] ?? 6),
            'slot_count' => (int) ($input['slot_count'] ?? $input['antall_lag'] ?? 4),
            'minutes_between_slots' => (int) ($input['minutes_between_slots'] ?? $input['minutter_mellom_lag'] ?? 60),
            'is_published' => !empty($input['is_published']),
            'scoring_mode' => trim((string) ($input['scoring_mode'] ?? 'njff')) ?: 'njff',
            'invitation_text' => trim((string) ($input['invitation_text'] ?? '')) ?: null,
            'tiebreaker_figure_order' => $this->normalizeTiebreakerOrder($input['tiebreaker_figure_order'] ?? null),
        ]);

        return ['ok' => true, 'data' => ['competition' => $comp]];
    }

    /** @param array<string, mixed> $user @param array<string, mixed> $input */
    public function updateCompetition(array $user, int $organizationId, int $competitionId, array $input): array
    {
        $comp = $this->organizer->findCompetitionById($competitionId);
        if ($comp === null) {
            return ['ok' => false, 'error' => 'Stevne ikke funnet', 'status' => 404];
        }
        $seasonId = (int) ($comp['season_id'] ?? 0);
        if (!$this->authorizeManageCompetitions($user, $organizationId, $seasonId)) {
            return ['ok' => false, 'error' => 'Ingen tilgang', 'status' => 403];
        }
        $legacyId = $this->organizer->resolveLegacyOrganizerId($organizationId);
        if ($legacyId === null || (int) ($comp['organizer_id'] ?? 0) !== $legacyId) {
            return ['ok' => false, 'error' => 'Stevne tilhører ikke denne arrangøren', 'status' => 403];
        }
        $payload = $this->normalizeCompetitionInput($input);
        if (array_key_exists('event_date', $payload) && !array_key_exists('competition_date', $payload)) {
            $payload['competition_date'] = $payload['event_date'];
        }
        if (array_key_exists('round_id', $payload)) {
            $roundId = (int) $payload['round_id'];
            if ($roundId <= 0) {
                return ['ok' => false, 'error' => 'Runde er påkrevd', 'status' => 422];
            }
            $round = $this->organizer->findRoundById($roundId);
            if ($round === null || (int) ($round['season_id'] ?? 0) !== $seasonId) {
                return ['ok' => false, 'error' => 'Ugyldig runde for sesongen', 'status' => 422];
            }
        }
        $updated = $this->organizer->updateCompetition($competitionId, $payload);

        return ['ok' => true, 'data' => ['competition' => $updated]];
    }

    /** @param array<string, mixed> $user */
    public function getCompetition(array $user, int $organizationId, int $competitionId): array
    {
        $comp = $this->organizer->findCompetitionById($competitionId);
        if ($comp === null) {
            return ['ok' => false, 'error' => 'Stevne ikke funnet', 'status' => 404];
        }
        $seasonId = (int) ($comp['season_id'] ?? 0);
        if (!$this->authorizeRead($user, $organizationId, $seasonId)) {
            return ['ok' => false, 'error' => 'Ingen tilgang', 'status' => 403];
        }
        $legacyId = $this->organizer->resolveLegacyOrganizerId($organizationId);
        if ($legacyId === null || (int) ($comp['organizer_id'] ?? 0) !== $legacyId) {
            return ['ok' => false, 'error' => 'Stevne tilhører ikke denne arrangøren', 'status' => 403];
        }

        return ['ok' => true, 'data' => ['competition' => $comp]];
    }

    /** @param array<string, mixed> $user @param array<string, mixed> $input */
    public function generateSlots(array $user, int $organizationId, int $competitionId, array $input): array
    {
        $compResult = $this->getCompetition($user, $organizationId, $competitionId);
        if (!$compResult['ok']) {
            return $compResult;
        }
        $comp = $compResult['data']['competition'];
        $slotCount = (int) ($input['slot_count'] ?? $comp['antall_lag'] ?? 4);
        $shooters = (int) ($input['shooters_per_slot'] ?? $comp['antall_skyttere_per_lag'] ?? 6);
        $minutes = (int) ($input['minutes_between_slots'] ?? $comp['minutter_mellom_lag'] ?? 60);
        $firstStart = trim((string) ($input['first_start_time'] ?? '09:00')) ?: '09:00';
        $this->organizer->generateSlots($competitionId, $slotCount, $shooters, $minutes, $firstStart);

        return ['ok' => true, 'data' => ['generated' => true]];
    }

    /** @param array<string, mixed> $user */
    public function roster(array $user, int $organizationId, int $competitionId): array
    {
        $compResult = $this->getCompetition($user, $organizationId, $competitionId);
        if (!$compResult['ok']) {
            return $compResult;
        }
        if (!OrganizerAuth::canWrite($user, $organizationId, (int) $compResult['data']['competition']['season_id'])) {
            return ['ok' => false, 'error' => 'Ingen tilgang', 'status' => 403];
        }

        return [
            'ok' => true,
            'data' => [
                'slots' => $this->signups->listSlotsByCompetitionId($competitionId),
                'registrations' => $this->signups->listRegistrationsByEventId($competitionId),
                'reserved' => $this->signups->listReservedPlacesByEventId($competitionId),
            ],
        ];
    }

    /** @param array<string, mixed> $user @param array<string, mixed> $input */
    public function assignParticipant(array $user, int $organizationId, int $competitionId, array $input): array
    {
        $compResult = $this->getCompetition($user, $organizationId, $competitionId);
        if (!$compResult['ok']) {
            return $compResult;
        }
        $seasonId = (int) $compResult['data']['competition']['season_id'];
        if (!OrganizerAuth::canWrite($user, $organizationId, $seasonId)) {
            return ['ok' => false, 'error' => 'Ingen tilgang', 'status' => 403];
        }
        $participantId = (int) ($input['participant_id'] ?? 0);
        $slotId = !empty($input['slot_id']) ? (int) $input['slot_id'] : null;
        $figureNumber = !empty($input['figure_number']) ? (int) $input['figure_number'] : null;
        if ($participantId <= 0) {
            return ['ok' => false, 'error' => 'Ugyldig deltaker', 'status' => 422];
        }
        if ($slotId === null || $slotId <= 0 || $figureNumber === null || $figureNumber <= 0) {
            return ['ok' => false, 'error' => 'Ugyldig lag eller skive', 'status' => 422];
        }
        $slot = $this->signups->findSlotById($slotId);
        if ($slot === null || (int) ($slot['competition_id'] ?? 0) !== $competitionId) {
            return ['ok' => false, 'error' => 'Fant ikke valgt lag', 'status' => 404];
        }
        if (!empty($slot['is_roster_locked'])) {
            return ['ok' => false, 'error' => 'Påmelding på dette laget er låst.', 'status' => 422];
        }

        $registrations = $this->signups->listRegistrationsByEventId($competitionId);
        foreach ($registrations as $registration) {
            if ((int) ($registration['slot_id'] ?? 0) === $slotId
                && (int) ($registration['figure_number'] ?? 0) === $figureNumber) {
                $occupant = (int) ($registration['participant_id'] ?? 0);
                if ($occupant > 0 && $occupant !== $participantId) {
                    return [
                        'ok' => false,
                        'error' => 'Skiven er allerede opptatt. Fjern eller flytt deltakeren som står der først.',
                        'status' => 422,
                    ];
                }
                break;
            }
        }

        try {
            if ($this->signups->hasRegistration($competitionId, $participantId)) {
                $this->signups->clearParticipantRegistration($competitionId, $participantId);
            }
            $this->signups->createRegistration(
                $competitionId,
                $participantId,
                $slotId,
                $figureNumber,
                'stevneadmin',
                (int) ($user['id'] ?? 0),
            );
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'status' => 422];
        }

        return ['ok' => true, 'data' => ['assigned' => true]];
    }

    /** @param array<string, mixed> $user */
    public function removeRegistration(array $user, int $organizationId, int $competitionId, int $slotNumber, int $figureNumber): array
    {
        $compResult = $this->getCompetition($user, $organizationId, $competitionId);
        if (!$compResult['ok']) {
            return $compResult;
        }
        $seasonId = (int) $compResult['data']['competition']['season_id'];
        if (!OrganizerAuth::canWrite($user, $organizationId, $seasonId)) {
            return ['ok' => false, 'error' => 'Ingen tilgang', 'status' => 403];
        }
        $slot = $this->signups->findSlotByCompetitionAndNumber($competitionId, $slotNumber);
        if ($slot !== null && !empty($slot['is_roster_locked'])) {
            return ['ok' => false, 'error' => 'Påmelding på dette laget er låst.', 'status' => 422];
        }
        $ok = $this->organizer->deleteSlotRegistration($competitionId, $slotNumber, $figureNumber);

        return $ok
            ? ['ok' => true, 'data' => ['removed' => true]]
            : ['ok' => false, 'error' => 'Kunne ikke fjerne påmelding', 'status' => 422];
    }

    /** @param array<string, mixed> $user @param array<string, mixed> $input */
    public function reserveSlot(array $user, int $organizationId, int $competitionId, array $input): array
    {
        $compResult = $this->getCompetition($user, $organizationId, $competitionId);
        if (!$compResult['ok']) {
            return $compResult;
        }
        $seasonId = (int) $compResult['data']['competition']['season_id'];
        if (!OrganizerAuth::canWrite($user, $organizationId, $seasonId)) {
            return ['ok' => false, 'error' => 'Ingen tilgang', 'status' => 403];
        }
        $slotId = (int) ($input['slot_id'] ?? 0);
        $reserve = !empty($input['reserve']);
        if ($slotId <= 0) {
            return ['ok' => false, 'error' => 'Ugyldig lag', 'status' => 422];
        }
        $slot = $this->signups->findSlotById($slotId);
        if ($slot === null || (int) ($slot['competition_id'] ?? 0) !== $competitionId) {
            return ['ok' => false, 'error' => 'Fant ikke valgt lag', 'status' => 404];
        }
        if (!empty($slot['is_roster_locked'])) {
            return ['ok' => false, 'error' => 'Påmelding på dette laget er låst.', 'status' => 422];
        }
        if ($reserve && $this->signups->slotHasRegistrations($competitionId, $slotId)) {
            return ['ok' => false, 'error' => 'Kan ikke reservere hele laget når det finnes påmeldinger', 'status' => 422];
        }
        $this->signups->setSlotReserved($slotId, $reserve);

        return ['ok' => true, 'data' => ['reserved' => $reserve]];
    }

    /** @param array<string, mixed> $user @param array<string, mixed> $input */
    public function reserveFigure(array $user, int $organizationId, int $competitionId, array $input): array
    {
        $compResult = $this->getCompetition($user, $organizationId, $competitionId);
        if (!$compResult['ok']) {
            return $compResult;
        }
        $seasonId = (int) $compResult['data']['competition']['season_id'];
        if (!OrganizerAuth::canWrite($user, $organizationId, $seasonId)) {
            return ['ok' => false, 'error' => 'Ingen tilgang', 'status' => 403];
        }
        $slotId = (int) ($input['slot_id'] ?? 0);
        $figureNumber = (int) ($input['figure_number'] ?? 0);
        $reserve = !empty($input['reserve']);
        if ($slotId <= 0 || $figureNumber <= 0) {
            return ['ok' => false, 'error' => 'Ugyldig lag/skive', 'status' => 422];
        }
        $slot = $this->signups->findSlotById($slotId);
        if ($slot === null || (int) ($slot['competition_id'] ?? 0) !== $competitionId) {
            return ['ok' => false, 'error' => 'Fant ikke valgt lag', 'status' => 404];
        }
        if (!empty($slot['is_reserved'])) {
            return ['ok' => false, 'error' => 'Hele laget er reservert', 'status' => 422];
        }
        try {
            $this->signups->setFigureReserved($slotId, $figureNumber, $reserve);
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'status' => 422];
        }

        return ['ok' => true, 'data' => ['reserved' => $reserve]];
    }

    /** @param array<string, mixed> $user */
    public function listParticipants(array $user, int $organizationId): array
    {
        $membership = $this->organizer->findMembership($organizationId, (int) ($user['id'] ?? 0));
        if ($membership === null) {
            return ['ok' => false, 'error' => 'Ingen tilgang', 'status' => 403];
        }

        return ['ok' => true, 'data' => ['participants' => $this->organizer->listOrgParticipants($organizationId)]];
    }

    /** @param array<string, mixed> $user @param array<string, mixed> $input */
    public function createParticipant(array $user, int $organizationId, array $input): array
    {
        if (!OrganizerAuth::canWrite($user, $organizationId, (int) ($input['season_id'] ?? 0)) && !OrganizerAuth::canManageMembers($user, $organizationId)) {
            // allow if member with write on any approved season
            $can = false;
            foreach ($user['organization_season_access'] ?? [] as $row) {
                if (is_array($row)
                    && (int) ($row['organization_id'] ?? 0) === $organizationId
                    && ($row['status'] ?? '') === 'approved'
                    && OrganizerAuth::canWrite($user, $organizationId, (int) ($row['season_id'] ?? 0))) {
                    $can = true;
                    break;
                }
            }
            if (!$can) {
                return ['ok' => false, 'error' => 'Ingen tilgang', 'status' => 403];
            }
        }
        $first = trim((string) ($input['first_name'] ?? ''));
        $last = trim((string) ($input['last_name'] ?? ''));
        if ($first === '' || $last === '') {
            return ['ok' => false, 'error' => 'Fornavn og etternavn er påkrevd', 'status' => 422];
        }
        $participant = $this->organizer->createOrgParticipant($organizationId, [
            'first_name' => $first,
            'last_name' => $last,
            'phone' => trim((string) ($input['phone'] ?? '')) ?: null,
            'date_of_birth' => trim((string) ($input['date_of_birth'] ?? '')) ?: null,
        ]);

        return ['ok' => true, 'data' => ['participant' => $participant]];
    }

    /** @param array<string, mixed> $user */
    public function stevneAdmin(array $user, int $organizationId, int $competitionId): array
    {
        $roster = $this->roster($user, $organizationId, $competitionId);
        if (!$roster['ok']) {
            return $roster;
        }
        $comp = $this->organizer->findCompetitionById($competitionId);
        $results = $this->organizer->listCompetitionResults($competitionId);
        $registrations = is_array($roster['data']['registrations'] ?? null) ? $roster['data']['registrations'] : [];
        $participantIds = [];
        foreach ($registrations as $reg) {
            if (!is_array($reg)) {
                continue;
            }
            $pid = (int) ($reg['participant_id'] ?? 0);
            if ($pid > 0) {
                $participantIds[] = $pid;
            }
        }
        foreach ($results as $row) {
            if (!is_array($row)) {
                continue;
            }
            $pid = (int) ($row['participant_id'] ?? 0);
            if ($pid > 0) {
                $participantIds[] = $pid;
            }
        }

        return [
            'ok' => true,
            'data' => array_merge($roster['data'], [
                'competition' => $comp,
                'results' => $results,
                'participant_classes' => $this->organizer->mapParticipantClassLabels($participantIds),
            ]),
        ];
    }

    /** @param array<string, mixed> $user @param array<string, mixed> $input */
    public function saveResults(array $user, int $organizationId, int $competitionId, int $slotNumber, array $input): array
    {
        $compResult = $this->getCompetition($user, $organizationId, $competitionId);
        if (!$compResult['ok']) {
            return $compResult;
        }
        $competition = is_array($compResult['data']['competition'] ?? null) ? $compResult['data']['competition'] : [];
        if ($this->competitionStevneAdminApproved($competition)) {
            return ['ok' => false, 'error' => 'Stevnet er godkjent. Opphev godkjenning for å endre resultater.', 'status' => 422];
        }
        $seasonId = (int) ($competition['season_id'] ?? 0);
        if (!OrganizerAuth::canWrite($user, $organizationId, $seasonId)) {
            return ['ok' => false, 'error' => 'Ingen tilgang', 'status' => 403];
        }
        $slot = $this->signups->findSlotByCompetitionAndNumber($competitionId, $slotNumber);
        if ($slot !== null && !empty($slot['is_locked'])) {
            return ['ok' => false, 'error' => 'Resultater på lag ' . $slotNumber . ' er låst.', 'status' => 422];
        }
        $participantId = (int) ($input['participant_id'] ?? 0);
        $scores = is_array($input['scores'] ?? null) ? $input['scores'] : [];
        if ($participantId <= 0 || $scores === []) {
            return ['ok' => false, 'error' => 'Ugyldig resultatdata', 'status' => 422];
        }
        $this->organizer->saveCompetitionResult($competitionId, $participantId, $scores);

        return ['ok' => true, 'data' => ['saved' => true]];
    }

    /** @param array<string, mixed> $user @param array<string, mixed> $input */
    public function setSlotLocks(array $user, int $organizationId, int $competitionId, int $slotNumber, array $input): array
    {
        $compResult = $this->getCompetition($user, $organizationId, $competitionId);
        if (!$compResult['ok']) {
            return $compResult;
        }
        $competition = is_array($compResult['data']['competition'] ?? null) ? $compResult['data']['competition'] : [];
        if ($this->competitionStevneAdminApproved($competition)) {
            return ['ok' => false, 'error' => 'Stevnet er godkjent. Opphev godkjenning for å endre lås.', 'status' => 422];
        }
        $seasonId = (int) ($competition['season_id'] ?? 0);
        if (!OrganizerAuth::canWrite($user, $organizationId, $seasonId)) {
            return ['ok' => false, 'error' => 'Ingen tilgang', 'status' => 403];
        }
        if ($slotNumber < 1) {
            return ['ok' => false, 'error' => 'Ugyldig lagnummer', 'status' => 422];
        }

        $lockRoster = isset($input['lock_roster']);
        $unlockRoster = !empty($input['unlock_roster']);
        $lockResults = isset($input['lock_results']);
        $unlockResults = !empty($input['unlock_results']);
        if (!$lockRoster && !$unlockRoster && !$lockResults && !$unlockResults) {
            return ['ok' => false, 'error' => 'Ingen låsehandling angitt', 'status' => 422];
        }

        $slot = $this->signups->findSlotByCompetitionAndNumber($competitionId, $slotNumber);
        if ($slot === null) {
            return ['ok' => false, 'error' => 'Fant ikke lag for låsing', 'status' => 404];
        }
        $slotId = (int) ($slot['id'] ?? 0);
        if ($slotId < 1) {
            return ['ok' => false, 'error' => 'Fant ikke lag for låsing', 'status' => 404];
        }

        if ($lockRoster || $unlockRoster) {
            $this->signups->setSlotRosterLocked($slotId, $lockRoster);
            $message = $lockRoster
                ? ('Påmelding på lag ' . $slotNumber . ' er låst.')
                : ('Påmelding på lag ' . $slotNumber . ' er låst opp.');
        } else {
            $this->signups->setSlotLocked($slotId, $lockResults);
            $message = $lockResults
                ? ('Resultater på lag ' . $slotNumber . ' er låst.')
                : ('Resultater på lag ' . $slotNumber . ' er låst opp.');
        }

        return ['ok' => true, 'data' => ['message' => $message]];
    }

    /** @param array<string, mixed> $competition */
    private function competitionStevneAdminApproved(array $competition): bool
    {
        $raw = $competition['stevneadmin_approved'] ?? 0;

        return (int) $raw === 1 || $raw === true;
    }

    /** @param array<string, mixed> $user */
    public function approveCompetition(array $user, int $organizationId, int $competitionId, bool $approved): array
    {
        $compResult = $this->getCompetition($user, $organizationId, $competitionId);
        if (!$compResult['ok']) {
            return $compResult;
        }
        $seasonId = (int) $compResult['data']['competition']['season_id'];
        if (!OrganizerAuth::canManageCompetitions($user, $organizationId, $seasonId)) {
            return ['ok' => false, 'error' => 'Ingen tilgang', 'status' => 403];
        }
        $this->organizer->setCompetitionApproved($competitionId, $approved, (int) ($user['id'] ?? 0));

        return ['ok' => true, 'data' => ['approved' => $approved]];
    }

    /** @param array<string, mixed> $user */
    public function participantSearch(array $user, int $organizationId, string $query): array
    {
        if ($this->organizer->findMembership($organizationId, (int) ($user['id'] ?? 0)) === null) {
            return ['ok' => false, 'error' => 'Ingen tilgang', 'status' => 403];
        }

        return ['ok' => true, 'data' => ['participants' => $this->organizer->searchParticipants($query)]];
    }

    /** @param array<string, mixed> $user */
    public function listMembers(array $user, int $organizationId): array
    {
        if ($this->organizer->findMembership($organizationId, (int) ($user['id'] ?? 0)) === null) {
            return ['ok' => false, 'error' => 'Ingen tilgang', 'status' => 403];
        }

        return [
            'ok' => true,
            'data' => [
                'members' => $this->organizations->listMembers($organizationId),
                'invitations' => $this->organizer->listInvitations($organizationId),
            ],
        ];
    }

    /** @param array<string, mixed> $user @param array<string, mixed> $input */
    public function inviteMember(array $user, int $organizationId, array $input): array
    {
        if (!OrganizerAuth::canManageMembers($user, $organizationId)) {
            return ['ok' => false, 'error' => 'Ingen tilgang', 'status' => 403];
        }
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $role = strtoupper(trim((string) ($input['role'] ?? 'VIEWER')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Ugyldig e-post', 'status' => 422];
        }
        if (!in_array($role, ['ADMIN', 'REGISTRAR', 'VIEWER'], true)) {
            return ['ok' => false, 'error' => 'Ugyldig rolle', 'status' => 422];
        }
        $org = $this->organizations->findById($organizationId);
        if ($org === null) {
            return ['ok' => false, 'error' => 'Organisasjon ikke funnet', 'status' => 404];
        }
        $tenantId = (int) ($org['tenant_id'] ?? 0);
        $urls = $this->tenantUrls();
        $portalUrl = $urls->portalUrlForTenant($tenantId);
        $registerUrl = $urls->registerUrlForTenant($tenantId);
        $existingUser = $this->users->findByEmail($email);
        if ($existingUser !== null) {
            $member = $this->organizations->addMember($organizationId, (int) $existingUser['id'], $role);
            $this->mail->sendTemplate($email, 'member_added', [
                'organization_name' => (string) ($org['name'] ?? ''),
                'role' => $role,
                'portal_url' => $portalUrl,
            ]);

            return ['ok' => true, 'data' => ['member' => $member, 'invited' => false]];
        }
        $token = bin2hex(random_bytes(32));
        $invitation = $this->organizer->createInvitation([
            'organization_id' => $organizationId,
            'email' => $email,
            'role' => $role,
            'token' => $token,
            'invited_by_auth_user_id' => (int) ($user['id'] ?? 0),
            'expires_at' => date('Y-m-d H:i:s', strtotime('+14 days')),
        ]);
        $this->mail->sendTemplate($email, 'member_invited', [
            'organization_name' => (string) ($org['name'] ?? ''),
            'role' => $role,
            'invite_url' => $portalUrl !== '' ? $portalUrl . '/invitasjon/aksepter?token=' . urlencode($token) : '',
            'register_url' => $registerUrl,
        ]);

        return ['ok' => true, 'data' => ['invitation' => $invitation, 'invited' => true]];
    }

    /** @param array<string, mixed> $user */
    public function acceptInvitation(array $user, string $token): array
    {
        $inv = $this->organizer->findInvitationByToken($token);
        if ($inv === null || ($inv['status'] ?? '') !== 'pending') {
            return ['ok' => false, 'error' => 'Ugyldig invitasjon', 'status' => 404];
        }
        if (strtotime((string) ($inv['expires_at'] ?? '')) < time()) {
            return ['ok' => false, 'error' => 'Invitasjonen er utløpt', 'status' => 422];
        }
        $userEmail = strtolower((string) ($user['email'] ?? ''));
        if ($userEmail !== strtolower((string) ($inv['email'] ?? ''))) {
            return ['ok' => false, 'error' => 'Invitasjonen gjelder en annen e-postadresse', 'status' => 403];
        }
        $accepted = $this->organizer->acceptInvitation((int) $inv['id'], (int) ($user['id'] ?? 0));

        return ['ok' => true, 'data' => ['invitation' => $accepted]];
    }

    /** @param array<string, mixed> $adminUser */
    public function listPendingApprovals(array $adminUser, ?int $tenantId, ?int $seasonId): array
    {
        if ($tenantId !== null && $tenantId > 0 && !\App\Support\AdminAuth::canManageTenant($adminUser, $tenantId)) {
            return ['ok' => false, 'error' => 'Ingen tilgang', 'status' => 403];
        }

        return ['ok' => true, 'data' => ['approvals' => $this->organizer->listPendingApprovals($tenantId, $seasonId)]];
    }

    /** @param array<string, mixed> $adminUser */
    public function approveSeasonApplication(array $adminUser, int $approvalId, bool $approve, ?string $reason = null): array
    {
        $existing = $this->organizer->findSeasonApprovalById($approvalId);
        if ($existing === null) {
            return ['ok' => false, 'error' => 'Fant ikke søknad', 'status' => 404];
        }
        $org = $this->organizations->findById((int) ($existing['organization_id'] ?? 0));
        if ($org === null) {
            return ['ok' => false, 'error' => 'Organisasjon ikke funnet', 'status' => 404];
        }
        $tenantId = (int) ($org['tenant_id'] ?? 0);
        if (!\App\Support\AdminAuth::canManageTenant($adminUser, $tenantId)) {
            return ['ok' => false, 'error' => 'Ingen tilgang', 'status' => 403];
        }
        $find = $this->organizer->updateSeasonApproval($approvalId, [
            'status' => $approve ? 'approved' : 'rejected',
            'reviewed_by_auth_user_id' => (int) ($adminUser['id'] ?? 0),
            'reviewed_at' => date('Y-m-d H:i:s'),
            'rejection_reason' => $approve ? null : ($reason ?? 'Avslått'),
        ]);
        $requester = $this->users->findById((int) ($find['requested_by_auth_user_id'] ?? 0));
        $season = $this->organizer->findSeasonById((int) ($find['season_id'] ?? 0));
        $email = (string) ($requester['email'] ?? '');
        if ($email !== '') {
            $template = $approve ? 'organizer_approved' : 'organizer_rejected';
            $this->mail->sendTemplate($email, $template, [
                'requester_name' => (string) ($requester['name'] ?? ''),
                'organization_name' => (string) ($org['name'] ?? ''),
                'season_name' => (string) ($season['name'] ?? ''),
                'portal_url' => $this->tenantUrls()->portalUrlForTenant($tenantId),
                'rejection_reason' => $reason ?? '',
            ]);
        }

        return ['ok' => true, 'data' => ['approval' => $find]];
    }

    /** @param array<string, mixed> $user @return list<array<string, mixed>> */
    private function listOrganizationsForUser(array $user): array
    {
        $userId = (int) ($user['id'] ?? 0);
        $orgs = $this->organizations->listByAuthUserId($userId);
        if ($orgs === [] && $this->legacyOrganizers->tableExists()) {
            $orgs = $this->legacyOrganizers->listByUserId($userId);
        }
        foreach ($orgs as &$org) {
            $orgId = (int) ($org['id'] ?? 0);
            $tenantId = (int) ($org['tenant_id'] ?? 0);
            $season = $this->organizer->findActiveSeasonForTenant($tenantId);
            if ($season !== null) {
                $this->organizer->approveOrganizationForNewSeason($orgId, (int) $season['id']);
                $org['season_approval'] = $this->organizer->findSeasonApproval($orgId, (int) $season['id']);
            }
        }
        unset($org);

        return $orgs;
    }

    /** @param array<string, mixed> $user */
    private function authorizeRead(array $user, int $organizationId, int $seasonId): bool
    {
        return OrganizerAuth::canRead($user, $organizationId, $seasonId);
    }

    /** @param array<string, mixed> $user */
    private function authorizeManageCompetitions(array $user, int $organizationId, int $seasonId): bool
    {
        return OrganizerAuth::canManageCompetitions($user, $organizationId, $seasonId);
    }

    private function tenantUrls(): TenantUrlHelper
    {
        return new TenantUrlHelper($this->tenants);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    private function normalizeCompetitionInput(array $input): array
    {
        $payload = $input;
        if (array_key_exists('antall_skyttere_per_lag', $payload) && !array_key_exists('shooters_per_slot', $payload)) {
            $payload['shooters_per_slot'] = (int) $payload['antall_skyttere_per_lag'];
        }
        if (array_key_exists('antall_lag', $payload) && !array_key_exists('slot_count', $payload)) {
            $payload['slot_count'] = (int) $payload['antall_lag'];
        }
        if (array_key_exists('minutter_mellom_lag', $payload) && !array_key_exists('minutes_between_slots', $payload)) {
            $payload['minutes_between_slots'] = (int) $payload['minutter_mellom_lag'];
        }
        if (array_key_exists('tiebreaker_figure_order', $payload)) {
            $payload['tiebreaker_figure_order'] = $this->normalizeTiebreakerOrder($payload['tiebreaker_figure_order']);
        }

        return $payload;
    }

    /** @return list<int>|null */
    private function normalizeTiebreakerOrder(mixed $raw): ?array
    {
        if ($raw === null || $raw === '' || $raw === '[]') {
            return null;
        }
        if (is_string($raw)) {
            try {
                $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                return null;
            }
            $raw = $decoded;
        }
        if (!is_array($raw) || $raw === []) {
            return null;
        }
        $order = [];
        foreach ($raw as $value) {
            $figure = (int) $value;
            if ($figure >= 1 && $figure <= 6) {
                $order[] = $figure;
            }
        }

        return $order === [] ? null : $order;
    }
}
