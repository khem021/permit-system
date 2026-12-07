"""Generate the synthetic application dataset for the permit system.

Reproducible: everything derives from --seed, so the same seed gives the same
2M-odd rows on any machine. Writes LOAD DATA-ready CSVs into out/.

WHAT IS REAL AND WHAT IS NOT
  real      : geography (PSA PSGC, Caraga), industry classes (PSIC 2019),
              permit types, document checklists, office routing, legal bases,
              prescribed processing days (RA 11032), fee structure
  synthetic : every person, business, application, document, payment, permit.
              Names are random recombinations; no real individual or
              establishment is represented.

Usage
  python generate_dataset.py --applications 100000 --seed 20261204
"""
import argparse, csv, hashlib, math, os, random, sys
from datetime import date, datetime, timedelta

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import config as C
import names as N

REF = os.path.join(HERE, "reference")
OUT = os.path.join(HERE, "out")

AS_OF = date(2026, 12, 4)          # "today" for the generated corpus
YEAR_WEIGHTS = {2021: 13, 2022: 15, 2023: 16, 2024: 17, 2025: 19, 2026: 20}
TYPE_MIX = {"BP": 62, "OCC": 14, "SAN": 10, "BLDG": 7, "ZON": 5, "SPEC": 2}
RENEWAL_SHARE = {2021: 0.35, 2022: 0.58, 2023: 0.65, 2024: 0.68,
                 2025: 0.70, 2026: 0.72}

# Business permit filing is driven by the 20 January renewal deadline.
MONTH_W_RENEWAL = [52, 13, 6, 4, 4, 3, 3, 3, 3, 3, 3, 3]
MONTH_W_NEW     = [14, 11, 9, 8, 8, 8, 8, 8, 8, 7, 6, 5]
MONTH_W_FLAT    = [10, 9, 9, 9, 9, 8, 8, 8, 8, 8, 8, 6]

DEMO_PASSWORD = "Demo@12345"      # every generated account shares this
DEMO_HASH = "$2y$10$9ZrMhLE7oW3SFYeGgsYPU.4Avfjg2BDXorK787f.i/6eCQ30PLh06"

# Regular holidays with fixed dates (RA 9492 as amended). Movable religious
# holidays (Maundy Thursday, Good Friday, Eid) are deliberately not modelled;
# working-day counts are therefore very slightly optimistic.
FIXED_HOLIDAYS = [(1, 1), (4, 9), (5, 1), (6, 12), (8, 21), (11, 1), (11, 30),
                  (12, 8), (12, 25), (12, 30), (12, 31)]

NULL = "\\N"


# --------------------------------------------------------------- utilities --
def is_workday(d):
    return d.weekday() < 5 and (d.month, d.day) not in FIXED_HOLIDAYS


def add_workdays(d, n):
    while n > 0:
        d += timedelta(days=1)
        if is_workday(d):
            n -= 1
    return d


def workdays_between(a, b):
    n, d = 0, a
    while d < b:
        d += timedelta(days=1)
        if is_workday(d):
            n += 1
    return n


def office_time(rng, d):
    """A plausible government-office timestamp on day d."""
    h = rng.choice([8, 9, 9, 10, 10, 11, 13, 13, 14, 14, 15, 16])
    return datetime(d.year, d.month, d.day, h, rng.randrange(0, 60),
                    rng.randrange(0, 60))


def weighted_keys(rng, mapping, k=1):
    keys = list(mapping)
    return rng.choices(keys, weights=[mapping[x] for x in keys], k=k)


def money(x):
    return f"{round(x, 2):.2f}"


class Writer:
    """Thin CSV writer set; \\N is MySQL's NULL in LOAD DATA."""

    def __init__(self, folder):
        os.makedirs(folder, exist_ok=True)
        self.folder, self.files, self.w, self.counts = folder, {}, {}, {}

    def open(self, name, header):
        fh = open(os.path.join(self.folder, name + ".csv"), "w",
                  newline="", encoding="utf-8")
        self.files[name] = fh
        self.w[name] = csv.writer(fh, lineterminator="\n")
        self.w[name].writerow(header)
        self.counts[name] = 0

    def row(self, name, *values):
        self.w[name].writerow([NULL if v is None else v for v in values])
        self.counts[name] += 1

    def close(self):
        for fh in self.files.values():
            fh.close()


# ------------------------------------------------------------ reference IO --
def load_barangays():
    path = os.path.join(REF, "psgc_caraga_barangays.csv")
    with open(path, newline="", encoding="utf-8") as fh:
        rows = list(csv.DictReader(fh))
    if not rows:
        sys.exit("psgc_caraga_barangays.csv is empty - run build_psgc_caraga.py")
    # Cities carry far more business activity than remote municipalities.
    for r in rows:
        name = r["city_municipality"].lower()
        r["_w"] = 26 if "butuan" in name else (9 if "city" in name else 2)
    return rows


def load_psic():
    path = os.path.join(REF, "psic_business_classes.csv")
    with open(path, newline="", encoding="utf-8") as fh:
        rows = list(csv.DictReader(fh))
    if not rows:
        sys.exit("psic_business_classes.csv is empty")
    return rows


# --------------------------------------------------------------- generators --
class Gen:
    def __init__(self, total, seed):
        self.total = total
        self.rng = random.Random(seed)
        self.brgys = load_barangays()
        self.brgy_w = [b["_w"] for b in self.brgys]
        self.psic = load_psic()
        self.psic_w = [int(p["weight"]) for p in self.psic]
        self.w = Writer(OUT)
        self.ids = dict(user=0, applicant=0, business=0, application=0,
                        document=0, step=0, inspection=0, item=0, payment=0,
                        permit=0, notification=0)
        self.ref_seq = {}
        self.or_seq = {}
        self.staff_by_office = {}
        self.applicants = []          # applicant ids available for reuse
        self.emitted_years = {}       # chain key -> set of years applied

    def nid(self, kind):
        self.ids[kind] += 1
        return self.ids[kind]

    # ----------------------------------------------------------- headers ----
    def open_outputs(self):
        w = self.w
        w.open("users", ["user_id", "email", "password_hash", "full_name",
                         "mobile_no", "role_id", "office_id", "is_active",
                         "created_at", "last_login_at"])
        w.open("applicants", ["applicant_id", "user_id", "last_name",
                              "first_name", "middle_name", "suffix", "sex",
                              "birth_date", "civil_status", "mobile_no",
                              "email", "tin", "psgc_brgy_code",
                              "street_address", "created_at"])
        w.open("businesses", ["business_id", "owner_applicant_id", "trade_name",
                              "registration_type", "registration_no",
                              "psic_code", "capitalization", "no_of_workers",
                              "floor_area_sqm", "psgc_brgy_code",
                              "street_address", "established_on"])
        w.open("applications", ["application_id", "reference_no",
                                "permit_type_id", "applicant_id", "business_id",
                                "application_kind", "renewal_of_id",
                                "application_year", "status", "current_step_no",
                                "current_office_id", "declared_gross_receipts",
                                "assessed_amount", "return_count",
                                "submitted_at", "completed_at",
                                "processing_days", "created_at", "updated_at"])
        w.open("application_documents", ["document_id", "application_id",
                                         "requirement_id", "stored_name",
                                         "original_name", "mime_type",
                                         "size_bytes", "sha256",
                                         "review_status", "remarks",
                                         "reviewed_by", "uploaded_at",
                                         "reviewed_at"])
        w.open("application_steps", ["step_id", "application_id", "seq",
                                     "office_id", "acted_by", "actor_kind",
                                     "action", "from_status", "to_status",
                                     "remarks", "acted_at"])
        w.open("inspections", ["inspection_id", "application_id", "office_id",
                               "inspector_id", "scheduled_on", "conducted_at",
                               "result", "findings"])
        w.open("assessment_items", ["item_id", "application_id", "fee_id",
                                    "description", "amount"])
        w.open("payments", ["payment_id", "application_id", "or_number",
                            "amount_paid", "method", "paid_at", "posted_by"])
        w.open("permits_issued", ["permit_id", "application_id", "permit_no",
                                  "verification_code", "issued_on",
                                  "valid_from", "valid_until", "released_at",
                                  "released_by", "is_revoked"])
        w.open("notifications", ["notification_id", "application_id", "channel",
                                 "recipient", "subject", "body", "status",
                                 "queued_at", "sent_at"])

    # -------------------------------------------------------------- staff ----
    def make_staff(self):
        rng, w = self.rng, self.w
        plan = [("BPLO", "RECEIVING", 3), ("BPLO", "EVALUATOR", 4),
                ("BPLO", "APPROVER", 1),
                ("CPDO", "EVALUATOR", 3), ("CPDO", "INSPECTOR", 2),
                ("OBO", "RECEIVING", 2), ("OBO", "EVALUATOR", 4),
                ("OBO", "INSPECTOR", 3),
                ("CHO", "EVALUATOR", 3), ("CHO", "INSPECTOR", 4),
                ("CENRO", "EVALUATOR", 2),
                ("CTO", "CASHIER", 5), ("CTO", "EVALUATOR", 2),
                ("MAYOR", "APPROVER", 2),
                ("BFP", "INSPECTOR", 4), ("BFP", "EVALUATOR", 2)]
        used = set()
        for ocode, rcode, count in plan:
            for _ in range(count):
                uid = self.nid("user")
                sex = rng.choice("MF")
                first = rng.choice(N.GIVEN_M if sex == "M" else N.GIVEN_F)
                last = rng.choice(N.SURNAMES)
                local = (first[0] + last.replace(" ", "").replace(".", "")).lower()
                email = f"{local}{uid}@{ocode.lower()}.gov.ph"
                full = f"{first} {last}"
                w.row("users", uid, email, DEMO_HASH, full,
                      f"09{rng.randrange(10,99)}{rng.randrange(1000000,9999999)}",
                      C.ROLE_ID[rcode], C.OFFICE_ID[ocode], 1,
                      "2021-01-04 08:00:00",
                      office_time(rng, AS_OF - timedelta(days=rng.randrange(0, 20)))
                      .strftime("%Y-%m-%d %H:%M:%S"))
                self.staff_by_office.setdefault(
                    (C.OFFICE_ID[ocode], rcode), []).append(uid)
                used.add(email)
        uid = self.nid("user")
        w.row("users", uid, "admin@lgu.gov.ph", DEMO_HASH, "System Administrator",
              "09170000001", C.ROLE_ID["ADMIN"], C.OFFICE_ID["BPLO"], 1,
              "2021-01-04 08:00:00", "2026-12-04 08:12:00")

    def staff(self, office_id, role):
        pool = (self.staff_by_office.get((office_id, role))
                or self.staff_by_office.get((office_id, "EVALUATOR"))
                or self.staff_by_office.get((office_id, "RECEIVING")))
        return self.rng.choice(pool) if pool else None

    # ---------------------------------------------------------- applicants ---
    def make_applicant(self, created_on):
        rng, w = self.rng, self.w
        aid = self.nid("applicant")
        sex = "M" if rng.random() < 0.52 else "F"
        first = rng.choice(N.GIVEN_M if sex == "M" else N.GIVEN_F)
        middle = rng.choice(N.SURNAMES) if rng.random() > 0.04 else None
        last = rng.choice(N.SURNAMES)
        suffix = rng.choice(N.SUFFIXES) if sex == "M" and rng.random() < 0.06 else None
        age = int(rng.triangular(21, 72, 41))
        birth = date(created_on.year - age, rng.randrange(1, 13), rng.randrange(1, 29))
        brgy = rng.choices(self.brgys, weights=self.brgy_w)[0]
        mobile = f"09{rng.randrange(10,99)}{rng.randrange(1000000,9999999)}"
        has_login = rng.random() < 0.55
        email = None
        uid = None
        if has_login:
            # the user id is in the local part: two applicants with the same
            # name must not collide on the UNIQUE email column
            uid = self.nid("user")
            local = (first + "." + last.replace(" ", "")).lower().replace("'", "")
            email = (f"{local}{uid}@"
                     f"{rng.choice(['gmail.com', 'yahoo.com', 'outlook.com'])}")
            w.row("users", uid, email, DEMO_HASH,
                  f"{first} {last}", mobile, C.ROLE_ID["APPLICANT"], None, 1,
                  office_time(rng, created_on).strftime("%Y-%m-%d %H:%M:%S"),
                  NULL)
        w.row("applicants", aid, uid, last, first, middle, suffix, sex,
              birth.isoformat(),
              rng.choices(["single", "married", "widowed", "separated"],
                          weights=[32, 58, 6, 4])[0],
              mobile, email,
              f"{rng.randrange(100,999)}-{rng.randrange(100,999)}-"
              f"{rng.randrange(100,999)}-000" if rng.random() < 0.8 else None,
              brgy["psgc_brgy_code"],
              f"{rng.randrange(1,999)} {rng.choice(N.STREET_WORDS)} "
              f"{rng.choice(N.STREET_KIND)}",
              office_time(rng, created_on).strftime("%Y-%m-%d %H:%M:%S"))
        self.applicants.append(aid)
        return aid

    def pick_applicant(self, created_on, reuse=0.08):
        if self.applicants and self.rng.random() < reuse:
            return self.rng.choice(self.applicants)
        return self.make_applicant(created_on)

    # ---------------------------------------------------------- businesses --
    def make_business(self, owner, established):
        rng, w = self.rng, self.w
        bid = self.nid("business")
        psic = rng.choices(self.psic, weights=self.psic_w)[0]
        nouns = N.TRADE_NOUNS.get(psic["psic_code"], N.DEFAULT_NOUNS)
        noun = rng.choice(nouns)
        style = rng.random()
        if style < 0.45:
            trade = f"{rng.choice(N.SURNAMES)} {noun}"
        elif style < 0.70:
            trade = f"{rng.choice(N.GIVEN_M + N.GIVEN_F)}'s {noun}"
        elif style < 0.85:
            trade = f"{rng.choice(N.SURNAMES)} {noun} {rng.choice(N.PARTNERSHIP_SUFFIX)}"
        else:
            trade = f"{rng.choice(N.SURNAMES)} {noun} {rng.choice(N.CORP_SUFFIX)}"
        reg_type = rng.choices(
            ["sole_proprietorship", "partnership", "corporation", "cooperative"],
            weights=[82, 5, 11, 2])[0]
        prefix = {"sole_proprietorship": "DTI", "partnership": "SEC",
                  "corporation": "SEC", "cooperative": "CDA"}[reg_type]
        workers = max(1, int(rng.lognormvariate(1.0, 0.9)))
        brgy = rng.choices(self.brgys, weights=self.brgy_w)[0]
        w.row("businesses", bid, owner, trade[:200], reg_type,
              f"{prefix}-{rng.randrange(1000000,9999999)}", psic["psic_code"],
              money(rng.lognormvariate(11.6, 1.25)), workers,
              money(rng.lognormvariate(3.6, 0.8)), brgy["psgc_brgy_code"],
              f"{rng.randrange(1,999)} {rng.choice(N.STREET_WORDS)} "
              f"{rng.choice(N.STREET_KIND)}", established.isoformat())
        return dict(business_id=bid, owner=owner, psic=psic, workers=workers,
                    floor_area=round(rng.lognormvariate(3.9, 0.85), 2),
                    risk=psic["risk_class"], brgy=brgy["psgc_brgy_code"])

    # ---------------------------------------------- submitted date per app --
    def submit_date(self, year, code, kind):
        """Filing date. Business permit renewals cluster hard on the 20 January
        deadline; everything else is close to flat across the year."""
        rng = self.rng
        if code == "BP":
            weights = MONTH_W_RENEWAL if kind == "renewal" else MONTH_W_NEW
        else:
            weights = MONTH_W_FLAT
        # The corpus stops at AS_OF, so the current year is only partly over:
        # draw from the months that have happened and weight the month in
        # progress by the fraction of it that has elapsed.
        hi_month = AS_OF.month if year == AS_OF.year else 12
        w = list(weights[:hi_month])
        if year == AS_OF.year:
            w[-1] *= AS_OF.day / DAYS_IN_MONTH(year, AS_OF.month)
        month = rng.choices(range(1, hi_month + 1), weights=w)[0]
        last = DAYS_IN_MONTH(year, month)
        if year == AS_OF.year and month == AS_OF.month:
            last = AS_OF.day
        if code == "BP" and kind == "renewal" and month == 1:
            day = min(last, max(2, int(rng.triangular(2, 20, 16))))
        else:
            day = rng.randrange(1, last + 1)
        d = date(year, month, day)
        ceiling = AS_OF if year == AS_OF.year else date(year, 12, 31)
        for _ in range(8):                 # nudge onto a working day
            if is_workday(d):
                break
            d += timedelta(days=1)
            if d > ceiling:                # never spill past the horizon
                d = min(date(year, 12, 1), ceiling)
        while not is_workday(d):           # bounded: walk back instead
            d -= timedelta(days=1)
        return d

    # ---------------------------------------------------------- assessment --
    def assess(self, ptid, gross, workers, floor_area, on_capital):
        """Apply the fee schedule. percent_of_subtotal items sort last, so the
        10% Fire Code fee is charged on everything assessed before it."""
        items, subtotal = [], 0.0
        for f in C.FEES_BY_PERMIT[ptid]:
            b, desc = f["basis"], f["name"]
            if b == "fixed":
                amt = float(f["amount"])
            elif b == "per_worker":
                amt = float(f["amount"]) * workers
                desc = f"{f['name']} ({workers} worker/s)"
            elif b == "per_sqm":
                amt = float(f["amount"]) * floor_area
                desc = f"{f['name']} ({floor_area:.2f} sqm)"
            elif b == "gross_receipts_bracket":
                amt = C.business_tax(gross)
                desc = (f"{f['name']} (on capital investment)" if on_capital
                        else f"{f['name']} (on gross receipts)")
            elif b == "percent_of_subtotal":
                amt = subtotal * float(f["rate_percent"]) / 100.0
                desc = f"{f['name']} ({f['rate_percent']:.0f}% of fees charged)"
            else:
                raise ValueError(b)
            items.append((f["fee_id"], desc, round(amt, 2)))
            subtotal += amt
        return items, round(subtotal, 2)

    # ------------------------------------------------------------ one app ----
    def emit_application(self, year, code, kind, key, submitted, prev):
        rng, w = self.rng, self.w
        ptid = C.PERMIT_TYPE_ID[code]
        pt = C.PERMIT_TYPES[ptid]
        route = C.ROUTE_BY_PERMIT[ptid]
        cto = C.OFFICE_ID["CTO"]

        prev_app, biz, applicant = None, None, None

        if code in ("BP", "SAN"):
            if kind == "renewal":
                biz, applicant, prev_app = prev["biz"], prev["biz"]["owner"], prev["app"]
            else:
                est = submitted - timedelta(days=rng.randrange(5, 400))
                applicant = self.pick_applicant(est)
                biz = self.make_business(applicant, est)
                key = biz["business_id"]
        elif code == "OCC":
            if kind == "renewal":
                applicant, prev_app = prev["applicant"], prev["app"]
            else:
                applicant = self.pick_applicant(
                    submitted - timedelta(days=rng.randrange(1, 300)), reuse=0.15)
                key = applicant
        else:  # BLDG, ZON, SPEC
            applicant = self.pick_applicant(
                submitted - timedelta(days=rng.randrange(1, 300)), reuse=0.12)

        workers = biz["workers"] if biz else 1
        floor_area = (biz["floor_area"] if biz
                      else round(rng.lognormvariate(4.2, 0.7), 2))
        risk = biz["risk"] if biz else "low"

        aid = self.nid("application")
        seq = self.ref_seq.get((code, year), 0) + 1
        self.ref_seq[(code, year)] = seq
        reference = f"{code}-{year}-{seq:06d}"

        # ---- 3% never leave the applicant's hands
        if rng.random() < 0.03:
            created = office_time(rng, submitted)
            w.row("applications", aid, reference, ptid, applicant,
                  biz["business_id"] if biz else None, kind,
                  prev_app, year, "DRAFT", None, None, None, "0.00", 0,
                  None, None, None, created.strftime("%Y-%m-%d %H:%M:%S"),
                  created.strftime("%Y-%m-%d %H:%M:%S"))
            self.emit_documents(aid, ptid, kind, submitted, None, partial=True,
                                submitted_ts=created)
            return

        # ---- declared figures
        on_capital = (code == "BP" and kind == "new")
        if code == "BP":
            base = rng.lognormvariate(12.2, 1.35) * (1 + 0.04 * workers)
            gross = None if on_capital else round(base, 2)
            assess_base = base if not on_capital else base * 0.5
        else:
            gross, assess_base = None, 0.0

        items, assessed = self.assess(ptid, assess_base, workers, floor_area,
                                      on_capital)

        # ---- simulate the route, then emit only what happened by AS_OF
        ev = []          # (day, callable-free record)
        steps = []
        status = "SUBMITTED"
        day = submitted
        returns, denied, stalled = 0, False, None
        steps.append(dict(office=None, by=None, kind="applicant",
                          action="SUBMIT", frm=None, to="SUBMITTED",
                          remarks=None, day=submitted))
        insp, pay, permit = [], None, None
        reject_req = None
        cur_step_no, cur_office = route[0]["step_no"], route[0]["office_id"]

        # renewals move faster than new filings, and the January one-stop shop
        # for business permit renewals is the fastest lane of the year
        lane = 1.0
        if kind == "renewal":
            lane = 0.8
            if code == "BP" and submitted.month == 1:
                lane = 0.55

        idx = 0
        while idx < len(route):
            r = route[idx]
            office, is_last = r["office_id"], idx == len(route) - 1
            is_pay = office == cto and r["action_label"].startswith("Assess")
            overrun = rng.choices([0.5, 0.8, 1.0, 1.6, 2.8, 4.5],
                                  weights=[22, 28, 24, 16, 8, 2])[0] * lane
            want = round(r["sla_days"] * overrun)
            day = add_workdays(day, want if (lane < 1.0 and want == 0)
                               else max(1, want))
            cur_step_no, cur_office = r["step_no"], office

            if is_pay:
                status = "FOR_PAYMENT"
                steps.append(dict(office=office, by=self.staff(office, "EVALUATOR"),
                                  kind="staff", action="ASSESS", frm="UNDER_REVIEW",
                                  to="FOR_PAYMENT",
                                  remarks=f"Total assessed: PHP {assessed:,.2f}",
                                  day=day))
                if rng.random() < 0.03:            # assessed but never paid
                    stalled = "FOR_PAYMENT"
                    break
                day = add_workdays(day, rng.choices([0, 1, 2, 5, 15, 40],
                                                    weights=[52, 22, 12, 9, 4, 1])[0])
                pay = day
                status = "PAID"
                steps.append(dict(office=office, by=self.staff(office, "CASHIER"),
                                  kind="staff", action="POST_PAYMENT",
                                  frm="FOR_PAYMENT", to="PAID",
                                  remarks="Payment received", day=day))
                idx += 1
                continue

            if is_last:
                status = "APPROVED"
                steps.append(dict(office=office, by=self.staff(office, "APPROVER"),
                                  kind="staff", action="APPROVE", frm="PAID",
                                  to="APPROVED", remarks="Approved for issuance",
                                  day=day))
                if rng.random() < 0.015:           # signed, never picked up
                    stalled = "APPROVED"
                    break
                day = add_workdays(day, rng.choices([0, 1, 2, 4, 10],
                                                    weights=[48, 26, 15, 8, 3])[0])
                permit = day
                status = "RELEASED"
                steps.append(dict(office=office, by=self.staff(office, "RECEIVING"),
                                  kind="staff", action="RELEASE", frm="APPROVED",
                                  to="RELEASED", remarks="Permit released to applicant",
                                  day=day))
                idx += 1
                continue

            # ---- an evaluating office: inspect, endorse, return or deny
            will_inspect = (pt["requires_inspection"]
                            and "inspect" in r["action_label"].lower())
            post_audit = will_inspect and code == "BP" and kind == "renewal"
            inspecting = will_inspect and not post_audit
            if post_audit:
                sched = add_workdays(day, rng.randrange(5, 45))
                insp.append((office, sched, sched, "passed"
                             if rng.random() > 0.08 else "failed"))
                steps.append(dict(office=office, by=self.staff(office, "EVALUATOR"),
                                  kind="staff", action="ENDORSE",
                                  frm=steps[-1]["to"], to="UNDER_REVIEW",
                                  remarks="Cleared for renewal; inspection set "
                                          f"{sched:%d %b %Y} (post-audit)",
                                  day=day))
                status = "UNDER_REVIEW"
                idx += 1
                continue
            p_return = {"low": 0.055, "medium": 0.075, "high": 0.10}[risk]
            if kind == "new":
                p_return += 0.04
            p_deny = 0.004 if risk != "high" else 0.009

            if inspecting:
                sched = add_workdays(day, rng.randrange(1, 6))
                status = "FOR_INSPECTION"
                steps.append(dict(office=office, by=self.staff(office, "EVALUATOR"),
                                  kind="staff", action="SCHEDULE_INSPECTION",
                                  frm=status, to="FOR_INSPECTION",
                                  remarks=f"Inspection set {sched:%d %b %Y}", day=day))
                day = add_workdays(sched, rng.choices([0, 1, 3], weights=[76, 16, 8])[0])
                passed = rng.random() > (p_return + p_deny)
                insp.append((office, sched, day,
                             "passed" if passed else "failed"))
                if not passed:
                    if rng.random() < 0.12:
                        denied = True
                        status = "DENIED"
                        steps.append(dict(office=office,
                                          by=self.staff(office, "INSPECTOR"),
                                          kind="staff", action="DENY",
                                          frm="FOR_INSPECTION", to="DENIED",
                                          remarks="Failed inspection; application denied",
                                          day=day))
                        break
                    returns += 1
                    status = "RETURNED_FOR_COMPLIANCE"
                    steps.append(dict(office=office, by=self.staff(office, "INSPECTOR"),
                                      kind="staff", action="RETURN",
                                      frm="FOR_INSPECTION",
                                      to="RETURNED_FOR_COMPLIANCE",
                                      remarks=rng.choice(ADVERSE_FINDINGS), day=day))
                    if rng.random() < 0.12 or returns > 2:
                        stalled = "RETURNED_FOR_COMPLIANCE"
                        break
                    day = add_workdays(day, rng.randrange(2, 25))
                    status = "UNDER_REVIEW"
                    steps.append(dict(office=office, by=None, kind="applicant",
                                      action="RESUBMIT",
                                      frm="RETURNED_FOR_COMPLIANCE",
                                      to="UNDER_REVIEW",
                                      remarks="Compliance documents submitted",
                                      day=day))
                    continue                        # same office re-evaluates
                status = "UNDER_REVIEW"
                steps.append(dict(office=office, by=self.staff(office, "INSPECTOR"),
                                  kind="staff", action="ENDORSE",
                                  frm="FOR_INSPECTION", to="UNDER_REVIEW",
                                  remarks="Inspection passed", day=day))
                idx += 1
                continue

            roll = rng.random()
            if roll < p_deny:
                denied = True
                status = "DENIED"
                steps.append(dict(office=office, by=self.staff(office, "EVALUATOR"),
                                  kind="staff", action="DENY", frm="UNDER_REVIEW",
                                  to="DENIED", remarks=rng.choice(DENIAL_REASONS),
                                  day=day))
                break
            if roll < p_deny + p_return and returns <= 2:
                returns += 1
                reject_req = True
                status = "RETURNED_FOR_COMPLIANCE"
                steps.append(dict(office=office, by=self.staff(office, "RECEIVING"),
                                  kind="staff", action="RETURN", frm="UNDER_REVIEW",
                                  to="RETURNED_FOR_COMPLIANCE",
                                  remarks=rng.choice(RETURN_REASONS), day=day))
                if rng.random() < 0.10:
                    stalled = "RETURNED_FOR_COMPLIANCE"
                    break
                day = add_workdays(day, rng.randrange(1, 30))
                status = "UNDER_REVIEW"
                steps.append(dict(office=office, by=None, kind="applicant",
                                  action="RESUBMIT", frm="RETURNED_FOR_COMPLIANCE",
                                  to="UNDER_REVIEW",
                                  remarks="Lacking requirement submitted", day=day))
                continue
            if rng.random() < 0.003:
                status = "CANCELLED"
                steps.append(dict(office=office, by=None, kind="applicant",
                                  action="CANCEL", frm="UNDER_REVIEW",
                                  to="CANCELLED",
                                  remarks="Withdrawn by applicant", day=day))
                stalled = "CANCELLED"
                break
            status = "UNDER_REVIEW"
            steps.append(dict(office=office, by=self.staff(office, "EVALUATOR"),
                              kind="staff", action="ENDORSE",
                              frm=steps[-1]["to"], to="UNDER_REVIEW",
                              remarks=r["action_label"], day=day))
            idx += 1

        # ---- timestamps: strictly increasing, so an application never shows
        #      an action completed before the one that preceded it
        prev_ts = None
        for st_ in steps:
            ts = office_time(rng, st_["day"])
            if prev_ts is not None and ts <= prev_ts:
                ts = prev_ts + timedelta(minutes=rng.randrange(5, 26))
            st_["ts"] = ts
            prev_ts = ts

        # ---- an abandoned application is eventually closed, not left pending
        if stalled in ("FOR_PAYMENT", "RETURNED_FOR_COMPLIANCE", "APPROVED"):
            lapse = add_workdays(steps[-1]["day"], 120)   # ~6 calendar months
            if lapse <= AS_OF:
                steps.append(dict(
                    office=cur_office, by=None, kind="system", action="ABANDON",
                    frm=stalled, to="CANCELLED",
                    remarks=("Permit not claimed within six months; closed"
                             if stalled == "APPROVED" else
                             "No action from applicant within six months; "
                             "deemed abandoned"),
                    day=lapse, ts=office_time(rng, lapse)))

        # ---- truncate at AS_OF: anything still in the future has not happened
        kept = [s for s in steps if s["day"] <= AS_OF]
        if not kept:
            kept = steps[:1]
        final = kept[-1]["to"]
        submitted_ts, last_ts = kept[0]["ts"], kept[-1]["ts"]
        pay_ts = next((x["ts"] for x in kept if x["action"] == "POST_PAYMENT"), None)
        rel_ts = next((x["ts"] for x in kept if x["action"] == "RELEASE"), None)
        truncated = len(kept) < len(steps)
        if truncated:
            pending = steps[len(kept)]
            cur_office = pending["office"] or cur_office
        terminal = final in ("RELEASED", "DENIED", "CANCELLED")
        completed = last_ts if terminal else None
        if permit and permit > AS_OF:
            permit = None
        if pay and pay > AS_OF:
            pay = None

        self.emit_steps(aid, kept)
        self.emit_documents(aid, ptid, kind, submitted, kept,
                            rejected=bool(reject_req), submitted_ts=submitted_ts)
        for office, sched, done, result in insp:
            if sched > AS_OF:
                continue
            finished = done <= AS_OF
            self.w.row("inspections", self.nid("inspection"), aid, office,
                       self.staff(office, "INSPECTOR"), sched.isoformat(),
                       office_time(rng, done).strftime("%Y-%m-%d %H:%M:%S")
                       if finished else None,
                       result if finished else "pending",
                       (rng.choice(ADVERSE_FINDINGS) if result == "failed"
                        else "No adverse findings") if finished else None)

        assessed_out = "0.00"
        if any(s["action"] == "ASSESS" for s in kept):
            assessed_out = money(assessed)
            for fee_id, desc, amt in items:
                self.w.row("assessment_items", self.nid("item"), aid, fee_id,
                           desc, money(amt))
        if pay:
            oseq = self.or_seq.get(pay.year, 0) + 1
            self.or_seq[pay.year] = oseq
            self.w.row("payments", self.nid("payment"), aid,
                       f"OR-{pay.year}-{oseq:06d}", money(assessed),
                       rng.choices(["cash", "online", "gcash", "check", "land_bank"],
                                   weights=[62, 14, 13, 6, 5])[0],
                       pay_ts.strftime("%Y-%m-%d %H:%M:%S"),
                       self.staff(cto, "CASHIER"))
        valid_until = None
        if permit:
            valid_from = (date(year, 1, 1) if code in ("BP", "SAN", "OCC")
                          else permit)
            valid_until = add_months(valid_from, pt["validity_months"])
            pseq = self.nid("permit")
            self.w.row("permits_issued", pseq, aid,
                       f"{code}-{year}-{pseq:07d}",
                       hashlib.sha1(f"{reference}{pseq}".encode()).hexdigest()[:12].upper(),
                       permit.isoformat(), valid_from.isoformat(),
                       valid_until.isoformat(),
                       rel_ts.strftime("%Y-%m-%d %H:%M:%S"),
                       self.staff(cur_office, "RECEIVING"), 0)

        created = submitted_ts - timedelta(days=rng.randrange(0, 4),
                                           minutes=rng.randrange(5, 240))
        self.w.row("applications", aid, reference, ptid, applicant,
                   biz["business_id"] if biz else None, kind, prev_app, year,
                   final,
                   None if terminal else cur_step_no,
                   None if terminal else cur_office,
                   money(gross) if gross is not None else None,
                   assessed_out, returns,
                   submitted_ts.strftime("%Y-%m-%d %H:%M:%S"),
                   completed.strftime("%Y-%m-%d %H:%M:%S") if completed else None,
                   workdays_between(submitted, completed.date())
                   if completed else None,
                   created.strftime("%Y-%m-%d %H:%M:%S"),
                   last_ts.strftime("%Y-%m-%d %H:%M:%S"))

        self.emit_notifications(aid, reference, applicant, kept, final)

        # renewals next year come from permits actually released
        if code in ("BP", "SAN", "OCC") and final == "RELEASED":
            self.chain[(code, key)] = dict(biz=biz, applicant=applicant, app=aid)
            self.active.setdefault(code, []).append(key)

    # -------------------------------------------------------- child rows ----
    def emit_steps(self, aid, kept):
        for i, s in enumerate(kept, 1):
            self.w.row("application_steps", self.nid("step"), aid, i,
                       s["office"], s["by"], s["kind"], s["action"],
                       s["frm"], s["to"], s["remarks"],
                       s["ts"].strftime("%Y-%m-%d %H:%M:%S"))

    def emit_documents(self, aid, ptid, kind, submitted, kept,
                       partial=False, rejected=False, submitted_ts=None):
        rng = self.rng
        reqs = [r for r in C.REQS_BY_PERMIT[ptid]
                if r["applies_to"] in ("both", kind)]
        reviewer = self.staff(C.ROUTE_BY_PERMIT[ptid][0]["office_id"], "RECEIVING")
        picked = []
        for r in reqs:
            if not r["is_mandatory"] and rng.random() > 0.45:
                continue
            if partial and rng.random() < 0.45:      # drafts are incomplete
                continue
            picked.append(r)
        bad = rng.choice(picked) if (rejected and picked) else None
        for r in picked:
            ext, mime = rng.choices([("pdf", "application/pdf"),
                                     ("jpg", "image/jpeg"),
                                     ("png", "image/png")],
                                    weights=[64, 30, 6])[0]
            if partial or kept is None:
                rs, remarks, rev, rev_at = "pending", None, None, None
            elif r is bad:
                rs, remarks = "rejected", rng.choice(DOC_REJECTIONS)
                rev, rev_at = reviewer, add_workdays(submitted, 1)
            else:
                rs, remarks = "accepted", None
                rev, rev_at = reviewer, add_workdays(submitted, 1)
            self.w.row("application_documents", self.nid("document"), aid,
                       r["requirement_id"],
                       hashlib.sha1(f"{aid}{r['requirement_id']}".encode()).hexdigest() + "." + ext,
                       r["code"].lower() + "_scan." + ext, mime,
                       rng.randrange(60_000, 4_500_000),
                       hashlib.sha256(f"{aid}:{r['requirement_id']}".encode()).hexdigest(),
                       rs, remarks, rev,
                       (submitted_ts - timedelta(minutes=rng.randrange(5, 600))
                        if submitted_ts else office_time(rng, submitted))
                       .strftime("%Y-%m-%d %H:%M:%S"),
                       office_time(rng, rev_at).strftime("%Y-%m-%d %H:%M:%S")
                       if rev_at else None)

    def emit_notifications(self, aid, reference, applicant, kept, final):
        """Only recent traffic is kept, as a real queue is pruned."""
        rng = self.rng
        recent = [s for s in kept if (AS_OF - s["day"]).days <= 150
                  and s["kind"] != "applicant"]
        for s in recent[-2:]:  # queued the moment the status changed
            channel = rng.choices(["email", "sms", "in_app"],
                                  weights=[46, 34, 20])[0]
            self.w.row("notifications", self.nid("notification"), aid, channel,
                       f"09{rng.randrange(10,99)}{rng.randrange(1000000,9999999)}"
                       if channel == "sms" else f"applicant{applicant}@example.com",
                       f"[{reference}] {s['to'].replace('_', ' ').title()}",
                       f"Your application {reference} is now {s['to']}."
                       + (f" Remarks: {s['remarks']}" if s["remarks"] else ""),
                       rng.choices(["sent", "queued", "failed"],
                                   weights=[92, 5, 3])[0],
                       s["ts"].strftime("%Y-%m-%d %H:%M:%S"),
                       (s["ts"] + timedelta(seconds=rng.randrange(3, 400)))
                       .strftime("%Y-%m-%d %H:%M:%S"))

    # ------------------------------------------------------------- driver ----
    def run(self):
        rng = self.rng
        self.open_outputs()
        self.make_staff()
        self.chain = {}
        self.active = {"BP": [], "SAN": [], "OCC": []}

        years = sorted(YEAR_WEIGHTS)
        wsum = sum(YEAR_WEIGHTS.values())
        per_year = {y: round(self.total * YEAR_WEIGHTS[y] / wsum) for y in years}
        per_year[years[-1]] += self.total - sum(per_year.values())
        tsum = sum(TYPE_MIX.values())

        for y in years:
            n = per_year[y]
            counts = {c: round(n * wt / tsum) for c, wt in TYPE_MIX.items()}
            counts["BP"] += n - sum(counts.values())
            queue = []
            for code, cnt in counts.items():
                pool = self.active.get(code, [])
                share = RENEWAL_SHARE[y] if code in ("BP", "SAN", "OCC") else 0.0
                n_renew = min(int(cnt * share), len(pool))
                for key in rng.sample(pool, n_renew):
                    queue.append((code, "renewal", key))
                for _ in range(cnt - n_renew):
                    queue.append((code, "new", None))
            # renewal keys are consumed: a permit is renewed once per year
            for code in self.active:
                taken = {k for c, kind, k in queue if c == code and kind == "renewal"}
                self.active[code] = [k for k in self.active[code] if k not in taken]
            dated = [(self.submit_date(y, c, k), c, k, key,
                      dict(self.chain[(c, key)]) if k == "renewal" else None)
                     for c, k, key in queue]
            dated.sort(key=lambda q: q[0])
            for when, code, kind, key, prev in dated:
                self.emit_application(y, code, kind, key, when, prev)
            print(f"  {y}: {n:>6} applications  "
                  f"(renewals {sum(1 for q in queue if q[1]=='renewal'):>5})",
                  flush=True)

        self.w.close()
        return self.w.counts


ADVERSE_FINDINGS = [
    "No fire extinguisher installed at required locations",
    "Blocked emergency exit observed during inspection",
    "Comfort room not compliant with sanitation standards",
    "No potable water certification posted on premises",
    "Food handlers without valid health certificates",
    "Improper waste segregation at the establishment",
    "Electrical wiring not compliant with the Electrical Code",
    "Structure encroaches on the required setback",
]
RETURN_REASONS = [
    "Barangay clearance expired; submit updated copy",
    "Sworn statement of gross receipts not notarized",
    "Lease contract lacks lessor signature",
    "Submitted plans not signed by the design professional",
    "Community tax certificate for the current year missing",
    "Zoning clearance not attached to the application",
    "Declared line of business does not match DTI registration",
    "Incomplete list of workers for occupational fees",
]
DENIAL_REASONS = [
    "Proposed use not allowed in the zoning district",
    "Establishment operating without a valid locational clearance",
    "Failed to comply with return findings within the given period",
    "Misdeclaration of business activity",
]
DOC_REJECTIONS = [
    "Unreadable scan; please re-upload",
    "Document expired",
    "Wrong document attached to this requirement",
    "Page missing from the uploaded file",
]


def DAYS_IN_MONTH(y, m):
    if m == 2:
        return 29 if (y % 4 == 0 and (y % 100 != 0 or y % 400 == 0)) else 28
    return [31, 0, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31][m - 1]


def add_months(d, months):
    y = d.year + (d.month - 1 + months) // 12
    m = (d.month - 1 + months) % 12 + 1
    return date(y, m, min(d.day, DAYS_IN_MONTH(y, m))) - timedelta(days=1)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--applications", type=int, default=100_000)
    ap.add_argument("--seed", type=int, default=20261204)
    a = ap.parse_args()

    print(f"generating {a.applications:,} applications  seed={a.seed}  "
          f"as of {AS_OF}")
    g = Gen(a.applications, a.seed)
    counts = g.run()
    print("\nrows written to", OUT)
    total = 0
    for name, n in counts.items():
        total += n
        print(f"  {name:<24} {n:>9,}")
    print(f"  {'TOTAL':<24} {total:>9,}")


if __name__ == "__main__":
    main()
