-- Organizer portal: season registration mode, season approvals, member invitations.

SET @has_seasons := (
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'seasons'
);
SET @has_seasons_org_mode := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'seasons' AND COLUMN_NAME = 'organizer_registration_mode'
);
SET @has_seasons_cmr := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'seasons' AND COLUMN_NAME = 'cup_multi_round_rule'
);
SET @sql_seasons_org_mode := IF(
    @has_seasons > 0 AND @has_seasons_org_mode = 0,
    IF(
        @has_seasons_cmr > 0,
        'ALTER TABLE seasons ADD COLUMN organizer_registration_mode ENUM(''auto'', ''approval_required'') NOT NULL DEFAULT ''auto'' COMMENT ''How new organizers are approved for this season'' AFTER cup_multi_round_rule',
        'ALTER TABLE seasons ADD COLUMN organizer_registration_mode ENUM(''auto'', ''approval_required'') NOT NULL DEFAULT ''auto'' COMMENT ''How new organizers are approved for this season'' AFTER cup_standings_count_best'
    ),
    'SELECT 1'
);
PREPARE stmt_seasons_org_mode FROM @sql_seasons_org_mode;
EXECUTE stmt_seasons_org_mode;
DEALLOCATE PREPARE stmt_seasons_org_mode;

SET @has_js := (
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jaktfelt_seasons'
);
SET @has_js_org_mode := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jaktfelt_seasons' AND COLUMN_NAME = 'organizer_registration_mode'
);
SET @has_js_cmr := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jaktfelt_seasons' AND COLUMN_NAME = 'cup_multi_round_rule'
);
SET @sql_js_org_mode := IF(
    @has_js > 0 AND @has_js_org_mode = 0,
    IF(
        @has_js_cmr > 0,
        'ALTER TABLE jaktfelt_seasons ADD COLUMN organizer_registration_mode ENUM(''auto'', ''approval_required'') NOT NULL DEFAULT ''auto'' COMMENT ''How new organizers are approved for this season'' AFTER cup_multi_round_rule',
        'ALTER TABLE jaktfelt_seasons ADD COLUMN organizer_registration_mode ENUM(''auto'', ''approval_required'') NOT NULL DEFAULT ''auto'' COMMENT ''How new organizers are approved for this season'' AFTER cup_standings_count_best'
    ),
    'SELECT 1'
);
PREPARE stmt_js_org_mode FROM @sql_js_org_mode;
EXECUTE stmt_js_org_mode;
DEALLOCATE PREPARE stmt_js_org_mode;

CREATE TABLE IF NOT EXISTS organization_season_approvals (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    organization_id BIGINT UNSIGNED NOT NULL,
    season_id BIGINT UNSIGNED NOT NULL,
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    requested_by_auth_user_id BIGINT UNSIGNED NOT NULL,
    reviewed_by_auth_user_id BIGINT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    rejection_reason VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_org_season_approval (organization_id, season_id),
    KEY idx_org_season_status (status, season_id),
    KEY idx_org_season_requested (requested_by_auth_user_id),
    CONSTRAINT fk_org_season_approval_org
        FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS organization_member_invitations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    organization_id BIGINT UNSIGNED NOT NULL,
    email VARCHAR(255) NOT NULL,
    role ENUM('ADMIN', 'REGISTRAR', 'VIEWER') NOT NULL,
    token VARCHAR(64) NOT NULL,
    invited_by_auth_user_id BIGINT UNSIGNED NOT NULL,
    status ENUM('pending', 'accepted', 'expired', 'revoked') NOT NULL DEFAULT 'pending',
    expires_at DATETIME NOT NULL,
    accepted_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_org_member_invite_token (token),
    KEY idx_org_member_invite_org (organization_id, status),
    KEY idx_org_member_invite_email (email),
    CONSTRAINT fk_org_member_invite_org
        FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Legacy participant ownership by organizer org (if jaktfelt table exists).
SET @has_jp := (
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jaktfelt_participants'
);
SET @has_owner_org := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jaktfelt_participants' AND COLUMN_NAME = 'owner_organization_id'
);
SET @sql_owner_org := IF(
    @has_jp > 0 AND @has_owner_org = 0,
    'ALTER TABLE jaktfelt_participants ADD COLUMN owner_organization_id BIGINT UNSIGNED NULL AFTER owner_user_id',
    'SELECT 1'
);
PREPARE stmt_owner_org FROM @sql_owner_org;
EXECUTE stmt_owner_org;
DEALLOCATE PREPARE stmt_owner_org;

SET @has_source := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jaktfelt_participants' AND COLUMN_NAME = 'source'
);
SET @sql_source := IF(
    @has_jp > 0 AND @has_source = 0,
    'ALTER TABLE jaktfelt_participants ADD COLUMN source VARCHAR(32) NOT NULL DEFAULT \'self_registered\' AFTER owner_organization_id',
    'SELECT 1'
);
PREPARE stmt_source FROM @sql_source;
EXECUTE stmt_source;
DEALLOCATE PREPARE stmt_source;
