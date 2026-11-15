"""Rate-limited persistent-worker soak on disposable MySQL; no provider/PDF calls."""
import argparse,json,os,pathlib,subprocess,sys,time
ROOT=pathlib.Path(__file__).resolve().parents[2]
sys.path.insert(0,str(ROOT/'scripts'))
from proof_output_guard import output_directory
p=argparse.ArgumentParser();p.add_argument('--seconds',type=int,default=300);p.add_argument('--out',required=True);args=p.parse_args()
if not 2<=args.seconds<=300:p.error('seconds must be2..300')
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES':raise SystemExit(77)
out=output_directory(ROOT,args.out)
if any(out.iterdir()):raise RuntimeError('NEW_PROOF_REQUIRED')
vfs=os.statvfs(ROOT);before_free=vfs.f_bavail*vfs.f_frsize
if before_free<1073741824:raise RuntimeError('INSUFFICIENT_DISK_HEADROOM')
(out/'plan.json').write_text(json.dumps({'seconds':args.seconds,'workers':4,'cycles_per_second_per_worker':1,'rss_growth_guard_bytes':16777216,'php_memory_limit_mib':128,'source_points':4,'independent_alert_date':'2026-03-29','independent_change_percent':-50,'origin_modes':['USER_SUPPLIED_DATA','USER_IMPORTED'],'locales':['en','ru','uk','ua'],'reports_deleted_only_own_fixture':True,'free_bytes_before':before_free},indent=2)+'\n')
helper=['php','tests/support/DeclineContentRaceFixture20261115.php']
def action(name):return subprocess.check_output(helper+[name],cwd=ROOT,text=True,timeout=30).strip()
created=False;processes=[];streams=[];cleaned=False;results=[];passed=False;failure=None;started=time.monotonic()
try:
 if action('create')!='CREATED':raise RuntimeError('FIXTURE_CREATE')
 created=True
 for i in range(4):
  stdout=(out/f'worker-{i}.json').open('x');stderr=(out/f'worker-{i}.stderr').open('x');streams.extend([stdout,stderr])
  processes.append(subprocess.Popen(['php','-d','memory_limit=128M','-d','zend.exception_ignore_args=1','tests/support/DeclineContentSoakWorker20261115.php',str(args.seconds),str(i)],cwd=ROOT,stdout=stdout,stderr=stderr))
 deadline=time.monotonic()+args.seconds+30;next_update=time.monotonic()+30
 while any(p.poll() is None for p in processes):
  if any(p.poll() not in (None,0) for p in processes):raise RuntimeError('WORKER_FAILED')
  if time.monotonic()>deadline:raise RuntimeError('SOAK_WATCHDOG')
  if time.monotonic()>=next_update:print(json.dumps({'elapsed_seconds':round(time.monotonic()-started),'workers_running':sum(p.poll() is None for p in processes)}),flush=True);next_update+=30
  time.sleep(.2)
 for stream in streams:stream.flush()
 for i,proc in enumerate(processes):
  if proc.returncode or (out/f'worker-{i}.stderr').stat().st_size:raise RuntimeError('WORKER_ERROR')
  r=json.loads((out/f'worker-{i}.json').read_text());results.append(r)
  if r['status']!='PASS' or r['seconds']<args.seconds or r['cycles']<args.seconds*.5:raise RuntimeError('INCOMPLETE_DURATION')
 if action('count')!='0':raise RuntimeError('OWN_REPORTS_REMAIN')
 passed=True
except BaseException as error:
 failure=type(error).__name__+': '+str(error);raise
finally:
 for proc in processes:
  if proc.poll() is None:proc.terminate()
 for proc in processes:
  try:proc.wait(timeout=5)
  except subprocess.TimeoutExpired:proc.kill();proc.wait(timeout=5)
 for stream in streams:stream.close()
 if created:cleaned=action('cleanup')=='CLEANED'
 summary={'status':'PASS' if passed and cleaned else 'FAIL','requested_seconds':args.seconds,'elapsed_seconds':round(time.monotonic()-started,3),'workers':results,'own_fixture_cleaned':cleaned,'failure':failure,'scope':'Four persistent workers,1 cycle/sec each,small reports,alternating origins,locales,DST,write/read/replay/reject/own delete;not large-report endurance,production SLA or container limit enforcement','provider_calls':0}
 (out/'results.json').write_text(json.dumps(summary,indent=2)+'\n')
 if not cleaned and created:raise RuntimeError('OWN_FIXTURE_CLEANUP_FAILED')
print(json.dumps({'status':summary['status'],'cycles':sum(r['cycles'] for r in results),'checks':sum(r['checks'] for r in results),'elapsed_seconds':summary['elapsed_seconds']}))
