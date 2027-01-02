"""Read-only launch progress: explicit denominators, no invented weighted percentage."""
from pathlib import Path
import json,re
from collections import Counter
if __package__:
    from .local_acceptance_status_20261116 import resolve
    from .acceptance_kpi import report as acceptance_report
else:
    from local_acceptance_status_20261116 import resolve
    from acceptance_kpi import report as acceptance_report
ROOT=Path(__file__).resolve().parents[1]

def counter_summary(kpi, kind):
    """Derive the accepted-object count and gate coverage from current proofs."""
    bucket = kpi[kind]
    total = bucket['total']
    accepted = bucket['accepted']
    gates = bucket['total_gates']
    verified_gates = bucket['verified_gates']
    if not total or not gates or not 0 <= accepted <= total or not 0 <= verified_gates <= gates:
        raise ValueError('INVALID_ACCEPTANCE_COUNTERS')
    return {'completed': accepted, 'total': total,
            'percent': round(100 * accepted / total, 2),
            'verified_gates': verified_gates, 'total_gates': gates,
            'gate_percent': round(100 * verified_gates / gates, 2)}

def snapshot():
    _,acceptance=resolve()
    current_kpi = acceptance_report(ROOT)
    if current_kpi['errors']:
        raise ValueError('CURRENT_ACCEPTANCE_EVIDENCE_INVALID')
    text=(ROOT/'docs/LAUNCH_PRIORITY_PLAN_RU.md').read_text()
    priorities={};current_priority=None
    for line in text.splitlines():
        if re.match(r'## P[0-4]',line):current_priority=line.split()[1]
        match=re.match(r'\|\s*(\d+)\s*\|',line)
        if match:
            number=int(match[1])
            if number in priorities or current_priority is None:raise ValueError('INVALID_PRIORITY_PLAN')
            priorities[number]=current_priority
    if sorted(priorities)!=list(range(1,35)):raise ValueError('PRIORITY_PLAN_CHANGED_REVIEW_REQUIRED')
    stages=[]
    for filename,total in [('local_completion_six_tasks_20261116.json',6),('fresh_maximum_stage_20261116.json',3),('decline_semantic_extension_stage_20261116.json',2),('decline_semantic_presentation_stage_20261116.json',2),('local_twelve_tasks_20261116.json',12)]:
        config=json.loads((ROOT/'config'/filename).read_text())
        if config['total']!=total or not 0<=config['completed']<=total:raise ValueError('INVALID_STAGE_COUNTER')
        stages.append({'file':'config/'+filename,'completed':config['completed'],'total':total,'percent':100*config['completed']/total})
    return {'release':'NO_GO','overall_launch_percent':None,'reason':'Full plan has34 broad overlapping workstreams without accepted weights or complete status evidence;local stages cannot be averaged into project readiness.','priority_workstreams':dict(Counter(priorities.values())),'full_services':counter_summary(current_kpi, 'service'),'full_factors':counter_summary(current_kpi, 'factor'),'acceptance_criteria':acceptance['criteria'],'criterion_status_counts':acceptance['status_counts'],'local_stages':stages,'production_enabled':False}
if __name__=='__main__':print(json.dumps(snapshot(),ensure_ascii=False,indent=2))
