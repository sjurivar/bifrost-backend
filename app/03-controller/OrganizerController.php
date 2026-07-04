<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\OrganizerService;
use App\Support\Auth;
use App\Support\OrganizerAuth;
use App\Support\Request;
use App\Support\Response;
use App\Support\Session;

final class OrganizerController
{
    public function __construct(private readonly OrganizerService $organizer)
    {
    }

    public function context(): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }
        $user = Auth::user() ?? [];
        $orgId = (int) (Request::query('organization_id') ?? Request::header('X-Organization-Id') ?? 0);
        $seasonId = (int) (Request::query('season_id') ?? 0);
        $portalTenantId = (int) (Request::query('tenant_id') ?? 0);
        $portalHost = trim((string) (Request::query('portal_host') ?? ''));
        $result = $this->organizer->context($user, $orgId, $seasonId, $portalTenantId, $portalHost);

        return $this->json($result);
    }

    public function organizations(): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }

        return $this->json($this->organizer->listOrganizations(Auth::user() ?? []));
    }

    public function registerOrganization(): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }

        try {
            return $this->json($this->organizer->registerOrganization(Auth::user() ?? [], Request::jsonBody()));
        } catch (\Throwable $e) {
            $message = $e->getMessage();
            if (str_contains($message, 'organization_season_approvals')) {
                return $this->json([
                    'ok' => false,
                    'error' => 'Database mangler arrangør-tabeller. Kjør migrasjon bifrost_016_organizer_portal.sql.',
                    'status' => 503,
                ]);
            }

            throw $e;
        }
    }

    public function updateProfile(): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }

        return $this->json($this->organizer->updateProfile(Auth::user() ?? [], Request::jsonBody()));
    }

    public function competitions(): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }
        $orgId = (int) (Request::query('organization_id') ?? 0);
        $seasonId = (int) (Request::query('season_id') ?? 0);

        return $this->json($this->organizer->listCompetitions(Auth::user() ?? [], $orgId, $seasonId));
    }

    public function createCompetition(): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }
        $body = Request::jsonBody();
        $orgId = (int) ($body['organization_id'] ?? Request::query('organization_id') ?? 0);

        return $this->json($this->organizer->createCompetition(Auth::user() ?? [], $orgId, $body));
    }

    public function showCompetition(int $id): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }
        $orgId = (int) (Request::query('organization_id') ?? 0);

        return $this->json($this->organizer->getCompetition(Auth::user() ?? [], $orgId, $id));
    }

    public function updateCompetition(int $id): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }
        $body = Request::jsonBody();
        $orgId = (int) ($body['organization_id'] ?? Request::query('organization_id') ?? 0);

        return $this->json($this->organizer->updateCompetition(Auth::user() ?? [], $orgId, $id, $body));
    }

    public function generateSlots(int $id): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }
        $body = Request::jsonBody();
        $orgId = (int) ($body['organization_id'] ?? Request::query('organization_id') ?? 0);

        return $this->json($this->organizer->generateSlots(Auth::user() ?? [], $orgId, $id, $body));
    }

    public function roster(int $id): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }
        $orgId = (int) (Request::query('organization_id') ?? 0);

        return $this->json($this->organizer->roster(Auth::user() ?? [], $orgId, $id));
    }

    public function assign(int $id): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }
        $body = Request::jsonBody();
        $orgId = (int) ($body['organization_id'] ?? 0);

        return $this->json($this->organizer->assignParticipant(Auth::user() ?? [], $orgId, $id, $body));
    }

    public function removeRegistration(int $id, int $slot, int $figure): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }
        $orgId = (int) (Request::query('organization_id') ?? 0);

        return $this->json($this->organizer->removeRegistration(Auth::user() ?? [], $orgId, $id, $slot, $figure));
    }

    public function reserveSlot(int $id): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }
        $body = Request::jsonBody();
        $orgId = (int) ($body['organization_id'] ?? 0);

        return $this->json($this->organizer->reserveSlot(Auth::user() ?? [], $orgId, $id, $body));
    }

    public function reserveFigure(int $id): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }
        $body = Request::jsonBody();
        $orgId = (int) ($body['organization_id'] ?? 0);

        return $this->json($this->organizer->reserveFigure(Auth::user() ?? [], $orgId, $id, $body));
    }

    public function participants(): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }
        $orgId = (int) (Request::query('organization_id') ?? 0);

        return $this->json($this->organizer->listParticipants(Auth::user() ?? [], $orgId));
    }

    public function createParticipant(): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }
        $body = Request::jsonBody();
        $orgId = (int) ($body['organization_id'] ?? 0);

        return $this->json($this->organizer->createParticipant(Auth::user() ?? [], $orgId, $body));
    }

    public function stevneAdmin(int $id): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }
        $orgId = (int) (Request::query('organization_id') ?? 0);

        return $this->json($this->organizer->stevneAdmin(Auth::user() ?? [], $orgId, $id));
    }

    public function saveResults(int $id, int $slot): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }
        $body = Request::jsonBody();
        $orgId = (int) ($body['organization_id'] ?? 0);

        return $this->json($this->organizer->saveResults(Auth::user() ?? [], $orgId, $id, $slot, $body));
    }

    public function setSlotLocks(int $id, int $slot): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }
        $body = Request::jsonBody();
        $orgId = (int) ($body['organization_id'] ?? 0);

        return $this->json($this->organizer->setSlotLocks(Auth::user() ?? [], $orgId, $id, $slot, $body));
    }

    public function approveCompetition(int $id): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }
        $body = Request::jsonBody();
        $orgId = (int) ($body['organization_id'] ?? 0);
        $approved = !empty($body['approved']);

        return $this->json($this->organizer->approveCompetition(Auth::user() ?? [], $orgId, $id, $approved));
    }

    public function participantSearch(int $id): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }
        $orgId = (int) (Request::query('organization_id') ?? 0);
        $q = trim((string) (Request::query('q') ?? ''));

        return $this->json($this->organizer->participantSearch(Auth::user() ?? [], $orgId, $q));
    }

    public function members(int $orgId): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }

        return $this->json($this->organizer->listMembers(Auth::user() ?? [], $orgId));
    }

    public function inviteMember(int $orgId): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }

        return $this->json($this->organizer->inviteMember(Auth::user() ?? [], $orgId, Request::jsonBody()));
    }

    public function acceptInvitation(): array
    {
        if ($denied = $this->requireUser()) {
            return $denied;
        }
        $body = Request::jsonBody();
        $token = trim((string) ($body['token'] ?? ''));

        return $this->json($this->organizer->acceptInvitation(Auth::user() ?? [], $token));
    }

    public function listApprovals(): array
    {
        if ($denied = \App\Support\AdminAuth::requireAdmin()) {
            return $denied;
        }
        $user = Auth::user() ?? [];
        $tenantId = (int) (Request::query('tenant_id') ?? 0);
        $seasonId = (int) (Request::query('season_id') ?? 0);

        return $this->json($this->organizer->listPendingApprovals(
            $user,
            $tenantId > 0 ? $tenantId : null,
            $seasonId > 0 ? $seasonId : null,
        ));
    }

    public function approveApplication(int $id): array
    {
        if ($denied = \App\Support\AdminAuth::requireAdmin()) {
            return $denied;
        }

        return $this->json($this->organizer->approveSeasonApplication(Auth::user() ?? [], $id, true));
    }

    public function rejectApplication(int $id): array
    {
        if ($denied = \App\Support\AdminAuth::requireAdmin()) {
            return $denied;
        }
        $body = Request::jsonBody();
        $reason = trim((string) ($body['rejection_reason'] ?? ''));

        return $this->json($this->organizer->approveSeasonApplication(
            Auth::user() ?? [],
            $id,
            false,
            $reason !== '' ? $reason : null,
        ));
    }

    /** @return array{status: int, headers: array<string, string>, body: string} */
    private function requireUser(): ?array
    {
        return OrganizerAuth::requireUser();
    }

    /** @param array{ok: bool, data?: array<string, mixed>, error?: string, status?: int} $result */
    private function json(array $result): array
    {
        if ($result['ok']) {
            return Response::json($result['data'] ?? []);
        }

        return Response::json(['error' => $result['error'] ?? 'Feil'], $result['status'] ?? 400);
    }
}
