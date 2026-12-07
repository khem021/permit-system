-- Nightly job: rebuild report_monthly_summary so dashboards never scan the
-- audit trail. ~2M rows reduce to a few thousand summary rows.
USE permit_system;

TRUNCATE TABLE report_monthly_summary;

INSERT INTO report_monthly_summary
  (period_ym, permit_type_id, status, application_count, assessed_total,
   collected_total, avg_processing_days)
SELECT DATE_FORMAT(a.submitted_at, '%Y-%m'),
       a.permit_type_id,
       a.status,
       COUNT(*),
       COALESCE(SUM(a.assessed_amount), 0),
       COALESCE(SUM(pay.amount_paid), 0),
       AVG(a.processing_days)
  FROM applications a
  LEFT JOIN (SELECT application_id, SUM(amount_paid) amount_paid
               FROM payments GROUP BY application_id) pay
    ON pay.application_id = a.application_id
 WHERE a.submitted_at IS NOT NULL
 GROUP BY 1, 2, 3;
