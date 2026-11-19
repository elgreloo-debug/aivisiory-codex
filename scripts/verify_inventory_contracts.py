#!/usr/bin/env python3
"""Verify the committed inventory structure without implying functional certification."""
import csv
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
SPECS = (
    ("verification/v513/SERVICE_35_DEVELOPMENT_MATRIX_v513.csv", 35, "service_id", "e2e_certified"),
    ("verification/v513/FACTOR_349_STATUS_MATRIX_v513.csv", 349, "factor_id", "end_to_end_certified"),
)

def verify(path: str, count: int, id_field: str, certified_field: str) -> None:
    with (ROOT / path).open(encoding="utf-8-sig", newline="") as source:
        reader = csv.DictReader(source, strict=True)
        fields = reader.fieldnames
        if not fields or len(fields) != len(set(fields)):
            raise ValueError(f"{path}: invalid/duplicate headers")
        for required in (id_field, certified_field, "acceptance_status"):
            if required not in fields:
                raise ValueError(f"{path}: missing {required}")
        rows = list(reader)
    if len(rows) != count:
        raise ValueError(f"{path}: expected {count} rows, got {len(rows)}")
    if any(None in row or any(value is None for value in row.values()) for row in rows):
        raise ValueError(f"{path}: malformed CSV row")
    ids = [row[id_field].strip() for row in rows]
    if any(not item for item in ids) or len(set(ids)) != count:
        raise ValueError(f"{path}: empty or duplicate identifiers")
    certified = sum(row[certified_field].strip().upper() in ("YES", "TRUE", "PASS") for row in rows)
    unverified = sum(row[certified_field].strip().upper() not in ("YES", "TRUE", "PASS", "NO", "FALSE", "NOT_RUN") for row in rows)
    if unverified:
        raise ValueError(f"{path}: unknown certification statuses: {unverified}")
    print(f"PASS inventory structure: {path}: {count} unique IDs; E2E certified={certified}/{count}")

if __name__ == "__main__":
    for spec in SPECS:
        verify(*spec)
