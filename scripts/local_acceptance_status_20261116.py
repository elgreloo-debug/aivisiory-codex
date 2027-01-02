"""Resolve the existing1779-criterion baseline plus small explicit updates; no test reruns."""
from pathlib import Path
from collections import Counter
import argparse,hashlib,json
ROOT=Path(__file__).resolve().parents[1]

def resolve():
 overlay=json.loads((ROOT/'config/local_acceptance_overlay_20261116.json').read_text())
 source=ROOT/overlay['baseline'];raw=source.read_bytes()
 if hashlib.sha256(raw).hexdigest()!=overlay['baseline_sha256']:raise ValueError('BASELINE_CHANGED_REVIEW_REQUIRED')
 rows=json.loads(raw)['criteria'];ids=[row['id'] for row in rows]
 if len(ids)!=1779 or len(set(ids))!=1779:raise ValueError('CRITERION_CARDINALITY')
 if set(overlay['overrides'])-set(ids):raise ValueError('UNKNOWN_CRITERION_OVERRIDE')
 merged=[]
 for row in rows:
  item={**row,**overlay['overrides'].get(row['id'],{})}
  item['evidence_state']='REFERENCED_NOT_FULL_ACCEPTANCE' if item.get('evidence') else 'ABSENT'
  item['completion_condition']=item['criterion']
  item['blocker']=None if item['status']=='COMPLETE_LOCAL' else item['next_action']
  if row['id'].startswith(('service:','factor:')) and item['status']=='COMPLETE_LOCAL':raise ValueError('FULL_GATE_UPGRADE_REQUIRES_SEPARATE_ACCEPTANCE')
  for name in ['id','status','completion_condition','next_action']:
   if not item.get(name):raise ValueError('INCOMPLETE_CRITERION')
  merged.append(item)
 scope=json.loads((ROOT/'config/local_completion_six_tasks_20261116.json').read_text())
 completed=sum(t['state']=='COMPLETE_LOCAL' for t in scope['tasks'])
 if scope['completed']!=completed or scope['total']!=len(scope['tasks']):raise ValueError('LOCAL_SCOPE_COUNTER_MISMATCH')
 return merged,{'criteria':len(merged),'criteria_without_evidence':sum(r['evidence_state']=='ABSENT' for r in merged),'status_counts':dict(Counter(r['status'] for r in merged)),'overall_launch_percentage':None,'local_six_tasks':{'completed':completed,'total':len(scope['tasks']),'percent':round(100*completed/len(scope['tasks']),1)},'full_acceptance_source':'scripts/acceptance_kpi.py','release':'NO_GO','scope':'Indexed baseline plus explicit updates;1779 criteria overlap and are not weighted project progress. Full service/factor counts are not stored in this local snapshot.'}

def main():
 parser=argparse.ArgumentParser();parser.add_argument('--criterion');args=parser.parse_args();rows,summary=resolve()
 if args.criterion:
  found=[row for row in rows if row['id']==args.criterion]
  if not found:raise ValueError('UNKNOWN_CRITERION')
  print(json.dumps(found[0],ensure_ascii=False,indent=2))
 else:print(json.dumps(summary,ensure_ascii=False,indent=2))
if __name__=='__main__':main()
