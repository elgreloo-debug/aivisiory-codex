#!/usr/bin/env python3
"""Fail-closed, read-only readiness matrix integrity gate (not certification)."""
import csv
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
V = ROOT / "verification" / "v520"

def read_matrix(path, key, expected):
    with path.open(encoding="utf-8-sig", newline="") as handle:
        reader = csv.DictReader(handle)
        if not reader.fieldnames or key not in reader.fieldnames:
            raise AssertionError(f"{path.name}: missing {key}")
        rows = list(reader)
    values = [row[key].strip() for row in rows]
    assert len(rows) == expected, f"{path.name}: {len(rows)} != {expected}"
    assert all(values), f"{path.name}: blank identifiers"
    assert len(set(values)) == expected, f"{path.name}: duplicate identifiers"
    return rows

def main():
    services = read_matrix(V / "SERVICE_35_DEVELOPMENT_MATRIX_v520.csv", "service_id", 35)
    factors = read_matrix(V / "FACTOR_349_STATUS_MATRIX_v520.csv", "factor_id", 349)
    canonical_services = {row["id"] for row in json.loads((ROOT / "config/services.json").read_text())}
    canonical_factors = {row["ID"] for row in json.loads((ROOT / "config/factors.json").read_text())}
    assert {row["service_id"] for row in services} == canonical_services, "service IDs differ from registry"
    assert {row["factor_id"] for row in factors} == canonical_factors, "factor IDs differ from registry"
    for row in services:
        assert row.get("remaining_work", "").strip(), f"service {row['service_id']} has no remaining-work disclosure"
        assert row.get("evidence", "").strip(), f"service {row['service_id']} lacks evidence pointer"
    for row in factors:
        assert row.get("remaining_work", "").strip(), f"factor {row['factor_id']} lacks remaining-work disclosure"
    svc_cert = [r["service_id"] for r in services if r.get("v520_certified", "").strip().upper() in {"YES", "TRUE", "PASS", "CERTIFIED"}]
    fac_cert = [r["factor_id"] for r in factors if r.get("end_to_end_certified", "").strip().upper() in {"YES", "TRUE", "PASS", "CERTIFIED"}]
    # A positive claim requires evidence; this gate does not independently certify it.
    for row in services:
        if row["service_id"] in svc_cert:
            assert row.get("v520_evidence", "").strip(), "certified service missing evidence"
    for row in factors:
        if row["factor_id"] in fac_cert:
            assert row.get("evidence_id", "").strip(), "certified factor missing evidence ID""
    print(json.dumps({"gate":"READINESS_MATRIX_INTEGRITY_NOT_CERTIFICATION",
        "service_rows":len(services),"factor_rows":len(factors),
        "certified_services":len(svc_cert),"certified_factors":len(fac_cert),
        "result":"PASS","limitations":"No algorithms, providers, or end-to-end workflows executed"},ensure_ascii=False))

if __name__ == "__main__":
    main()
