#!/usr/bin/env python3
"""Five bounded offline checks. Reads current documents and explicit change scope only."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import subprocess
from urllib.parse import unquote, urlsplit

ROOT = Path(__file__).resolve().parents[1]


def git(*args):
    return subprocess.check_output(['git', *args], cwd=ROOT).decode().splitlines()


def leaves(value, prefix=''):
    if isinstance(value, dict) and value:
        result = {}
        for key, item in value.items():
            result.update(leaves(item, prefix + '/' + key))
        return result
    if not isinstance(value, str) or not value.strip():
        raise ValueError('Empty or non-string translation: ' + prefix)
    return {prefix: value}


def translation_check(data):
    if set(data) != {'en', 'ru', 'uk'}:
        raise ValueError('Expected en/ru/uk; ua is the runtime alias for uk')
    maps = {lang: leaves(value) for lang, value in data.items()}
    if not all(set(value) == set(maps['en']) for value in maps.values()):
        raise ValueError('Translation key mismatch')
    return len(maps['en'])


def local_link(source, target):
    parts = urlsplit(target)
    if parts.scheme or parts.netloc:
        return None
    path = unquote(parts.path)
    dest = (ROOT / path.lstrip('/') if path.startswith('/') else source.parent / path).resolve() if path else source
    if not dest.is_relative_to(ROOT) or not dest.exists():
        raise ValueError('Broken local link in ' + str(source.relative_to(ROOT)) + ': ' + target)
    if parts.fragment and dest.suffix == '.md':
        headings = re.findall(r'^#{1,6}\s+(.+?)\s*#*$', dest.read_text(), re.M)
        anchors = set()
        counts = {}
        for heading in headings:
            slug = re.sub(r'[^\w\- ]', '', heading.lower()).replace(' ', '-')
            count = counts.get(slug, 0)
            anchors.add(slug + ('-' + str(count) if count else ''))
            counts[slug] = count + 1
        if unquote(parts.fragment) not in anchors:
            raise ValueError('Broken heading link: ' + target)
    return dest


SECRET_PATTERNS = [
    re.compile(r'gh[pousr]_[A-Za-z0-9]{30,}'),
    re.compile(r'github_pat_[A-Za-z0-9_]{40,}'),
    re.compile(r'AKIA[0-9A-Z]{16}'),
    re.compile(r'-----BEGIN (?:RSA |OPENSSH |EC )?PRIVATE KEY-----'),
    re.compile(r'https?://[^\s/:]+:[^\s/@]{8,}@'),
]


def has_secret(text):
    return any(pattern.search(text) for pattern in SECRET_PATTERNS)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--out', required=True)
    parser.add_argument('--receipt', default='verification/browser-upload-2026-11-06/receipt.json')
    args = parser.parse_args()
    output = Path(args.out).resolve()
    if not output.is_relative_to(ROOT / 'verification') or output.exists():
        raise ValueError('Use a new verification output')
    # Independent negative controls: validators must reject defective input.
    original = json.loads((ROOT / 'config/large_dataset_text_20261106.json').read_text())
    for defect in ['empty', 'missing']:
        bad = json.loads(json.dumps(original))
        if defect == 'empty':
            bad['ru']['errors']['auth'] = '  '
        else:
            del bad['uk']['errors']['auth']
        try:
            translation_check(bad)
        except ValueError:
            pass
        else:
            raise AssertionError('Translation negative control failed')
    try:
        local_link(ROOT / 'README.md', 'nonexistent-five-check-negative-control.md')
    except ValueError:
        pass
    else:
        raise AssertionError('Link negative control failed')
    assert has_secret('ghp_' + 'X' * 36) and not has_secret('AIVISIORY_DB_PASSWORD')
    results = {}
    js = ['public/assets/js/large-datasets.js', 'public/assets/js/large-upload-reader.js', 'public/assets/js/large-upload.js']
    for file in js:
        subprocess.run(['node', '--check', file], cwd=ROOT, check=True, capture_output=True)
    results['javascript'] = {'status': 'PASS', 'files': js}
    index = json.loads((ROOT / 'config/documentation_index.json').read_text())
    docs = [ROOT / row['path'] for row in index['documents'] if row['status'] == 'CURRENT' and row['path'].endswith('.md')]
    links = 0
    for doc in docs:
        text = re.sub(r'```.*?```', '', doc.read_text(), flags=re.S)
        targets = re.findall(r'!?\[[^\]\n]*\]\(\s*<?([^\s)>]+)>?(?:\s+"[^"]*")?\s*\)', text)
        targets += re.findall(r'^\s*\[[^\]]+\]:\s*<?([^\s>]+)>?', text, re.M)
        for target in targets:
            if local_link(doc, target) is not None:
                links += 1
    results['documentation_links'] = {'status': 'PASS', 'documents': len(docs), 'local_links': links}
    results['translations'] = {'status': 'PASS', 'locales': ['en', 'ru', 'uk'], 'keys_per_locale': translation_check(original), 'ua_alias': 'uk; runtime acceptance reused from eight-tasks unit.json'}
    receipt = (ROOT / args.receipt).resolve()
    if not receipt.is_relative_to(ROOT / 'verification'):
        raise ValueError('Receipt must be in verification')
    pins = json.loads(receipt.read_text())['sha256']
    for name, expected in pins.items():
        file = (ROOT / name).resolve()
        if not file.is_relative_to(ROOT) or hashlib.sha256(file.read_bytes()).hexdigest() != expected:
            raise ValueError('Evidence checksum mismatch: ' + name)
    results['evidence_integrity'] = {'status': 'PASS', 'receipt': str(receipt.relative_to(ROOT)), 'files': len(pins)}
    tracked = git('ls-files')
    private = [p for p in tracked if p.startswith(('.local/', 'work/')) or p == '.env' or p.endswith('.local.env')]
    if private:
        raise ValueError('Tracked private files detected')
    for path in ['.local/check-probe', '.env', 'probe.local.env', 'work/check-probe']:
        subprocess.run(['git', 'check-ignore', '-q', path], cwd=ROOT, check=True)
    # Previous implementation commit plus this work; no historical content scan.
    scope = set(git('diff-tree', '--no-commit-id', '--name-only', '-r', '6db7373'))
    scope.update(git('diff', 'HEAD', '--name-only'))
    scope.update(git('ls-files', '--others', '--exclude-standard'))
    scanned = 0
    for name in sorted(scope):
        file = ROOT / name
        if file.is_file() and file.suffix not in {'.png', '.jpg', '.pdf', '.zip'}:
            if has_secret(file.read_text(errors='replace')):
                raise ValueError('Secret pattern detected; inspect privately: ' + name)
            scanned += 1
    results['secret_hygiene'] = {'status': 'PASS', 'scanned_text_files': scanned, 'private_tracked_files': 0, 'ignore_probes': 4, 'scope': 'Implementation commit 6db7373 plus current changes; known token/private-key/credential-URL patterns, not a full security audit.'}
    output.parent.mkdir(parents=True, exist_ok=True)
    report = {'status': 'PASS', 'tasks': results, 'negative_controls': 4, 'source_sha256': hashlib.sha256(Path(__file__).read_bytes()).hexdigest()}
    with output.open('x') as handle:
        handle.write(json.dumps(report, ensure_ascii=False, indent=2) + '\n')
    print(json.dumps(report, ensure_ascii=False))


if __name__ == '__main__':
    main()
