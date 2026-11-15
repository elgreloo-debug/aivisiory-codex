"""Local disposable-DB drill; uses existing images, no provider requests.
Run only against the documented dedicated Compose project. Refuses existing proofs.
After any failure inspect the named drill container and its synthetic fixture before cleanup.
"""
import subprocess,pathlib,json,time,shutil
root=pathlib.Path(__file__).resolve().parents[1];proof=root/'verification/worker-recovery-2026-11-15';relative='verification/worker-recovery-2026-11-15'
if proof.exists() and any(proof.iterdir()):raise SystemExit('NEW_EMPTY_PROOF_REQUIRED; do not overwrite sealed evidence')
if shutil.disk_usage(root).free<1073741824:raise SystemExit('INSUFFICIENT_DISK_HEADROOM')
for leaf in ['kill','oom','financial']:(proof/leaf).mkdir(parents=True,exist_ok=True)
base=['docker','compose','--env-file',str(root/'.local/audit-2026-11-03.env'),'-p','aivisiory-audit-20261103','-f','infra/compose.cloud.yml','-f','infra/compose.worker-budgets.yml','--profile','tools','run','-d','--no-deps','--user','1000:1000','-v',f'{proof}:/var/www/html/{relative}']
def call(args):return subprocess.check_output(args,cwd=root,text=True,stderr=subprocess.PIPE)
def inspect(name):return json.loads(call(['docker','inspect',name]))[0]
for mode in ['kill','oom','financial','disabled']:
 name='aivisiory-worker-drill-20261115-'+mode
 env=[];command=['php','-d','zend.exception_ignore_args=1']
 if mode in ['kill','oom']:env=['-e','AIVISIORY_DISPOSABLE_DB=YES'];command+=['tests/integration/container_worker_recovery_20261115.php',mode,relative+'/'+mode]
 elif mode=='financial':env=['-e','AIVISIORY_DISPOSABLE_DB=YES','-e','AIVISIORY_PAID_WORKFLOW_BATCH=2','-e','AIVISIORY_PAID_WORKFLOW_OUT='+relative+'/financial'];command+=['tests/integration/paid_workflow_v516.php']
 else:command+=['scripts/groq_worker.php','--once']
 call(base+['--name',name,*env,'runner',*command]);info=inspect(name);h=info['HostConfig'];assert h['Memory']==512*1048576 and h['MemorySwap']==512*1048576 and h['NanoCpus']==1000000000 and h['PidsLimit']==32 and h['ReadonlyRootfs'];assert all(m.get('RW') is False for m in info['Mounts'] if m['Destination']=='/var/www/html')
 (proof/(mode+'-profile.json')).write_text(json.dumps({'memory':h['Memory'],'memory_swap':h['MemorySwap'],'nano_cpus':h['NanoCpus'],'pids_limit':h['PidsLimit'],'read_only_root':h['ReadonlyRootfs'],'tmpfs':h['Tmpfs'],'production_dispatch':'DISABLED','customer_billing':'DISABLED','test_only_disposable_override':mode!='disabled'},indent=2)+'\n')
 deadline=time.monotonic()+45
 if mode in ['kill','oom']:
  ready=proof/mode/'ready.json'
  while time.monotonic()<deadline and not ready.exists() and inspect(name)['State']['Running']:time.sleep(.2)
  if not ready.exists():
   (proof/(mode+'-failure.log')).write_text(call(['docker','logs',name]));raise RuntimeError('FIXTURE_NOT_READY_'+mode)
  if mode=='kill':call(['docker','kill',name])
 while time.monotonic()<deadline and inspect(name)['State']['Running']:time.sleep(.3)
 info=inspect(name);s=info['State'];assert not s['Running'],'CONTAINER_NOT_STOPPED'
 (proof/(mode+'-output.log')).write_text(call(['docker','logs',name]))
 if mode in ['kill','oom']:
  stop={'container_id':info['Id'],'running':s['Running'],'exit_code':s['ExitCode'],'oom_killed':s['OOMKilled']};(proof/mode/'stopped.json').write_text(json.dumps(stop,indent=2)+'\n');assert s['ExitCode']==137 and (mode!='oom' or s['OOMKilled'])
  result=call(['docker','exec','-u','1000:1000','-e','AIVISIORY_DISPOSABLE_DB=YES','-w','/var/www/html','aivisiory-audit-20261103-scheduler-1','php','-d','zend.exception_ignore_args=1','tests/integration/container_worker_recovery_20261115.php','verify',relative+'/'+mode]);print(result.strip(),flush=True)
 else:
  assert s['ExitCode']==0,'WORKER_EXIT_'+mode
  print(mode+' PASS '+(proof/(mode+'-output.log')).read_text().strip(),flush=True)
 call(['docker','rm',name])
print('PASS actual resource-profiled application workers; own drill containers removed',flush=True)
