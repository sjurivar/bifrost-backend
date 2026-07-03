-- Flere sesonger kan ha samme år (f.eks. Namdal 2026 + Jaktfeltcup 2026).
-- Skill cuper via tenant_legacy_bindings / domain_host – ikke year alene.

SET @has_js := (
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jaktfelt_seasons'
);
SET @js_has_unique_year := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jaktfelt_seasons' AND INDEX_NAME = 'unique_year'
);
SET @js_has_idx_year := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jaktfelt_seasons' AND INDEX_NAME = 'idx_year'
);
SET @sql_js_drop_unique_year := IF(
    @has_js > 0 AND @js_has_unique_year > 0,
    'ALTER TABLE jaktfelt_seasons DROP INDEX unique_year',
    'SELECT 1'
);
PREPARE stmt_js_drop_unique_year FROM @sql_js_drop_unique_year;
EXECUTE stmt_js_drop_unique_year;
DEALLOCATE PREPARE stmt_js_drop_unique_year;

SET @sql_js_add_idx_year := IF(
    @has_js > 0 AND @js_has_idx_year = 0,
    'ALTER TABLE jaktfelt_seasons ADD INDEX idx_year (year)',
    'SELECT 1'
);
PREPARE stmt_js_add_idx_year FROM @sql_js_add_idx_year;
EXECUTE stmt_js_add_idx_year;
DEALLOCATE PREPARE stmt_js_add_idx_year;

SET @has_seasons := (
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'seasons'
);
SET @seasons_has_unique_year := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'seasons' AND INDEX_NAME = 'unique_year'
);
SET @seasons_has_idx_year := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'seasons' AND INDEX_NAME = 'idx_year'
);
SET @sql_seasons_drop_unique_year := IF(
    @has_seasons > 0 AND @seasons_has_unique_year > 0,
    'ALTER TABLE seasons DROP INDEX unique_year',
    'SELECT 1'
);
PREPARE stmt_seasons_drop_unique_year FROM @sql_seasons_drop_unique_year;
EXECUTE stmt_seasons_drop_unique_year;
DEALLOCATE PREPARE stmt_seasons_drop_unique_year;

SET @sql_seasons_add_idx_year := IF(
    @has_seasons > 0 AND @seasons_has_idx_year = 0,
    'ALTER TABLE seasons ADD INDEX idx_year (year)',
    'SELECT 1'
);
PREPARE stmt_seasons_add_idx_year FROM @sql_seasons_add_idx_year;
EXECUTE stmt_seasons_add_idx_year;
DEALLOCATE PREPARE stmt_seasons_add_idx_year;
