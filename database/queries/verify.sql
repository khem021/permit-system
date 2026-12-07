-- ============================================================================
--  Dataset verification. Run after load.sql:
--    mysql -u root -t permit_system < database/queries/verify.sql
--  Every "bad"/"orphans" column must read 0.
-- ============================================================================
USE permit_system;

SET @as_of = '2026-12-04';   -- AS_OF in database/seeder/generate_dataset.py

SELECT '--- row counts ---' AS section;
SELECT 'applications' t, COUNT(*) n FROM applications
UNION ALL SELECT 'application_steps', COUNT(*) FROM application_steps
UNION ALL SELECT 'application_documents', COUNT(*) FROM application_documents
UNION ALL SELECT 'assessment_items', COUNT(*) FROM assessment_items
UNION ALL SELECT 'inspections', COUNT(*) FROM inspections
UNION ALL SELECT 'payments', COUNT(*) FROM payments
UNION ALL SELECT 'permits_issued', COUNT(*) FROM permits_issued
UNION ALL SELECT 'applicants', COUNT(*) FROM applicants
UNION ALL SELECT 'businesses', COUNT(*) FROM businesses
UNION ALL SELECT 'users', COUNT(*) FROM users
UNION ALL SELECT 'notifications', COUNT(*) FROM notifications;

SELECT '--- referential integrity (load runs with FK checks off) ---' AS section;
SELECT 'applicants.user_id' k, COUNT(*) orphans FROM applicants a
  LEFT JOIN users u ON u.user_id = a.user_id
 WHERE a.user_id IS NOT NULL AND u.user_id IS NULL
UNION ALL SELECT 'applicants.brgy', COUNT(*) FROM applicants a
  LEFT JOIN psgc_barangays b ON b.psgc_brgy_code = a.psgc_brgy_code
 WHERE b.psgc_brgy_code IS NULL
UNION ALL SELECT 'businesses.psic', COUNT(*) FROM businesses x
  LEFT JOIN psic_classes p ON p.psic_code = x.psic_code WHERE p.psic_code IS NULL
UNION ALL SELECT 'applications.renewal_of', COUNT(*) FROM applications x
  LEFT JOIN applications p ON p.application_id = x.renewal_of_id
 WHERE x.renewal_of_id IS NOT NULL AND p.application_id IS NULL
UNION ALL SELECT 'documents.req', COUNT(*) FROM application_documents d
  LEFT JOIN permit_type_documents r ON r.requirement_id = d.requirement_id
 WHERE r.requirement_id IS NULL
UNION ALL SELECT 'steps.user', COUNT(*) FROM application_steps s
  LEFT JOIN users u ON u.user_id = s.acted_by
 WHERE s.acted_by IS NOT NULL AND u.user_id IS NULL;

SELECT '--- logical consistency ---' AS section;
SELECT 'checklist item from another permit type' chk, COUNT(*) bad
  FROM application_documents d JOIN applications a USING (application_id)
  JOIN permit_type_documents r ON r.requirement_id = d.requirement_id
 WHERE r.permit_type_id <> a.permit_type_id
UNION ALL SELECT 'fee from another permit type', COUNT(*)
  FROM assessment_items i JOIN applications a USING (application_id)
  JOIN fee_schedule f USING (fee_id) WHERE f.permit_type_id <> a.permit_type_id
UNION ALL SELECT 'assessed_amount <> sum of items', COUNT(*) FROM (
  SELECT a.application_id FROM applications a
    JOIN assessment_items i USING (application_id)
   GROUP BY a.application_id, a.assessed_amount
  HAVING ABS(SUM(i.amount) - a.assessed_amount) > 0.05) z
UNION ALL SELECT 'payment <> assessed', COUNT(*) FROM payments p
  JOIN applications a USING (application_id)
 WHERE ABS(p.amount_paid - a.assessed_amount) > 0.05
UNION ALL SELECT 'released with no permit record', COUNT(*) FROM applications a
  LEFT JOIN permits_issued p USING (application_id)
 WHERE a.status = 'RELEASED' AND p.permit_id IS NULL
UNION ALL SELECT 'permit record but never released', COUNT(*)
  FROM permits_issued p JOIN applications a USING (application_id)
 WHERE a.status NOT IN ('RELEASED', 'EXPIRED')
UNION ALL SELECT 'gap in the audit trail sequence', COUNT(*) FROM (
  SELECT application_id FROM application_steps GROUP BY application_id
   HAVING MAX(seq) <> COUNT(*) OR MIN(seq) <> 1) z
UNION ALL SELECT 'completed before submitted', COUNT(*) FROM applications
 WHERE completed_at IS NOT NULL AND completed_at < submitted_at
UNION ALL SELECT 'submitted_at <> first audit entry', COUNT(*)
  FROM applications a JOIN application_steps s
    ON s.application_id = a.application_id AND s.seq = 1
 WHERE a.submitted_at <> s.acted_at
UNION ALL SELECT 'renewal not pointing at an earlier year', COUNT(*)
  FROM applications a JOIN applications p ON p.application_id = a.renewal_of_id
 WHERE p.application_year >= a.application_year
UNION ALL SELECT 'terminal status still holding a queue slot', COUNT(*)
  FROM applications
 WHERE status IN ('RELEASED','DENIED','CANCELLED','EXPIRED')
   AND current_office_id IS NOT NULL
-- The corpus is a snapshot taken on its as-of date: nothing in it may be
-- dated later than that date.  Keep @as_of in step with AS_OF in the generator.
UNION ALL SELECT 'application filed after the as-of date', COUNT(*)
  FROM applications WHERE submitted_at > CONCAT(@as_of, ' 23:59:59')
UNION ALL SELECT 'application created after the as-of date', COUNT(*)
  FROM applications WHERE created_at > CONCAT(@as_of, ' 23:59:59')
UNION ALL SELECT 'audit entry after the as-of date', COUNT(*)
  FROM application_steps WHERE acted_at > CONCAT(@as_of, ' 23:59:59')
UNION ALL SELECT 'payment after the as-of date', COUNT(*)
  FROM payments WHERE paid_at > CONCAT(@as_of, ' 23:59:59')
UNION ALL SELECT 'permit issued after the as-of date', COUNT(*)
  FROM permits_issued WHERE issued_on > @as_of;

SELECT '--- status mix ---' AS section;
SELECT status, COUNT(*) n,
       ROUND(100 * COUNT(*) / (SELECT COUNT(*) FROM applications), 1) pct
  FROM applications GROUP BY status ORDER BY n DESC;

SELECT '--- filings per year ---' AS section;
SELECT application_year, COUNT(*) filings,
       SUM(application_kind = 'renewal') renewals,
       SUM(status = 'RELEASED') released
  FROM applications GROUP BY application_year ORDER BY application_year;

SELECT '--- the January renewal spike (business permits) ---' AS section;
SELECT MONTH(submitted_at) mon, COUNT(*) filings
  FROM applications a JOIN permit_types t USING (permit_type_id)
 WHERE t.code = 'BP' AND submitted_at IS NOT NULL
 GROUP BY 1 ORDER BY 1;

SELECT '--- charter compliance: actual vs prescribed days ---' AS section;
SELECT t.code, t.prescribed_days, COUNT(*) released,
       ROUND(AVG(a.processing_days), 1) avg_days,
       ROUND(100 * AVG(a.processing_days <= t.prescribed_days), 1) pct_within
  FROM applications a JOIN permit_types t USING (permit_type_id)
 WHERE a.status = 'RELEASED' GROUP BY t.code, t.prescribed_days
 ORDER BY released DESC;

SELECT '--- where applications wait: average days held per office ---' AS section;
SELECT o.code office, COUNT(*) actions,
       ROUND(AVG(TIMESTAMPDIFF(HOUR, prev.acted_at, s.acted_at) / 24), 2) avg_days_held
  FROM application_steps s
  JOIN application_steps prev ON prev.application_id = s.application_id
                             AND prev.seq = s.seq - 1
  JOIN offices o ON o.office_id = s.office_id
 WHERE s.actor_kind = 'staff'
 GROUP BY o.code ORDER BY avg_days_held DESC;

SELECT '--- collections per year ---' AS section;
SELECT YEAR(paid_at) yr, COUNT(*) receipts,
       FORMAT(SUM(amount_paid), 2) collected
  FROM payments GROUP BY 1 ORDER BY 1;

SELECT '--- top ten lines of business ---' AS section;
SELECT p.psic_code, p.description, COUNT(*) businesses
  FROM businesses b JOIN psic_classes p USING (psic_code)
 GROUP BY 1, 2 ORDER BY businesses DESC LIMIT 10;

SELECT '--- geographic spread ---' AS section;
SELECT g.province, COUNT(DISTINCT g.psgc_muncity_code) lgus,
       COUNT(*) businesses
  FROM businesses b JOIN psgc_barangays g USING (psgc_brgy_code)
 GROUP BY g.province ORDER BY businesses DESC;
