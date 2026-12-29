"""PHP bootstrap failures should block, never run tests or replace old evidence."""
import contextlib
import io
import json
from pathlib import Path
import runpy
import subprocess
import unittest
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[1]


class PhpBootstrap(unittest.TestCase):
    def test_missing_failed_or_timed_out_probe(self):
        for result, reason in [
            (FileNotFoundError('private detail'), 'PHP_EXECUTABLE_UNAVAILABLE'),
            (PermissionError('private detail'), 'PHP_EXECUTABLE_UNAVAILABLE'),
            (subprocess.TimeoutExpired('php', 15), 'PHP_MODULE_PROBE_TIMEOUT'),
            (subprocess.CompletedProcess(['php'], 1, '', 'private detail'), 'PHP_MODULE_PROBE_FAILED')
        ]:
            stdout = io.StringIO()
            with self.subTest(reason=reason), patch.object(subprocess, 'run', side_effect=[result]) as run, \
                    patch.object(Path, 'write_text') as write, contextlib.redirect_stdout(stdout):
                with self.assertRaises(SystemExit) as stop:
                    runpy.run_path(str(ROOT / 'scripts/run_php_unit_with_environment_report.py'))
                self.assertEqual(stop.exception.code, 2)
                self.assertEqual(run.call_count, 1)
                self.assertEqual(run.call_args.args[0], ['php', '-m'])
                write.assert_not_called()
                self.assertEqual(json.loads(stdout.getvalue()), {
                    'status': 'BLOCKED_ENV', 'reason': reason, 'tests_run': 0,
                    'discovered': len(list((ROOT / 'tests').glob('*.php')))
                })
