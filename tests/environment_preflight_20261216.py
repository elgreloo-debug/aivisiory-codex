"""Runtime diagnostics: subprocess/socket/disk doubles; no service startup or DB login."""
import contextlib
import hashlib
import importlib.util
import io
import json
from pathlib import Path
import subprocess
import tempfile
import unittest
from unittest.mock import patch, MagicMock

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location("gate", ROOT/"scripts/environment_preflight_v454.py")
gate = importlib.util.module_from_spec(spec)
spec.loader.exec_module(gate)


class EnvironmentTest(unittest.TestCase):
    def scenario(self, *, php="PHP 8.3.2 (cli)", modules=None, mysql="mysql  Ver 8.4.1", chromium="Chromium 131.0.1",
                 missing=(), failures=(), port=True, free=gate.MIN_DISK):
        if modules is None: modules = "\n".join(gate.REQUIRED_PHP)
        values = {"php":php, "modules":modules, "mysql":mysql, "apache2":"Server version: Apache/2.4.58",
                  "chromium":chromium, "google-chrome":"Google Chrome 131.0.1"}
        def which(name): return None if name in missing else name
        def probe(command):
            label="modules" if command == ["php", "-m"] else command[0]
            if label in failures: return {"status":"FAIL","exit_code":127,"stdout":values[label]}
            return {"status":"PASS","exit_code":0,"stdout":values[label]}
        with patch.object(gate.shutil,"which",side_effect=which), patch.object(gate,"probe",side_effect=probe), \
             patch.object(gate.socket,"create_connection",side_effect=None if port else OSError(),return_value=MagicMock()), \
             patch.object(gate.shutil,"disk_usage",return_value=MagicMock(free=free)):
            return gate.runtime_report(ROOT)

    def test_ready_is_only_prerequisites(self):
        r=self.scenario();self.assertEqual(r["blockers"],[]);self.assertEqual(r["decision"],"NATIVE_PREREQUISITES_PRESENT")
    def test_no_php(self): self.assertIn("php8_extensions",self.scenario(missing=["php"])["blockers"])
    def test_php_version(self):
        for version in ["PHP 7.4.0","PHP 8.1.9","PHP 9.0.0","unknown"]:
            with self.subTest(version=version): self.assertIn("php8_extensions",self.scenario(php=version)["blockers"])
    def test_module_missing(self):
        for ext in gate.REQUIRED_PHP:
            with self.subTest(ext=ext):
                self.assertIn("php8_extensions",self.scenario(modules="\n".join(x for x in gate.REQUIRED_PHP if x!=ext))["blockers"])
    def test_failed_commands_with_valid_stdout(self):
        for name in ["php","modules","mysql","apache2","chromium"]:
            with self.subTest(name=name):
                self.assertTrue(self.scenario(failures=[name],missing=["google-chrome"])["blockers"])
    def test_mariadb_vendor(self):
        self.assertIn("mysql_client",self.scenario(mysql="mysql Ver 15.1 Distrib 10.11-MariaDB")["blockers"])
    def test_wrapper_version_is_not_actual_browser(self):
        self.assertIn("chromium_or_chrome",self.scenario(chromium="browser wrapper",missing=["google-chrome"])["blockers"])
    def test_one_browser_sufficient(self):
        self.assertNotIn("chromium_or_chrome",self.scenario(missing=["chromium"])["blockers"])
    def test_closed_port(self): self.assertIn("mysql_loopback_port",self.scenario(port=False)["blockers"])
    def test_disk_boundary(self): self.assertIn("disk_3gib",self.scenario(free=gate.MIN_DISK-1)["blockers"])
    def test_exit_codes_and_no_overwrite(self):
        with tempfile.TemporaryDirectory() as tmp:
            f=Path(tmp)/"receipt.json"
            f.write_text("historical")
            with patch.object(gate,"runtime_report",return_value={"blockers":["php8_extensions"]}), contextlib.redirect_stdout(io.StringIO()),contextlib.redirect_stderr(io.StringIO()):
                self.assertEqual(gate.main(["--runtime-only"]),2)
                self.assertEqual(gate.main(["--runtime-only","--output",str(f)]),1)
                self.assertEqual(f.read_text(),"historical")
                f.unlink()
                self.assertEqual(gate.main(["--runtime-only","--output",str(f)]),2)
                receipt=json.loads(f.read_text());self.assertFalse(receipt["production_ready"])
                self.assertEqual(receipt["static_check"],"SKIPPED_RUNTIME_ONLY")
            with patch.object(gate,"runtime_report",return_value={"blockers":[]}),contextlib.redirect_stdout(io.StringIO()):
                self.assertEqual(gate.main(["--runtime-only"]),0)
            with patch.object(gate,"runtime_report",return_value={"blockers":[]}),patch.object(gate,"static_report",side_effect=FileNotFoundError()),contextlib.redirect_stdout(io.StringIO()):
                self.assertEqual(gate.main([]),1)
    def test_static_inventory_rejects_duplicates_and_missing_compliance(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp)
            (root/"docs").mkdir();(root/"sql").mkdir();(root/"verification/v453").mkdir(parents=True)
            (root/"sql/001_initial.sql").touch()
            source=b"fixture only";expected=hashlib.sha256(source).hexdigest()
            (root/"docs/PAGE_ANALYSIS_REQUIREMENTS_SOURCE.txt").write_bytes(source)
            compliance=root/"docs/MANDATORY_PROMPT_COMPLIANCE.md";compliance.write_text(expected)
            matrix=root/"verification/v453/FACTOR_349_STATUS_MATRIX.csv"
            matrix.write_text("factor_id,certified_e2e\n"+"".join(f"F{i},false\n" for i in range(349)))
            (root/"verification/v453/SERVICE_35_COVERAGE_MATRIX.csv").write_text("service_id\n"+"".join(f"S{i}\n" for i in range(35)))
            with patch.object(gate,"EXPECTED",expected):
                self.assertEqual(gate.static_report(root)["static_errors"],[])
                matrix.write_text("factor_id,certified_e2e\n"+"F,false\n"*349)
                self.assertIn("FACTOR_INVENTORY_INVALID",gate.static_report(root)["static_errors"])
                compliance.write_text("missing")
                self.assertIn("SOURCE_PROMPT_MISMATCH",gate.static_report(root)["static_errors"])
                (root/"sql/001_initial.sql").unlink()
                self.assertIn("MIGRATION_INVENTORY_INVALID",gate.static_report(root)["static_errors"])
    def test_probe_unavailable_or_timeout(self):
        for error in [FileNotFoundError(),PermissionError(),subprocess.TimeoutExpired("php",8)]:
            with self.subTest(error=error),patch.object(gate.subprocess,"run",side_effect=error):
                self.assertEqual(gate.probe(["php"])["status"],"BLOCKED")
    def test_no_stderr_in_receipt(self):
        with patch.object(gate.subprocess,"run",return_value=subprocess.CompletedProcess(["php"],1,"","private stderr")):
            self.assertNotIn("private stderr",json.dumps(gate.probe(["php"])))


if __name__ == "__main__": unittest.main()
