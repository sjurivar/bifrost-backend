<?php

declare(strict_types=1);

use App\Controller\AdminAccessController;
use App\Controller\AdminDomainController;
use App\Controller\AdminOrganizationController;
use App\Controller\AdminSeasonController;
use App\Controller\AdminTenantController;
use App\Controller\AdminUserController;
use App\Controller\AuthController;
use App\Controller\HealthController;
use App\Controller\OrganizerController;
use App\Controller\ParticipantController;
use App\Controller\PublicController;
use App\Controller\TenantController;
use App\Controller\VersionController;
use App\Support\Container;
use App\Support\Router;

return function (array $app): Router {
    $router = new Router();
    $container = new Container();
    $admin = $container->getAdminService();

    $tenants = new TenantController();
    $auth = new AuthController();
    $public = new PublicController($container->getPublicReadService());
    $participant = new ParticipantController(
        $container->getParticipantService(),
        $container->getOnboardingService(),
    );
    $adminTenants = new AdminTenantController($admin);
    $adminDomains = new AdminDomainController($admin);
    $adminUsers = new AdminUserController($admin);
    $adminAccess = new AdminAccessController($admin);
    $adminOrganizations = new AdminOrganizationController($admin);
    $adminSeasons = new AdminSeasonController($admin);
    $organizer = new OrganizerController($container->getOrganizerService());

    $router->get('/api/health', fn () => (new HealthController())());
    $router->get('/api/version', fn () => (new VersionController())());
    $router->post('/api/auth/login', fn () => $auth->login());
    $router->post('/api/auth/participant/login', fn () => $auth->participantLogin());
    $router->post('/api/auth/participant/register', fn () => $auth->participantRegister());
    $router->post('/api/auth/logout', fn () => $auth->logout());
    $router->get('/api/auth/me', fn () => $auth->me());
    $router->get('/api/tenants', fn () => $tenants->index());
    $router->get('/api/tenants/{id}', fn (int $id) => $tenants->show($id));
    $router->get('/api/tenant/resolve', fn () => $tenants->resolve());

    $router->get('/api/public/calendar', fn () => $public->calendar());
    $router->get('/api/public/results', fn () => $public->resultsIndex());
    $router->get('/api/public/competitions/{id}', fn (int $id) => $public->competition($id));
    $router->get('/api/public/competitions/{id}/results', fn (int $id) => $public->competitionResults($id));
    $router->get('/api/public/standings', fn () => $public->standings());
    $router->get('/api/public/competitions/{id}/signup', fn (int $id) => $participant->competitionSignup($id));

    $router->get('/api/participant/classes', fn () => $participant->classes());
    $router->get('/api/participant/shooters', fn () => $participant->shooters());
    $router->post('/api/participant/shooters', fn () => $participant->createShooter());
    $router->put('/api/participant/shooters/{id}', fn (int $id) => $participant->updateShooter($id));
    $router->get('/api/participant/signups', fn () => $participant->signups());
    $router->post('/api/participant/signups', fn () => $participant->register());
    $router->delete('/api/participant/signups', fn () => $participant->unregister());

    $router->get('/api/participant/profile', fn () => $participant->profile());
    $router->put('/api/participant/profile', fn () => $participant->updateProfile());
    $router->get('/api/participant/onboarding/participant', fn () => $participant->onboardingParticipant());
    $router->post('/api/participant/participants/{id}/claim', fn (int $id) => $participant->claimParticipant($id));
    $router->get('/api/participant/organizations', fn () => $participant->organizations());
    $router->post('/api/participant/organizations', fn () => $participant->createOrganization());

    $router->get('/api/organizer/context', fn () => $organizer->context());
    $router->get('/api/organizer/organizations', fn () => $organizer->organizations());
    $router->post('/api/organizer/organizations', fn () => $organizer->registerOrganization());
    $router->put('/api/organizer/profile', fn () => $organizer->updateProfile());
    $router->get('/api/organizer/competitions', fn () => $organizer->competitions());
    $router->post('/api/organizer/competitions', fn () => $organizer->createCompetition());
    $router->get('/api/organizer/competitions/{id}', fn (int $id) => $organizer->showCompetition($id));
    $router->put('/api/organizer/competitions/{id}', fn (int $id) => $organizer->updateCompetition($id));
    $router->post('/api/organizer/competitions/{id}/generate-slots', fn (int $id) => $organizer->generateSlots($id));
    $router->get('/api/organizer/competitions/{id}/roster', fn (int $id) => $organizer->roster($id));
    $router->post('/api/organizer/competitions/{id}/assign', fn (int $id) => $organizer->assign($id));
    $router->delete('/api/organizer/competitions/{id}/slots/{slot}/figures/{figure}', fn (int $id, int $slot, int $figure) => $organizer->removeRegistration($id, $slot, $figure));
    $router->post('/api/organizer/competitions/{id}/reserve-slot', fn (int $id) => $organizer->reserveSlot($id));
    $router->post('/api/organizer/competitions/{id}/reserve-figure', fn (int $id) => $organizer->reserveFigure($id));
    $router->get('/api/organizer/participants', fn () => $organizer->participants());
    $router->post('/api/organizer/participants', fn () => $organizer->createParticipant());
    $router->get('/api/organizer/competitions/{id}/stevneadmin', fn (int $id) => $organizer->stevneAdmin($id));
    $router->post('/api/organizer/competitions/{id}/slots/{slot}/results', fn (int $id, int $slot) => $organizer->saveResults($id, $slot));
    $router->post('/api/organizer/competitions/{id}/slots/{slot}/lock', fn (int $id, int $slot) => $organizer->setSlotLocks($id, $slot));
    $router->post('/api/organizer/competitions/{id}/approval', fn (int $id) => $organizer->approveCompetition($id));
    $router->get('/api/organizer/competitions/{id}/participant-search', fn (int $id) => $organizer->participantSearch($id));
    $router->get('/api/organizer/organizations/{orgId}/members', fn (int $orgId) => $organizer->members($orgId));
    $router->post('/api/organizer/organizations/{orgId}/invitations', fn (int $orgId) => $organizer->inviteMember($orgId));
    $router->post('/api/organizer/invitations/accept', fn () => $organizer->acceptInvitation());

    $router->get('/api/admin/organization-season-approvals', fn () => $organizer->listApprovals());
    $router->post('/api/admin/organization-season-approvals/{id}/approve', fn (int $id) => $organizer->approveApplication($id));
    $router->post('/api/admin/organization-season-approvals/{id}/reject', fn (int $id) => $organizer->rejectApplication($id));

    $router->get('/api/admin/tenants', fn () => $adminTenants->index());
    $router->get('/api/admin/tenants/{id}', fn (int $id) => $adminTenants->show($id));
    $router->post('/api/admin/tenants', fn () => $adminTenants->store());
    $router->put('/api/admin/tenants/{id}', fn (int $id) => $adminTenants->update($id));
    $router->delete('/api/admin/tenants/{id}', fn (int $id) => $adminTenants->destroy($id));

    $router->get('/api/admin/tenants/{tenantId}/domains', fn (int $tenantId) => $adminDomains->index($tenantId));
    $router->post('/api/admin/tenants/{tenantId}/domains', fn (int $tenantId) => $adminDomains->store($tenantId));
    $router->put('/api/admin/domains/{id}', fn (int $id) => $adminDomains->update($id));
    $router->delete('/api/admin/domains/{id}', fn (int $id) => $adminDomains->destroy($id));

    $router->get('/api/admin/users', fn () => $adminUsers->index());
    $router->get('/api/admin/users/{id}', fn (int $id) => $adminUsers->show($id));
    $router->post('/api/admin/users', fn () => $adminUsers->store());
    $router->put('/api/admin/users/{id}', fn (int $id) => $adminUsers->update($id));
    $router->delete('/api/admin/users/{id}', fn (int $id) => $adminUsers->destroy($id));

    $router->get('/api/admin/roles', fn () => $adminAccess->roles());
    $router->get('/api/admin/role-assignments', fn () => $adminAccess->roleAssignmentsOverview());
    $router->get('/api/admin/role-assignments/{role}', fn (string $role) => $adminAccess->roleAssignments($role));
    $router->get('/api/admin/users/{id}/access', fn (int $id) => $adminAccess->userAccess($id));
    $router->post('/api/admin/users/{id}/system-roles', fn (int $id) => $adminAccess->grantSystemRole($id));
    $router->delete('/api/admin/users/{id}/system-roles/{role}', fn (int $id, string $role) => $adminAccess->revokeSystemRole($id, $role));
    $router->post('/api/admin/users/{id}/tenant-access', fn (int $id) => $adminAccess->grantTenantAccess($id));
    $router->delete('/api/admin/users/{id}/tenant-access/{accessId}', fn (int $id, int $accessId) => $adminAccess->revokeTenantAccess($id, $accessId));

    $router->get('/api/admin/organizations', fn () => $adminOrganizations->index());
    $router->get('/api/admin/organizations/{id}', fn (int $id) => $adminOrganizations->show($id));
    $router->post('/api/admin/organizations', fn () => $adminOrganizations->store());
    $router->put('/api/admin/organizations/{id}', fn (int $id) => $adminOrganizations->update($id));
    $router->delete('/api/admin/organizations/{id}', fn (int $id) => $adminOrganizations->destroy($id));
    $router->post('/api/admin/organizations/{id}/members', fn (int $id) => $adminOrganizations->addMember($id));
    $router->delete('/api/admin/organizations/{id}/members/{memberId}', fn (int $id, int $memberId) => $adminOrganizations->removeMember($id, $memberId));

    $router->get('/api/admin/seasons', fn () => $adminSeasons->index());
    $router->get('/api/admin/seasons/{id}', fn (int $id) => $adminSeasons->show($id));
    $router->post('/api/admin/seasons', fn () => $adminSeasons->store());
    $router->put('/api/admin/seasons/{id}', fn (int $id) => $adminSeasons->update($id));
    $router->put('/api/admin/seasons/{id}/cup-standings', fn (int $id) => $adminSeasons->updateCupStandings($id));
    $router->post('/api/admin/seasons/{id}/rounds', fn (int $id) => $adminSeasons->storeRound($id));
    $router->put('/api/admin/rounds/{id}', fn (int $id) => $adminSeasons->updateRound($id));
    $router->post('/api/admin/seasons/{id}/classes', fn (int $id) => $adminSeasons->storeClass($id));
    $router->put('/api/admin/classes/{id}', fn (int $id) => $adminSeasons->updateClass($id));

    return $router;
};
