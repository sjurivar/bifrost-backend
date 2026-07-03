<?php

declare(strict_types=1);

namespace App\Support;

final class OrganizerAuth
{
  private const MANAGE_ROLES = ['OWNER', 'ADMIN'];
  private const WRITE_ROLES = ['OWNER', 'ADMIN', 'REGISTRAR'];
  private const READ_ROLES = ['OWNER', 'ADMIN', 'REGISTRAR', 'VIEWER'];

  /** @return array{status: int, headers: array<string, string>, body: string}|null */
  public static function requireUser(): ?array
  {
    Session::startRequired();
    $unauthorized = Auth::check();
    if ($unauthorized !== null) {
      return $unauthorized;
    }

    return null;
  }

  /** @param array<string, mixed> $user */
  public static function membershipRole(array $user, int $organizationId): ?string
  {
    foreach ($user['organization_memberships'] ?? [] as $membership) {
      if (!is_array($membership)) {
        continue;
      }
      if ((int) ($membership['organization_id'] ?? 0) === $organizationId) {
        return strtoupper((string) ($membership['role'] ?? ''));
      }
    }

    return null;
  }

  /** @param array<string, mixed> $user */
  public static function seasonStatus(array $user, int $organizationId, int $seasonId): ?string
  {
    foreach ($user['organization_season_access'] ?? [] as $row) {
      if (!is_array($row)) {
        continue;
      }
      if ((int) ($row['organization_id'] ?? 0) === $organizationId
          && (int) ($row['season_id'] ?? 0) === $seasonId) {
        return (string) ($row['status'] ?? '');
      }
    }

    return null;
  }

  /** @param array<string, mixed> $user */
  public static function canRead(array $user, int $organizationId, int $seasonId): bool
  {
    $role = self::membershipRole($user, $organizationId);
    if ($role === null || !in_array($role, self::READ_ROLES, true)) {
      return false;
    }

    return self::seasonStatus($user, $organizationId, $seasonId) === 'approved';
  }

  /** @param array<string, mixed> $user */
  public static function canWrite(array $user, int $organizationId, int $seasonId): bool
  {
    $role = self::membershipRole($user, $organizationId);
    if ($role === null || !in_array($role, self::WRITE_ROLES, true)) {
      return false;
    }

    return self::seasonStatus($user, $organizationId, $seasonId) === 'approved';
  }

  /** @param array<string, mixed> $user */
  public static function canManageMembers(array $user, int $organizationId): bool
  {
    $role = self::membershipRole($user, $organizationId);

    return $role !== null && in_array($role, self::MANAGE_ROLES, true);
  }

  /** @param array<string, mixed> $user */
  public static function canManageCompetitions(array $user, int $organizationId, int $seasonId): bool
  {
    $role = self::membershipRole($user, $organizationId);
    if ($role === null || !in_array($role, ['OWNER', 'ADMIN'], true)) {
      return false;
    }

    return self::seasonStatus($user, $organizationId, $seasonId) === 'approved';
  }

  /** @param array<string, mixed> $user */
  public static function hasPendingAccess(array $user): bool
  {
    foreach ($user['organization_season_access'] ?? [] as $row) {
      if (is_array($row) && ($row['status'] ?? '') === 'pending') {
        return true;
      }
    }

    return false;
  }
}
