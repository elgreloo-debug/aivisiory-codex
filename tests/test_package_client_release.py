"""Локальные проверки отказа и воспроизводимости упаковки без MySQL."""
import os
from pathlib import Path
import subprocess
import sys
import tarfile
import tempfile
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'scripts'))
from package_client_release import build, pack, verify_tree


class ReleaseTest(unittest.TestCase):
    def setUp(self):
        work = tempfile.TemporaryDirectory()
        self.addCleanup(work.cleanup)
        self.root = Path(work.name)
        self.tree = self.root / 'release'
        self.tree.mkdir()
        self.file = self.tree / 'public' / 'слово с пробелом.txt'
        self.file.parent.mkdir()
        self.file.write_bytes(b'proof\n')
        self.rev = subprocess.check_output(['git', 'rev-parse', 'HEAD'], text=True).strip()
        (self.tree / 'REVISION').write_text(self.rev + '\n')
        (self.tree / 'SHA256SUMS').write_bytes(subprocess.check_output([
            'sha256sum', './REVISION', './public/' + self.file.name], cwd=self.tree))

    def test_archive(self):
        a, b = self.root/'one.gz', self.root/'two.gz'
        pack(self.tree, self.rev, 100, a)
        os.utime(self.file, (500, 500))
        self.file.chmod(0o644)
        pack(self.tree, self.rev, 100, b)
        self.assertEqual(a.read_bytes(), b.read_bytes())
        with tarfile.open(a) as tar:
            for item in tar:
                self.assertEqual(item.mode, 0o700 if item.isdir() else 0o600)
                self.assertEqual(item.mtime, 100)

    def test_inventory(self):
        verify_tree(self.tree, self.rev)
        extra = self.tree / 'unlisted'
        extra.write_bytes(b'')
        with self.assertRaises(ValueError):
            verify_tree(self.tree, self.rev)
        extra.unlink()
        extra.symlink_to(self.file)
        with self.assertRaises(ValueError):
            verify_tree(self.tree, self.rev)
        extra.unlink()
        os.link(self.file, extra)
        with self.assertRaises(ValueError):
            verify_tree(self.tree, self.rev)
        extra.unlink()
        self.file.write_bytes(b'different')
        with self.assertRaises(ValueError):
            verify_tree(self.tree, self.rev)
        self.file.unlink()
        with self.assertRaises(ValueError):
            verify_tree(self.tree, self.rev)

    def test_destination(self):
        with self.assertRaises(ValueError):
            build('bad-version', self.root)
        self.root.chmod(0o755)
        with self.assertRaises(ValueError):
            build(self.rev, self.root)
        self.root.chmod(0o700)
        marker = self.root / self.rev
        marker.write_bytes(b'protected')
        with self.assertRaises(FileExistsError):
            build(self.rev, self.root)
        self.assertEqual(marker.read_bytes(), b'protected')


if __name__ == '__main__':
    unittest.main()
