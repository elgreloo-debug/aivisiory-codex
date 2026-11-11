import json,subprocess,time,datetime
from pathlib import Path
ROOT=Path('/workspace/aivisiory-codex');OUT=ROOT/'verification/groq-completion-2026-11-11/actions.json';REPO='elgreloo-debug/aivisiory-codex';WF='groq-manual-quality.yml'
if OUT.exists():raise SystemExit('NEW_OUTPUT_REQUIRED')
def gh(*args):
 p=subprocess.run(['gh',*args],text=True,capture_output=True,timeout=45)
 if p.returncode:raise RuntimeError('GITHUB_OPERATION_FAILED')
 return p.stdout

def runs():return json.loads(gh('run','list','--repo',REPO,'--workflow',WF,'--limit','20','--json','databaseId,status,conclusion,headSha,url'))
plan=[('keyword_recommendations','uk','no_evidence',1)]+[(s,'all','both',6) for s in ('content_gaps','search_intent','ai_page_analysis','geo_readiness','ai_mentions','ctr_opportunities','action_plan')]
head=gh('api','repos/'+REPO+'/commits/main','--jq','.sha').strip()
if head!='25123b0648ef3630aac7d600eac2c9cc6efb711d':raise SystemExit('MAIN_CHANGED_REVIEW_REQUIRED')
state={'status':'RUNNING','authorized_scope':'User request2026-11-11:continue Groq tasks and test;remaining synthetic cases only','max_new_calls':43,'max_output_tokens_per_call':512,'retries':0,'head_sha':head,'jobs':[]}
def save():OUT.write_text(json.dumps(state,indent=2)+'\n')
save()
try:
 for service,lang,scenario,maximum in plan:
  before={r['databaseId'] for r in runs()}
  gh('workflow','run',WF,'--repo',REPO,'--ref','main','-f','authorize_requests=true','-f','service='+service,'-f','language='+lang,'-f','scenario='+scenario)
  job={'service':service,'language':lang,'scenario':scenario,'max_calls':maximum,'status':'DISPATCHED'};state['jobs'].append(job);save();print('DISPATCHED',service,lang,scenario,flush=True)
  run_id=None
  for _ in range(60):
   new=[r for r in runs() if r['databaseId'] not in before]
   if len(new)>1:raise RuntimeError('AMBIGUOUS_RUN_ID')
   if new:
    run_id=new[0]['databaseId'];job['run_id']=run_id;job['url']=new[0]['url'];break
   time.sleep(3)
  if run_id is None:raise RuntimeError('RUN_ID_NOT_FOUND_NO_RETRY')
  for _ in range(120):
   r=json.loads(gh('run','view',str(run_id),'--repo',REPO,'--json','status,conclusion,headSha'))
   if r['headSha']!=head:raise RuntimeError('RUN_HEAD_MISMATCH')
   if r['status']=='completed':job['status']='COMPLETED';job['conclusion']=r['conclusion'];save();print('COMPLETED',service,run_id,r['conclusion'],flush=True);break
   time.sleep(5)
  else:raise RuntimeError('RUN_PENDING_NO_AUTOMATIC_RETRY')
 state['status']='COMPLETED'
except Exception as error:
 state['status']='STOPPED';state['error']=str(error) if str(error) in {'GITHUB_OPERATION_FAILED','AMBIGUOUS_RUN_ID','RUN_ID_NOT_FOUND_NO_RETRY','RUN_HEAD_MISMATCH','RUN_PENDING_NO_AUTOMATIC_RETRY'} else 'ORCHESTRATION_FAILED';print('STOPPED',state['error'],flush=True)
finally:save()
