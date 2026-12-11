"""Consolidate the current local receipts against the canonical factor inventory."""

import csv
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
RECEIPTS = ROOT / "verification/local-continuation-2026-12-11"
OUTPUT = ROOT / "verification/current"


def collect(pattern, inventory):
    """Reject duplicate or foreign IDs. Keep the original evidence reference."""
    indexed = {}
    for path in sorted(RECEIPTS.rglob(pattern)):
        with path.open(encoding="utf-8-sig", newline="") as reader:
            for row in csv.DictReader(reader):
                factor_id = row.pop("factor_id")
                if factor_id in indexed or factor_id not in inventory:
                    raise ValueError(f"Unexpected or duplicate factor {factor_id}: {path}")
                indexed[factor_id] = (path.relative_to(ROOT).as_posix(), row)
    return indexed


def write(name, fields, rows):
    with (OUTPUT / name).open("w", encoding="utf-8", newline="") as stream:
        writer = csv.writer(stream, lineterminator="\n")
        writer.writerow(fields)
        writer.writerows(rows)


def main():
    factors = json.loads((ROOT / "config/factors.json").read_text(encoding="utf-8"))
    inventory = {factor["ID"] for factor in factors}
    if len(factors) != 349 or len(inventory) != len(factors):
        raise ValueError("Expected 349 distinct canonical factor IDs")
    sources = collect("source-review*.csv", inventory)
    reports = collect("report-coverage*.csv", inventory)
    if sources.keys() != reports.keys():
        raise ValueError("Source and report receipts cover different local IDs")

    # The P05 pilot has its own acceptance matrix and independent receipts.
    pilot = "docs/FIRST_PILOT_ACCEPTANCE_RU.md"
    source_rows = []
    report_rows = []
    for factor in factors:
        factor_id = factor["ID"]
        key = (factor_id, factor["Category"], factor["Factor"])
        source_ref, source = sources.get(factor_id, ("", {}))
        report_ref, report = reports.get(factor_id, ("", {}))
        state = "BOUNDED_RECEIPT" if source_ref else "UNRECONCILED"
        if factor_id == "P05" and not source_ref:
            state = "BOUNDED_PILOT_SEPARATE"
            source_ref = report_ref = pilot
        source_rows.append((*key, state, source.get("source", ""), source_ref,
                            json.dumps(source, ensure_ascii=False) if source else "",
                            "NOT_ESTABLISHED", "NOT_CERTIFIED"))
        report_rows.append((*key, state, report.get("service", ""), report.get("scenarios", ""),
                            report.get("mysql", ""), report.get("history", ""),
                            report.get("replay", report.get("idempotent_replay", "")),
                            report.get("cabinet", ""), report.get("pdf", ""),
                            report.get("locales", ""), report_ref, "NOT_CERTIFIED"))

    OUTPUT.mkdir(parents=True, exist_ok=True)
    columns = ("factor_id", "category", "factor", "evidence_status")
    write("AIVisiory_Factor_Source_Review_349.csv",
          (*columns, "source", "receipt", "receipt_details_json", "full_oracle_status", "formal_status"),
          source_rows)
    write("AIVisiory_24_4_Report_Coverage_349.csv",
          (*columns, "service", "scenarios", "mysql", "history", "replay", "cabinet", "pdf",
           "locales", "receipt", "formal_status"), report_rows)
    print(json.dumps({"inventory": len(inventory), "paired_bounded_receipts": len(sources),
                      "pilot_separate": int("P05" not in sources),
                      "unreconciled": len(inventory)-len(sources)-int("P05" not in sources),
                      "full_oracles_established_by_this_reconciliation": 0}))


if __name__ == "__main__":
    main()
