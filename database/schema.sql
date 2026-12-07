-- ============================================================================
--  Web-Based Government Permit and Licensing Application Management System
--  Schema - MariaDB 10.4 / MySQL 8 compatible
--
--  Design notes
--   * applications are never deleted; they only transition between statuses
--   * every transition is appended to application_steps (immutable audit trail)
--   * permit types own their own document checklist, fee items and routing,
--     so adding a new permit type is configuration, not code
--   * indexes are sized for ~100k applications / ~2M total rows
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+08:00';

DROP DATABASE IF EXISTS permit_system;
CREATE DATABASE permit_system
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE permit_system;

-- ---------------------------------------------------------------------------
--  1. Reference geography (PSGC) - loaded from the PSA PSGC extract
-- ---------------------------------------------------------------------------
CREATE TABLE psgc_barangays (
  psgc_brgy_code       CHAR(9)      NOT NULL,
  barangay             VARCHAR(120) NOT NULL,
  psgc_muncity_code    CHAR(9)      NOT NULL,
  city_municipality    VARCHAR(120) NOT NULL,
  legislative_district VARCHAR(16)  NULL,
  psgc_province_code   CHAR(9)      NOT NULL,
  province             VARCHAR(120) NOT NULL,
  psgc_region_code     CHAR(9)      NOT NULL,
  region               VARCHAR(120) NOT NULL,
  PRIMARY KEY (psgc_brgy_code),
  KEY ix_brgy_muncity (psgc_muncity_code),
  KEY ix_brgy_province (psgc_province_code)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------------
--  2. Reference industry classification (PSIC 2019)
-- ---------------------------------------------------------------------------
CREATE TABLE psic_classes (
  psic_code     VARCHAR(8)   NOT NULL,   -- 5-digit PSIC class
  description   VARCHAR(255) NOT NULL,
  division_code CHAR(2)      NOT NULL,
  division      VARCHAR(160) NOT NULL,
  section_code  CHAR(1)      NOT NULL,
  section       VARCHAR(160) NOT NULL,
  risk_class    ENUM('low','medium','high') NOT NULL DEFAULT 'low',
  weight        INT UNSIGNED NOT NULL DEFAULT 1, -- relative LGU frequency
  PRIMARY KEY (psic_code),
  KEY ix_psic_section (section_code)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------------
--  3. Offices, users, roles
-- ---------------------------------------------------------------------------
CREATE TABLE offices (
  office_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code        VARCHAR(24)  NOT NULL,
  name        VARCHAR(160) NOT NULL,
  is_external TINYINT(1)   NOT NULL DEFAULT 0, -- e.g. BFP is a national agency
  PRIMARY KEY (office_id),
  UNIQUE KEY uq_office_code (code)
) ENGINE=InnoDB;

CREATE TABLE roles (
  role_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code        VARCHAR(32)  NOT NULL,
  name        VARCHAR(120) NOT NULL,
  PRIMARY KEY (role_id),
  UNIQUE KEY uq_role_code (code)
) ENGINE=InnoDB;

CREATE TABLE users (
  user_id       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  email         VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  full_name     VARCHAR(160) NOT NULL,
  mobile_no     VARCHAR(24)  NULL,
  role_id       INT UNSIGNED NOT NULL,
  office_id     INT UNSIGNED NULL,          -- NULL for applicants
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login_at DATETIME     NULL,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_users_email (email),
  KEY ix_users_role (role_id),
  KEY ix_users_office (office_id),
  CONSTRAINT fk_users_role   FOREIGN KEY (role_id)   REFERENCES roles(role_id),
  CONSTRAINT fk_users_office FOREIGN KEY (office_id) REFERENCES offices(office_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------------
--  4. Permit type configuration: checklist, fees, routing
-- ---------------------------------------------------------------------------
CREATE TABLE permit_types (
  permit_type_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code              VARCHAR(24)  NOT NULL,
  name              VARCHAR(160) NOT NULL,
  legal_basis       VARCHAR(255) NULL,
  validity_months   SMALLINT UNSIGNED NOT NULL DEFAULT 12,
  renewable         TINYINT(1)   NOT NULL DEFAULT 1,
  prescribed_days   SMALLINT UNSIGNED NOT NULL DEFAULT 7, -- Citizen's Charter
  requires_inspection TINYINT(1) NOT NULL DEFAULT 1,
  is_active         TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (permit_type_id),
  UNIQUE KEY uq_permit_type_code (code)
) ENGINE=InnoDB;

CREATE TABLE permit_type_documents (
  requirement_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  permit_type_id  INT UNSIGNED NOT NULL,
  code            VARCHAR(40)  NOT NULL,
  name            VARCHAR(200) NOT NULL,
  is_mandatory    TINYINT(1)   NOT NULL DEFAULT 1,
  applies_to      ENUM('both','new','renewal') NOT NULL DEFAULT 'both',
  sort_order      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (requirement_id),
  UNIQUE KEY uq_ptd (permit_type_id, code),
  CONSTRAINT fk_ptd_type FOREIGN KEY (permit_type_id)
    REFERENCES permit_types(permit_type_id)
) ENGINE=InnoDB;

CREATE TABLE permit_type_routes (
  route_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  permit_type_id  INT UNSIGNED NOT NULL,
  step_no         SMALLINT UNSIGNED NOT NULL,
  office_id       INT UNSIGNED NOT NULL,
  action_label    VARCHAR(120) NOT NULL,
  sla_days        SMALLINT UNSIGNED NOT NULL DEFAULT 2,
  is_optional     TINYINT(1)   NOT NULL DEFAULT 0,
  PRIMARY KEY (route_id),
  UNIQUE KEY uq_route (permit_type_id, step_no),
  CONSTRAINT fk_route_type   FOREIGN KEY (permit_type_id)
    REFERENCES permit_types(permit_type_id),
  CONSTRAINT fk_route_office FOREIGN KEY (office_id) REFERENCES offices(office_id)
) ENGINE=InnoDB;

-- Fee items. basis drives how amount is computed at assessment time.
CREATE TABLE fee_schedule (
  fee_id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  permit_type_id INT UNSIGNED NOT NULL,
  code           VARCHAR(40)  NOT NULL,
  name           VARCHAR(200) NOT NULL,
  basis          ENUM('fixed','gross_receipts_bracket','per_sqm',
                      'percent_of_subtotal','per_worker') NOT NULL,
  amount         DECIMAL(12,2) NOT NULL DEFAULT 0, -- fixed amount or rate/unit
  rate_percent   DECIMAL(6,3)  NOT NULL DEFAULT 0, -- for percent_of_subtotal
  collecting_office_id INT UNSIGNED NULL,
  legal_basis    VARCHAR(255) NULL,
  sort_order     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (fee_id),
  UNIQUE KEY uq_fee (permit_type_id, code),
  CONSTRAINT fk_fee_type   FOREIGN KEY (permit_type_id)
    REFERENCES permit_types(permit_type_id),
  CONSTRAINT fk_fee_office FOREIGN KEY (collecting_office_id)
    REFERENCES offices(office_id)
) ENGINE=InnoDB;

-- Graduated business tax brackets (LGU Revenue Code, per LGC s.143)
CREATE TABLE gross_receipts_brackets (
  bracket_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  min_gross    DECIMAL(14,2) NOT NULL,
  max_gross    DECIMAL(14,2) NULL,          -- NULL = open ended
  fixed_tax    DECIMAL(12,2) NOT NULL DEFAULT 0,
  excess_rate  DECIMAL(6,4)  NOT NULL DEFAULT 0, -- % of gross over min_gross
  PRIMARY KEY (bracket_id),
  KEY ix_bracket_min (min_gross)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------------
--  5. Applicants and businesses (renewals reuse these)
-- ---------------------------------------------------------------------------
CREATE TABLE applicants (
  applicant_id   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id        BIGINT UNSIGNED NULL,
  last_name      VARCHAR(80)  NOT NULL,
  first_name     VARCHAR(80)  NOT NULL,
  middle_name    VARCHAR(80)  NULL,
  suffix         VARCHAR(16)  NULL,
  sex            ENUM('M','F') NOT NULL,
  birth_date     DATE         NOT NULL,
  civil_status   ENUM('single','married','widowed','separated') NOT NULL,
  mobile_no      VARCHAR(24)  NOT NULL,
  email          VARCHAR(190) NULL,
  tin            VARCHAR(20)  NULL,
  psgc_brgy_code CHAR(9)      NOT NULL,
  street_address VARCHAR(200) NOT NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (applicant_id),
  KEY ix_applicant_name (last_name, first_name),
  KEY ix_applicant_brgy (psgc_brgy_code),
  KEY ix_applicant_user (user_id),
  CONSTRAINT fk_applicant_brgy FOREIGN KEY (psgc_brgy_code)
    REFERENCES psgc_barangays(psgc_brgy_code),
  CONSTRAINT fk_applicant_user FOREIGN KEY (user_id) REFERENCES users(user_id)
) ENGINE=InnoDB;

CREATE TABLE businesses (
  business_id      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_applicant_id BIGINT UNSIGNED NOT NULL,
  trade_name       VARCHAR(200) NOT NULL,
  registration_type ENUM('sole_proprietorship','partnership','corporation',
                         'cooperative') NOT NULL,
  registration_no  VARCHAR(40)  NULL,       -- DTI / SEC / CDA number
  psic_code        VARCHAR(8)   NOT NULL,
  capitalization   DECIMAL(14,2) NOT NULL,
  no_of_workers    SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  floor_area_sqm   DECIMAL(10,2) NULL,
  psgc_brgy_code   CHAR(9)      NOT NULL,
  street_address   VARCHAR(200) NOT NULL,
  established_on   DATE         NOT NULL,
  PRIMARY KEY (business_id),
  KEY ix_business_owner (owner_applicant_id),
  KEY ix_business_psic (psic_code),
  KEY ix_business_brgy (psgc_brgy_code),
  KEY ix_business_name (trade_name(40)),
  CONSTRAINT fk_business_owner FOREIGN KEY (owner_applicant_id)
    REFERENCES applicants(applicant_id),
  CONSTRAINT fk_business_psic  FOREIGN KEY (psic_code)
    REFERENCES psic_classes(psic_code),
  CONSTRAINT fk_business_brgy  FOREIGN KEY (psgc_brgy_code)
    REFERENCES psgc_barangays(psgc_brgy_code)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------------
--  6. Applications - the centre of the system
-- ---------------------------------------------------------------------------
CREATE TABLE applications (
  application_id   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference_no     VARCHAR(24)  NOT NULL,     -- e.g. BP-2026-000471
  permit_type_id   INT UNSIGNED NOT NULL,
  applicant_id     BIGINT UNSIGNED NOT NULL,
  business_id      BIGINT UNSIGNED NULL,      -- NULL for personal permits
  application_kind ENUM('new','renewal','amendment') NOT NULL DEFAULT 'new',
  renewal_of_id    BIGINT UNSIGNED NULL,      -- previous year's application
  application_year SMALLINT UNSIGNED NOT NULL,
  status ENUM('DRAFT','SUBMITTED','UNDER_REVIEW','RETURNED_FOR_COMPLIANCE',
              'FOR_INSPECTION','FOR_PAYMENT','PAID','APPROVED','RELEASED',
              'DENIED','EXPIRED','CANCELLED') NOT NULL DEFAULT 'DRAFT',
  current_step_no  SMALLINT UNSIGNED NULL,
  current_office_id INT UNSIGNED NULL,
  declared_gross_receipts DECIMAL(14,2) NULL,
  assessed_amount  DECIMAL(12,2) NOT NULL DEFAULT 0,
  return_count     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  submitted_at     DATETIME NULL,
  completed_at     DATETIME NULL,             -- RELEASED or DENIED
  processing_days  SMALLINT UNSIGNED NULL,    -- working days, set on completion
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
                   ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (application_id),
  UNIQUE KEY uq_app_reference (reference_no),
  KEY ix_app_queue (status, current_office_id),
  KEY ix_app_type_submitted (permit_type_id, submitted_at),
  KEY ix_app_applicant_year (applicant_id, application_year),
  KEY ix_app_business (business_id),
  KEY ix_app_renewal_of (renewal_of_id),
  KEY ix_app_year_status (application_year, status),
  CONSTRAINT fk_app_type      FOREIGN KEY (permit_type_id)
    REFERENCES permit_types(permit_type_id),
  CONSTRAINT fk_app_applicant FOREIGN KEY (applicant_id)
    REFERENCES applicants(applicant_id),
  CONSTRAINT fk_app_business  FOREIGN KEY (business_id)
    REFERENCES businesses(business_id),
  CONSTRAINT fk_app_renewal   FOREIGN KEY (renewal_of_id)
    REFERENCES applications(application_id),
  CONSTRAINT fk_app_office    FOREIGN KEY (current_office_id)
    REFERENCES offices(office_id)
) ENGINE=InnoDB;

CREATE TABLE application_documents (
  document_id     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id  BIGINT UNSIGNED NOT NULL,
  requirement_id  INT UNSIGNED NOT NULL,
  stored_name     VARCHAR(160) NOT NULL,   -- random name under storage/uploads
  original_name   VARCHAR(200) NOT NULL,
  mime_type       VARCHAR(100) NOT NULL,
  size_bytes      INT UNSIGNED NOT NULL,
  sha256          CHAR(64)     NULL,
  review_status   ENUM('pending','accepted','rejected') NOT NULL DEFAULT 'pending',
  remarks         VARCHAR(400) NULL,
  reviewed_by     BIGINT UNSIGNED NULL,
  uploaded_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_at     DATETIME NULL,
  PRIMARY KEY (document_id),
  KEY ix_doc_app (application_id, review_status),
  KEY ix_doc_requirement (requirement_id),
  CONSTRAINT fk_doc_app FOREIGN KEY (application_id)
    REFERENCES applications(application_id),
  CONSTRAINT fk_doc_req FOREIGN KEY (requirement_id)
    REFERENCES permit_type_documents(requirement_id),
  CONSTRAINT fk_doc_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(user_id)
) ENGINE=InnoDB;

-- Immutable audit trail. Every status change lands here, nothing is updated.
CREATE TABLE application_steps (
  step_id        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id BIGINT UNSIGNED NOT NULL,
  seq            SMALLINT UNSIGNED NOT NULL,
  office_id      INT UNSIGNED NULL,
  acted_by       BIGINT UNSIGNED NULL,       -- NULL = applicant or system
  actor_kind     ENUM('applicant','staff','system') NOT NULL,
  action         VARCHAR(48)  NOT NULL,      -- SUBMIT, REVIEW, RETURN, ...
  from_status    VARCHAR(32)  NULL,
  to_status      VARCHAR(32)  NOT NULL,
  remarks        VARCHAR(600) NULL,
  acted_at       DATETIME     NOT NULL,
  PRIMARY KEY (step_id),
  UNIQUE KEY uq_step_seq (application_id, seq),
  KEY ix_step_office_time (office_id, acted_at),
  KEY ix_step_action (action),
  CONSTRAINT fk_step_app    FOREIGN KEY (application_id)
    REFERENCES applications(application_id),
  CONSTRAINT fk_step_office FOREIGN KEY (office_id) REFERENCES offices(office_id),
  CONSTRAINT fk_step_user   FOREIGN KEY (acted_by)  REFERENCES users(user_id)
) ENGINE=InnoDB;

CREATE TABLE inspections (
  inspection_id  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id BIGINT UNSIGNED NOT NULL,
  office_id      INT UNSIGNED NOT NULL,
  inspector_id   BIGINT UNSIGNED NULL,
  scheduled_on   DATE NOT NULL,
  conducted_at   DATETIME NULL,
  result         ENUM('pending','passed','failed','reschedule')
                 NOT NULL DEFAULT 'pending',
  findings       VARCHAR(600) NULL,
  PRIMARY KEY (inspection_id),
  KEY ix_insp_app (application_id),
  KEY ix_insp_schedule (scheduled_on, result),
  CONSTRAINT fk_insp_app    FOREIGN KEY (application_id)
    REFERENCES applications(application_id),
  CONSTRAINT fk_insp_office FOREIGN KEY (office_id) REFERENCES offices(office_id),
  CONSTRAINT fk_insp_user   FOREIGN KEY (inspector_id) REFERENCES users(user_id)
) ENGINE=InnoDB;

CREATE TABLE assessment_items (
  item_id        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id BIGINT UNSIGNED NOT NULL,
  fee_id         INT UNSIGNED NOT NULL,
  description    VARCHAR(200) NOT NULL,
  amount         DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (item_id),
  KEY ix_item_app (application_id),
  CONSTRAINT fk_item_app FOREIGN KEY (application_id)
    REFERENCES applications(application_id),
  CONSTRAINT fk_item_fee FOREIGN KEY (fee_id) REFERENCES fee_schedule(fee_id)
) ENGINE=InnoDB;

CREATE TABLE payments (
  payment_id     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id BIGINT UNSIGNED NOT NULL,
  or_number      VARCHAR(32)  NOT NULL,      -- official receipt
  amount_paid    DECIMAL(12,2) NOT NULL,
  method         ENUM('cash','check','online','land_bank','gcash') NOT NULL,
  paid_at        DATETIME NOT NULL,
  posted_by      BIGINT UNSIGNED NULL,
  PRIMARY KEY (payment_id),
  UNIQUE KEY uq_payment_or (or_number),
  KEY ix_payment_app (application_id),
  KEY ix_payment_paid_at (paid_at),
  CONSTRAINT fk_payment_app  FOREIGN KEY (application_id)
    REFERENCES applications(application_id),
  CONSTRAINT fk_payment_user FOREIGN KEY (posted_by) REFERENCES users(user_id)
) ENGINE=InnoDB;

CREATE TABLE permits_issued (
  permit_id      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id BIGINT UNSIGNED NOT NULL,
  permit_no      VARCHAR(32)  NOT NULL,
  verification_code CHAR(12)  NOT NULL,      -- printed as QR payload
  issued_on      DATE NOT NULL,
  valid_from     DATE NOT NULL,
  valid_until    DATE NOT NULL,
  released_at    DATETIME NULL,
  released_by    BIGINT UNSIGNED NULL,
  is_revoked     TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (permit_id),
  UNIQUE KEY uq_permit_no (permit_no),
  UNIQUE KEY uq_permit_verify (verification_code),
  UNIQUE KEY uq_permit_app (application_id),
  KEY ix_permit_valid_until (valid_until),
  CONSTRAINT fk_permit_app  FOREIGN KEY (application_id)
    REFERENCES applications(application_id),
  CONSTRAINT fk_permit_user FOREIGN KEY (released_by) REFERENCES users(user_id)
) ENGINE=InnoDB;

CREATE TABLE notifications (
  notification_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id  BIGINT UNSIGNED NULL,
  channel         ENUM('email','sms','in_app') NOT NULL,
  recipient       VARCHAR(190) NOT NULL,
  subject         VARCHAR(200) NULL,
  body            TEXT NOT NULL,
  status          ENUM('queued','sent','failed') NOT NULL DEFAULT 'queued',
  queued_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at         DATETIME NULL,
  PRIMARY KEY (notification_id),
  KEY ix_notif_status (status, queued_at),
  KEY ix_notif_app (application_id),
  CONSTRAINT fk_notif_app FOREIGN KEY (application_id)
    REFERENCES applications(application_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------------
--  7. Reporting rollup - refreshed nightly so dashboards never scan the
--     audit trail. One row per month / permit type / status.
-- ---------------------------------------------------------------------------
CREATE TABLE report_monthly_summary (
  period_ym      CHAR(7)      NOT NULL,     -- 2026-01
  permit_type_id INT UNSIGNED NOT NULL,
  status         VARCHAR(32)  NOT NULL,
  application_count INT UNSIGNED NOT NULL DEFAULT 0,
  assessed_total  DECIMAL(16,2) NOT NULL DEFAULT 0,
  collected_total DECIMAL(16,2) NOT NULL DEFAULT 0,
  avg_processing_days DECIMAL(6,2) NULL,
  refreshed_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (period_ym, permit_type_id, status),
  CONSTRAINT fk_rms_type FOREIGN KEY (permit_type_id)
    REFERENCES permit_types(permit_type_id)
) ENGINE=InnoDB;
