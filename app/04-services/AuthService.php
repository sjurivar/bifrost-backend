<?php



declare(strict_types=1);



namespace App\Service;



use App\Contracts\Repositories\AdminUserRepositoryPort;
use App\Contracts\Repositories\UserRepositoryPort;



final class AuthService

{

    private const ADMIN_SYSTEM_ROLES = ['SystemAdmin'];

    private const ADMIN_TENANT_ROLES = ['CupAdmin'];



    public function __construct(
        private readonly UserRepositoryPort $userRepo,
        private readonly ?AdminUserRepositoryPort $adminUserRepo = null,
    ) {
    }



    /**

     * @return array{ok: true, user: array<string, mixed>}|array{ok: false, error: string, status: int}

     */

    public function login(string $email, string $password): array

    {

        $user = $this->userRepo->findByEmail($email);

        if ($user === null || !(bool) $user['is_active']) {

            return ['ok' => false, 'error' => 'Invalid email or password', 'status' => 401];

        }



        $hash = (string) ($user['password_hash'] ?? '');

        if ($hash === '' || !password_verify($password, $hash)) {

            return ['ok' => false, 'error' => 'Invalid email or password', 'status' => 401];

        }



        $this->userRepo->touchLastLogin((int) $user['id']);

        $user = $this->userRepo->findById((int) $user['id']) ?? $user;



        return ['ok' => true, 'user' => $this->buildUserPayload($user)];

    }



    /**

     * @param array<string, mixed> $user

     * @return array<string, mixed>

     */

    public function buildUserPayload(array $user, array $organizerContext = []): array

    {

        $userId = (int) $user['id'];

        $systemRoles = $this->userRepo->getSystemRoles($userId);

        $tenantAdminAccess = $this->userRepo->getTenantAdminAccess($userId);

        $memberships = $organizerContext['memberships'] ?? [];

        $seasonAccess = $organizerContext['season_access'] ?? [];



        $name = trim((string) ($user['name'] ?? ''));

        if ($name === '') {

            $name = trim((string) ($user['first_name'] ?? '') . ' ' . (string) ($user['last_name'] ?? ''));

        }



        $firstRegisteredTenantId = $user['first_registered_tenant_id'] ?? null;

        $firstRegisteredTenant = null;

        if ($firstRegisteredTenantId !== null && (int) $firstRegisteredTenantId > 0) {

            $firstRegisteredTenant = [

                'id' => (int) $firstRegisteredTenantId,

                'slug' => (string) ($user['first_registered_tenant_slug'] ?? ''),

                'name' => (string) ($user['first_registered_tenant_name'] ?? ''),

            ];

        }



        return [

            'id' => $userId,

            'name' => $name,

            'email' => $user['email'],

            'phone' => $user['phone'] ?? null,

            'active' => (bool) $user['is_active'],

            'first_registered_tenant_id' => $firstRegisteredTenantId !== null ? (int) $firstRegisteredTenantId : null,

            'first_registered_tenant' => $firstRegisteredTenant,

            'last_login_at' => $user['last_login_at'] ?? null,

            'system_roles' => array_map(static fn (array $row): array => [

                'role' => (string) $row['role'],

                'created_at' => $row['created_at'] ?? null,

            ], $systemRoles),

            'tenant_admin_access' => array_map(static fn (array $row): array => [

                'tenant_id' => (int) $row['tenant_id'],

                'tenant_slug' => (string) $row['tenant_slug'],

                'tenant_name' => (string) $row['tenant_name'],

                'role' => (string) $row['role'],

                'created_at' => $row['created_at'] ?? null,

            ], $tenantAdminAccess),

            'can_access_admin' => $this->canAccessAdmin($systemRoles, $tenantAdminAccess),

            'organization_memberships' => $memberships,

            'organization_season_access' => $seasonAccess,

            'can_access_organizer' => $this->canAccessOrganizer($memberships, $seasonAccess),

        ];

    }



    /**

     * @param list<array<string, mixed>> $memberships

     * @param list<array<string, mixed>> $seasonAccess

     */

    public function canAccessOrganizer(array $memberships, array $seasonAccess): bool

    {

        if ($memberships === []) {

            return false;

        }

        foreach ($seasonAccess as $row) {

            if (in_array((string) ($row['status'] ?? ''), ['approved', 'pending'], true)) {

                return true;

            }

        }



        return false;

    }



    /**

     * @param list<array<string, mixed>> $systemRoles

     * @param list<array<string, mixed>> $tenantAdminAccess

     */

    public function canAccessAdmin(array $systemRoles, array $tenantAdminAccess): bool

    {

        foreach ($systemRoles as $row) {

            if (in_array((string) ($row['role'] ?? ''), self::ADMIN_SYSTEM_ROLES, true)) {

                return true;

            }

        }



        foreach ($tenantAdminAccess as $row) {

            if (in_array((string) ($row['role'] ?? ''), self::ADMIN_TENANT_ROLES, true)) {

                return true;

            }

        }



        return false;

    }



    /** @return list<string> */

    public static function adminSystemRoles(): array

    {

        return self::ADMIN_SYSTEM_ROLES;

    }



    /** @return list<string> */

    public static function adminTenantRoles(): array

    {

        return self::ADMIN_TENANT_ROLES;

    }

    /**
     * @return array{ok: true, user: array<string, mixed>}|array{ok: false, error: string, status: int, errors?: array<string, string>}
     */
    public function registerParticipant(
        string $email,
        string $password,
        string $firstName,
        string $lastName,
        string $phone,
        ?int $tenantId = null,
    ): array {
        if ($this->adminUserRepo === null) {
            return ['ok' => false, 'error' => 'Registration unavailable', 'status' => 503];
        }

        $email = strtolower(trim($email));
        $firstName = trim($firstName);
        $lastName = trim($lastName);
        $phone = trim($phone);
        $name = trim($firstName . ' ' . $lastName);

        $errors = [];
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Ugyldig e-post';
        }
        if (strlen($password) < 8) {
            $errors['password'] = 'Passord må være minst 8 tegn';
        }
        if ($firstName === '' || $lastName === '') {
            $errors['name'] = 'Fornavn og etternavn er påkrevd';
        }
        if ($phone === '') {
            $errors['phone'] = 'Telefon er påkrevd';
        }
        if ($errors !== []) {
            return ['ok' => false, 'error' => 'Validation failed', 'status' => 422, 'errors' => $errors];
        }

        if ($this->userRepo->findByEmail($email) !== null) {
            return ['ok' => false, 'error' => 'E-post er allerede registrert', 'status' => 422, 'errors' => ['email' => 'E-post er allerede registrert']];
        }

        $user = $this->adminUserRepo->create([
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'name' => $name,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'phone' => $phone,
            'is_active' => true,
            'first_registered_tenant_id' => $tenantId,
        ]);

        return ['ok' => true, 'user' => $this->buildUserPayload($user)];
    }

}

