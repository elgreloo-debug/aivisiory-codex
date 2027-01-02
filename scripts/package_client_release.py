"""Сборка закрытого архива из двух независимых каталогов подготовки. Без публикации."""
import argparse
import filecmp
import gzip
import hashlib
import os
from pathlib import Path
import subprocess
import tarfile
import tempfile

ROOT = Path(__file__).resolve().parents[1]


def verify_tree(tree, revision):
    if tree.is_symlink() or not tree.is_dir():
        raise ValueError('Нужен обычный каталог сборки')
    entries = sorted(tree.rglob('*'))
    for path in entries:
        if path.is_symlink() or not (path.is_dir() or path.is_file() and path.stat().st_nlink == 1):
            raise ValueError('Обнаружена ссылка или специальный файл')
    if (tree / 'REVISION').read_bytes() != (revision + '\n').encode('ascii'):
        raise ValueError('Изменилась версия сборки')
    # sha256sum -c alone ignores extra files. Reconstruct the complete inventory first.
    names = sorted(os.fsencode('./' + str(path.relative_to(tree))) for path in entries
                   if path.is_file() and path != tree / 'SHA256SUMS')
    listing = subprocess.check_output(['xargs', '-0', 'sha256sum', '--'], cwd=tree,
                                      input=b'\0'.join(names) + b'\0')
    if listing != (tree / 'SHA256SUMS').read_bytes():
        raise ValueError('Изменился состав или содержимое сборки')
    return entries


def pack(tree, revision, epoch, dest):
    entries = verify_tree(tree, revision)
    with dest.open('xb') as raw, gzip.GzipFile(filename='', mode='wb', fileobj=raw, mtime=0) as zipped:
        with tarfile.open(fileobj=zipped, mode='w|', format=tarfile.PAX_FORMAT) as archive:
            for path in entries:
                name = './' + path.relative_to(tree).as_posix()
                info = tarfile.TarInfo(name)
                info.mtime = epoch
                if path.is_dir():
                    info.type, info.mode = tarfile.DIRTYPE, 0o700
                    archive.addfile(info)
                else:
                    info.mode, info.size = 0o600, path.stat().st_size
                    with path.open('rb') as data:
                        archive.addfile(info, data)
    with tarfile.open(dest, mode='r:gz') as archive:
        if archive.getnames() != ['./' + p.relative_to(tree).as_posix() for p in entries]:
            raise ValueError('Состав архива отличается от сборки')
        for entry, path in zip(archive.getmembers(), entries):
            if path.is_file():
                if not entry.isfile() or archive.extractfile(entry).read() != path.read_bytes():
                    raise ValueError('Ошибка чтения файла из архива')
            elif not entry.isdir():
                raise ValueError('Ошибка чтения каталога из архива')


def build(revision, parent):
    actual = subprocess.check_output(['git', 'rev-parse', 'HEAD'], cwd=ROOT, text=True).strip()
    if actual != revision:
        raise ValueError('Ожидается полный SHA текущего коммита')
    parent = parent.resolve(strict=True)
    stat = parent.stat()
    if not parent.is_dir() or parent.is_relative_to(ROOT) or stat.st_uid != os.getuid() or stat.st_mode & 0o7777 != 0o700:
        raise ValueError('Нужен собственный закрытый каталог вне репозитория с правами 700')
    target = parent / revision
    if target.exists() or target.is_symlink():
        raise FileExistsError(target)
    epoch = int(subprocess.check_output(['git', 'show', '-s', '--format=%ct', revision], cwd=ROOT))
    name = f'AIVisiory-{revision[:8]}'
    with tempfile.TemporaryDirectory(dir=parent) as tmp:
        work = Path(tmp)
        bundle = work / 'bundle'
        bundle.mkdir(mode=0o700)
        first = bundle / (name + '.tar.gz')
        second = work / 'check.tar.gz'
        for number, dest in enumerate((first, second)):
            stage = work / str(number)
            stage.mkdir(mode=0o700)
            subprocess.run(['bash', 'scripts/prepare_release.sh', revision, str(stage)], cwd=ROOT, check=True)
            pack(stage / revision, revision, epoch, dest)
        if not filecmp.cmp(first, second, shallow=False):
            raise ValueError('Два архива отличаются')
        digest = hashlib.sha256(first.read_bytes()).hexdigest()
        (bundle / (name + '.sha256')).write_text(f'{digest}  {first.name}\n', encoding='ascii')
        # An existing package must never be replaced by another invocation.
        target.mkdir(mode=0o700)
        try:
            bundle.rename(target)
        except OSError:
            target.rmdir()
            raise
    return target


if __name__ == '__main__':
    os.umask(0o077)
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('revision')
    parser.add_argument('output', type=Path)
    args = parser.parse_args()
    print(build(args.revision, args.output))
