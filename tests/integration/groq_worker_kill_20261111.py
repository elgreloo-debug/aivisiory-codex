"""Two independent PHP workers, disposable MySQL and injected fake transport only."""
import datetime,json,os,secrets,subprocess,tempfile,time
from pathlib import Path
ROOT=Path(__file__).resolve().parents[2]
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES':raise SystemExit('DISPOSABLE_DATABASE_REQUIRED')
OUT=ROOT/os.getenv('AIVISIORY_GROQ_RACE_OUT','verification/groq-job-ui-2026-11-11/worker-kill')
if OUT.exists() or not OUT.resolve().is_relative_to((ROOT/'verification').resolve()):raise SystemExit('NEW_PROOF_REQUIRED')
OUT.mkdir(parents=True);env=os.environ.copy();env['AIVISIORY_ENV']='test';env['GROQ_API_KEY']='gsk_'+'x'*32;env.pop('GROQ_API_KEY_FILE',None)
checks=[];ids=None;workers=[];completed=False
def php(code):
 r=subprocess.run(['php','-r',code],cwd=ROOT,env=env,text=True,capture_output=True,timeout=30)
 if r.returncode:raise RuntimeError('PHP_FIXTURE_FAILED')
 return json.loads(r.stdout)
def check(name,ok):
 checks.append({'name':name,'status':'PASS' if ok else 'FAIL'})
 if not ok:raise AssertionError(name)
with tempfile.TemporaryDirectory(prefix='aivisiory-groq-race-') as td:
 temp=Path(td);env['AIVISIORY_BROWSER_FIXTURE_PATH']='/tmp/aivisiory-browser-upload-groq-race-'+secrets.token_hex(8)+'.json'
 def fixture(action):
  r=subprocess.run(['php','tests/support/BrowserUploadFixture.php',action],cwd=ROOT,env=env,text=True,capture_output=True,timeout=30)
  if r.returncode:raise RuntimeError('FIXTURE_FAILED')
  return json.loads(r.stdout)
 try:
  ids=fixture('create');u=ids['user'];p=ids['projects'][0]
  php(f"require 'src/Db.php';$db=AIVisiory\\Infrastructure\\Db::connect();$db->prepare(\"INSERT INTO wallet_accounts(user_id,currency,available_cents) VALUES(?,'USD',1000)\")->execute([{u}]);echo 'true';")
  job={'tenant':ids['tenant'],'user':u,'project':p,'service':'content','facts':[{'source':'USER_INPUT','observed_at':'2026-11-11T00:00:00Z','field':'page_title','value':'Synthetic race'}],'key':secrets.token_hex(16),'price':{'provider':'groq','model':'openai/gpt-oss-120b','currency':'USD','status':'VERIFIED','verified_at':datetime.datetime.now(datetime.timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ'),'source_url':'https://groq.com/pricing','input_per_million_micro_usd':150000,'output_per_million_micro_usd':600000},'reply':json.dumps({'id':'chatcmpl-race-'+secrets.token_hex(16),'object':'chat.completion','model':'openai/gpt-oss-120b','choices':[{'index':0,'finish_reason':'stop','message':{'role':'assistant','content':'{"findings":[]}'}}],'usage':{'prompt_tokens':100,'completion_tokens':10,'total_tokens':110}})}
  job_path=temp/'job.json';job_path.write_text(json.dumps(job));job_path.chmod(0o600);counter=temp/'counter'
  client=temp/'client.json';provider=temp/'provider.json'
  client.write_text(json.dumps({'services':{'content':{'verified':True,'billing_model':'FIXED_PRICE','currency':'USD','client_price_cents':10}}}));provider.write_text(json.dumps(job['price']));client.chmod(0o600);provider.chmod(0o600)
  env['AIVISIORY_GROQ_CLIENT_PRICES_FILE']=str(client);env['AIVISIORY_GROQ_PROVIDER_PRICES_FILE']=str(provider);env['AIVISIORY_RATE_SECRET']='synthetic-consent-secret-'+'x'*40;env['AIVISIORY_GROQ_TEST_MODE']='YES'
  setup="require 'src/Db.php';require 'src/AI/GroqJobRuntime.php';$j=json_decode(file_get_contents("+json.dumps(str(job_path))+"),true);$jobs=AIVisiory\\AI\\GroqJobRuntime::service(AIVisiory\\Infrastructure\\Db::connect());$q=$jobs->quote($j['tenant'],$j['user'],$j['project'],$j['service'],$j['facts'],$j['key']);echo json_encode($jobs->confirm($j['tenant'],$j['user'],$j['project'],$q['job_id'],$q['confirmation_token']));"
  quoted=php(setup);job['id']=quoted['job_id'];job_path.write_text(json.dumps(job))
  code="require 'src/Db.php';require 'src/AI/GroqJobRuntime.php';$j=json_decode(file_get_contents($argv[1]),true);$db=AIVisiory\\Infrastructure\\Db::connect();$reply=$j['reply'];$counter=$argv[2];$send=static function()use($reply,$counter){file_put_contents($counter,\"1\\n\",FILE_APPEND|LOCK_EX);sleep(60);return $reply;};echo json_encode(AIVisiory\\AI\\GroqJobRuntime::service($db)->execute($j['id'],$send));"
  args=['php','-r',code,str(job_path),str(counter)];worker=subprocess.Popen(args,cwd=ROOT,env=env,text=True,stdout=subprocess.PIPE,stderr=subprocess.PIPE);workers=[worker]
  for _ in range(100):
   if counter.exists():break
   if worker.poll() is not None:raise RuntimeError('WORKER_EXIT_BEFORE_TRANSPORT')
   time.sleep(.05)
  check('worker entered injected transport',counter.exists());worker.kill();worker.communicate(timeout=5);check('own worker actually killed',worker.returncode<0)
  state=php("require 'src/Db.php';require 'src/AI/GroqJobRuntime.php';$d=AIVisiory\\Infrastructure\\Db::connect();$jobs=AIVisiory\\AI\\GroqJobRuntime::service($d);$id='"+job['id']+"';$before=$d->query(\"SELECT state FROM groq_execution_jobs WHERE id='\".$id.\"'\")->fetchColumn();$d->prepare('UPDATE groq_execution_jobs SET started_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 10 MINUTE) WHERE id=?')->execute([$id]);$jobs->recover(300);echo json_encode(['before'=>$before,'after'=>$jobs->status("+str(ids['tenant'])+","+str(u)+","+str(p)+",$id),'replay'=>$jobs->execute($id,fn()=>throw new RuntimeException('MUST_NOT_DISPATCH'))]);")
  check('crash leaves RUNNING before recovery',state['before']=='RUNNING');check('recovery requires review',state['after']['state']=='REVIEW_REQUIRED' and state['after']['error_code']=='GROQ_WORKER_LOST');check('replay cannot dispatch',state['replay']['dispatched'] is False);check('one provider attempt marker',counter.read_text().splitlines()==['1'])
  balances=php(f"require 'src/Db.php';$db=AIVisiory\\Infrastructure\\Db::connect();$w=$db->query('SELECT id,available_cents,reserved_cents FROM wallet_accounts WHERE user_id={u}')->fetch(PDO::FETCH_ASSOC);echo json_encode(['wallet'=>$w,'reports'=>(int)$db->query('SELECT COUNT(*) FROM service_runs WHERE project_id={p}')->fetchColumn(),'events'=>(int)$db->query('SELECT COUNT(*) FROM wallet_ledger WHERE wallet_id='.(int)$w['id'])->fetchColumn()]);")
  check('no report or debit after kill',balances['reports']==0 and balances['events']==1 and int(balances['wallet']['available_cents'])==990 and int(balances['wallet']['reserved_cents'])==10)
  completed=True
 finally:
  for worker in workers:
   if worker.poll() is None:worker.kill();worker.communicate()
  if ids:
   php(f"require 'src/Db.php';$db=AIVisiory\\Infrastructure\\Db::connect();$db->prepare('DELETE FROM groq_execution_jobs WHERE project_id=?')->execute([{ids['projects'][0]}]);$db->prepare('DELETE FROM service_runs WHERE project_id=?')->execute([{ids['projects'][0]}]);$q=$db->prepare('SELECT id FROM wallet_accounts WHERE user_id=?');$q->execute([{ids['user']}]);$w=$q->fetchColumn();if($w){{foreach(['wallet_ledger','billable_operations'] as $t)$db->prepare('DELETE FROM '.$t.' WHERE wallet_id=?')->execute([$w]);$db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$w]);}}echo 'true';")
   fixture('cleanup')
  (OUT/'race.json').write_text(json.dumps({'status':'PASS' if completed else 'FAIL','checks':checks,'scope':'Actual SIGKILL of own PHP worker during injected transport;elapsed recovery interval simulated by timestamp;reservation retained;no external requests'},indent=2)+'\n')
print(json.dumps({'status':'PASS','checks':len(checks),'real_provider_calls':0}))
