"""Read-only launch progress: explicit denominators, no invented weighted percentage."""
from pathlib import Path
import json,re
from collections import Counter
from local_acceptance_status_20261116 import resolve
ROOT=Path(__file__).resolve().parents[1]
def snapshot():
    _,acceptance=resolve()
    text=(ROOT/'docs/LAUNCH_PRIORITY_PLAN_RU.md').read_text()
    priorities={};current=None
    for line in text.splitlines():
        if re.match(r'## P[0-4]',line):current=line.split()[1]
        match=re.match(r'\|\s*(\d+)\s*\|',line)
        if match:
            number=int(match[1])
            if number in priorities or current is None:raise ValueError('INVALID_PRIORITY_PLAN')
            priorities[number]=current
    if sorted(priorities)!=list(range(1,35)):raise ValueError('PRIORITY_PLAN_CHANGED_REVIEW_REQUIRED')
    stages=[]
    for filename,total in [('local_completion_six_tasks_20261116.json',6),('fresh_maximum_stage_20261116.json',3),('decline_semantic_extension_stage_20261116.json',2),('decline_semantic_presentation_stage_20261116.json',2),('local_twelve_tasks_20261116.json',12)]:
        config=json.loads((ROOT/'config'/filename).read_text())
        if config['total']!=total or not 0<=config['completed']<=total:raise ValueError('INVALID_STAGE_COUNTER')
        stages.append({'file':'config/'+filename,'completed':config['completed'],'total':total,'percent':100*config['completed']/total})
    return {'release':'NO_GO','overall_launch_percent':None,'reason':'Full plan has34 broad overlapping workstreams without accepted weights or complete status evidence;local stages cannot be averaged into project readiness.','priority_workstreams':dict(Counter(priorities.values())),'full_services':{'completed':0,'total':35,'percent':0},'full_factors':{'completed':0,'total':349,'percent':0},'acceptance_criteria':acceptance['criteria'],'criterion_status_counts':acceptance['status_counts'],'local_stages':stages,'production_enabled':False}
if __name__=='__main__':print(json.dumps(snapshot(),ensure_ascii=False,indent=2))
