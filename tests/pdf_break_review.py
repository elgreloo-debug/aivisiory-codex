"""Compare two synthetic review packets built by pdf-visual.yml using PyMuPDF."""
import argparse
import hashlib
import json
from pathlib import Path
import re

import fitz


def read_packet(root):
    files = {}
    for group, size in (('catalog', 125), ('extra', 36)):
        names = sorted((root / group).glob('*.pdf'))
        if len(names) != size:
            raise ValueError(f'{group} expected {size} files')
        for name in names:
            files[name.relative_to(root).as_posix()] = name
    return files


def inspect(path):
    with fitz.open(path) as doc:
        bodies = []
        for page in doc:
            lines = [span for block in page.get_text('dict')['blocks']
                     for line in block.get('lines', ()) for span in line['spans']
                     if 60 < span['origin'][1] < 790]
            if not lines:
                raise ValueError(f'Empty {path.name} page {page.number + 1}')
            bodies.append(lines)
    return bodies


def candidates(pages):
    # Conservative visual diagnostic for the service template. A break before
    # ordinary body text may be avoidable when the nearest heading and all
    # following lines fit in the available space. Ignore nested titles here.
    heading, body = 0x00477a, 0x1f2e3d
    for number, (left, right) in enumerate(zip(pages, pages[1:]), 1):
        if right[0]['color'] != body:
            continue
        at = next((i for i in reversed(range(len(left))) if left[i]['color'] == heading), None)
        if at is None or at < 3 or left[at-1]['color'] == heading:
            continue
        def height(lines):
            return 1 + round((lines[-1]['origin'][1] - lines[0]['origin'][1]) / 14)
        if height(left[at:]) + height(right) <= 47:
            yield number


def compare(before, after):
    old, new = read_packet(before), read_packet(after)
    if old.keys() != new.keys():
        raise ValueError('Different report sets')
    # Only the run clock and random identifiers of the fixed fixtures may vary.
    generated = re.compile(r'\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+]00:00)|(?<=ID: )[a-f0-9]{32}$')
    def text(doc):
        return [[generated.sub('<dynamic>', s['text']) for s in page] for page in doc]
    rows = {}
    for name in old:
        a, b = inspect(old[name]), inspect(new[name])
        x, y = text(a), text(b)
        if len(a) != len(b) or sum(x, []) != sum(y, []):
            raise ValueError(f'{name} page count or body changed')
        rows[name] = dict(pages=len(b), moved=x != y, before=list(candidates(a)),
                          after=list(candidates(b)), sha256=hashlib.sha256(new[name].read_bytes()).hexdigest())
    return rows


if __name__ == '__main__':
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument('baseline', type=Path)
    cli.add_argument('candidate', type=Path)
    args = cli.parse_args()
    results = compare(args.baseline, args.candidate)
    print(json.dumps(results, indent=2))
    if not any(r['before'] for r in results.values()) or any(r['after'] for r in results.values()):
        raise SystemExit('Check the baseline, heading colors and remaining page breaks')
