"""Extract the Caraga (Region XIII) slice of the PSGC into one flat CSV.

Source : jgngo/psgc-data (MIT), derived from PSA PSGC Publication DEC2017.
Upgrade: drop a newer PSA release into reference/psgc-upstream/ and re-run.

Joins are done on the PSGC code itself, not on the upstream surrogate ids:
  region   RR0000000
  province RRPP00000
  city/mun RRPPMM000
  barangay RRPPMMBBB
The upstream muncity.province_id column is unreliable for this region (every
Caraga row carries the region id instead of the province id), so code prefixes
are the only trustworthy join key.
"""
import csv, os, sys

HERE = os.path.dirname(os.path.abspath(__file__))
UP = os.path.join(HERE, "reference", "psgc-upstream")
OUT = os.path.join(HERE, "reference", "psgc_caraga_barangays.csv")

REGION_NAME_MATCH = "caraga"
SRC_ENCODING = "cp1252"   # upstream CSVs are Windows-1252; output is UTF-8


def rows(name):
    with open(os.path.join(UP, name), newline="", encoding=SRC_ENCODING) as fh:
        for r in csv.DictReader(fh):
            yield {k.strip(): (v or "").strip()
                   for k, v in r.items() if k and k.strip()}


def main():
    region = next((r for r in rows("region.csv")
                   if REGION_NAME_MATCH in r["description"].lower()), None)
    if not region:
        sys.exit("Caraga not found in region.csv")
    rr = region["code"][:2]

    # The PSGC lists highly urbanised cities at province level (Butuan City,
    # 160202000). Key true provinces by their 4-digit prefix and HUCs by their
    # 6-digit one, so an HUC is not mistaken for the province around it.
    provinces, hucs = {}, {}
    for p in rows("province.csv"):
        if not p["code"].startswith(rr):
            continue
        (provinces if p["code"][4:6] == "00" else hucs)[
            p["code"][:4] if p["code"][4:6] == "00" else p["code"][:6]
        ] = p

    muncities = {m["code"][:6]: m
                 for m in rows("muncity.csv") if m["code"].startswith(rr)}

    missing = sorted(k for k in muncities
                     if k not in hucs and k[:4] not in provinces)
    if missing:
        sys.exit(f"city/municipality codes with no parent province: {missing}")


    def parent(code):
        """Province-level row for a city/municipality code, HUCs included."""
        p = hucs.get(code[:6]) or provinces[code[:4]]
        return p["code"], p["description"]

    n = 0
    with open(OUT, "w", newline="", encoding="utf-8") as fh:
        w = csv.writer(fh)
        w.writerow(["psgc_brgy_code", "barangay", "psgc_muncity_code",
                    "city_municipality", "legislative_district",
                    "psgc_province_code", "province", "psgc_region_code", "region"])
        for b in rows("barangay.csv"):
            code = b["code"]
            if not code.startswith(rr):
                continue
            m = muncities.get(code[:6])
            if not m:
                sys.exit(f"barangay {code} has no parent city/municipality")
            prov_code, prov_name = parent(code)
            w.writerow([code, b["description"], m["code"], m["description"],
                        m.get("district", ""), prov_code, prov_name,
                        region["code"], region["description"]])
            n += 1

    print(f"region        : {region['description']} ({region['code']})")
    print(f"provinces     : {len(provinces)} (+{len(hucs)} HUC listed at province level)")
    print(f"cities/munis  : {len(muncities)}")
    print(f"barangays     : {n}")
    print(f"written       : {OUT}")


if __name__ == "__main__":
    main()
