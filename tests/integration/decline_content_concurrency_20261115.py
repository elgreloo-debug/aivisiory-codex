"""Real independent PHP processes against disposable MySQL; no HTTP/API claims."""
import json,os,pathlib,secrets,selectors,subprocess,time
ROOT=pathlib.Path(__file__).resolve().parents[2]
OUT=ROOT/'verification/decline-content-concurrency-2026-11-15/results.json'
PRIVATE=pathlib.Path('/tmp/aivisiory-content-race-private-20261115.json')
HELPER=['php','tests/support/DeclineContentRaceFixture20261115.php']
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES':raise SystemExit(77)
if OUT.exists():raise RuntimeError('NEW_PROOF_REQUIRED')
checks=[];batches=[];cleaned=0

def check(name,ok):
 checks.append({'name':name,'pass':bool(ok)})
 if not ok:raise AssertionError(name)
def helper(*args):return subprocess.check_output(HELPER+list(args),cwd=ROOT,text=True,timeout=20).strip()
def ready(p):
 with selectors.DefaultSelector() as sel:
  sel.register(p.stdout,selectors.EVENT_READ)
  if not sel.select(10):raise TimeoutError('READY_TIMEOUT')
 return p.stdout.readline().strip()
def batch(name,jobs,revoke=False):
 hold=subprocess.Popen(HELPER+['hold']+(['revoke'] if revoke else []),cwd=ROOT,stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True)
 workers=[]
 try:
  check(name+' lock acquired',ready(hold)=='LOCKED')
  for job in jobs:
   p=subprocess.Popen(HELPER+['save',json.dumps(job)],cwd=ROOT,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True);workers.append(p)
  for p in workers:check(name+' separate worker ready',ready(p)=='READY')
  time.sleep(.1);check(name+' workers waiting on held project',all(p.poll() is None for p in workers))
  hold.stdin.write('\n');hold.stdin.flush();check(name+' lock committed',hold.wait(timeout=10)==0)
  results=[]
  for p in workers:
   stdout,stderr=p.communicate(timeout=20)
   if p.returncode:raise RuntimeError('WORKER_FAILED '+stderr[:500])
   results.append(json.loads(stdout))
  batches.append({'name':name,'workers':len(workers),'results':results});return results
 finally:
  for p in [hold,*workers]:
   if p.poll() is None:p.kill();p.wait(timeout=5)
   for stream in [p.stdin,p.stdout,p.stderr]:
    if stream:stream.close()
def job(origin,lang,key=None,changed=False):
 data={'history':[{'date':'2026-10-01','value':100},{'date':'2026-10-02','value':70 if changed else 80},{'date':'2026-10-03','value':60}], '_source_context':{'complete':True,'sampled':True}}
 data['content_context']={'page_url':'https://example.com/article','metric':'clicks','unit':'count','timezone':'UTC','period':'day','complete':True,'source':'USER_DECLARED'}
 if origin=='USER_IMPORTED':data['_input_origin']=origin
 return {'data':data,'key':key or secrets.token_hex(16),'lang':lang}
passed=False
try:
 for origin in ['USER_SUPPLIED_DATA','USER_IMPORTED']:
  for lang in ['en','ru','uk','ua']:
   helper('create')
   try:
    label=origin+'/'+lang;key=secrets.token_hex(16);base=job(origin,lang,key)
    r=batch(label+'/same-key',[base]*4);ids={x.get('report_id') for x in r}
    check(label+' one create and three replay',sum(x.get('replayed') is False for x in r)==1 and sum(x.get('replayed') is True for x in r)==3 and len(ids)==1 and None not in ids)
    original=next(iter(ids));check(label+' observations/quality/source preserved',all(x.get('alerts')==2 and x.get('suppressed') is True and x.get('source')==origin for x in r))
    # Discard the successful caller result; recovering with the durable request key must not duplicate it.
    r=batch(label+'/lost-result-retry',[base]*4)
    check(label+' lost response recovered',all(x.get('replayed') is True and x.get('report_id')==original for x in r) and helper('count')=='1')
    ck=secrets.token_hex(16);r=batch(label+'/conflicting-key',[job(origin,lang,ck,i%2==1) for i in range(4)])
    check(label+' conflicting payload one winner',sum('report_id' in x for x in r)==2 and sum(x.get('error')=='IDEMPOTENCY_CONFLICT' and x.get('open_transaction') is False for x in r)==2 and helper('count')=='2')
    r=batch(label+'/different-keys',[job(origin,lang) for _ in range(4)])
    check(label+' distinct keys persist independently',len({x.get('report_id') for x in r})==4 and all(x.get('replayed') is False for x in r) and helper('count')=='6')
    errors=json.loads(helper('isolation',str(original)));check(label+' user project tenant isolation',len(errors)==3 and all(e in ['FORBIDDEN','LOCAL_REPORT_NOT_FOUND'] for e in errors))
    r=batch(label+'/revocation',[base]*4,True)
    check(label+' revoked access denies replay without writes',all(x.get('error')=='FORBIDDEN' and x.get('open_transaction') is False for x in r) and helper('count')=='6')
    helper('restore');r=batch(label+'/restored-retry',[base]*4)
    check(label+' restored access returns immutable original',all(x.get('report_id')==original and x.get('replayed') is True and x.get('alerts')==2 and x.get('suppressed') is True for x in r) and helper('count')=='6')
   finally:
    check('own fixture cleaned',helper('cleanup')=='CLEANED');cleaned+=1
 passed=True
finally:
 OUT.parent.mkdir(parents=True,exist_ok=True)
 OUT.write_text(json.dumps({'status':'PASS' if passed else 'FAIL','scope':'Real separate PHP/MySQL processes, two origins/four locales; logical lost caller result, not network fault injection','checks':checks,'batches':batches,'fixtures_cleaned':cleaned,'cancel':'Not applicable: synchronous Store save has no queued decline job or cancel state'},indent=2)+'\n')
print(json.dumps({'status':'PASS','checks':len(checks),'batches':len(batches),'fixtures_cleaned':cleaned}))
