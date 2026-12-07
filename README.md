# Web-Based Government Permit and Licensing Application Management System

An LGU permit and licensing workflow: applicants file online, each office acts
on its own step, fees are assessed from a configurable schedule, and every
transition is written to an immutable audit trail. Built for XAMPP
(PHP 8 + MariaDB).

The public side is open to everyone: browse permits and their requirements,
read the schedule of fees, estimate what a permit will cost, track an
application and verify an issued permit, all without an account. An account is
needed only to **file** an application.

## State of the work

| Part | Status |
|---|---|
| Database schema (17 tables, indexed for ~2.5M rows) | done - `database/schema.sql` |
| Permit configuration: 6 permit types, 30 checklist items, 27 routing steps, 20 fee items | done - `database/seeder/config.py` -> `database/seed.sql` |
| Reference data: PSGC Caraga (1,311 barangays, 73 LGUs), PSIC 2019 (83 classes) | done - `database/seeder/reference/` |
| Synthetic dataset: 100,000 applications, ~2.57M rows (592 MB), 2021-2026 | done - `database/seeder/` |
| Nightly jobs: permit expiry, report rollup | done - `database/jobs/` |
| Verification suite | done - `database/queries/verify.sql` |
| Authentication and role-based access control | done - `app/Core/Auth.php`, `config/routes.php` |
| Status machine and audit trail | done - `app/Services/Workflow.php` |
| Fee assessment (five bases, bracketed business tax) | done - `app/Services/Assessment.php` |
| Admin screens over the permit configuration and users | done - `app/Controllers/Admin/` |
| Applicant portal: file, upload, estimate, submit, track, download | done - `app/Controllers/Applicant/` |
| Public tracker and permit verification | done - `/track`, `/verify` |
| Landing page and public catalogue (permits, requirements, fees, calculator) | done - `app/Controllers/HomeController.php`, `CatalogController.php` |
| Applicant self-registration and profile completion | done - `app/Controllers/RegisterController.php` |
| Office queues and staff actions (endorse, return, inspect, assess, post payment, approve, release) | done - `app/Controllers/Staff/` |
| Printable permit with verification QR | done - `app/Services/QrSvg.php`, `/my/applications/{id}/permit` |
| Staff dashboard beyond the rollup summary | partial - `/dashboard` |

## Setup

MariaDB must be running (XAMPP Control Panel, or `mysql_start.bat`), and the
client needs `--local-infile=1` because the loader uses `LOAD DATA LOCAL INFILE`.

```
mysql --local-infile=1 -u root < database/schema.sql
mysql --local-infile=1 -u root < database/seed.sql
mysql --local-infile=1 -u root < database/load.sql
mysql -u root permit_system < database/jobs/expire_permits.sql
mysql -u root permit_system < database/jobs/refresh_reports.sql
mysql -u root -t permit_system < database/queries/verify.sql
```

Loading takes a few minutes. `verify.sql` must report 0 in every `bad` and
`orphans` column; it also prints the status mix, the January renewal spike,
charter compliance per permit type, and where applications wait by office.

### Demo accounts

Every generated account shares the password `Demo@12345`. These are listed here
rather than on the sign-in page, which is a public front door.

| Who | Email |
|---|---|
| Administrator | `admin@lgu.gov.ph` |
| Receiving, BPLO | `csimbulan3@bplo.gov.ph` |
| Evaluator, CPDO / CHO / BFP | `asevilla9@cpdo.gov.ph`, `bdeguzman23@cho.gov.ph`, `izamora45@bfp.gov.ph` |
| Inspector, CHO | `aamante26@cho.gov.ph` |
| Cashier, CTO | `vbernardo32@cto.gov.ph` |
| Approver, Mayor's Office | `nmercado39@mayor.gov.ph` |
| Applicant | any address in `applicants`, or register a new one at `/register` |

**Replace these before this system is reachable from a network.** See
`database/seeder/README.md`.

## How the system is meant to work

An application is a record that moves through a **status machine**. Nothing is
ever deleted; only transitioned, and every transition is appended to
`application_steps`.

```
DRAFT -> SUBMITTED -> UNDER_REVIEW -> FOR_INSPECTION -> FOR_PAYMENT
      -> PAID -> APPROVED -> RELEASED
         with RETURNED_FOR_COMPLIANCE looping back to review,
         and DENIED / CANCELLED / EXPIRED as exits
```

Three rules keep it honest:

1. **One transition function.** Every status change goes through it, and it
   checks that the acting role may make that transition. Mandatory remarks on
   RETURN and DENY.
2. **Configuration, not code.** A new permit type is rows in `permit_types`,
   `permit_type_documents`, `permit_type_routes` and `fee_schedule` - no new
   PHP. `config.py` is the source for those rows; re-run `build_seed.py` after
   editing it.
3. **The audit trail is the product.** The applicant's tracker, each office's
   queue, and every processing-time report are all reads of
   `application_steps`.

## Roles

| Role | Can do |
|---|---|
| Applicant | file, upload, pay, track, download permit, renew |
| Receiving / frontline | check completeness, accept or return |
| Office evaluator (CPDO, OBO, CHO, CENRO, BFP) | act only on applications routed to that office |
| Inspector | schedule and record inspections with findings |
| Cashier | assess fees, post payment, issue OR |
| Approving officer | sign, which triggers permit generation |
| Administrator | permit types, fees, routes, users, offices, dashboard |

## What is open to the public, and what is not

Guests may read everything and change nothing:

| Page | What it shows |
|---|---|
| `/` | Landing page: what the city issues, how the process works, live figures |
| `/permits`, `/permits/{code}` | Requirements checklist, reviewing offices, fees, charter period |
| `/fees`, `/fees/calculator` | The published schedule, and an estimate from your own figures |
| `/track` | Status and holding office for a reference number |
| `/verify` | Whether an issued permit is genuine and still in force |

Filing requires an account. `/register` creates the login; `/my/profile` then
creates the applicant record, because `applicants` carries NOT NULL columns a
signup form has no business asking for. Until that profile exists,
`Auth::applicantId()` is null and every filing route redirects to it.

The guest-aware wording on an "Apply" button is presentation only. The real
gate is the role list on each route in `config/routes.php`, enforced by
`Router::dispatch()` before any controller runs.

## Rules the code keeps

- **Prepared statements everywhere.** `ATTR_EMULATE_PREPARES` is off, so a
  named placeholder cannot be reused - bind twice, as `Assessment::businessTax`
  does.
- **CSRF on every POST**, checked in the router, so a new route cannot forget.
- **Uploads live outside the web root** and are served only through
  `DocumentController::show`, which checks ownership and containment.
- **Ownership and office checks on every record.** An applicant may only reach
  their own records; staff may only act on an application their office is
  currently holding (`Controller::assertOfficeMayAct`). Approving officers and
  administrators are exempt, because a signed application waits at whichever
  office prepares that permit type, never at the approver's own.
- **Server-side pagination on every list.** At 100,000 applications an
  unpaginated query will not survive. Reference search is exact-match only,
  never `LIKE '%...%'`.
- **The landing page never touches `applications`.** Its figures come from
  `report_monthly_summary` through `App\Services\Stats`, cached for an hour
  under `storage/cache/`.

## Layout

```
database/
  schema.sql            tables, indexes, constraints
  seed.sql              GENERATED configuration seed - do not hand-edit
  load.sql              LOAD DATA for the generated CSVs
  jobs/                 expire_permits.sql, refresh_reports.sql
  queries/verify.sql    integrity + distribution checks
  seeder/               config, generator, reference data, output (see its README)
```
