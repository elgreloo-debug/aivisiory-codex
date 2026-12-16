import importlib.util
import json
from pathlib import Path
import subprocess
import tempfile
import unittest
from unittest.mock import patch

SCRIPT = Path(__file__).resolve().parents[1] / "scripts/check_runtime_source_permissions.py"
spec = importlib.util.spec_from_file_location("permissions", SCRIPT)
permissions = importlib.util.module_from_spec(spec)
spec.loader.exec_module(permissions)


class Inventory(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name)
        self.root.chmod(0o755)

    def test_empty_and_unrelated(self):
        for names in ([], ["", "config/private.php", "../public/x.js", "public/doc.txt"]):
            result = permissions.check(self.root, names)
            self.assertEqual(result["status"], "FAIL")
            self.assertEqual(result["issues"][0]["reason"], "NO_RUNTIME_SOURCES")

    def test_parent_link_stops_before_child(self):
        (self.root / "src").symlink_to(self.root / "outside")
        seen = []
        original = Path.lstat
        def record(path):
            seen.append(path)
            return original(path)
        with patch.object(Path, "lstat", record):
            result = permissions.check(self.root, ["src/nested/file.php"])
        self.assertEqual(seen, [self.root, self.root / "src"])
        self.assertEqual(result["issues"][0]["reason"], "SYMLINK_REQUIRES_REVIEW")

    def test_stat_denied(self):
        with patch.object(Path, "lstat", side_effect=PermissionError()):
            result = permissions.check(self.root, ["src/index.php"])
        self.assertEqual(result["issues"][0]["reason"], "STAT_FAILED")

    def test_real_cli_inventory(self):
        scripts = self.root / "scripts"
        scripts.mkdir()
        script = scripts / SCRIPT.name
        script.write_bytes(SCRIPT.read_bytes())
        def run(reason=None):
            p = subprocess.run(["python3", str(script)], capture_output=True, text=True, check=False)
            self.assertEqual(p.returncode, int(bool(reason)))
            self.assertEqual(p.stderr, "")
            result = json.loads(p.stdout)
            if reason:
                self.assertEqual(result["issues"][0]["reason"], reason)
            else:
                self.assertEqual(result["checked_sources"], 1)
        run("GIT_INVENTORY_UNAVAILABLE")
        subprocess.run(["git","init","-q"],cwd=self.root,check=True)
        run("NO_RUNTIME_SOURCES")
        folder = self.root / "public"
        folder.mkdir()
        folder.chmod(0o755)
        f = folder / "test.js"
        f.touch()
        f.chmod(0o644)
        subprocess.run(["git","add","public/test.js"],cwd=self.root,check=True)
        run()
        f.unlink()
        run("MISSING")


if __name__ == "__main__":
    unittest.main()
