"""Isolated no-network/no-volume Docker budget drills using a tiny locally compiled scratch probe."""
import hashlib,json,os,pathlib,secrets,subprocess,time,tempfile,shutil
ROOT=pathlib.Path(__file__).resolve().parents[1]
relative=pathlib.Path(os.getenv('AIVISIORY_CONTAINER_BUDGET_OUT','verification/project-queues-resources-2026-11-13/container.json'))
if relative.is_absolute() or '..' in relative.parts or not relative.parts or relative.parts[0]!='verification' or relative.suffix!='.json':raise RuntimeError('INVALID_PROOF_PATH')
OUT=ROOT/relative
for parent in OUT.parents:
 if parent==ROOT:break
 if parent.is_symlink() or (parent/'receipt.json').exists() or (parent/'ledger.json').exists():raise RuntimeError('REFUSE_SEALED_OUTPUT')
if OUT.exists() or OUT.is_symlink():raise RuntimeError('NEW_PROOF_REQUIRED')
D=['docker','--host=unix:///var/run/docker.sock'];env=os.environ.copy()
for key in ['DOCKER_HOST','DOCKER_CONTEXT','DOCKER_TLS','DOCKER_TLS_VERIFY','DOCKER_CERT_PATH']:env.pop(key,None)
checks=[];cases=[];created=[];image='aivisiory-budget-probe:'+secrets.token_hex(8);built=False
def run(args,timeout=45):return subprocess.run(D+args,env=env,text=True,capture_output=True,timeout=timeout)
def check(name,ok):
 checks.append({'name':name,'pass':bool(ok)})
 if not ok:raise AssertionError(name)
def drill(name,code,oom=False):
 tag='aivisiory-budget-'+secrets.token_hex(8)
 args=['create','--name',tag,'--network=none','--read-only','--tmpfs','/tmp:rw,nosuid,nodev,noexec,size=16m,mode=1777','--memory=512m','--memory-swap=512m','--cpus=1','--pids-limit=32','--cap-drop=ALL','--security-opt=no-new-privileges:true','--log-driver=json-file','--log-opt=max-size=1m','--log-opt=max-file=2','--user=1000:1000',image,code]
 result=run(args);check(name+' create isolated container',result.returncode==0);created.append(tag)
 try:
  started=time.monotonic();result=run(['start','-a',tag]);state=json.loads(run(['inspect','--format','{{json .State}}',tag]).stdout)
  cases.append({'name':name,'seconds':round(time.monotonic()-started,3),'exit_code':state['ExitCode'],'oom_killed':state['OOMKilled'],'start_exit_code':result.returncode,'start_stderr':result.stderr[-2000:],'state_error':state.get('Error',''),'probe':{}})
  check(name+' stopped',not state['Running'])
  if oom:check(name+' real cgroup OOM kill',state['OOMKilled'] and state['ExitCode']==137);data={}
  else:check(name+' successful probe',result.returncode==0 and state['ExitCode']==0);data=json.loads(result.stdout)
  cases[-1]['probe']=data
  return data
 finally:
  check(name+' own container removed',run(['rm','-f',tag]).returncode==0);created.remove(tag)
passed=False
try:
 if shutil.disk_usage('/var/lib/docker').free<128*1024*1024:raise RuntimeError('LOW_DISK_FOR_TINY_PROBE')
 available=int(next(line.split()[1] for line in pathlib.Path('/proc/meminfo').read_text().splitlines() if line.startswith('MemAvailable:')))*1024
 if available<768*1024*1024:raise RuntimeError('LOW_HOST_MEMORY_FOR_ISOLATED_PROBE')
 with tempfile.TemporaryDirectory(prefix='aivisiory-budget-build-') as td:
  context=pathlib.Path(td)
  result=subprocess.run(['cc','-static','-Os',str(ROOT/'tests/support/container_budget_probe_20261113.c'),'-o',str(context/'probe')],text=True,capture_output=True,timeout=30)
  check('local static compiler',result.returncode==0)
  (context/'probe').chmod(0o555)
  (context/'Dockerfile').write_text('FROM scratch\nCOPY probe /probe\nUSER 1000:1000\nENTRYPOINT ["/probe"]\n')
  result=run(['build','--network=none','--pull=false','-t',image,str(context)],timeout=60);check('tiny scratch image built without network',result.returncode==0);built=True
 data=drill('disk-policy','disk')
 check('root filesystem read-only',data['outside_denied']);check('tmpfs storage bounded16MiB',0<data['tmp_bytes']<=16777216);check('actual cgroup memory512MiB',data['memory_max']=='536870912');check('actual CPU quota1',data['cpu_max']=='100000 100000');check('actual pids32',data['pids_max']=='32')
 data=drill('cpu-policy','cpu')
 check('CPU accounting available','usage_usec' in data['cpu_stat']);drill('memory-policy','memory',True);passed=True
finally:
 for name in list(created):run(['rm','-f',name])
 if built:check('own tiny image removed',run(['image','rm',image]).returncode==0)
 OUT.parent.mkdir(parents=True,exist_ok=True);OUT.write_text(json.dumps({'status':'PASS' if passed else 'FAIL','checks':checks,'cases':cases,'scope':'Tiny local static probe, no application/production image clone, no network/no mounts/credentials/DB; cgroup allocation OOM, CPU quota/accounting, read-only root, tmpfs16MiB; not production deployment or DB/offsite disk limits'},indent=2)+'\n')
print(json.dumps({'status':'PASS','checks':len(checks),'cases':[{k:c[k] for k in ['name','seconds','exit_code','oom_killed']} for c in cases]}))
