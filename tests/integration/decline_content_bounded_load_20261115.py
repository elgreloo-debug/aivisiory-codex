"""Bounded max-report workload; synthetic data, disposable DB, four PHP workers."""
import concurrent.futures,json,os,pathlib,subprocess,time
ROOT=pathlib.Path(__file__).resolve().parents[2]
OUT=ROOT/'verification/decline-content-bounded-load-2026-11-15/results.json'
HELPER=['php','tests/support/DeclineContentRaceFixture20261115.php']
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES':raise SystemExit(77)
if OUT.exists():raise RuntimeError('NEW_PROOF_REQUIRED')
checks=[];profiles=[];cleaned=0

def check(name,ok):
 checks.append({'name':name,'pass':bool(ok)})
 if not ok:raise AssertionError(name)
def helper(action):return subprocess.check_output(HELPER+[action],cwd=ROOT,text=True,timeout=20).strip()
def worker(origin):
 p=subprocess.run(['php','-d','memory_limit=128M','-d','zend.exception_ignore_args=1','tests/support/DeclineContentLoadWorker20261115.php',origin],cwd=ROOT,text=True,capture_output=True,timeout=90)
 if p.returncode:raise RuntimeError('WORKER_FAILED '+p.stderr[:700])
 return json.loads(p.stdout)
passed=False
try:
 for origin in ['USER_SUPPLIED_DATA','USER_IMPORTED']:
  helper('create');started=time.monotonic()
  try:
   with concurrent.futures.ThreadPoolExecutor(max_workers=4) as pool:results=list(pool.map(worker,[origin]*4))
   seconds=time.monotonic()-started
   check(origin+' 4 workers finish under local 90s watchdog',seconds<90)
   check(origin+' all worker checks pass',all(r['status']=='PASS' and r['checks']==64 for r in results))
   ids=[i for r in results for i in r['saved_ids']]
   check(origin+' exact 32 distinct reports despite retries/errors',len(ids)==len(set(ids))==32 and helper('count')=='32')
   check(origin+' peak PHP allocation within 128MiB per worker',all(r['php_peak_bytes']<=128*1024*1024 and r['php_memory_limit']=='128M' for r in results))
   durations=sorted(t for r in results for t in r['save_ms']);sizes=[b for r in results for b in r['report_bytes']]
   profiles.append({'origin':origin,'wall_seconds':round(seconds,3),'save_ms':{'min':round(min(durations),3),'p95':round(durations[int(.95*(len(durations)-1))],3),'max':round(max(durations),3)},'report_bytes':{'min':min(sizes),'max':max(sizes),'total':sum(sizes)},'workers':results})
  finally:check(origin+' own fixture cleaned',helper('cleanup')=='CLEANED');cleaned+=1
 passed=True
finally:
 OUT.parent.mkdir(parents=True,exist_ok=True)
 OUT.write_text(json.dumps({'status':'PASS' if passed else 'FAIL','profile':{'points':365,'alerts':358,'workers':4,'writes_per_worker':8,'replays_per_worker':8,'overlimit_attempts_per_worker':8,'php_memory_limit_mib':128,'watchdog_seconds':90,'locales':['en','ru','uk','ua']},'checks':checks,'profiles':profiles,'fixtures_cleaned':cleaned,'limits':['Short local workload, not endurance/production SLA','PHP peak allocation is not container RSS/CPU or a host resource limit','No PDF/browser/provider requests']},indent=2)+'\n')
print(json.dumps({'status':'PASS','parent_checks':len(checks),'worker_checks':sum(r['checks'] for p in profiles for r in p['workers']),'profiles':[{k:p[k] for k in ['origin','wall_seconds','save_ms','report_bytes']} for p in profiles]}))
