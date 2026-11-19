#!/usr/bin/env python3
"""Validate the 31-item local task registry; does not execute project tests."""
import argparse
import json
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


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--file', type=Path, default=DEFAULT)
    args = parser.parse_args()
    print(json.dumps(validate(args.file), ensure_ascii=False, indent=2))


if __name__ == '__main__':
    main()
