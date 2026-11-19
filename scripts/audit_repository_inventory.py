#!/usr/bin/env python3
"""Audit ALL Git-tracked paths at the checked-out commit; never claim remote sync of untracked files."""
import hashlib
import json
import os
from pathlib import Path
import subprocess
from collections import Counter

root = Path(__file__).resolve().parent.parent
result = subprocess.run(["git", "-C", str(root), "ls-files", "-z"], check=True, stdout=subprocess.PIPE).stdout
paths = [os.fsdecode(x) for x in result.split(b"\0") if x]
if not paths or len(paths) != len(set(paths)):
    raise SystemExit("FAIL: no tracked files or duplicate paths")
required = [
    "AGENTS.md", "README.md", "config/services.json",
    "scripts/run_autonomous_contracts.sh",
    "scripts/verify_inventory_contracts.py",
    "src/LocalAnalysis/WorkspaceText.php",
    "src/ServiceWorkbench/NativeImport.php",
    "src/ServiceWorkbench/CsvDataset.php",
    "verification/v513/SERVICE_35_DEVELOPMENT_MATRIX_v513.csv",
    "verification/v513/FACTOR_349_STATUS_MATRIX_v513.csv",
    ".github/workflows/autonomous-contracts.yml",
]
missing = [p for p in required if p not in paths]
if missing:
    raise SystemExit("FAIL: missing critical tracked paths: " + ", ".join(missing))
folders = Counter()
extensions = Counter()
entries = []
for name in paths:
    file = root / name
    if not file.is_file() or file.is_symlink():
        raise SystemExit("FAIL: tracked file missing or symlink: " + name)
    digest = hashlib.sha256(file.read_bytes()).hexdigest()
    entries.append({"path": name, "sha256": digest, "bytes": file.stat().st_size})
    folders[name.split("/")[0] if "/" in name else "(root)"] += 1
    extensions[file.suffix.lower() or "(none)"] += 1
commit = subprocess.run(["git", "-C", str(root), "rev-parse", "HEAD"], check=True, capture_output=True, text=True).stdout.strip()
status = subprocess.run(["git", "-C", str(root), "status", "--porcelain", "--untracked-files=normal"], check=True, capture_output=True, text=True).stdout
if status.strip():
    raise SystemExit("FAIL: checkout contains modified or untracked files")
out = {"commit": commit, "tracked_files": len(entries), "top_level_folders": dict(sorted(folders.items())),
       "extensions": dict(sorted(extensions.items())), "files": entries,
       "scope": "all Git-tracked paths at checked-out commit; no comparison with external local files"}
target = root / "repository-inventory-audit.json"
target.write_text(json.dumps(out, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
print(f"PASS repository inventory: {len(entries)} tracked files; {len(folders)} top-level groups; commit={commit}")
for folder, count in sorted(folders.items()):
    print(f"  {folder}: {count}")
print("NOTE: untracked files outside this checkout cannot be verified")
