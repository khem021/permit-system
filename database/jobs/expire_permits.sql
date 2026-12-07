-- ============================================================================
--  Nightly job: tag released permits that lapsed and were never renewed.
--
--  Written set-based on purpose. The obvious version - a correlated LEFT JOIN
--  back onto applications with an OR across business_id and applicant_id -
--  cannot use an index and scans the table once per candidate row, which at
--  100k applications does not finish. Two indexed summary tables instead.
-- ============================================================================
USE permit_system;

SET @grace_days = 30;

DROP TEMPORARY TABLE IF EXISTS latest_by_business;
CREATE TEMPORARY TABLE latest_by_business (
  business_id    BIGINT UNSIGNED NOT NULL,
  permit_type_id INT UNSIGNED NOT NULL,
  latest_year    SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (business_id, permit_type_id)
) ENGINE=InnoDB
SELECT business_id, permit_type_id, MAX(application_year) latest_year
  FROM applications
 WHERE business_id IS NOT NULL
   AND status NOT IN ('DRAFT', 'CANCELLED', 'DENIED')
 GROUP BY business_id, permit_type_id;

DROP TEMPORARY TABLE IF EXISTS latest_by_applicant;
CREATE TEMPORARY TABLE latest_by_applicant (
  applicant_id   BIGINT UNSIGNED NOT NULL,
  permit_type_id INT UNSIGNED NOT NULL,
  latest_year    SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (applicant_id, permit_type_id)
) ENGINE=InnoDB
SELECT applicant_id, permit_type_id, MAX(application_year) latest_year
  FROM applications
 WHERE business_id IS NULL
   AND status NOT IN ('DRAFT', 'CANCELLED', 'DENIED')
 GROUP BY applicant_id, permit_type_id;

-- 1a. establishment permits (business permit, sanitary permit, ...)
UPDATE applications a
  JOIN permits_issued p ON p.application_id = a.application_id
  JOIN latest_by_business l ON l.business_id = a.business_id
                           AND l.permit_type_id = a.permit_type_id
   SET a.status = 'EXPIRED'
 WHERE a.status = 'RELEASED'
   AND a.business_id IS NOT NULL
   AND p.is_revoked = 0
   AND p.valid_until < DATE_SUB(CURDATE(), INTERVAL @grace_days DAY)
   AND l.latest_year = a.application_year;   -- nothing filed afterwards

-- 1b. personal permits (occupational permit, special permit, ...)
UPDATE applications a
  JOIN permits_issued p ON p.application_id = a.application_id
  JOIN latest_by_applicant l ON l.applicant_id = a.applicant_id
                            AND l.permit_type_id = a.permit_type_id
   SET a.status = 'EXPIRED'
 WHERE a.status = 'RELEASED'
   AND a.business_id IS NULL
   AND p.is_revoked = 0
   AND p.valid_until < DATE_SUB(CURDATE(), INTERVAL @grace_days DAY)
   AND l.latest_year = a.application_year;

-- 2. the audit trail must record the system doing it
INSERT INTO application_steps
  (application_id, seq, office_id, acted_by, actor_kind, action,
   from_status, to_status, remarks, acted_at)
SELECT a.application_id, s.next_seq, NULL, NULL, 'system', 'EXPIRE',
       'RELEASED', 'EXPIRED',
       CONCAT('Permit validity ended ', p.valid_until, '; no renewal filed'),
       TIMESTAMP(DATE_ADD(p.valid_until, INTERVAL @grace_days + 1 DAY), '01:00:00')
  FROM applications a
  JOIN permits_issued p ON p.application_id = a.application_id
  JOIN (SELECT application_id, MAX(seq) + 1 next_seq
          FROM application_steps GROUP BY application_id) s
    ON s.application_id = a.application_id
 WHERE a.status = 'EXPIRED'
   AND NOT EXISTS (SELECT 1 FROM application_steps x
                    WHERE x.application_id = a.application_id
                      AND x.action = 'EXPIRE');

DROP TEMPORARY TABLE latest_by_business;
DROP TEMPORARY TABLE latest_by_applicant;
