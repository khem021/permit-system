# Dataset: provenance, method, limits

The system ships with ~100,000 permit applications (~2.5M rows all in) covering
2021-2026 for Region XIII (Caraga). Read this before citing the dataset
anywhere.

## What is real and what is not

| Part of the data | Status | Source |
|---|---|---|
| Regions, provinces, cities/municipalities, barangays + PSGC codes | **real** | PSA Philippine Standard Geographic Code, via [jgngo/psgc-data](https://github.com/jgngo/psgc-data) (MIT), PSGC Publication DEC2017 |
| Lines of business and their classification | **real** | PSIC 2019 class codes and titles (ISIC Rev.4 aligned) |
| Permit types, legal bases, validity | **real** | RA 7160 ss.143-147, PD 1096, PD 856, EO 72, RA 9514 |
| Document checklists and office routing | **real** | standard LGU BPLO / OBO / CHO / CPDO / CTO / BFP arrangement |
| Prescribed processing days | **real** | RA 11032 s.9 (3 / 7 / 20 working days) |
| Fire Safety Inspection Fee at 10% of LGU fees | **real** | IRR of RA 9514 s.12.0.0.2(A)(6) |
| Fee amounts in pesos, business tax brackets | **structure real, figures placeholder** | patterned on RA 7160 s.143 and typical LGU Revenue Codes |
| Applicants, businesses, trade names, applications, documents, inspections, payments, permits | **synthetic** | generated here |

No real person, business or permit record is represented. Names are random
recombinations of common Philippine given names and surnames. Nothing in the
dataset was taken from any LGU's live records, and nothing should be described
as such.

**Before presenting this as a specific LGU's system**, replace the peso figures
in `config.py` (`_FEES`, `BRACKETS`) with that LGU's Revenue Code ordinance, and
confirm the route in `_ROUTES` against its Citizen's Charter.

## Files

```
seeder/
  config.py                     permit configuration: offices, types, checklists,
                                routes, fees, tax brackets  <- single source of truth
  build_seed.py                 renders config.py to ../seed.sql with explicit ids
  names.py                      name and trade-name vocabulary
  build_psgc_caraga.py          cuts the Caraga slice out of the PSGC
  generate_dataset.py           the generator
  reference/
    psgc-upstream/*.csv         unmodified PSGC download
    psgc_caraga_barangays.csv   1,311 barangays, 73 LGUs, 5 provinces + Butuan City
    psic_business_classes.csv   83 PSIC classes with LGU frequency weights
  out/*.csv                     generated data, ready for LOAD DATA
```

## Regenerating

```
cd database/seeder
python build_psgc_caraga.py                 # only after replacing the PSGC files
python build_seed.py                        # after any change to config.py
python generate_dataset.py --applications 100000 --seed 20261204
```

The seed controls everything, so the same seed reproduces the same 2.5M rows.
Use a smaller `--applications` while developing; 5,000 takes a few seconds.

Then, from the project root:

```
mysql --local-infile=1 -u root < database/schema.sql
mysql --local-infile=1 -u root < database/seed.sql
mysql --local-infile=1 -u root < database/load.sql
mysql -u root permit_system < database/jobs/expire_permits.sql
mysql -u root permit_system < database/jobs/refresh_reports.sql
mysql -u root -t permit_system < database/queries/verify.sql
```

`verify.sql` must report 0 in every `bad` and `orphans` column. Loading runs
with foreign-key checks off for speed, so that check is not decoration.

## How the realism is produced

* **Volume curve** - filings grow year on year; 2026 is the largest.
* **January spike** - business permit renewals cluster on the 20 January
  deadline, which is where ~52% of renewal filings land.
* **Renewal chains** - a released permit makes the business eligible to renew
  the following year; `renewal_of_id` links the chain, so the same business
  recurs across years and `applicant` counts stay well below application
  counts. Renewal targets are snapshotted when the year's queue is built, so a
  same-year filing cannot overwrite a chain.
* **One-stop-shop lane** - renewals run faster than new filings, and January
  business permit renewals fastest of all; their sanitary and fire inspections
  are modelled as post-audit, which is how RA 11032 renewal lanes work in
  practice. New filings carry the full blocking route.
* **Returns and denials** - risk-weighted by PSIC class, with real compliance
  findings as remarks; returned applications may be resubmitted, or abandoned.
* **Abandonment** - an application with no applicant action for six months is
  closed as CANCELLED by the office, so the live queue holds only recent work
  (1,970 in-flight out of 100,000, none older than the current year) instead of
  a six-year pile-up.
* **Expiry** - `jobs/expire_permits.sql` is what produces the EXPIRED rows:
  the dataset demonstrates the nightly job rather than faking its output.
* **Working-day arithmetic** - weekends and fixed-date regular holidays
  (RA 9492) are skipped. Movable religious holidays are not modelled, so
  working-day counts are very slightly optimistic.
* **Timestamps** - one timestamp per audit entry, strictly increasing;
  `submitted_at`, `completed_at`, `paid_at` and `released_at` are taken from
  the corresponding audit entries rather than drawn separately.
* **Dirty edges** on purpose: ~3% never-submitted drafts, ~4% applicants with
  no middle name, rejected individual documents with remarks, applications
  returned twice, owners holding several businesses, and 45% of applicants with
  no login account (walk-in filers encoded by frontline staff).

## What the loaded data looks like

Verified against the loaded database (seed 20261204, as of 2026-12-04):

| | |
|---|---|
| applications | 100,000 over 2021-2026 |
| audit entries / documents / fee lines | 952,971 / 611,997 / 486,963 |
| inspections / payments / permits issued | 133,871 / 88,767 / 86,298 |
| applicants / businesses / user accounts | 44,841 / 29,982 / 24,521 |
| total rows / database size | ~2.57M / 592 MB |
| status mix | RELEASED 65.9%, EXPIRED 20.4%, CANCELLED 7.4%, DRAFT 3.0%, DENIED 2.0%, in-flight 1.2% |
| renewal chains | 19,276 businesses with a linked prior-year filing |
| January share of business permit filings | 21,782 of 62,000 |
| released within the charter period | 20.7% overall, 17.7 days average |
| geography | all 73 Caraga LGUs, Butuan City carrying the largest share |

Nothing in the corpus is dated after the as-of date: it is a snapshot of a
system in use on 2026-12-04, not a projection. The last five checks in
`database/queries/verify.sql` enforce that, and `@as_of` there has to be kept
in step with `AS_OF` in `generate_dataset.py`.

## Known limits

* The PSGC download is the DEC2017 publication; LGUs created or renamed since
  then are absent. Drop a newer PSA release into `reference/psgc-upstream/` and
  re-run `build_psgc_caraga.py`.
* PSIC entries are 4-digit classes, not 5-digit subclasses.
* Every generated account shares one bcrypt hash for the password
  `Demo@12345`. That is a demo convenience and must not survive into anything
  reachable from the internet.
* Uploaded documents are metadata only: `stored_name` points at files that do
  not exist. Generate placeholder files if a demo needs to open them.
* Charter compliance in the data is low: 20.2% of completed applications were
  finished inside the prescribed RA 11032 period. That is deliberate - it is
  the manual-process baseline the system is meant to improve, not a claim about
  any particular LGU.
