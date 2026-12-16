#!/usr/bin/env python3
"""Read-only native startup probe. Never starts services or authenticates to a database."""
from __future__ import annotations
import argparse
import csv
import hashlib
import json
import re
import shutil
import socket
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
EXPECTED = "e4b9b25fc3a2ded36ef3e25797e67e46241d4ce96253c232c0343f7d34e858dc"
# Mirrors scripts/runtime_preflight_v154.php; PHP 8.2+ is the local test baseline.
REQUIRED_PHP = ("dom", "mbstring", "curl", "pdo_mysql", "openssl", "json", "libxml")
MIN_DISK = 3 * 1024**3


def probe(command: list[str], timeout: int = 8) -> dict:
    try:
        p = subprocess.run(command, capture_output=True, text=True, errors="replace", timeout=timeout)
        # Do not copy subprocess errors, configuration or arbitrary process output into a receipt.
        return {"status": "PASS" if p.returncode == 0 else "FAIL", "exit_code": p.returncode,
                "stdout": p.stdout[:4000]}
    except FileNotFoundError:
        return {"status": "BLOCKED", "reason": "EXECUTABLE_NOT_FOUND"}
    except subprocess.TimeoutExpired:
        return {"status": "BLOCKED", "reason": "PROBE_TIMEOUT"}
    except OSError:
        return {"status": "BLOCKED", "reason": "EXECUTABLE_UNAVAILABLE"}


def runtime_report(root: Path = ROOT) -> dict:
    def binary(name: str, args: list[str], pattern: str = "", reject: str = "") -> dict:
        path = shutil.which(name)
        result = probe([path, *args]) if path else {"status": "BLOCKED", "reason": "EXECUTABLE_NOT_FOUND"}
        raw = result.pop("stdout", "")
        if result["status"] == "PASS" and reject and reject.lower() in raw.lower():
            result.update(status="BLOCKED", reason="UNSUPPORTED_VENDOR")
        if result["status"] == "PASS" and pattern:
            match = re.search(pattern, raw, re.I)
            if not match:
                result.update(status="BLOCKED", reason="UNRECOGNIZED_VERSION")
            else:
                result["version"] = match.group(0)
        return result

    php = shutil.which("php")
    extensions = {x: False for x in REQUIRED_PHP}
    if php:
        version = probe([php, "-v"])
        modules = probe([php, "-m"])
        version_text = version.pop("stdout", "")
        module_text = modules.pop("stdout", "").lower().splitlines()
        extensions = {x: modules["status"] == "PASS" and x in {v.strip() for v in module_text}
                      for x in REQUIRED_PHP}
        match = re.search(r"\bPHP (\d+)\.(\d+)\.\d+", version_text)
        supported = bool(match and int(match[1]) == 8 and int(match[2]) >= 2)
        if match:
            version["version"] = match.group(0)
        if version["status"] != "PASS" or not supported or not all(extensions.values()):
            version.update(status="BLOCKED", reason="PHP_VERSION_OR_EXTENSIONS")
        php_status = version
    else:
        php_status = {"status": "BLOCKED", "reason": "PHP_NOT_IN_PATH"}
    php_status["extensions"] = extensions
    mysql = binary("mysql", ["--version"], r"\bmysql\s+Ver\s+[\d.]+", reject="MariaDB")
    apache = binary("apache2", ["-v"], r"Apache/[\d.]+")
    chrome = binary("google-chrome", ["--version"], r"Google Chrome [\d.]+")
    chromium = binary("chromium", ["--version"], r"Chromium [\d.]+")
    port_open = False
    try:
        with socket.create_connection(("127.0.0.1", 3306), timeout=0.3):
            port_open = True
    except OSError:
        pass
    try:
        free = shutil.disk_usage(root).free
    except OSError:
        free = None
    blockers = [name for name, ok in (
        ("php8_extensions", php_status["status"] == "PASS"),
        ("mysql_client", mysql["status"] == "PASS"),
        ("apache", apache["status"] == "PASS"),
        ("chromium_or_chrome", chrome["status"] == "PASS" or chromium["status"] == "PASS"),
        ("mysql_loopback_port", port_open),
        ("disk_3gib", free is not None and free >= MIN_DISK),
    ) if not ok]
    return {"python": sys.version.split()[0], "php": php_status, "mysql_client": mysql,
            "apache": apache, "chrome": chrome, "chromium": chromium,
            "database_loopback_3306_accepting": port_open, "free_bytes": free,
            "minimum_free_bytes": MIN_DISK, "blockers": blockers,
            "decision": "NATIVE_PREREQUISITES_BLOCKED" if blockers else "NATIVE_PREREQUISITES_PRESENT"}


def static_report(root: Path = ROOT) -> dict:
    migrations = sorted((root / "sql").glob("[0-9][0-9][0-9]_*.sql"))
    versions = [int(p.name[:3]) for p in migrations]
    dups = sorted({x for x in versions if versions.count(x) > 1})
    gaps = sorted(set(range(min(versions), max(versions) + 1)) - set(versions)) if versions else []
    compliance = (root / "docs/MANDATORY_PROMPT_COMPLIANCE.md").read_text(encoding="utf-8")
    with (root / "verification/v453/FACTOR_349_STATUS_MATRIX.csv").open(encoding="utf-8-sig", newline="") as f:
        factors = list(csv.DictReader(f))
    with (root / "verification/v453/SERVICE_35_COVERAGE_MATRIX.csv").open(encoding="utf-8-sig", newline="") as f:
        services = list(csv.DictReader(f))
    actual = hashlib.sha256((root / "docs/PAGE_ANALYSIS_REQUIREMENTS_SOURCE.txt").read_bytes()).hexdigest()
    factor_ids = {r.get("factor_id", "") for r in factors}
    service_ids = {r.get("service_id", r.get("service", "")) for r in services}
    errors = []
    if not versions or dups: errors.append("MIGRATION_INVENTORY_INVALID")
    if actual != EXPECTED or EXPECTED not in compliance: errors.append("SOURCE_PROMPT_MISMATCH")
    if len(factors) != 349 or len(factor_ids) != 349 or any(not isinstance(x,str) or not x.strip() for x in factor_ids): errors.append("FACTOR_INVENTORY_INVALID")
    if len(services) != 35 or len(service_ids) != 35 or any(not isinstance(x,str) or not x.strip() for x in service_ids): errors.append("SERVICE_INVENTORY_INVALID")
    return {"source_prompt": {"sha256": actual, "expected_sha256": EXPECTED,
                              "matches_compliance_document": EXPECTED in compliance},
            "migrations_static": {"count": len(migrations), "duplicates": dups,
                                  "gaps": gaps, "files": [p.name for p in migrations]},
            "acceptance_matrices": {"factors": len(factors), "unique_factor_ids": len(factor_ids),
                                    "certified_factor_rows": sum((r.get("certified_e2e") or "").lower() == "true" for r in factors),
                                    "services": len(services), "unique_service_ids": len(service_ids)},
            "static_errors": errors}


def main(argv=None) -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--runtime-only", action="store_true", help="Probe native prerequisites without historical matrix files.")
    parser.add_argument("--output", type=Path, help="Optional new receipt file; refuses overwrite.")
    args = parser.parse_args(argv)
    runtime = runtime_report(ROOT)
    report = {"version": "v454-native-gate-20261216", "probe_mode": "READ_ONLY",
              "production_ready": False, "runtime": runtime,
              "scope_limit": "Native host only; TCP does not authenticate or identify a database. No migrations, DB login, browser UI, or acceptance tests."}
    if not args.runtime_only:
        try:
            report.update(static_report(ROOT))
        except (OSError, UnicodeError, csv.Error):
            report["static_errors"] = ["STATIC_INPUTS_UNAVAILABLE"]
    else:
        report["static_check"] = "SKIPPED_RUNTIME_ONLY"
    payload = json.dumps(report, ensure_ascii=False, indent=2) + "\n"
    print(payload, end="")
    if args.output:
        try:
            with args.output.open("x", encoding="utf-8") as f: f.write(payload)
        except OSError:
            print("RECEIPT_NOT_WRITTEN", file=sys.stderr)
            return 1
    return 1 if report.get("static_errors") else 2 if runtime["blockers"] else 0


if __name__ == "__main__":
    raise SystemExit(main())
