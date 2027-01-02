"""Report reviewed full acceptance separately from the immutable inventory.

Each verification/full-acceptance/{service,factor}/ID.json is a reviewed
record for a single tested revision. Required fields:
  object (e.g. factor/A01), sha (40 hex), reviewer (name), ci (sha, status PASS, evidence path),
  sources (relative path -> SHA256), evidence (relative path -> SHA256),
  gates (gate suffix -> {status: PASS, evidence: relative path}). A gate may
  carry a source_scope receipt when a reviewed source transition affects only
  some acceptance gates. Unaffected gates remain bound to their unchanged
  inputs; affected gates must bind the new hashes and passing CI receipt.
Use only gates independently reviewed against the matrix. Omit open gates.
Test reports must document positive, negative and integration cases.
Human review establishes proof quality and CI authenticity. This offline
    checker verifies completeness, references and hashes, not remote CI.
"""
import hashlib
import argparse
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
    sources = record['sources']
    evidence = record['evidence']
    if not isinstance(sources, dict) or not sources or not isinstance(evidence, dict) or not evidence:
        raise ValueError('missing sources or evidence')
    for path, digest in sources.items():
        if not isinstance(path, str) or not re.fullmatch(r'[a-zA-Z0-9_./-]+', path) or '..' in path:
            raise ValueError(f'invalid source path {path}')
        if not isinstance(digest, str) or not re.fullmatch('[0-9a-f]{64}', digest):
            raise ValueError(f'invalid source digest {path}')
        artifact(root, path)
    for path, digest in evidence.items():
        if not isinstance(path, str) or not re.fullmatch(r'[a-zA-Z0-9_./-]+', path) or '..' in path:
            raise ValueError(f'invalid evidence path {path}')
        if not isinstance(digest, str) or not re.fullmatch('[0-9a-f]{64}', digest):
            raise ValueError(f'invalid evidence digest {path}')
        if hashlib.sha256(artifact(root, path).read_bytes()).hexdigest() != digest:
            raise ValueError(f'changed file {path}')
    if ci['evidence'] not in record['evidence']:
        raise ValueError('missing CI proof')
    gates = record['gates']
    if not isinstance(gates, dict) or not gates.keys() <= expected:
        raise ValueError('invalid gate set')
    passed = set()
    for name, gate in gates.items():
        try:
            if gate['status'] != 'PASS' or gate['evidence'] not in evidence:
                continue
            scope = gate.get('source_scope')
            if scope is None:
                bindings = sources
            else:
                if not isinstance(scope, dict):
                    continue
                review_path = scope.get('review_evidence')
                if review_path not in evidence:
                    continue
                review = json.loads(artifact(root, review_path).read_bytes(), object_pairs_hook=unique)
                if (review.get('schema') != 'gate-source-scope/v1' or review.get('status') != 'PASS'
                        or not isinstance(review.get('target_sha'), str)
                        or not re.fullmatch('[0-9a-f]{40}', review['target_sha'])
                        or not isinstance(review.get('reviewer'), str) or not review['reviewer'].strip()
                        or not isinstance(review.get('source_changes'), dict)
                        or not isinstance(review.get('workflow_run'), dict)
                        or not isinstance(review.get('gates'), dict) or name not in review['gates']):
                    continue
                run = review['workflow_run']
                if (run.get('head_sha') != review['target_sha'] or run.get('status') != 'completed'
                        or run.get('conclusion') != 'success' or not isinstance(run.get('id'), int)
                        or run['id'] < 1 or not isinstance(run.get('workflow'), str)):
                    continue
                policy = review['gates'][name]
                excluded = scope.get('exclude', [])
                overrides = scope.get('overrides', {})
                if (not isinstance(excluded, list) or len(excluded) != len(set(excluded))
                        or not isinstance(overrides, dict) or set(excluded) & set(overrides)
                        or any(path not in policy.get('exclude', []) for path in excluded)
                        or any(path not in policy.get('override', []) for path in overrides)):
                    continue
                if set(excluded) != set(policy.get('exclude', [])) or set(overrides) != set(policy.get('override', [])):
                    continue
                impact_is_valid = True
                for path in excluded:
                    change = review['source_changes'].get(path, {})
                    if name not in change.get('unaffected_gates', []):
                        impact_is_valid = False
                for path, digest in overrides.items():
                    change = review['source_changes'].get(path, {})
                    if (name not in change.get('affected_gates', []) or digest != change.get('current_sha256')):
                        impact_is_valid = False
                if not impact_is_valid:
                    continue
                bindings = {path: digest for path, digest in sources.items() if path not in excluded}
                bindings.update(overrides)
                expected_evidence = review_path if policy.get('evidence_mode') == 'receipt' else gate['evidence']
                if policy.get('evidence_mode') not in ('receipt', 'preserve') or gate['evidence'] != expected_evidence:
                    continue
            current = True
            for path, digest in bindings.items():
                if not isinstance(digest, str) or not re.fullmatch('[0-9a-f]{64}', digest):
                    current = False
                    break
                if hashlib.sha256(artifact(root, path).read_bytes()).hexdigest() != digest:
                    current = False
                    break
            if current:
                passed.add(name)
        except (KeyError, TypeError, ValueError, OSError, RuntimeError):
            continue
    return passed


def expected_objects(root):
    overlay = json.loads((root / 'config/local_acceptance_overlay_20261116.json').read_bytes())
    objects = {}
    for row in json.loads(artifact(root, overlay['baseline']).read_bytes())['criteria']:
        if row['id'].startswith(('service:', 'factor:')):
            kind, key, gate = row['id'].split(':')
            objects.setdefault(f'{kind}/{key}', set()).add(gate)
    return objects


def source_impact(root, reference):
    """Check one exact source on all review records, without granting acceptance.

    Runs even in a limited snapshot containing the canonical matrix, reviews and
    requested source. It cannot establish completeness of other dependencies,
    runtime results or CI. The caller must establish the snapshot revision.
    """
    validate_matrix(root)
    objects = expected_objects(root)
    current = hashlib.sha256(artifact(root, reference).read_bytes()).hexdigest()
    rows = {}
    counts = {kind: dict(matching=0, stale=0, not_referenced=0, missing=0,
                        invalid=0, stale_gate_claims=0)
              for kind in ('service', 'factor')}
    for key, expected in sorted(objects.items()):
        bucket = counts[key.split('/')[0]]
        path = f'{REVIEWS}/{key}.json'
        if not (root / path).exists():
            rows[key] = {'status': 'missing'}
            bucket['missing'] += 1
            continue
        try:
            record = json.loads(artifact(root, path).read_bytes(), object_pairs_hook=unique)
            sources, gates = record['sources'], record['gates']
            if record['object'] != key or not isinstance(sources, dict) or not sources:
                raise ValueError('invalid source record')
            if not isinstance(gates, dict) or not gates.keys() <= expected:
                raise ValueError('invalid gate set')
            if reference not in sources:
                status = 'not_referenced'
                row = {'status': status}
            else:
                digest = sources[reference]
                if not isinstance(digest, str) or not re.fullmatch('[0-9a-f]{64}', digest):
                    raise ValueError('invalid source digest')
                status = 'matching' if digest == current else 'stale'
                row = {'status': status, 'recorded_sha256': digest,
                       'historical_gate_claims': len(gates)}
                if status == 'stale':
                    bucket['stale_gate_claims'] += len(gates)
        except (KeyError, ValueError, TypeError, AttributeError, OSError) as exc:
            status = 'invalid'
            row = {'status': status, 'error': str(exc)}
        rows[key] = row
        bucket[status] += 1
    unexpected = sorted(path.relative_to(root / REVIEWS).with_suffix('').as_posix()
                        for path in (root / REVIEWS).rglob('*.json')
                        if path.relative_to(root / REVIEWS).with_suffix('').as_posix() not in objects)
    return {'scope': 'ONE_SOURCE_HASH_ONLY_NOT_ACCEPTANCE', 'source': reference,
            'actual_sha256': current, 'expected_records': len(objects),
            'counts': counts, 'records': rows, 'unexpected_records': unexpected,
            'requires_review': bool(unexpected or any(
                bucket['stale'] or bucket['missing'] or bucket['invalid'] for bucket in counts.values()))}


def report(root):
    inventory = validate_matrix(root)
    objects = expected_objects(root)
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
            if data['gates'] and not passed[key]:
                errors[key] = 'no gate has current source and evidence bindings'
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


def sources_impact(root, references):
    """Aggregate selected sources without double-counting historical claims.

    A matching selected hash is NOT acceptance. Missing/invalid records and
    unexpected files remain blockers. Other source and evidence hashes, tests,
    reviewer quality and CI still require the normal acceptance procedure.
    """
    references = list(references)
    if not references or len(set(references)) != len(references):
        raise ValueError('provide distinct source paths')
    results = [source_impact(root, reference) for reference in sorted(references)]
    affected = {}
    counts = {kind: dict(stale_objects=0, stale_bindings=0,
                        historical_gate_claims=0, blocked_objects=0)
              for kind in ('service', 'factor')}
    blocked = set()
    for result in results:
        for key, row in result['records'].items():
            status = row['status']
            if status in ('missing', 'invalid'):
                blocked.add(key)
            if status != 'stale':
                continue
            item = affected.setdefault(key, {'sources': [], 'historical_gate_claims':
                                             row['historical_gate_claims']})
            item['sources'].append(result['source'])
    for key, item in affected.items():
        bucket = counts[key.split('/')[0]]
        bucket['stale_objects'] += 1
        bucket['stale_bindings'] += len(item['sources'])
        bucket['historical_gate_claims'] += item['historical_gate_claims']
    for key in blocked:
        counts[key.split('/')[0]]['blocked_objects'] += 1
    return {'scope': 'SELECTED_SOURCE_HASHES_ONLY_NOT_ACCEPTANCE',
            'expected_records': results[0]['expected_records'],
            'source_count': len(results), 'counts': counts,
            'sources': {r['source']: {'actual_sha256': r['actual_sha256'],
                                      'counts': r['counts']} for r in results},
            'affected_records': affected, 'blocked_records': sorted(blocked),
            'unexpected_records': sorted({p for r in results for p in r['unexpected_records']}),
            'requires_review': any(r['requires_review'] for r in results)}


def binding_drift(root):
    """Compare every binding once per path. This diagnostic grants no gates."""
    expected = expected_objects(root)
    hashes, invalid, affected = {}, {}, set()
    groups = {kind: {'references': 0, 'mismatches': 0, 'files': {}}
              for kind in ('sources', 'evidence')}
    for key in sorted(expected):
        try:
            record = json.loads(artifact(root, f'{REVIEWS}/{key}.json').read_bytes(),
                                object_pairs_hook=unique)
            if not isinstance(record, dict) or record.get('object') != key:
                raise ValueError('wrong object')
        except (OSError, ValueError, RuntimeError) as exc:
            invalid[key] = str(exc)
            continue
        for kind, stats in groups.items():
            files = record.get(kind)
            if not isinstance(files, dict) or not files:
                invalid[key] = f'missing {kind}'
                continue
            for name, target in files.items():
                stats['references'] += 1
                if name not in hashes:
                    try:
                        with artifact(root, name).open('rb') as stream:
                            digest = hashlib.sha256()
                            for block in iter(lambda: stream.read(65536), b''):
                                digest.update(block)
                            hashes[name] = digest.hexdigest()
                    except (OSError, ValueError, RuntimeError):
                        hashes[name] = None
                if hashes[name] is not None and target == hashes[name]:
                    continue
                stats['mismatches'] += 1
                affected.add(key)
                entry = stats['files'].setdefault(name, {
                    'reason': 'unavailable' if hashes[name] is None else 'digest',
                    'objects': []})
                entry['objects'].append(key)
    extras = sorted(path.relative_to(root / REVIEWS).with_suffix('').as_posix()
                    for path in (root / REVIEWS).rglob('*.json')
                    if path.relative_to(root / REVIEWS).with_suffix('').as_posix() not in expected)
    return dict(scope='file hashes only', unique_paths=len(hashes), groups=groups,
                affected_records=sorted(affected), invalid_records=invalid,
                unexpected_records=extras, requires_review=bool(affected or invalid or extras))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    mode = parser.add_mutually_exclusive_group()
    mode.add_argument('--source-impact', metavar='REPO_PATH',
                        help='Diagnostic only: compare one source hash across all review records')
    mode.add_argument('--sources-impact', nargs='+', metavar='REPO_PATH',
                      help='Diagnostic only: count distinct impacted objects across selected sources')
    mode.add_argument('--binding-drift', action='store_true',
                      help='List every stale source and evidence binding without granting acceptance')
    args = parser.parse_args()
    if args.binding_drift:
        summary = binding_drift(ROOT)
    elif args.sources_impact:
        summary = sources_impact(ROOT, args.sources_impact)
    elif args.source_impact:
        summary = source_impact(ROOT, args.source_impact)
    else:
        summary = report(ROOT)
    print(json.dumps(summary, indent=2, ensure_ascii=False))
    raise SystemExit(int(summary['requires_review'] if (args.binding_drift or args.source_impact or args.sources_impact)
                         else bool(summary['errors'])))
