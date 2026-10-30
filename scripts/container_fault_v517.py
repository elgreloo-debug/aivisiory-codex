#!/usr/bin/env python3
"""Kill only our uniquely named disposable worker container; preserve DB/web/volumes."""
import subprocess,json,secrets,time,pathlib
r=pathlib.Path(__file__).resolve().parents[1];tag=secrets.token_hex(6);name='aivisiory-fault-v517-'+tag
base=['docker','compose','-p','aivisiory-dev','--env-file','.local/cloud-test.env','-f','infra/compose.cloud.yml']
def call(args):return subprocess.check_output(args,cwd=r,text=True,stderr=subprocess.STDOUT).strip()
def php(action):return call(base+['exec','-T','-e','AIVISIORY_DISPOSABLE_DB=YES','web','php','tests/integration/container_fault_v517.php',action,tag])
try:
 php('seed');call(base+['run','-d','--name',name,'runner','php','tests/integration/container_fault_v517.php','run',tag])
 deadline=time.monotonic()+40
 while time.monotonic()<deadline:
  if json.loads(php('inspect'))['status']=='RUNNING':break
  time.sleep(.5)
 else:raise RuntimeError('worker did not claim')
 call(['docker','kill','--signal','KILL',name]);state=json.loads(call(['docker','inspect',name]))[0]['State']
 assert not state['Running'] and state['ExitCode']==137,state
 assert json.loads(php('inspect'))['status']=='RUNNING'
 recovery=php('recover')
 (r/'verification/v517/container-fault.json').write_text(json.dumps({'dedicated_container_exit':137,'supervisor_and_child_container_stopped':True,'interrupted_job_preserved_running':True,'explicit_confirmed_stop_required':True,'recovery':recovery,'scope':'Dedicated worker container kill; shared web/MySQL and volumes preserved; not automatic safe retry or whole-host recovery'},indent=2))
 print(recovery)
finally:
 subprocess.run(['docker','rm','-f',name],cwd=r,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
 php('cleanup')
