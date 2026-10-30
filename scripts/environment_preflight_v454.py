#!/usr/bin/env python3
"""Read-only startup probe. Never starts a database, changes schemas, or uses credentials."""
from __future__ import annotations
import csv, hashlib, json, re, shutil, socket, subprocess, sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / "verification/v454"
SOURCE = ROOT / "docs/PAGE_ANALYSIS_REQUIREMENTS_SOURCE.txt"

def probe(command: list[str], timeout: int = 8) -> dict:
    try:
        p = subprocess.run(command, capture_output=True, text=True, timeout=timeout)
        return {"status": "PASS" if p.returncode == 0 else "FAIL", "exit_code": p.returncode,
                "stdout": p.stdout[:1200], "stderr": p.stderr[:500]}
    except FileNotFoundError:
        return {"status": "BLOCKED", "reason": "EXECUTABLE_NOT_FOUND"}
    except subprocess.TimeoutExpired:
        return {"status": "BLOCKED", "reason": "PROBE_TIMEOUT"}

def main() -> int:
    migrations = sorted((ROOT / "sql").glob("[0-9][0-9][0-9]_*.sql"))
    versions = [int(p.name[:3]) for p in migrations]
    dups = sorted({x for x in versions if versions.count(x) > 1})
    gaps = sorted(set(range(min(versions), max(versions) + 1)) - set(versions)) if versions else []
    expected = "e4b9b25fc3a2ded36ef3e25797e67e46241d4ce96253c232c0343f7d34e858dc"
    compliance = (ROOT / "docs/MANDATORY_PROMPT_COMPLIANCE.md").read_text(encoding="utf-8")
    factor_file = ROOT / "verification/v453/FACTOR_349_STATUS_MATRIX.csv"
    service_file = ROOT / "verification/v453/SERVICE_35_COVERAGE_MATRIX.csv"
    with factor_file.open(encoding="utf-8-sig", newline="") as f: factors = list(csv.DictReader(f))
    with service_file.open(encoding="utf-8-sig", newline="") as f: services = list(csv.DictReader(f))
    php = shutil.which("php")
    if php:
        version = probe([php, "-v"])
        modules = probe([php, "-m"])
        module_text = modules.get("stdout", "").lower().splitlines()
        extensions = {x: (x.lower() in module_text) for x in ("dom", "mbstring", "pdo_mysql")}
        version["extensions"] = extensions
        if not all(extensions.values()): version["status"] = "BLOCKED"
        php_status = version
    else:
        php_status = {"status": "BLOCKED", "reason": "PHP_NOT_IN_PATH"}
    def binary(name: str, args: list[str]) -> dict:
        path = shutil.which(name)
        return probe([path, *args]) if path else {"status": "BLOCKED", "reason": "EXECUTABLE_NOT_FOUND"}
    port_open = False
    try:
        with socket.create_connection(("127.0.0.1", 3306), timeout=0.3): port_open = True
    except OSError: pass
    report = {
        "version": "v454", "probe_mode": "READ_ONLY", "production_ready": False,
        "runtime": {"python": sys.version.split()[0], "php": php_status,
                    "mysql_client": binary("mysql", ["--version"]),
                    "mariadb_client": binary("mariadb", ["--version"]),
                    "apache": binary("apache2", ["-v"]),
                    "database_loopback_3306_accepting": port_open,
                    "chrome": binary("google-chrome", ["--version"]),
                    "chromium": binary("chromium", ["--version"])},
        "source_prompt": {"sha256": hashlib.sha256(SOURCE.read_bytes()).hexdigest(),
                          "expected_sha256": expected,
                          "matches_compliance_document": expected in compliance},
        "migrations_static": {"count": len(migrations), "duplicates": dups,
                              "gaps": gaps, "files": [p.name for p in migrations]},
        "acceptance_matrices": {"factors": len(factors),
                                "unique_factor_ids": len({r.get("factor_id", "") for r in factors}),
                                "certified_factor_rows": sum(r.get("certified_e2e", "").lower() == "true" for r in factors),
                                "services": len(services),
                                "unique_service_ids": len({r.get("service_id", r.get("service", "")) for r in services})},
        "scope_limit": "This probe does not apply migrations, connect to a database, or replace integration/browser tests."
    }
    OUT.mkdir(parents=True, exist_ok=True)
    (OUT / "environment_recheck.json").write_text(json.dumps(report, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    print(json.dumps(report, ensure_ascii=False, indent=2))
    return 1 if dups or len(factors) != 349 or len(services) != 35 or report["source_prompt"]["sha256"] != expected else 0

if __name__ == "__main__": raise SystemExit(main())
