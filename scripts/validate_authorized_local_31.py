#!/usr/bin/env python3
"""Validate the 31-item local task registry; does not execute project tests."""
import argparse
import hashlib
import json
import re
from collections import Counter
from pathlib import Path, PurePosixPath

DEFAULT = Path(__file__).resolve().parents[1] / 'config' / 'authorized_local_31_20261117.json'
ALLOWED = {'COMPLETE_LOCAL', 'PARTIAL', 'OPEN'}
SERVICE_GATES = {
    'complete_specification', 'all_branch_oracles', 'invalid_empty_boundary',
    'row_size_time_limits', 'repeat_cancel_retry', 'recommendation_chain',
    'persistence_and_access', 'browser_all_locales', 'visual_pdf_and_reading_order',
    'accessibility_and_pdfua',
}
FACTOR_GATES = {'specification', 'source_contract', 'algorithm_and_counterexamples',
                'recommendation_ui_pdf_reanalysis'}


def evidence_path(value: str) -> PurePosixPath:
    """Only canonical, repository-relative references can identify evidence."""
    if not isinstance(value, str) or not value or value != value.strip():
        raise ValueError('INVALID_EVIDENCE_PATH')
    if any(c in value for c in ('\\', ':', '\x00', '\n', '\r')):
        raise ValueError('INVALID_EVIDENCE_PATH')
    path = PurePosixPath(value)
    if path.is_absolute() or '..' in path.parts or path.as_posix() != value or not path.parts:
        raise ValueError('INVALID_EVIDENCE_PATH')
    return path


def artifact(root: Path, reference: str) -> Path:
    root = root.resolve()
    path = (root / evidence_path(reference)).resolve()
    if not path.is_relative_to(root) or not path.is_file() or not path.stat().st_size:
        raise ValueError(f'EVIDENCE_UNAVAILABLE:{reference}')
    return path


def evidence_references(tasks: list) -> set[str]:
    references = set()
    for task in tasks:
        values = task.get('evidence', [])
        if not isinstance(values, list):
            raise ValueError(f"INVALID_EVIDENCE_LIST:{task['id']}")
        paths = [evidence_path(value).as_posix() for value in values]
        if len(paths) != len(set(paths)):
            raise ValueError(f"DUPLICATE_EVIDENCE:{task['id']}")
        if task['status'] == 'COMPLETE_LOCAL' and not paths:
            raise ValueError(f"COMPLETE_WITHOUT_EVIDENCE:{task['id']}")
        references.update(paths)
    return references


def validate(path: Path, project_root: Path | None = None) -> dict:
    data = json.loads(path.read_text(encoding='utf-8'))
    tasks = data['tasks']
    if not isinstance(tasks, list) or len(tasks) != 31:
        raise ValueError('TASK_COUNT_MUST_BE_31')
    ids = [task['id'] for task in tasks]
    if any(type(value) is not int for value in ids) or ids != list(range(1, 32)):
        raise ValueError('TASK_IDS_MUST_BE_1_TO_31_IN_ORDER')
    for task in tasks:
        if task.get('status') not in ALLOWED:
            raise ValueError(f"INVALID_STATUS:{task['id']}")
        if not all(isinstance(task.get(key), str) and task[key].strip() for key in ('title', 'completion_condition', 'note')):
            raise ValueError(f"MISSING_TASK_CONTRACT:{task['id']}")
    references = evidence_references(tasks)
    counts = Counter(task['status'] for task in tasks)
    if data.get('total') != len(tasks):
        raise ValueError('TOTAL_MISMATCH')
    if data.get('completed') != counts['COMPLETE_LOCAL']:
        raise ValueError('COMPLETED_MISMATCH')
    if (data.get('full_acceptance_source') != 'scripts/acceptance_kpi.py'
            or 'full_services' in data or 'full_factors' in data):
        raise ValueError('FULL_ACCEPTANCE_MUST_BE_DERIVED_FROM_KPI')
    result = {'total': len(tasks), 'completed': counts['COMPLETE_LOCAL'], 'partial': counts['PARTIAL'], 'open': counts['OPEN'], 'registry_only': True}
    if project_root is not None:
        for reference in sorted(references):
            artifact(project_root, reference)
        result['existing_evidence_references'] = len(references)
        result['evidence_scope'] = 'EXISTENCE_ONLY_NOT_CURRENT_RUNTIME_ACCEPTANCE'
    return result


def validate_backlog(registry: Path, backlog: Path, project_root: Path | None = None) -> dict:
    """Cross-check the human-readable task table, not historical or external subtables."""
    summary = validate(registry, project_root)
    tasks = json.loads(registry.read_text(encoding='utf-8'))['tasks']
    document = backlog.read_text(encoding='utf-8')
    current, marker, _ = document.partition('## Прогресс текущей сверки')
    if not marker:
        raise ValueError('BACKLOG_PROGRESS_SECTION_MISSING')
    expected = {'COMPLETE_LOCAL': '100%', 'PARTIAL': '0%, частично', 'OPEN': '0%, открыт'}
    rows = {}
    for line in current.splitlines():
        match = re.match(r'^\|\s*(\d+)\s*\|', line)
        if not match:
            continue
        task_id = int(match.group(1))
        if task_id in rows:
            raise ValueError(f'BACKLOG_DUPLICATE_TASK:{task_id}')
        cells = line.strip().strip('|').split('|')
        if len(cells) != 4:
            raise ValueError(f'BACKLOG_INVALID_ROW:{task_id}')
        rows[task_id] = cells[-1].strip()
    if set(rows) != set(range(1, 32)):
        raise ValueError('BACKLOG_TASK_IDS_MUST_BE_1_TO_31')
    for task in tasks:
        if rows[task['id']] != expected[task['status']]:
            raise ValueError(f"BACKLOG_STATUS_MISMATCH:{task['id']}")
    summary['backlog_statuses_match'] = len(rows)
    return summary


def validate_matrix(root: Path) -> dict:
    """Check the pinned historical matrix, overlay and canonical ID coverage.

    This verifies inventory and traceability, not the truth of runtime evidence.
    Never promote a service or factor merely because the expected rows exist.
    """
    def load(reference: str):
        return json.loads(artifact(root, reference).read_text(encoding='utf-8'))

    services = [row['id'] for row in load('config/services.json')]
    factors = [row['ID'] for row in load('config/factors.json')]
    if len(services) != 35 or len(set(services)) != 35:
        raise ValueError('SERVICE_INVENTORY_MUST_BE_35_UNIQUE')
    if len(factors) != 349 or len(set(factors)) != 349:
        raise ValueError('FACTOR_INVENTORY_MUST_BE_349_UNIQUE')
    overlay = load('config/local_acceptance_overlay_20261116.json')
    baseline = artifact(root, overlay['baseline']).read_bytes()
    if hashlib.sha256(baseline).hexdigest() != overlay['baseline_sha256']:
        raise ValueError('MATRIX_BASELINE_SHA256_MISMATCH')
    matrix = json.loads(baseline)
    rows = matrix['criteria']
    by_id = {row['id']: row for row in rows}
    if len(rows) != 1779 or len(by_id) != 1779:
        raise ValueError('MATRIX_CRITERIA_MUST_BE_1779_UNIQUE')
    expected_services = {f'service:{service}:{gate}' for service in services for gate in SERVICE_GATES}
    expected_factors = {f'factor:{factor}:{gate}' for factor in factors for gate in FACTOR_GATES}
    if {key for key in by_id if key.startswith('service:')} != expected_services:
        raise ValueError('SERVICE_GATE_INVENTORY_MISMATCH')
    if {key for key in by_id if key.startswith('factor:')} != expected_factors:
        raise ValueError('FACTOR_GATE_INVENTORY_MISMATCH')
    overrides = overlay['overrides']
    if not isinstance(overrides, dict) or not set(overrides).issubset(by_id):
        raise ValueError('MATRIX_UNKNOWN_OVERLAY_ID')
    # A completed full gate must be separately reviewed, not silently promoted.
    for key in expected_services | expected_factors:
        status = overrides.get(key, {}).get('status', by_id[key]['status'])
        if status != 'OPEN':
            raise ValueError(f'FULL_GATE_REQUIRES_SEPARATE_REVIEW:{key}')
    return {'services': len(services), 'factors': len(factors), 'service_gates': len(expected_services),
            'factor_gates': len(expected_factors), 'cross_cutting_gates': len(rows) - len(expected_services) - len(expected_factors),
            'overlay_ids': len(overrides), 'baseline_sha256': overlay['baseline_sha256'],
            'matrix_scope': 'INVENTORY_ONLY_NOT_ACCEPTANCE'}


def review_evidence_bindings(registry: Path, root: Path) -> dict:
    """Classify historical receipts without changing their declared task status."""
    tasks = json.loads(registry.read_text(encoding='utf-8'))['tasks']
    totals = Counter(); binding_totals = Counter(); receipts = []
    for reference in sorted(evidence_references(tasks)):
        file = artifact(root, reference)
        raw = file.read_bytes()
        row = {'path': reference, 'sha256': hashlib.sha256(raw).hexdigest(),
               'task_ids': [task['id'] for task in tasks if reference in task.get('evidence', [])]}
        data = json.loads(raw) if file.suffix == '.json' else {}
        bindings = data.get('source_sha256', data.get('current_source_sha256', {})) if isinstance(data, dict) else {}
        if not bindings:
            row['classification'] = 'UNBOUND'
        elif not isinstance(bindings, dict):
            raise ValueError(f'INVALID_SOURCE_BINDINGS:{reference}')
        else:
            details = []
            for bound_path, expected in sorted(bindings.items()):
                evidence_path(bound_path)
                if not isinstance(expected, str) or not re.fullmatch(r'[0-9a-f]{64}', expected):
                    raise ValueError(f'INVALID_SOURCE_HASH:{reference}:{bound_path}')
                try:
                    current = hashlib.sha256(artifact(root, bound_path).read_bytes()).hexdigest()
                except ValueError:
                    current = None
                status = 'UNAVAILABLE' if current is None else 'MATCH' if current == expected else 'DRIFT'
                binding_totals[status] += 1
                details.append({'path': bound_path, 'expected_sha256': expected, 'current_sha256': current, 'status': status})
            row['bindings'] = details
            row['classification'] = 'BOUND_HASHES_MATCH' if all(item['status'] == 'MATCH' for item in details) else 'REVIEW_REQUIRED'
        totals[row['classification']] += 1
        receipts.append(row)
    return {'scope': 'SOURCE_HASH_REVIEW_ONLY_NO_RUNTIME_ACCEPTANCE', 'receipt_counts': dict(totals),
            'binding_counts': dict(binding_totals), 'receipts': receipts}


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--file', type=Path, default=DEFAULT)
    parser.add_argument('--backlog', type=Path, help='Also verify the human-readable current task table.')
    parser.add_argument('--project-root', type=Path, help='Verify linked evidence files exist in this checkout (not runtime acceptance).')
    parser.add_argument('--check-matrix', action='store_true', help='Verify the historical matrix hash, overlay and canonical service/factor gate inventory.')
    parser.add_argument('--review-bindings', action='store_true', help='Classify source hash matches, drift and unbound evidence without changing acceptance.')
    args = parser.parse_args()
    if (args.check_matrix or args.review_bindings) and args.project_root is None:
        parser.error('--check-matrix and --review-bindings require --project-root')
    result = validate_backlog(args.file, args.backlog, args.project_root) if args.backlog else validate(args.file, args.project_root)
    if args.check_matrix:
        result['matrix'] = validate_matrix(args.project_root)
    if args.review_bindings:
        result['source_binding_review'] = review_evidence_bindings(args.file, args.project_root)
    print(json.dumps(result, ensure_ascii=False, indent=2))


if __name__ == '__main__':
    main()
