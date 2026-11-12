"""Safety boundaries of the optional trusted-container runner, without Docker."""
import contextlib
import io
import json
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'scripts'))
import run_isolated_php_regression as runner


class TrustedContainerTests(unittest.TestCase):
    def invoke(self, *, running=True, image='aivisiory-dev:php83', rw=True,
               free=10**9, name='trusted-php'):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            (root / '.local').mkdir()
            metadata = [{'State': {'Running': running}, 'Config': {'Image': image},
                         'Mounts': [{'Source': str(root), 'Destination': '/var/www/html', 'RW': rw}]}]
            calls = []

            def output(command, **kwargs):
                return json.dumps(metadata) if 'inspect' in command else ''

            def execute(command, **kwargs):
                calls.append(command)
                return type('Completed', (), {'returncode': 0})()

            with patch.object(runner, 'ROOT', root), patch.object(sys, 'argv', [
                'runner', '--out', 'verification/test', '--existing-container=' + name
            ]), patch.object(runner.subprocess, 'check_output', side_effect=output), \
                 patch.object(runner.subprocess, 'run', side_effect=execute), \
                 patch.object(runner.shutil, 'disk_usage', return_value=type('Disk', (), {'free': free})()), \
                 contextlib.redirect_stdout(io.StringIO()):
                code = runner.main()
            self.assertEqual(list((root / '.local').iterdir()), [])
            self.assertEqual(code, 0)
            boundary = json.loads((root / 'verification/test/isolation.json').read_text())
            self.assertFalse(boundary['filesystem_security_boundary'])
            return calls

    def test_environment_is_empty_and_copy_cleaned(self):
        calls = self.invoke()
        self.assertEqual(len(calls), 1)
        self.assertIn('env', calls[0])
        self.assertIn('-i', calls[0])
        self.assertIn('1000:1000', calls[0])
        self.assertFalse(any('PASSWORD=' in x or 'API_KEY=' in x for x in calls[0]))

    def test_wrong_image_mount_or_stopped_container_rejected(self):
        for args in [{'running': False}, {'image': 'unknown'}, {'rw': False}]:
            with self.subTest(args=args), self.assertRaisesRegex(SystemExit, 'TRUSTED_SOURCE_MOUNT_REQUIRED'):
                self.invoke(**args)

    def test_low_disk_rejected(self):
        with self.assertRaisesRegex(SystemExit, 'BLOCKED_SOURCE_COPY_LOW_DISK'):
            self.invoke(free=1)

    def test_container_name_rejected(self):
        with self.assertRaisesRegex(SystemExit, 'INVALID_CONTAINER_NAME'):
            self.invoke(name='--privileged')


if __name__ == '__main__':
    unittest.main()
