import shutil
import subprocess
import tempfile
import unittest
import zipfile
from pathlib import Path


class ReleaseTest(unittest.TestCase):
    def test_commit_only(self):
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            (root/'scripts').mkdir()
            script = root/'scripts/package_current_release.py'
            shutil.copyfile(Path(__file__).resolve().parents[1]/'scripts'/script.name, script)

            def git(*args):
                subprocess.run(['git', *args], cwd=root, check=True, capture_output=True)

            git('init')
            (root/'app.php').write_text('committed')
            for name in ['.env', '.env.prod', 'client_secret.json', 'key.pem',
                         'service-account.json', 'a.local.env', 'old.zip']:
                (root/name).write_text('fixture')
            (root/'link').symlink_to('app.php')
            git('add', '-f', '.')
            git('-c', 'user.name=test', '-c', 'user.email=test@example.invalid', 'commit', '-m', 'fixture')
            (root/'app.php').write_text('unpublished')
            (root/'private.txt').write_text('local')
            out = root/'output'
            for i in range(2):
                subprocess.run(['python3','-O',str(script),'--output',str(out)], check=True, capture_output=True)
                file = next(out.glob('*.zip'))
                if i:
                    self.assertEqual(file.read_bytes(), first)
                first = file.read_bytes()
                with zipfile.ZipFile(file) as package:
                    self.assertEqual(set(package.namelist()), {'AIVisiory/app.php', 'AIVisiory/scripts/'+script.name})
                    self.assertEqual(package.read('AIVisiory/app.php'), b'committed')


if __name__ == '__main__':
    unittest.main()
