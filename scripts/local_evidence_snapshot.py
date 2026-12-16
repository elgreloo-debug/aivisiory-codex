"""Build a review index. Never infer acceptance from file presence or historical status."""
import hashlib
import json
from collections import Counter
from pathlib import Path
from local_acceptance_status_20261116 import resolve
from validate_authorized_local_31 import (DEFAULT, artifact, review_evidence_bindings,
                                           validate_backlog, validate_matrix)

ROOT = DEFAULT.parents[1]
BACKLOG = 'docs/OFFLINE_DEVELOPMENT_BACKLOG_RU.md'
OVERLAY = 'config/local_acceptance_overlay_20261116.json'
SUMMARY = 'verification/local-completion-matrix-2026-11-16/summary.json'


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def matrix_review(root, rows, summary):
    counts = Counter(row['status'] for row in rows)
    if counts != summary['status_counts'] or len(rows) != summary['criteria']:
        raise ValueError('MATRIX_SUMMARY_MISMATCH')
    references = {}
    coverage = Counter()
    for row in rows:
        refs = [s.strip() for s in row['evidence'].split(';') if s.strip()]
        for ref in refs:
            if ref not in references:
                try:
                    references[ref] = digest(artifact(root, ref))
                except ValueError:
                    references[ref] = None
        states = [bool(references[ref]) for ref in refs]
        category = ('no_reference' if not states else 'all_present' if all(states)
                    else 'some_present' if any(states) else 'none_present')
        coverage[category] += 1
    if coverage['no_reference'] != summary['criteria_without_evidence']:
        raise ValueError('REFERENCE_COUNT_MISMATCH')
    return {'scope': 'HISTORICAL_ONLY_NULL_MEANS_UNAVAILABLE', 'status_counts': counts,
            'reference_coverage': coverage, 'sha256': references}


def snapshot():
    registry = json.loads(DEFAULT.read_text())
    validate_backlog(DEFAULT, ROOT / BACKLOG, ROOT)
    inventory = validate_matrix(ROOT)
    overlay = json.loads((ROOT / OVERLAY).read_text())
    rows, current = resolve()
    historical = matrix_review(ROOT, rows, current)
    historical['prior_summary'] = json.loads((ROOT / SUMMARY).read_text())
    historical['reference_change'] = (current['criteria_without_evidence']
                                      - historical['prior_summary']['criteria_without_evidence'])
    review = review_evidence_bindings(DEFAULT, ROOT)
    for receipt in review['receipts']:
        receipt['use'] = {'REVIEW_REQUIRED': 'HISTORICAL_ONLY_SEE_RUNTIME_REVIEW',
                          'UNBOUND': 'DOCUMENT_ONLY_NO_SOURCE_BINDING',
                          'BOUND_HASHES_MATCH': 'HASH_MATCH_ONLY'}[receipt['classification']]
    tasks = []
    for task in registry['tasks']:
        if not task.get('evidence'):
            raise ValueError('TASK_EVIDENCE_REQUIRED')
        if task['status'] != 'COMPLETE_LOCAL' and not task.get('remaining'):
            raise ValueError('TASK_REMAINING_REQUIRED')
        tasks.append({k: task[k] for k in ('id', 'title', 'status', 'evidence', 'remaining') if k in task})
    paths = [DEFAULT.relative_to(ROOT).as_posix(), BACKLOG, OVERLAY, SUMMARY, overlay['baseline'],
             'docs/LAUNCH_PRIORITY_PLAN_RU.md', 'config/services.json', 'config/factors.json',
             'scripts/local_acceptance_status_20261116.py', 'scripts/validate_authorized_local_31.py', 'scripts/local_evidence_snapshot.py']
    return {'scope': 'LOCAL_REVIEW_ONLY', 'launch_percent': None,
            'inputs': {p: digest(artifact(ROOT,p)) for p in paths}, 'tasks': tasks,
            'inventory': inventory, 'historical': historical, 'receipts': review}


if __name__ == '__main__':
    print(json.dumps(snapshot(), ensure_ascii=False, sort_keys=True, indent=2))
