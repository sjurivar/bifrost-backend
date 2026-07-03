-- Tie classes to seasons (per-season class definitions).
-- Greenfield: `classes` + `seasons`. Legacy: `jaktfelt_classes` + `jaktfelt_seasons`.

SET @has_classes := (
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'classes'
);
SET @has_seasons := (
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'seasons'
);
SET @has_classes_season_id := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'classes' AND COLUMN_NAME = 'season_id'
);
SET @sql_classes_add_season_id := IF(
    @has_classes > 0 AND @has_seasons > 0 AND @has_classes_season_id = 0,
    'ALTER TABLE classes ADD COLUMN season_id BIGINT UNSIGNED NULL COMMENT ''Season this class belongs to'' AFTER tenant_id',
    'SELECT 1'
);
PREPARE stmt_classes_add_season_id FROM @sql_classes_add_season_id;
EXECUTE stmt_classes_add_season_id;
DEALLOCATE PREPARE stmt_classes_add_season_id;

SET @sql_classes_backfill := IF(
    @has_classes > 0 AND @has_seasons > 0 AND @has_classes_season_id = 0,
    'UPDATE classes c INNER JOIN seasons s ON s.tenant_id = c.tenant_id SET c.season_id = s.id WHERE c.season_id IS NULL AND s.id = (SELECT MIN(s2.id) FROM seasons s2 WHERE s2.tenant_id = c.tenant_id)',
    'SELECT 1'
);
PREPARE stmt_classes_backfill FROM @sql_classes_backfill;
EXECUTE stmt_classes_backfill;
DEALLOCATE PREPARE stmt_classes_backfill;

SET @has_classes_tenant_code := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'classes' AND INDEX_NAME = 'uq_classes_tenant_code'
);
SET @sql_classes_finalize := IF(
    @has_classes > 0 AND @has_seasons > 0 AND @has_classes_season_id = 0 AND @has_classes_tenant_code > 0,
    'ALTER TABLE classes MODIFY season_id BIGINT UNSIGNED NOT NULL, DROP INDEX uq_classes_tenant_code, ADD UNIQUE KEY uq_classes_season_code (season_id, code), ADD KEY idx_classes_season (season_id), ADD CONSTRAINT fk_classes_season FOREIGN KEY (season_id) REFERENCES seasons(id) ON DELETE CASCADE',
    'SELECT 1'
);
PREPARE stmt_classes_finalize FROM @sql_classes_finalize;
EXECUTE stmt_classes_finalize;
DEALLOCATE PREPARE stmt_classes_finalize;

SET @has_jc := (
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jaktfelt_classes'
);
SET @has_js := (
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jaktfelt_seasons'
);
SET @has_jc_season_id := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jaktfelt_classes' AND COLUMN_NAME = 'season_id'
);
SET @sql_jc_add_season_id := IF(
    @has_jc > 0 AND @has_jc_season_id = 0,
    'ALTER TABLE jaktfelt_classes ADD COLUMN season_id INT UNSIGNED NULL COMMENT ''Season this class belongs to'' AFTER sort_order',
    'SELECT 1'
);
PREPARE stmt_jc_add_season_id FROM @sql_jc_add_season_id;
EXECUTE stmt_jc_add_season_id;
DEALLOCATE PREPARE stmt_jc_add_season_id;

SET @has_jc_code_idx := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jaktfelt_classes' AND INDEX_NAME = 'code'
);
SET @sql_jc_drop_code := IF(
    @has_jc > 0 AND @has_jc_code_idx > 0,
    'ALTER TABLE jaktfelt_classes DROP INDEX code',
    'SELECT 1'
);
PREPARE stmt_jc_drop_code FROM @sql_jc_drop_code;
EXECUTE stmt_jc_drop_code;
DEALLOCATE PREPARE stmt_jc_drop_code;

SET @sql_jc_seed := IF(
    @has_jc > 0 AND @has_js > 0,
    'INSERT INTO jaktfelt_classes (code, name, sort_order, public_list_mode, season_id) SELECT d.code, d.name, d.sort_order, COALESCE(d.public_list_mode, ''scoring''), s.id FROM jaktfelt_seasons s CROSS JOIN jaktfelt_classes d WHERE d.season_id IS NULL AND NOT EXISTS (SELECT 1 FROM jaktfelt_classes c2 WHERE c2.season_id = s.id AND c2.code = d.code)',
    'SELECT 1'
);
PREPARE stmt_jc_seed FROM @sql_jc_seed;
EXECUTE stmt_jc_seed;
DEALLOCATE PREPARE stmt_jc_seed;

SET @has_jc_uq_season_code := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jaktfelt_classes' AND INDEX_NAME = 'uq_jaktfelt_classes_season_code'
);
SET @sql_jc_indexes := IF(
    @has_jc > 0 AND @has_jc_uq_season_code = 0,
    'ALTER TABLE jaktfelt_classes ADD UNIQUE KEY uq_jaktfelt_classes_season_code (season_id, code), ADD KEY idx_jaktfelt_classes_season (season_id)',
    'SELECT 1'
);
PREPARE stmt_jc_indexes FROM @sql_jc_indexes;
EXECUTE stmt_jc_indexes;
DEALLOCATE PREPARE stmt_jc_indexes;
