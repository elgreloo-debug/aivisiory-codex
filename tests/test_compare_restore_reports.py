import copy
import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest

from scripts.compare_restore_reports import compare


class RestoreReports(unittest.TestCase):
    def test_round_trip(self):
        source = dict(authenticated=True, format='aivisiory-stream-v1', tables=1,
                      rows=2, table_digests={'a': dict(rows=2, digest='a' * 64)})
        target = copy.deepcopy(source)
        compare(source, target)
        target['table_digests']['a']['digest'] = 'b' * 64
        with self.assertRaisesRegex(ValueError, 'differs'):
            compare(source, target)
        for change in [dict(authenticated=False), dict(rows=3), dict(tables=True),
                       dict(format='other'), dict(table_digests={'a': {}})]:
            with self.subTest(change=change), self.assertRaises(ValueError):
                compare(source | change, source | change)


class RestoreCommand(unittest.TestCase):
    def setUp(self):
        directory = tempfile.TemporaryDirectory()
        self.addCleanup(directory.cleanup)
        self.before = Path(directory.name) / 'before.json'
        self.after = self.before.with_name('after.json')
        self.report = json.dumps(dict(authenticated=True, format='aivisiory-stream-v1',
                                      tables=1, rows=2,
                                      table_digests={'a': dict(rows=2, digest='a' * 64)}))
        self.before.write_text(self.report, encoding='utf-8')

    def check_command(self, second, error=None):
        script = Path(__file__).resolve().parents[1] / 'scripts/compare_restore_reports.py'
        result = subprocess.run([sys.executable, script, self.before, second],
                                capture_output=True, text=True, timeout=10)
        if error is None:
            self.assertEqual(result.returncode, 0, result.stderr)
            self.assertEqual(result.stdout.strip(), 'RESTORE_MATCH tables=1 rows=2')
        else:
            self.assertNotEqual(result.returncode, 0)
            self.assertEqual(result.stdout, '')
            self.assertIn('RESTORE_CHECK_FAILED ' + error, result.stderr)

    def test_identical_content_in_separate_files(self):
        self.after.write_text(self.report, encoding='utf-8')
        self.check_command(self.after)
        self.check_command(self.before, 'two distinct')

    def test_aliases(self):
        self.after.hardlink_to(self.before)
        self.check_command(self.after, 'two distinct')
        link = self.after.with_suffix('.link')
        link.symlink_to(self.before)
        self.check_command(link, 'two distinct')

    def test_ambiguous_reports(self):
        for field in ('"rows": 2', '"authenticated": true', '"digest":'):
            with self.subTest(field=field):
                self.after.write_text(self.report.replace(field, field.split(':')[0] +
                                                          ': null, ' + field), encoding='utf-8')
                self.check_command(self.after, 'duplicate JSON field')

    def test_missing_report_and_invalid_table(self):
        self.check_command(self.after, 'two regular')
        self.after.write_text(self.report.replace('"a":', '" ":'), encoding='utf-8')
        self.check_command(self.after, 'invalid table summary')
