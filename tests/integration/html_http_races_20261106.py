"""Real concurrent loopback HTTP, distinct sessions, four PHP workers and held DB locks."""
import concurrent.futures,http.client,json,os,pathlib,secrets,selectors,subprocess,threading,time
ROOT=pathlib.Path(__file__).resolve().parents[2]
OUT=ROOT/'verification/html-hardening-2026-11-06/http-races.json'
PRIVATE=pathlib.Path('/tmp/aivisiory-html-race-private.json')
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES':raise SystemExit(77)
if OUT.exists():raise RuntimeError('NEW_PROOF_REQUIRED')
checks=[];batches=[]
def check(name,ok):
 checks.append({'name':name,'status':'PASS' if ok else 'FAIL'})
 if not ok:raise AssertionError(name)
def helper(action,*args):
 return subprocess.check_output(['php','tests/support/HtmlRaceFixture.php',action,*args],cwd=ROOT,timeout=20,text=True).strip()
def post(state,session,service,key,html,barrier):
 data={'csrf':session['csrf'],'project_id':state['projects'][0],'report_kind':'service','service':service,'data':{'html':html},'url_id':state['url_id'],'lang':'en','request_key':key}
 conn=http.client.HTTPConnection('127.0.0.1',8080,timeout=20)
 conn.request('POST','/aivisiory/api/local-reports',json.dumps(data),{'Content-Type':'application/json','Cookie':'PHPSESSID='+session['id']})
 barrier.wait(timeout=10);response=conn.getresponse();body=json.loads(response.read());conn.close()
 return {'status':response.status,'id':body.get('report_id'),'replayed':body.get('replayed'),'error':body.get('error'),'sha':body.get('saved',{}).get('result',{}).get('detail',{}).get('metadata_input_sha256')}
def batch(state,service,name,keys,htmls,revoke=False):
 hold=subprocess.Popen(['php','tests/support/HtmlRaceFixture.php','hold',*(['revoke'] if revoke else [])],cwd=ROOT,stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.DEVNULL,text=True)
 try:
  with selectors.DefaultSelector() as ready:
   ready.register(hold.stdout,selectors.EVENT_READ)
   if not ready.select(10):raise TimeoutError('HOLDER_TIMEOUT')
  check(name+' holder acquired project lock',hold.stdout.readline().strip()=='LOCKED')
  barrier=threading.Barrier(5);started=time.monotonic()
  with concurrent.futures.ThreadPoolExecutor(max_workers=4) as pool:
   futures=[pool.submit(post,state,state['sessions'][i],service,keys[i],htmls[i],barrier) for i in range(4)]
   barrier.wait(timeout=10);threading.Event().wait(.15)
   check(name+' requests blocked until release',not any(f.done() for f in futures));hold.stdin.write('\n');hold.stdin.flush();hold.wait(timeout=10)
   result=[f.result(timeout=20) for f in futures]
  batches.append({'service':service,'name':name,'responses':result,'seconds':round(time.monotonic()-started,3),'distinct_sessions':4,'held_lock_seconds':.15})
  return result
 finally:
  if hold.poll() is None:hold.kill();hold.wait(timeout=5)
  hold.stdin.close();hold.stdout.close()
passed=False;cleaned=True
try:
 for service in ['metadata','content']:
  helper('create');state=json.loads(PRIVATE.read_text());check(service+' distinct authenticated sessions',len({s['id'] for s in state['sessions']})==4)
  try:
   html='<html><head><title>Atlas</title></head><body><h1>Atlas</h1></body></html>';key=secrets.token_hex(16)
   r=batch(state,service,'same-key',[key]*4,[html]*4);check(service+' one create three replay',sorted(x['status'] for x in r)==[200,200,200,201]);check(service+' one persisted id',len({x['id'] for x in r})==1 and helper('count')=='1');original=r[0]['id']
   r=batch(state,service,'conflicting-key',[secrets.token_hex(16)]*4,[html+f'<!-- {i} -->' for i in range(4)]);check(service+' one winner three conflicts',sorted(x['status'] for x in r)==[201,409,409,409]);check(service+' conflicts create no rows',helper('count')=='2')
   r=batch(state,service,'distinct-keys',[secrets.token_hex(16) for _ in range(4)],[html]*4);check(service+' four independent requests',all(x['status']==201 for x in r) and len({x['id'] for x in r})==4);check(service+' six total reports',helper('count')=='6')
   r=batch(state,service,'revocation',[secrets.token_hex(16) for _ in range(4)],[html]*4,True);check(service+' committed revocation denies all',all(x['status']==403 for x in r));check(service+' denial creates no rows',helper('count')=='6');helper('restore')
   helper('fill');r=batch(state,service,'quota-race',[secrets.token_hex(16) for _ in range(4)],[html]*4);check(service+' exactly one quota slot',sorted(x['status'] for x in r)==[201,429,429,429]);check(service+' exact sixty rows',helper('count')=='60')
   r=batch(state,service,'replay-at-quota',[key]*4,[html]*4);check(service+' replay survives quota',all(x['status']==200 and x['replayed'] and x['id']==original for x in r));check(service+' replay does not grow history',helper('count')=='60')
  finally:cleaned=helper('cleanup')=='CLEANED' and cleaned
 passed=True
finally:
 OUT.parent.mkdir(parents=True,exist_ok=True)
 OUT.write_text(json.dumps({'status':'PASS' if passed else 'FAIL','checks':checks,'batches':batches,'own_fixtures_cleaned':cleaned},indent=2)+'\n')
print(json.dumps({'status':'PASS','checks':len(checks),'batches':len(batches)}))
