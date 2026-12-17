"""Current acceptance and historical local work are separate measures."""
import json
from pathlib import Path
from acceptance_kpi import report
from validate_authorized_local_31 import validate, validate_matrix, review_evidence_bindings


def build(root):
    registry = root / 'config/authorized_local_31_20261117.json'
    local = validate(registry, root)
    matrix = validate_matrix(root)
    current = report(root)
    binding = review_evidence_bindings(registry, root)
    rows = []
    for task in json.loads(registry.read_bytes())['tasks']:
        refs = [r['classification'] for r in binding['receipts'] if task['id'] in r['task_ids']]
        rows.append(dict(id=task['id'], title=task['title'], status=task['status'],
                         condition=task['completion_condition'], evidence_review=refs))
    # Historical snapshots store 0/35 and 0/349 by design. Only reviewed records
    # with matching source hashes can change the live acceptance counters.
    inventory = {}
    for kind in ('service', 'factor'):
        bucket = current[kind]
        gates = bucket['total_gates'] // bucket['total']
        ids = set(bucket['ids']) | {k for k in current['missing'] if k.startswith(kind + '/')}
        inventory[kind] = {key: dict(verified=gates-len(current['missing'].get(key, [])),
                                     required=gates, missing=current['missing'].get(key, []))
                           for key in sorted(ids)}
        if len(ids) != bucket['total'] or sum(r['verified'] for r in inventory[kind].values()) != bucket['verified_gates']:
            raise ValueError('INCONSISTENT_ACCEPTANCE_COUNTS')
    verified = sum(current[k]['verified_gates'] for k in inventory)
    total = sum(current[k]['total_gates'] for k in inventory) + matrix['cross_cutting_gates']
    return dict(service=current['service'], factor=current['factor'], errors=current['errors'],
                verified_gate_floor=dict(verified=verified, total=total,
                    percent=round(verified*100/total, 2) if not current['errors'] else None,
                    cross_cutting_unscored=matrix['cross_cutting_gates'],
                    scope='Equal gate weights. Excludes unreviewed cross-cutting credit. Not effort or release readiness.'),
                local_registry=local, local_tasks=rows, receipt_counts=binding['receipt_counts'],
                binding_counts=binding['binding_counts'], inventory=inventory)


if __name__ == '__main__':
    result = build(Path(__file__).resolve().parents[1])
    print(json.dumps(result, ensure_ascii=False, indent=2))
    raise SystemExit(int(bool(result['errors'])))
