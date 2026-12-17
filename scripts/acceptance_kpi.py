"""Report reviewed full acceptance separately from the immutable inventory.

Each verification/full-acceptance/{service,factor}/ID.json is a reviewed
record for a single tested revision. Required fields:
  object (e.g. factor/A01), sha (40 hex), reviewer (name), ci (sha, status PASS, evidence path),
  sources (relative path -> SHA256), evidence (relative path -> SHA256),
  gates (gate suffix -> {status: PASS, evidence: relative path}).
Use only gates independently reviewed against the matrix. Omit open gates.
Test reports must document positive, negative and integration cases.
Human review establishes proof quality and CI authenticity. This offline
checker verifies completeness, references and hashes, not remote CI.
"""
import hashlib
import json
import re
from pathlib import Path

if __package__:
    from .validate_authorized_local_31 import artifact, validate_matrix
else:
    from validate_authorized_local_31 import artifact, validate_matrix

ROOT = Path(__file__).resolve().parents[1]
REVIEWS = Path('verification/full-acceptance')


def unique(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise ValueError(f'duplicate key {key}')
        result[key] = value
    return result


def check(root, record, expected):
    sha = record['sha']
    ci = record['ci']
    if not re.fullmatch('[0-9a-f]{40}', sha) or not record['reviewer'].strip():
        raise ValueError('missing revision or reviewer')
    if ci['sha'] != sha or ci['status'] != 'PASS':
        raise ValueError('CI pending, failed or wrong revision')
    for group in ('sources', 'evidence'):
        files = record[group]
        if not isinstance(files, dict) or not files:
            raise ValueError(f'missing {group}')
        for path, digest in files.items():
            if hashlib.sha256(artifact(root, path).read_bytes()).hexdigest() != digest:
                raise ValueError(f'changed file {path}')
    if ci['evidence'] not in record['evidence']:
        raise ValueError('missing CI proof')
    gates = record['gates']
    if not isinstance(gates, dict) or not gates.keys() <= expected:
        raise ValueError('invalid gate set')
    for name, gate in gates.items():
        if gate['status'] != 'PASS' or gate['evidence'] not in record['evidence']:
            raise ValueError(f'unverified gate {name}')
    return set(gates)


def report(root):
    inventory = validate_matrix(root)
    overlay = json.loads((root / 'config/local_acceptance_overlay_20261116.json').read_bytes())
    objects = {}
    for row in json.loads(artifact(root, overlay['baseline']).read_bytes())['criteria']:
        if row['id'].startswith(('service:', 'factor:')):
            kind, key, gate = row['id'].split(':')
            objects.setdefault(f'{kind}/{key}', set()).add(gate)
    passed = {}
    errors = {}
    for path in sorted((root / REVIEWS).rglob('*.json')):
        key = path.relative_to(root / REVIEWS).with_suffix('').as_posix()
        try:
            data = json.loads(artifact(root, f'{REVIEWS}/{key}.json').read_bytes(),
                              object_pairs_hook=unique)
            if data['object'] != key:
                raise ValueError('wrong object')
            passed[key] = check(root, data, objects[key])
        except (KeyError, ValueError, TypeError, AttributeError, OSError) as exc:
            errors[key] = str(exc)
    result = {}
    for kind in ('service', 'factor'):
        scope = [k for k in objects if k.startswith(kind + '/')]
        accepted = sorted(k for k in scope if passed.get(k) == objects[k])
        result[kind] = dict(accepted=len(accepted), total=len(scope), ids=accepted,
                            verified_gates=sum(len(passed.get(k, ())) for k in scope),
                            total_gates=inventory[kind + '_gates'])
    result['missing'] = {k: sorted(v - passed.get(k, set())) for k, v in objects.items()
                         if passed.get(k) != v}
    result['errors'] = errors
    return result


if __name__ == '__main__':
    summary = report(ROOT)
    print(json.dumps(summary, indent=2, ensure_ascii=False))
    raise SystemExit(int(bool(summary['errors'])))
