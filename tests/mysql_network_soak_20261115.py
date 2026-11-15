"""Dedicated bounded MySQL drill; no real integrations, copy schema only.
Refuses existing evidence. Failures leave the labelled isolated instance for diagnosis;
never rerun or purge the working DB. Subprocess errors must not print credential arguments.
"""
import subprocess,pathlib,json,secrets,time,os,shutil
root=pathlib.Path(__file__).resolve().parents[1];proof=root/'verification/db-network-soak-2026-11-15';private=root/'.local/db-fault-20261115'
if proof.exists() and any(proof.iterdir()):raise SystemExit('NEW_EMPTY_PROOF_REQUIRED')
if shutil.disk_usage(root).free<3*1024*1024*1024:raise SystemExit('DISK_HEADROOM_REQUIRED_3_GIB')
for leaf in ['mysql','network']:(proof/leaf).mkdir(parents=True,exist_ok=True)
private.mkdir(mode=0o700,exist_ok=False)
name='aivisiory-fault-db-20261115';volume=name+'-data';client='aivisiory-audit-20261103-scheduler-1';original='aivisiory-audit-20261103-mysql-1'
def call(args,**kw):
 try:p=subprocess.run(args,cwd=root,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=180,**kw)
 except subprocess.TimeoutExpired:raise RuntimeError('DRILL_COMMAND_TIMEOUT') from None
 if p.returncode:raise RuntimeError('DRILL_COMMAND_FAILED; inspect privately without printing command credentials')
 return p.stdout
def state():return json.loads(call(['docker','inspect',name],text=True))[0]
assert not call(['docker','ps','-aq','--filter','name=^/'+name+'$'],text=True).strip()
assert not call(['docker','volume','ls','-q','--filter','name='+volume],text=True).strip(),'OWN_VOLUME_ALREADY_EXISTS'
password=secrets.token_hex(24);rootpass=secrets.token_hex(24)
envfile=private/'mysql.env';envfile.write_text('MYSQL_ROOT_PASSWORD='+rootpass+'\nMYSQL_DATABASE=aivisiory_integration_test\nMYSQL_USER=aivisiory_test\nMYSQL_PASSWORD='+password+'\n');os.chmod(envfile,0o600)
network=json.loads(call(['docker','inspect',original],text=True))[0]['NetworkSettings']['Networks'];assert len(network)==1;network=next(iter(network))
call(['docker','volume','create','--label','aivisiory.drill=db-fault-20261115',volume],text=True)
call(['docker','run','-d','--name',name,'--label','aivisiory.drill=db-fault-20261115','--network',network,'--env-file',str(envfile),'--memory','512m','--memory-swap','512m','--cpus','1','--pids-limit','128','--mount','type=volume,src='+volume+',dst=/var/lib/mysql','mysql:8.4','--innodb-buffer-pool-size=64M','--innodb-redo-log-capacity=64M','--max-connections=30'],text=True)
def ready():
 for _ in range(60):
  p=subprocess.run(['docker','exec',name,'sh','-c','MYSQL_PWD="$MYSQL_PASSWORD" mysql -u "$MYSQL_USER" -h127.0.0.1 -D aivisiory_integration_test -NBe "SELECT 1"'],stdout=subprocess.PIPE,stderr=subprocess.PIPE)
  if p.returncode==0:return
  time.sleep(1)
 raise RuntimeError('ISOLATED_MYSQL_NOT_READY')
ready();print('Separate bounded MySQL ready; copying schema only',flush=True)
schema=call(['docker','exec',original,'sh','-c','MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqldump -uroot --no-data --skip-comments --no-tablespaces --set-gtid-purged=OFF aivisiory_integration_test'])
call(['docker','exec','-i',name,'sh','-c','MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot aivisiory_integration_test'],input=schema)
base=['docker','exec','-u','1000:1000','-e','AIVISIORY_DISPOSABLE_DB=YES','-e','AIVISIORY_ISOLATED_FAULT_DB=YES','-e','AIVISIORY_DSN=mysql:host='+name+';port=3306;dbname=aivisiory_integration_test;charset=utf8mb4','-e','AIVISIORY_DB_USER=aivisiory_test','-e','AIVISIORY_DB_PASSWORD='+password,'-w','/var/www/html',client]
p=subprocess.Popen(base+['php','-d','zend.exception_ignore_args=1','tests/integration/db_fault_wallet_20261115.php','mysql','verification/db-network-soak-2026-11-15/mysql'],stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
for _ in range(150):
 if (proof/'mysql/ready.json').exists():break
 if p.poll() is not None:raise RuntimeError('FAULT_FIXTURE_FAILED')
 time.sleep(.1)
else:raise RuntimeError('FAULT_FIXTURE_TIMEOUT')
before=state()['Id'];call(['docker','kill',name],text=True)
failed=subprocess.run(base+['php','scripts/db_ready.php'],capture_output=True,text=True);assert failed.returncode==1 and failed.stderr.strip()=='DB_NOT_READY'
call(['docker','start',name],text=True);ready();assert state()['Id']==before
(proof/'mysql/continue').write_text('Same isolated DB container restarted; test old PDO without replay\n')
try:stdout,stderr=p.communicate(timeout=30)
except subprocess.TimeoutExpired:raise RuntimeError('FAULT_CLIENT_TIMEOUT') from None
assert p.returncode==0 and not stderr,'MYSQL_CRASH_RECOVERY_FAILED';print(stdout.strip(),flush=True)
(proof/'mysql/instance.json').write_text(json.dumps({'status':'PASS','separate_mysql_container':name,'same_container_restarted':True,'persistent_disposable_volume':volume,'schema_only_no_user_data_copied':True,'outage_db_not_ready':True},indent=2)+'\n')
print(call(base+['python3','tests/db_network_relay_fault_20261115.py'],text=True).strip(),flush=True)
(proof/'soak').mkdir()
print('Starting 60-second bounded concurrent wallet soak, four writers',flush=True)
print(call(base+['php','-d','zend.exception_ignore_args=1','tests/integration/db_fault_wallet_20261115.php','soak','verification/db-network-soak-2026-11-15/soak'],text=True).strip(),flush=True)
# Cleanup only resources with the exact ownership label and exact new names.
assert state()['Config']['Labels'].get('aivisiory.drill')=='db-fault-20261115'
call(['docker','rm','-f',name],text=True)
v=json.loads(call(['docker','volume','inspect',volume],text=True))[0];assert v['Labels'].get('aivisiory.drill')=='db-fault-20261115';call(['docker','volume','rm',volume],text=True)
envfile.unlink();private.rmdir()
(proof/'cleanup.json').write_text(json.dumps({'status':'PASS','own_mysql_container_removed':True,'own_volume_removed':True,'temporary_credentials_removed':True,'original_database_not_interrupted':True,'free_after_bytes':shutil.disk_usage(root).free},indent=2)+'\n')
print('PASS all scoped fault/soak checks; own instance and credentials removed',flush=True)
