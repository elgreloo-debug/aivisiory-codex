import json,subprocess,time
from pathlib import Path
ROOT=Path('/workspace/aivisiory-codex');OUT=ROOT/'verification/groq-scoped-acceptance-2026-11-11/actions.json';REPO='elgreloo-debug/aivisiory-codex';WF='groq-manual-quality.yml';REF='codex/aivisiory-r8-2026-11-04';HEAD='617bdbef4d137e704041656a7d8bd45dbd449c15'
if OUT.exists():raise SystemExit('NEW_OUTPUT_REQUIRED')
def gh(*args):
 r=subprocess.run(['gh',*args],text=True,capture_output=True,timeout=45)
 if r.returncode:raise RuntimeError('GITHUB_OPERATION_FAILED')
 return r.stdout

def runs():return json.loads(gh('run','list','--repo',REPO,'--workflow',WF,'--limit','25','--json','databaseId,status,conclusion,headSha,url'))
plan=[(s,'all',9) for s in ('content','keyword_recommendations','content_gaps','ai_page_analysis','geo_readiness','ai_mentions','ctr_opportunities','action_plan')]+[('search_intent',l,3) for l in ('ru','uk')]
state={'status':'RUNNING','authorization':'User request:complete Groq tasks,test and audit','suite':'groq-quality-scoped-20261111','head_sha':HEAD,'total_cap_including_pilot':81,'pilot_run':42976919735,'pilot_calls':3,'remaining_cap':78,'retries':0,'jobs':[]}
def save():OUT.write_text(json.dumps(state,indent=2)+'\n')
save()
try:
 for service,lang,cap in plan:
  current=gh('api','repos/'+REPO+'/git/ref/heads/'+REF,'--jq','.object.sha').strip()
  if current!=HEAD:raise RuntimeError('SOURCE_CHANGED_REVIEW_REQUIRED')
  before={r['databaseId'] for r in runs()}
  gh('workflow','run',WF,'--repo',REPO,'--ref',REF,'-f','authorize_requests=true','-f','service='+service,'-f','language='+lang,'-f','scenario=all','-f','pending_only=false','-f','continue_quality_failures=true')
  job={'service':service,'language':lang,'scenario':'all','max_calls':cap,'status':'DISPATCHED'};state['jobs'].append(job);save();print('DISPATCHED',service,lang,flush=True)
  for _ in range(60):
   new=[r for r in runs() if r['databaseId'] not in before]
   if len(new)>1:raise RuntimeError('AMBIGUOUS_RUN_ID')
   if new:job['run_id']=new[0]['databaseId'];job['url']=new[0]['url'];break
   time.sleep(3)
  else:raise RuntimeError('RUN_ID_NOT_FOUND_NO_RETRY')
  for _ in range(120):
   r=json.loads(gh('run','view',str(job['run_id']),'--repo',REPO,'--json','status,conclusion,headSha'))
   if r['headSha']!=HEAD:raise RuntimeError('RUN_HEAD_MISMATCH')
   if r['status']=='completed':
    job['status']='COMPLETED';job['conclusion']=r['conclusion'];save();print('COMPLETED',service,job['run_id'],r['conclusion'],flush=True)
    if r['conclusion']!='success':raise RuntimeError('QUALITY_RUN_FAILED_REVIEW_BEFORE_CONTINUING')
    break
   time.sleep(5)
  else:raise RuntimeError('RUN_PENDING_NO_RETRY')
 state['status']='COMPLETED'
except Exception as e:
 state['status']='STOPPED';state['error']=str(e) if str(e) in {'GITHUB_OPERATION_FAILED','SOURCE_CHANGED_REVIEW_REQUIRED','AMBIGUOUS_RUN_ID','RUN_ID_NOT_FOUND_NO_RETRY','RUN_HEAD_MISMATCH','QUALITY_RUN_FAILED_REVIEW_BEFORE_CONTINUING','RUN_PENDING_NO_RETRY'} else 'ORCHESTRATION_FAILED';print('STOPPED',state['error'],flush=True)
finally:save()
