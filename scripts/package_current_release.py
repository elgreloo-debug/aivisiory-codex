#!/usr/bin/env python3
"""Build a reproducible handoff from a single Git commit, never the working tree."""
import argparse
import hashlib
import json
from pathlib import Path, PurePosixPath
import subprocess
import tarfile
import tempfile
import zipfile

ROOT = Path(__file__).resolve().parents[1]
NAME = 'AIVisiory_current_v523'


def allowed(path):
    parts = PurePosixPath(path.lower()).parts
    if not parts or set(parts) & {'/', '..', '.local', '.git', '__pycache__', 'deliverables'}:
        return False
    name = parts[-1]
    if name in {'.env.example', 'account.example.env'}:
        return True
    return not (name.startswith(('.env.', 'client_secret', 'service-account', 'service_account'))
                or name.endswith(('.env', '.pyc', '.pem', '.key', '.p12', '.pfx'))
                or (len(parts) == 1 and name.endswith('.zip')))


def build(root, out):
    revision = subprocess.check_output(['git', 'rev-parse', 'HEAD'], cwd=root, text=True).strip()
    out.mkdir(parents=True, exist_ok=True)
    archive = out / (NAME + '.zip')
    hashes = {}
    with tempfile.TemporaryDirectory(dir=out) as directory:
        candidate = Path(directory) / archive.name
        with subprocess.Popen(['git', 'archive', '--format=tar', revision], cwd=root,
                              stdout=subprocess.PIPE) as git:
            with tarfile.open(fileobj=git.stdout, mode='r|') as tree, zipfile.ZipFile(candidate, 'w') as package:
                for member in tree:
                    if not member.isfile() or not allowed(member.name):
                        continue
                    data = tree.extractfile(member).read()
                    item = zipfile.ZipInfo('AIVisiory/' + member.name)
                    item.external_attr = (0o100755 if member.mode & 0o111 else 0o100644) << 16
                    package.writestr(item, data, compress_type=zipfile.ZIP_DEFLATED)
                    hashes[item.filename] = hashlib.sha256(data).digest()
            # Drain tar padding before waiting for Git.
            while git.stdout.read(65536):
                pass
            if git.wait() or not hashes:
                raise RuntimeError('Incomplete Git archive')
        with zipfile.ZipFile(candidate) as package:
            if package.namelist() != list(hashes):
                raise RuntimeError('Unexpected archive entries')
            for name, expected in hashes.items():
                if hashlib.sha256(package.read(name)).digest() != expected:
                    raise RuntimeError('Content mismatch')
        with candidate.open('rb') as stream:
            digest = hashlib.file_digest(stream, 'sha256').hexdigest()
        candidate.replace(archive)
    result = dict(archive=archive.name, revision=revision, sha256=digest, bytes=archive.stat().st_size,
                  files=len(hashes), zip_crc='PASS', file_hashes='PASS', production='NO-GO')
    (out / (NAME + '.sha256')).write_text(digest + '  ' + archive.name + '\n')
    (out / (NAME + '.archive-check.json')).write_text(json.dumps(result, indent=2) + '\n')
    return result


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--output', type=Path, default=Path('/workspace/deliverables'))
    print(json.dumps(build(ROOT, parser.parse_args().output)))
