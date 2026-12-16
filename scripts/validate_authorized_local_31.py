#!/usr/bin/env python3
"""Validate the 31-item local task registry; does not execute project tests."""
import argparse
import json
import re
from collections import Counter
from pathlib import Path

DEFAULT = Path(__file__).resolve().parents[1] / 'config' / 'authorized_local_31_20261117.json'
ALLOWED = {'COMPLETE_LOCAL', 'PARTIAL', 'OPEN'}


def validate(path: Path) -> dict:
    data = json.loads(path.read_text(encoding='utf-8'))
    tasks = data['tasks']
    if not isinstance(tasks, list) or len(tasks) != 31:
        raise ValueError('TASK_COUNT_MUST_BE_31')
    ids = [task['id'] for task in tasks]
    if ids != list(range(1, 32)):
        raise ValueError('TASK_IDS_MUST_BE_1_TO_31_IN_ORDER')
    for task in tasks:
        if task.get('status') not in ALLOWED:
            raise ValueError(f"INVALID_STATUS:{task['id']}")
        if not all(isinstance(task.get(key), str) and task[key].strip() for key in ('title', 'completion_condition', 'note')):
            raise ValueError(f"MISSING_TASK_CONTRACT:{task['id']}")
        if task['status'] == 'COMPLETE_LOCAL' and not task.get('evidence'):
            raise ValueError(f"COMPLETE_WITHOUT_EVIDENCE:{task['id']}")
    counts = Counter(task['status'] for task in tasks)
    if data.get('total') != len(tasks):
        raise ValueError('TOTAL_MISMATCH')
    if data.get('completed') != counts['COMPLETE_LOCAL']:
        raise ValueError('COMPLETED_MISMATCH')
    if data.get('full_services') != '0/35' or data.get('full_factors') != '0/349':
        raise ValueError('FULL_ACCEPTANCE_REQUIRES_SEPARATE_REVIEW')
    return {'total': len(tasks), 'completed': counts['COMPLETE_LOCAL'], 'partial': counts['PARTIAL'], 'open': counts['OPEN'], 'registry_only': True}


def validate_backlog(registry: Path, backlog: Path) -> dict:
    """Cross-check the human-readable task table, not historical or external subtables."""
    summary = validate(registry)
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


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--file', type=Path, default=DEFAULT)
    parser.add_argument('--backlog', type=Path, help='Also verify the human-readable current task table.')
    args = parser.parse_args()
    result = validate_backlog(args.file, args.backlog) if args.backlog else validate(args.file)
    print(json.dumps(result, ensure_ascii=False, indent=2))


if __name__ == '__main__':
    main()
