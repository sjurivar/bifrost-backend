-- Season setup: planned rounds, counting rounds, multi-round result rule.

SET @has_seasons := (
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'seasons'
);
SET @has_seasons_csb := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'seasons' AND COLUMN_NAME = 'cup_standings_count_best'
);
SET @has_seasons_cpr := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'seasons' AND COLUMN_NAME = 'cup_planned_rounds'
);
SET @sql_seasons_round_setup := IF(
    @has_seasons > 0 AND @has_seasons_csb > 0 AND @has_seasons_cpr = 0,
    'ALTER TABLE seasons
        ADD COLUMN cup_planned_rounds INT NOT NULL DEFAULT 0
            COMMENT ''Planned number of rounds in the season (0 = not set)'' AFTER cup_standings_count_best,
        ADD COLUMN cup_counting_rounds INT NOT NULL DEFAULT 0
            COMMENT ''Number of rounds that count in standings (0 = all)'' AFTER cup_planned_rounds,
        ADD COLUMN cup_multi_round_rule VARCHAR(32) NOT NULL DEFAULT ''best_placement''
            COMMENT ''best_placement or first_participation when shooter entered multiple rounds'' AFTER cup_counting_rounds',
    'SELECT 1'
);
PREPARE stmt_seasons_round_setup FROM @sql_seasons_round_setup;
EXECUTE stmt_seasons_round_setup;
DEALLOCATE PREPARE stmt_seasons_round_setup;

SET @has_js := (
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jaktfelt_seasons'
);
SET @has_js_csb := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jaktfelt_seasons' AND COLUMN_NAME = 'cup_standings_count_best'
);
SET @has_js_cpr := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jaktfelt_seasons' AND COLUMN_NAME = 'cup_planned_rounds'
);
SET @sql_js_round_setup := IF(
    @has_js > 0 AND @has_js_csb > 0 AND @has_js_cpr = 0,
    'ALTER TABLE jaktfelt_seasons
        ADD COLUMN cup_planned_rounds INT NOT NULL DEFAULT 0
            COMMENT ''Planned number of rounds in the season (0 = not set)'' AFTER cup_standings_count_best,
        ADD COLUMN cup_counting_rounds INT NOT NULL DEFAULT 0
            COMMENT ''Number of rounds that count in standings (0 = all)'' AFTER cup_planned_rounds,
        ADD COLUMN cup_multi_round_rule VARCHAR(32) NOT NULL DEFAULT ''best_placement''
            COMMENT ''best_placement or first_participation when shooter entered multiple rounds'' AFTER cup_counting_rounds',
    'SELECT 1'
);
PREPARE stmt_js_round_setup FROM @sql_js_round_setup;
EXECUTE stmt_js_round_setup;
DEALLOCATE PREPARE stmt_js_round_setup;
