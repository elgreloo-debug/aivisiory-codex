#!/usr/bin/env python3
"""Build a conservative source-literal index; this is not an implementation certificate."""
import csv, json, re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / "verification/v504/FACTOR_CODE_LITERAL_INDEX_v504.csv"
factors = json.loads((ROOT / "config/factors.json").read_text(encoding="utf-8-sig"))
files = sorted((ROOT / "src").rglob("*.php"))
rows = []
for factor in factors:
    factor_id = factor.get("ID", "")
    hits = []
    token = re.compile(r"(?<![A-Z0-9])" + re.escape(factor_id) + r"(?![A-Z0-9])")
    for path in files:
        try:
            body = path.read_text(encoding="utf-8")
        except UnicodeDecodeError:
            continue
        if token.search(body):
            hits.append(path.relative_to(ROOT).as_posix())
    rows.append({
        "factor_id": factor_id,
        "category": factor.get("Category", ""),
        "factor": factor.get("Factor", ""),
        "literal_source_files": ";".join(hits),
        "literal_source_file_count": len(hits),
        "static_status": "LITERAL_REFERENCE_FOUND_NOT_SEMANTICALLY_RECONCILED" if hits else "NO_LITERAL_ID_REFERENCE_FOUND",
        "e2e_status": "NOT_RUN",
        "limitation": "A source literal is only a navigation aid; it does not prove a factor-specific algorithm, correct evidence, persistence, ACL, UI or recheck.",
    })
OUT.parent.mkdir(parents=True, exist_ok=True)
with OUT.open("w", newline="", encoding="utf-8-sig") as f:
    writer = csv.DictWriter(f, fieldnames=list(rows[0]), extrasaction="ignore")
    writer.writeheader()
    writer.writerows(rows)
print(f"wrote {len(rows)} source-literal rows: {OUT.relative_to(ROOT)}")
