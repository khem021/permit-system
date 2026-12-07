"""Single source of truth for permit configuration.

build_seed.py renders this to database/seed.sql with explicit primary keys, and
generate_dataset.py imports the same structures so generated rows reference the
same ids. Keeping both on one definition is what stops the seed and the dataset
from drifting apart.

PROVENANCE
  Offices, permit types, checklists, routing and legal bases are the real
  Philippine LGU arrangement (RA 7160, PD 1096, PD 856, RA 9514, RA 11032).
  Prescribed days follow RA 11032 s.9: 3 working days simple, 7 complex,
  20 highly technical.
  The Fire Safety Inspection Fee of 10% of all fees charged by the LGU is per
  the IRR of RA 9514 s.12.0.0.2(A)(6).
  PESO AMOUNTS and the gross-receipts brackets follow the STRUCTURE of
  RA 7160 s.143 and typical LGU Revenue Codes, but the figures are
  placeholders -- replace them with the target LGU's Revenue Code ordinance.
"""

# office_id: (code, name, is_external)
OFFICES = {
    1: ("BPLO",  "Business Permits and Licensing Office", 0),
    2: ("CPDO",  "City Planning and Development Office (Zoning)", 0),
    3: ("OBO",   "Office of the Building Official", 0),
    4: ("CHO",   "City Health Office (Sanitation)", 0),
    5: ("CENRO", "City Environment and Natural Resources Office", 0),
    6: ("CTO",   "City Treasurer's Office", 0),
    7: ("MAYOR", "Office of the City Mayor", 0),
    8: ("BFP",   "Bureau of Fire Protection", 1),
}
OFFICE_ID = {code: oid for oid, (code, _n, _e) in OFFICES.items()}

# role_id: (code, name)
ROLES = {
    1: ("APPLICANT", "Applicant"),
    2: ("RECEIVING", "Receiving / Frontline Officer"),
    3: ("EVALUATOR", "Office Evaluator"),
    4: ("INSPECTOR", "Inspector"),
    5: ("CASHIER",   "Cashier / Treasury"),
    6: ("APPROVER",  "Approving Officer"),
    7: ("ADMIN",     "System Administrator"),
}
ROLE_ID = {code: rid for rid, (code, _n) in ROLES.items()}

# permit_type_id: dict
PERMIT_TYPES = {
    1: dict(code="BP",   name="Business Permit (Mayor's Permit)",
            legal_basis="RA 7160 ss.143-147; RA 11032",
            validity_months=12, renewable=1, prescribed_days=7,
            requires_inspection=1),
    2: dict(code="BLDG", name="Building Permit",
            legal_basis="PD 1096 National Building Code",
            validity_months=60, renewable=0, prescribed_days=20,
            requires_inspection=1),
    3: dict(code="SAN",  name="Sanitary Permit",
            legal_basis="PD 856 Code on Sanitation",
            validity_months=12, renewable=1, prescribed_days=7,
            requires_inspection=1),
    4: dict(code="OCC",  name="Occupational Permit",
            legal_basis="RA 7160 s.147; LGU Revenue Code",
            validity_months=12, renewable=1, prescribed_days=3,
            requires_inspection=0),
    5: dict(code="ZON",  name="Locational / Zoning Clearance",
            legal_basis="EO 72; local Zoning Ordinance",
            validity_months=12, renewable=0, prescribed_days=7,
            requires_inspection=1),
    6: dict(code="SPEC", name="Special Permit (temporary activity)",
            legal_basis="LGU Revenue Code",
            validity_months=3, renewable=0, prescribed_days=3,
            requires_inspection=0),
}
PERMIT_TYPE_ID = {p["code"]: pid for pid, p in PERMIT_TYPES.items()}

# (permit code, requirement code, name, mandatory, applies_to)
_DOCS = [
    ("BP", "DTI_SEC",        "DTI / SEC / CDA Registration", 1, "new"),
    ("BP", "BRGY_CLEARANCE", "Barangay Business Clearance", 1, "both"),
    ("BP", "LEASE_TITLE",    "Contract of Lease or Proof of Property Ownership", 1, "both"),
    ("BP", "ZONING",         "Locational / Zoning Clearance", 1, "new"),
    ("BP", "SANITARY",       "Sanitary Permit", 1, "both"),
    ("BP", "FSIC",           "Fire Safety Inspection Certificate (BFP)", 1, "both"),
    ("BP", "CEDULA",         "Community Tax Certificate (Cedula)", 1, "both"),
    ("BP", "PREV_PERMIT",    "Previous Year Mayor's Permit", 1, "renewal"),
    ("BP", "GROSS_SALES",    "Sworn Statement of Gross Receipts / ITR", 1, "renewal"),
    ("BP", "PHOTO_ESTAB",    "Photograph of Establishment", 0, "both"),
    ("BLDG", "LOT_TITLE",    "Transfer Certificate of Title / Tax Declaration", 1, "both"),
    ("BLDG", "PLANS",        "Five Sets of Signed Building Plans", 1, "both"),
    ("BLDG", "SPECS",        "Technical Specifications and Bill of Materials", 1, "both"),
    ("BLDG", "STRUCT_COMP",  "Structural Design Computation", 1, "both"),
    ("BLDG", "ZONING",       "Locational / Zoning Clearance", 1, "both"),
    ("BLDG", "PRC_IDS",      "PRC ID and PTR of Signing Professionals", 1, "both"),
    ("BLDG", "BRGY_CLEARANCE", "Barangay Clearance for Construction", 1, "both"),
    ("SAN", "BRGY_CLEARANCE", "Barangay Clearance", 1, "both"),
    ("SAN", "HEALTH_CARDS",  "Health Certificates of All Food Handlers", 1, "both"),
    ("SAN", "WATER_TEST",    "Potability / Water Analysis Result", 1, "both"),
    ("SAN", "PEST_CONTROL",  "Pest Control Certificate", 0, "both"),
    ("OCC", "VALID_ID",      "Government-issued Valid ID", 1, "both"),
    ("OCC", "HEALTH_CARD",   "Health Certificate", 1, "both"),
    ("OCC", "CEDULA",        "Community Tax Certificate (Cedula)", 1, "both"),
    ("OCC", "PHOTO_1X1",     "1x1 ID Photograph", 1, "both"),
    ("ZON", "LOT_PLAN",      "Lot Plan with Vicinity Map", 1, "both"),
    ("ZON", "LOT_TITLE",     "Transfer Certificate of Title / Tax Declaration", 1, "both"),
    ("ZON", "BRGY_CLEARANCE", "Barangay Clearance", 1, "both"),
    ("SPEC", "REQUEST_LETTER", "Letter of Request Stating Activity and Dates", 1, "both"),
    ("SPEC", "BRGY_CLEARANCE", "Barangay Clearance / Endorsement", 1, "both"),
]
# requirement_id -> dict
REQUIREMENTS = {
    i: dict(requirement_id=i, permit_type_id=PERMIT_TYPE_ID[p], permit_code=p,
            code=c, name=n, is_mandatory=m, applies_to=a, sort_order=k)
    for i, (k, (p, c, n, m, a)) in enumerate(
        ((j, d) for j, d in enumerate(_DOCS, 1)), start=1)
}
REQS_BY_PERMIT = {}
for r in REQUIREMENTS.values():
    REQS_BY_PERMIT.setdefault(r["permit_type_id"], []).append(r)
for _reqs in REQS_BY_PERMIT.values():      # sort_order is per permit type
    for _i, _r in enumerate(_reqs, 1):
        _r["sort_order"] = _i

# (permit code, step_no, office code, action label, sla days)
_ROUTES = [
    ("BP", 1, "BPLO",  "Receive and check completeness", 1),
    ("BP", 2, "CPDO",  "Verify zoning conformance", 1),
    ("BP", 3, "CHO",   "Sanitary evaluation and inspection", 1),
    ("BP", 4, "BFP",   "Fire safety inspection and FSIC", 2),
    ("BP", 5, "CTO",   "Assess fees and accept payment", 1),
    ("BP", 6, "BPLO",  "Prepare permit for approval", 1),
    ("BP", 7, "MAYOR", "Approve and sign permit", 1),
    ("BLDG", 1, "OBO",  "Receive and check completeness", 1),
    ("BLDG", 2, "CPDO", "Zoning and land use review", 3),
    ("BLDG", 3, "OBO",  "Line and grade / plan evaluation", 7),
    ("BLDG", 4, "BFP",  "Fire safety plan evaluation", 3),
    ("BLDG", 5, "CTO",  "Assess fees and accept payment", 1),
    ("BLDG", 6, "OBO",  "Issue building permit", 2),
    ("SAN", 1, "CHO", "Receive and check completeness", 1),
    ("SAN", 2, "CHO", "Sanitary inspection of premises", 3),
    ("SAN", 3, "CTO", "Assess fees and accept payment", 1),
    ("SAN", 4, "CHO", "Issue sanitary permit", 1),
    ("OCC", 1, "BPLO", "Receive and verify requirements", 1),
    ("OCC", 2, "CTO",  "Assess fees and accept payment", 1),
    ("OCC", 3, "BPLO", "Issue occupational permit", 1),
    ("ZON", 1, "CPDO", "Receive and check completeness", 1),
    ("ZON", 2, "CPDO", "Site inspection and land use evaluation", 3),
    ("ZON", 3, "CTO",  "Assess fees and accept payment", 1),
    ("ZON", 4, "CPDO", "Issue locational clearance", 1),
    ("SPEC", 1, "BPLO",  "Receive and evaluate request", 1),
    ("SPEC", 2, "CTO",   "Assess fees and accept payment", 1),
    ("SPEC", 3, "MAYOR", "Approve special permit", 1),
]
ROUTES = {
    i: dict(route_id=i, permit_type_id=PERMIT_TYPE_ID[p], step_no=s,
            office_id=OFFICE_ID[o], action_label=a, sla_days=d)
    for i, (p, s, o, a, d) in enumerate(_ROUTES, 1)
}
ROUTE_BY_PERMIT = {}
for r in ROUTES.values():
    ROUTE_BY_PERMIT.setdefault(r["permit_type_id"], []).append(r)
for v in ROUTE_BY_PERMIT.values():
    v.sort(key=lambda r: r["step_no"])

# (permit, code, name, basis, amount, rate_percent, office, legal basis)
_FEES = [
    ("BP", "BUS_TAX", "Local Business Tax", "gross_receipts_bracket", 0, 0, "CTO", "RA 7160 s.143"),
    ("BP", "MAYORS_PERMIT", "Mayor's Permit Fee", "fixed", 1000.00, 0, "BPLO", "RA 7160 s.147"),
    ("BP", "SANITARY_FEE", "Sanitary Inspection Fee", "fixed", 300.00, 0, "CHO", "PD 856"),
    ("BP", "GARBAGE_FEE", "Garbage / Environmental Fee", "fixed", 500.00, 0, "CENRO", "LGU Revenue Code"),
    ("BP", "OCC_WORKERS", "Occupational Fee per Worker", "per_worker", 50.00, 0, "BPLO", "LGU Revenue Code"),
    ("BP", "ZONING_FEE", "Zoning / Locational Fee", "fixed", 400.00, 0, "CPDO", "local Zoning Ordinance"),
    ("BP", "FSIC_FEE", "Fire Safety Inspection Fee", "percent_of_subtotal", 0, 10.000, "BFP", "IRR of RA 9514 s.12.0.0.2(A)(6)"),
    ("BLDG", "LINE_GRADE", "Line and Grade Fee", "fixed", 300.00, 0, "OBO", "PD 1096 IRR"),
    ("BLDG", "BLDG_FEE", "Building Permit Fee", "per_sqm", 24.00, 0, "OBO", "PD 1096 IRR"),
    ("BLDG", "ELECTRICAL", "Electrical Permit Fee", "per_sqm", 6.00, 0, "OBO", "PD 1096 IRR"),
    ("BLDG", "SANITARY_PLUMB", "Sanitary / Plumbing Permit Fee", "per_sqm", 4.00, 0, "OBO", "PD 1096 IRR"),
    ("BLDG", "ZONING_FEE", "Locational Clearance Fee", "fixed", 600.00, 0, "CPDO", "EO 72"),
    ("BLDG", "FSIC_FEE", "Fire Safety Inspection Fee", "percent_of_subtotal", 0, 10.000, "BFP", "IRR of RA 9514 s.12.0.0.2(A)(6)"),
    ("SAN", "SAN_PERMIT", "Sanitary Permit Fee", "fixed", 250.00, 0, "CHO", "PD 856"),
    ("SAN", "HEALTH_CERT", "Health Certificate Fee per Worker", "per_worker", 75.00, 0, "CHO", "PD 856"),
    ("OCC", "OCC_PERMIT", "Occupational Permit Fee", "fixed", 150.00, 0, "BPLO", "RA 7160 s.147"),
    ("OCC", "HEALTH_CERT", "Health Certificate Fee", "fixed", 75.00, 0, "CHO", "PD 856"),
    ("ZON", "ZON_CLEARANCE", "Locational Clearance Fee", "fixed", 600.00, 0, "CPDO", "EO 72"),
    ("ZON", "INSPECT_FEE", "Site Inspection Fee", "fixed", 200.00, 0, "CPDO", "LGU Revenue Code"),
    ("SPEC", "SPEC_PERMIT", "Special Permit Fee", "fixed", 500.00, 0, "BPLO", "LGU Revenue Code"),
]
FEES = {
    i: dict(fee_id=i, permit_type_id=PERMIT_TYPE_ID[p], code=c, name=n,
            basis=b, amount=amt, rate_percent=rate,
            collecting_office_id=OFFICE_ID[o], legal_basis=lb, sort_order=k)
    for i, (k, (p, c, n, b, amt, rate, o, lb)) in enumerate(
        ((j, f) for j, f in enumerate(_FEES, 1)), 1)
}
FEES_BY_PERMIT = {}
for f in FEES.values():
    FEES_BY_PERMIT.setdefault(f["permit_type_id"], []).append(f)
for v in FEES_BY_PERMIT.values():
    v.sort(key=lambda f: f["sort_order"])

# (min_gross, max_gross or None, fixed_tax, excess_rate %)
BRACKETS = [
    (0.00,        10000.00,   220.00, 0.0),
    (10000.01,    30000.00,   550.00, 0.0),
    (30000.01,    50000.00,  1100.00, 0.0),
    (50000.01,    75000.00,  1650.00, 0.0),
    (75000.01,   100000.00,  2200.00, 0.0),
    (100000.01,  300000.00,  3300.00, 0.0),
    (300000.01,  500000.00,  5500.00, 0.0),
    (500000.01,  750000.00,  8250.00, 0.0),
    (750000.01, 1000000.00, 11000.00, 0.0),
    (1000000.01, 2000000.00, 13750.00, 0.0),
    (2000000.01, 3000000.00, 16500.00, 0.0),
    (3000000.01, 4000000.00, 22000.00, 0.0),
    (4000000.01, 5000000.00, 27500.00, 0.0),
    (5000000.01, 6500000.00, 33000.00, 0.0),
    (6500000.01, None,       33000.00, 0.5),
]


def business_tax(gross):
    """Graduated local business tax for a declared gross receipts figure."""
    for lo, hi, fixed, rate in BRACKETS:
        if hi is None or gross <= hi:
            return round(fixed + (gross - lo) * rate / 100.0, 2) if rate else fixed
    return BRACKETS[-1][2]
