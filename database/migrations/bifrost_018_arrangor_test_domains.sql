-- Arrangørportal test-domener (multi-cup, idempotent).
-- Jaktfeltcup: test.arrangor.jaktfeltcup.no
-- Namdal:      test.arrangor.namdal.jaktfeltkarusell.no

SET NAMES utf8mb4;

INSERT INTO tenant_domains (tenant_id, host, purpose, is_primary)
SELECT t.id, 'test.arrangor.jaktfeltcup.no', 'arrangor', 1
FROM tenants t
WHERE t.slug = 'jaktfeltcup'
  AND NOT EXISTS (
    SELECT 1 FROM tenant_domains td WHERE td.host = 'test.arrangor.jaktfeltcup.no'
  )
LIMIT 1;

INSERT INTO tenant_domains (tenant_id, host, purpose, is_primary)
SELECT t.id, 'test.arrangor.namdal.jaktfeltkarusell.no', 'arrangor', 1
FROM tenants t
WHERE t.slug = 'namdal'
  AND NOT EXISTS (
    SELECT 1 FROM tenant_domains td WHERE td.host = 'test.arrangor.namdal.jaktfeltkarusell.no'
  )
LIMIT 1;
