-- ============================================================================
--  Load the generated dataset.
--
--  Run from the project root with a client that allows local files:
--    mysql --local-infile=1 -u root -p < database/load.sql
--
--  The path below is absolute because MySQL resolves LOAD DATA paths against
--  the client's working directory. Change DATA_DIR if the project moves.
-- ============================================================================
SET NAMES utf8mb4;
USE permit_system;

-- Foreign keys are checked by queries/verify.sql after the load instead, which
-- is what makes the bulk insert fast. unique_checks stays ON deliberately: with
-- it off, a duplicate on a UNIQUE column is dropped silently rather than
-- raising an error, which hides a generator bug instead of surfacing it.
SET @OLD_FK = @@foreign_key_checks;
SET foreign_key_checks = 0;
SET autocommit = 0;

-- ------------------------------------------------------------- reference ----
LOAD DATA LOCAL INFILE 'C:/xampp/htdocs/permit-system/database/seeder/reference/psgc_caraga_barangays.csv'
INTO TABLE psgc_barangays
  CHARACTER SET utf8mb4
  FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
  LINES TERMINATED BY '\n' IGNORE 1 LINES
  (psgc_brgy_code, barangay, psgc_muncity_code, city_municipality,
   legislative_district, psgc_province_code, province, psgc_region_code, region);

LOAD DATA LOCAL INFILE 'C:/xampp/htdocs/permit-system/database/seeder/reference/psic_business_classes.csv'
INTO TABLE psic_classes
  CHARACTER SET utf8mb4
  FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
  LINES TERMINATED BY '\n' IGNORE 1 LINES
  (psic_code, description, division_code, division, section_code, section,
   risk_class, weight);

-- ------------------------------------------------------------ generated -----
LOAD DATA LOCAL INFILE 'C:/xampp/htdocs/permit-system/database/seeder/out/users.csv'
INTO TABLE users CHARACTER SET utf8mb4
  FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
  LINES TERMINATED BY '\n' IGNORE 1 LINES
  (user_id, email, password_hash, full_name, mobile_no, role_id, office_id,
   is_active, created_at, @last_login)
  SET last_login_at = NULLIF(@last_login, '');

LOAD DATA LOCAL INFILE 'C:/xampp/htdocs/permit-system/database/seeder/out/applicants.csv'
INTO TABLE applicants CHARACTER SET utf8mb4
  FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
  LINES TERMINATED BY '\n' IGNORE 1 LINES
  (applicant_id, user_id, last_name, first_name, middle_name, suffix, sex,
   birth_date, civil_status, mobile_no, email, tin, psgc_brgy_code,
   street_address, created_at);

LOAD DATA LOCAL INFILE 'C:/xampp/htdocs/permit-system/database/seeder/out/businesses.csv'
INTO TABLE businesses CHARACTER SET utf8mb4
  FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
  LINES TERMINATED BY '\n' IGNORE 1 LINES
  (business_id, owner_applicant_id, trade_name, registration_type,
   registration_no, psic_code, capitalization, no_of_workers, floor_area_sqm,
   psgc_brgy_code, street_address, established_on);

LOAD DATA LOCAL INFILE 'C:/xampp/htdocs/permit-system/database/seeder/out/applications.csv'
INTO TABLE applications CHARACTER SET utf8mb4
  FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
  LINES TERMINATED BY '\n' IGNORE 1 LINES
  (application_id, reference_no, permit_type_id, applicant_id, business_id,
   application_kind, renewal_of_id, application_year, status, current_step_no,
   current_office_id, declared_gross_receipts, assessed_amount, return_count,
   submitted_at, completed_at, processing_days, created_at, updated_at);

LOAD DATA LOCAL INFILE 'C:/xampp/htdocs/permit-system/database/seeder/out/application_documents.csv'
INTO TABLE application_documents CHARACTER SET utf8mb4
  FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
  LINES TERMINATED BY '\n' IGNORE 1 LINES
  (document_id, application_id, requirement_id, stored_name, original_name,
   mime_type, size_bytes, sha256, review_status, remarks, reviewed_by,
   uploaded_at, reviewed_at);

LOAD DATA LOCAL INFILE 'C:/xampp/htdocs/permit-system/database/seeder/out/application_steps.csv'
INTO TABLE application_steps CHARACTER SET utf8mb4
  FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
  LINES TERMINATED BY '\n' IGNORE 1 LINES
  (step_id, application_id, seq, office_id, acted_by, actor_kind, action,
   from_status, to_status, remarks, acted_at);

LOAD DATA LOCAL INFILE 'C:/xampp/htdocs/permit-system/database/seeder/out/inspections.csv'
INTO TABLE inspections CHARACTER SET utf8mb4
  FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
  LINES TERMINATED BY '\n' IGNORE 1 LINES
  (inspection_id, application_id, office_id, inspector_id, scheduled_on,
   conducted_at, result, findings);

LOAD DATA LOCAL INFILE 'C:/xampp/htdocs/permit-system/database/seeder/out/assessment_items.csv'
INTO TABLE assessment_items CHARACTER SET utf8mb4
  FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
  LINES TERMINATED BY '\n' IGNORE 1 LINES
  (item_id, application_id, fee_id, description, amount);

LOAD DATA LOCAL INFILE 'C:/xampp/htdocs/permit-system/database/seeder/out/payments.csv'
INTO TABLE payments CHARACTER SET utf8mb4
  FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
  LINES TERMINATED BY '\n' IGNORE 1 LINES
  (payment_id, application_id, or_number, amount_paid, method, paid_at,
   posted_by);

LOAD DATA LOCAL INFILE 'C:/xampp/htdocs/permit-system/database/seeder/out/permits_issued.csv'
INTO TABLE permits_issued CHARACTER SET utf8mb4
  FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
  LINES TERMINATED BY '\n' IGNORE 1 LINES
  (permit_id, application_id, permit_no, verification_code, issued_on,
   valid_from, valid_until, released_at, released_by, is_revoked);

LOAD DATA LOCAL INFILE 'C:/xampp/htdocs/permit-system/database/seeder/out/notifications.csv'
INTO TABLE notifications CHARACTER SET utf8mb4
  FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
  LINES TERMINATED BY '\n' IGNORE 1 LINES
  (notification_id, application_id, channel, recipient, subject, body, status,
   queued_at, sent_at);

COMMIT;
SET foreign_key_checks = @OLD_FK;
SET autocommit = 1;
