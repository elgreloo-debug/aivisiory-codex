"""Replay the offline PHP checks and reject stale UI evidence. No browser rerun here."""
from pathlib import Path
import hashlib
import json
import subprocess

import catalog_saved_evidence as catalog

ROOT = Path(__file__).resolve().parents[1]
PROOF = ROOT / "verification/research-offline-local/review-67e5b92a.json"
TESTS = """client_research research_scope research_sandbox dataforseo_connection
serp_fixture_scope advice_evidence groq_contract_v134 groq_contract_hardening_v146 research_insights research_discovery""".split()
FLAGS = ("-d display_errors=stderr -d allow_url_fopen=0 "
         "-d disable_functions=curl_exec,curl_multi_exec,fsockopen,pfsockopen,stream_socket_client "
         "-d zend.assertions=1 -d assert.exception=1")


def check(condition, message):
    if not condition:
        raise SystemExit(message)


def required_sources():
    required = {str(p.relative_to(ROOT)) for p in (ROOT / "src/Research").glob("*.php")}
    required.update(f"tests/{name}.php" for name in TESTS)
    required.update(["tests/browser_discovery.cjs", "tests/browser_local_research.cjs", "tests/integration/research_csv.py",
                     "tests/browser_audit_quality.cjs", "tests/browser_project_audit.cjs",
                     "public/assets/css/analysis-workspace.css", "public/assets/css/approved-workspace-v813.css",
                     "src/ServiceWorkbench/AttributedCount.php", "config/research_services.json",
                     "public/assets/js/report-csv.js", "public/assets/js/project-audit.js",
                     "public/assets/js/research.js", "public/assets/css/research.css",
                     "public/assets/css/project-audit.css", "src/Platform/DataForSeoAdapter.php",
                     "src/AI/GroqIntegrationContract.php"])
    required.update(["config/routes.json", "tests/integration/customer_routes.php", "tests/integration/project_switch.py", "tests/integration/history_links.php",
                     "tests/integration/customer_routes.py", "public/analysis_workspace.php", "public/project_route.php"])
    required.update(["tests/integration/replay_research.py", "tests/research_offline_gate.py",
                     "tests/research_evidence_mutations.py"])
    required.update(["public/assets/css/large-datasets.css", "src/DataLifecycle/View.php",
                     "public/large_datasets.php"])
    required.update(["tests/integration/catalog_saved.py", "tests/integration/catalog_saved.php",
                     "tests/fixtures/service_inputs_v276.json", "config/services.json",
                     "src/ServiceWorkbench/Catalog.php", "src/ServiceWorkbench/Text.php",
                     "src/ServiceWorkbench/View.php", "src/ServiceWorkbench/Store.php",
                     "src/ServiceWorkbench/Csv.php", "src/ServiceWorkbench/Pdf.php",
                     "public/api/local_reports.php", "tests/support/LargeDatasetFixture.php"])
    required.add("tests/integration/catalog_revocation.py")
    required.update(["src/Security.php", "src/Db.php", "tests/integration/local_browser_fixture.py",
                     "scripts/assert_disposable_mysql_v228.php"])
    required.update(catalog.SOURCES)
    required.update(["tests/catalog_saved_evidence.py", str(catalog.PROOF.relative_to(ROOT)),
                     "scripts/local_ci.php", "scripts/disposable_mysql.php", "scripts/dev_router.php",
                     "tests/integration/cabinet_keyboard.py", "public/assets/css/vision.css", "public/assets/css/grid.css"])
    required.update("""
        public/account_security.php public/ai_demo.php public/assets/css/cabinet.css
        public/assets/css/study.css public/assets/js/cabinet.js public/assets/js/study.js
        public/batch_imports.php public/local_page_workspace.php public/notifications.php
        public/seo_action_workspace.php public/seo_reports.php public/settings.php public/support.php
        scripts/research_geo.php sql/066_research_history.sql src/Account/AccountPage.php
        src/Dashboard/DashboardView.php src/Dashboard/ProjectArchiveView.php
        src/Dashboard/ProjectComparisonView.php src/Dashboard/ProjectHistoryView.php
        src/Finance/WalletPage.php src/Google/ReportScreen.php src/Navigation/ClientRail.php
        src/Platform/DataForSeoConnection.php tests/integration/customer_path.cjs
        tests/integration/research_history.php tests/integration/research_history_ui.py tests/study.php
    """.split())
    return required


def verify(review):
    check(type(review["external_calls"]) is int and review["external_calls"] == 0 and review["production_verified"] is False, "Incorrect scope")
    check(review["tests"] == TESTS and review["php_flags"] == FLAGS, "PHP coverage changed")
    sources = review["sources"]
    required = required_sources()
    check(review["catalog_revocation"] == [
        "PASS 35 services RU UK EN, 420 private links, 840 peer or project refusals, 420 revoked links, second project preserved",
        "PASS 12 project URL reads before and after revocation, search and remaining member preserved",
        "PASS audit and 49 demo routes before and after revocation, second project and remaining member preserved",
        "PASS 420 unauthenticated requests without data, localized sign-in and authorized reopening",
    ], "Incomplete project revocation checks")
    check(required == sources.keys(), f"Changed inputs: {sorted(required ^ sources.keys())}")
    for file, digest in sources.items():
        path = (ROOT / file).resolve()
        check(ROOT in path.parents and path.is_file(), f"Unexpected path: {file}")
        check(hashlib.sha256(path.read_bytes()).hexdigest() == digest, f"Stale evidence: {file}")
    saved = json.loads(catalog.PROOF.read_text(encoding="utf-8"))
    catalog.validate(saved)
    check(review["saved_catalog"] == saved["saved_catalog"], "Different saved catalog")
    offline = review["offline_forms"]
    check(offline["engines"] == ["chromium", "webkit", "firefox"]
          and offline["locales"] == ["ru", "uk", "en"]
          and offline["filter_submissions"] == 18 and offline["project_submissions"] == 9,
          "Offline coverage changed")
    views = review["local_search"]
    check(views["services"] == list(range(44, 93)), "Incomplete catalog")
    for engine in ("chromium", "webkit", "firefox"):
        rows = views["browser_" + engine]
        check(rows == [
            f"PASS 49 services, 140 views, 320/1280 px, overflow, focus and axe WCAG 2.1 A/AA {lang}"
            for lang in ("ru", "uk", "en")], engine)
        check(review["discovery"][engine] == [
            f"PASS {engine} {lang} {service}" for lang in ("ru", "uk", "en") for service in ("50", "73")
        ], f"Incomplete discovery: {engine}")
        switch = review["project_switch"][engine]
        expected = []
        for lang in ("ru", "ua", "en"):
            expected.extend([
                f"PASS dashboard cancel, selected domain, offline, filters, focus {engine} {lang}",
                f"PASS project switch, axe, cancel, draft, audit, 98 links, old report and peer refusal {engine} {lang}",
            ])
        check(switch == expected + [f"PASS revoked project blocked, second project available {engine}"],
              f"Project selection or membership check missing: {engine}")
        for mode in ("NO", "YES"):
            check(review["customer_routes"][engine][mode] == [
                f"PASS {engine} {mode} {lang} 29 customer routes, guest denial, accessibility and private report links"
                for lang in ("en", "ru", "ua")
            ], f"Missing customer routes: {engine} {mode}")
    for label in ("Chromium", "Firefox", "WebKit"):
        for key, prefix in (
            ("browser", "PASS project audit GA4 attribution, guidance, coverage, zero, missing, "
                        "invalid, reset, delayed reads, timeout and CSV"),
            ("audit_template", "PASS audit template, demo, import, error, reset, 320/1280, axe WCAG 2.1 A/AA"),
            ("audit_guest", "PASS audit template, demo, import, error, reset, 320/1280, axe WCAG 2.1 A/AA"),
        ):
            suffix = {"audit_template": " MySQL", "audit_guest": " offline"}.get(key, "")
            check(review[key][label] == [f"{prefix} {label.lower()} {lang}{suffix}" for lang in ("ru", "uk", "en")],
                  f"{key} {label}")
    expected = []
    for lang in ("ru", "ua", "en"):
        expected.extend([
            f"PASS audit CSV, JSON isolation, domain refusal and reset {lang}",
            f"PASS 4 scoped answers, 8 refusals and 5 unsaved filters {lang}",
            f"PASS selected query and evidence navigation {lang}",
            f"PASS 49 keyboard tables {lang} horizontal scroll 28",
            f"PASS 49 CSV exports {lang}",
            f"PASS 49 pending notices, undo and keyboard focus {lang}",
        ])
    check(review["csv"] == expected, "Incomplete or changed integration evidence")


if __name__ == "__main__":
    record = json.loads(PROOF.read_text(encoding="utf-8"))
    verify(record)
    actual = []
    for name in TESTS:
        result = subprocess.run(["php", *FLAGS.split(), f"tests/{name}.php"], cwd=ROOT,
                                check=True, stdout=subprocess.PIPE, text=True, timeout=90)
        actual.extend(result.stdout.splitlines())
    check(actual == record["results"], "PHP results differ from reviewed run")
    print(f"PASS {len(TESTS)} PHP suites replayed, browser and CSV evidence checked against source hashes")
