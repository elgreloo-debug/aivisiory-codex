"""Own disposable MySQL + actual HTTP/Chromium; injected provider only."""
import json,os,secrets,subprocess,tempfile,time,urllib.request,datetime
from pathlib import Path
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[1];OUT=ROOT/os.getenv('AIVISIORY_GROQ_JOB_UI_OUT','verification/groq-job-ui-2026-11-11/operator-http')
if OUT.exists() or not OUT.resolve().is_relative_to((ROOT/'verification').resolve()):raise SystemExit('NEW_PROOF_REQUIRED')
OUT.mkdir(parents=True);ENV=os.environ.copy()
for k in ['DOCKER_HOST','DOCKER_CONTEXT','DOCKER_TLS','DOCKER_TLS_VERIFY','DOCKER_CERT_PATH']:ENV.pop(k,None)
D=['docker','--host=unix:///var/run/docker.sock'];container='aivisiory-audit-20261103-scheduler-1';tag=secrets.token_hex(8);private=ROOT/'.local'/('groq-ui-'+tag);private.mkdir(mode=0o700)
services=['content','keyword_recommendations','content_gaps','search_intent','ai_page_analysis','geo_readiness','ai_mentions','ctr_opportunities','action_plan']
(private/'client.json').write_text(json.dumps({'services':{s:{'verified':True,'billing_model':'FIXED_PRICE','currency':'USD','client_price_cents':20} for s in services}}));(private/'provider.json').write_text(json.dumps({'provider':'groq','model':'openai/gpt-oss-120b','currency':'USD','status':'VERIFIED','verified_at':datetime.datetime.now(datetime.timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ'),'source_url':'https://groq.com/pricing','input_per_million_micro_usd':150000,'output_per_million_micro_usd':600000}))
for p in private.iterdir():p.chmod(0o600)
fp='/tmp/aivisiory-browser-upload-groq-job-'+tag+'.json';cp='/var/www/html/.local/'+private.name
opts={'AIVISIORY_DISPOSABLE_DB':'YES','AIVISIORY_ENV':'test','AIVISIORY_GROQ_TEST_MODE':'YES','AIVISIORY_GROQ_CLIENT_PRICES_FILE':cp+'/client.json','AIVISIORY_GROQ_PROVIDER_PRICES_FILE':cp+'/provider.json','AIVISIORY_RATE_SECRET':'synthetic-test-consent-'+'s'*40,'GROQ_API_KEY':'gsk_'+'x'*32,'AIVISIORY_BROWSER_FIXTURE_PATH':fp}
EXEC=['exec']
for k,v in opts.items():EXEC+=['-e',k+'='+v]
EXEC+=[container];checks=[];ids=None;pid=None;log='/tmp/groq-job-ui-'+tag+'.log';done=False

def cmd(args):
 r=subprocess.run(D+args,env=ENV,cwd=ROOT,text=True,capture_output=True,timeout=60)
 if r.returncode:raise RuntimeError('LOCAL_COMMAND_FAILED '+r.stderr[-400:])
 return r.stdout.strip()
def php(code):return json.loads(cmd(EXEC+['php','-r',code]))
def check(name,ok):
 checks.append({'name':name,'pass':bool(ok)})
 if not ok:raise AssertionError(name)
def fixture(a):return json.loads(cmd(EXEC+['php','tests/support/BrowserUploadFixture.php',a]))
try:
 networks=json.loads(cmd(['inspect','--format','{{json .NetworkSettings.Networks}}',container]));address=next(iter(networks.values()))['IPAddress'];port=cmd(EXEC+['php','-r','$s=stream_socket_server("tcp://0.0.0.0:0");echo parse_url("tcp://".stream_socket_get_name($s,false),PHP_URL_PORT);'])
 pid=cmd(EXEC+['sh','-c','php -S 0.0.0.0:'+port+' -t public scripts/dev_router.php >'+log+' 2>&1 & echo $!']);base='http://'+address+':'+port+'/aivisiory'
 opener=urllib.request.build_opener(urllib.request.ProxyHandler({}))
 for _ in range(40):
  try:opener.open(base+'/login',timeout=1).close();break
  except OSError:time.sleep(.1)
 ids=fixture('create');u=ids['user'];project=ids['projects'][0]
 php(f"require 'src/Db.php';$d=AIVisiory\\Infrastructure\\Db::connect();$d->prepare(\"INSERT INTO wallet_accounts(user_id,currency,available_cents) VALUES(?,'USD',10000)\")->execute([{u}]);echo 'true';")
 with sync_playwright() as pw:
  launch={'executable_path':'/usr/bin/chromium','args':['--no-sandbox','--disable-dev-shm-usage','--disable-background-networking']}
  if ENV.get('HTTP_PROXY'):launch['proxy']={'server':ENV['HTTP_PROXY'],'bypass':'localhost,127.0.0.1,'+address}
  browser=pw.chromium.launch(**launch);context=browser.new_context();context.add_cookies([{'name':'PHPSESSID','value':ids['session'],'url':base,'httpOnly':True,'sameSite':'Lax'}]);page=context.new_page();page.set_default_timeout(15000);errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
  facts=[{'source':'USER_INPUT','field':'page_title','observed_at':'2026-11-11T00:00:00Z','value':'Synthetic observation'}]
  admins=[]
  def admin(role):
   row=php("require 'src/Db.php';$d=AIVisiory\\Infrastructure\\Db::connect();$d->prepare('INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role) VALUES(?,?,?,?)')->execute(['"+role+"-"+tag+"@example.invalid','synthetic','unused','"+role+"']);$id=(int)$d->lastInsertId();session_name('AIVISIORY_PLATFORM');session_start();$_SESSION=['platform_admin_id'=>$id,'platform_role'=>'"+role+"','platform_2fa'=>true,'platform_authenticated_at'=>time(),'csrf'=>bin2hex(random_bytes(32))];$sid=session_id();session_write_close();echo json_encode(['id'=>$id,'sid'=>$sid]);")
   admins.append(row);return row
  operator=admin('operator');auditor=admin('auditor')
  for lang in ['en','ru','uk','ua']:
   page.goto(base+'/analysis-workspace?project_id='+str(project)+'&lang='+lang);config=json.loads(page.locator('#workspace-config').text_content());body={'csrf':config['csrf'],'project_id':project,'report_kind':'service','groq_action':'job_quote','service':'content','facts':facts,'request_key':secrets.token_hex(16),'lang':lang};response=context.request.post(base+'/api/local-reports',data=body);check('quote HTTP200 '+lang,response.status==200);q=response.json();jid=q['job_id'];r=context.request.post(base+'/api/local-reports',data={'csrf':config['csrf'],'project_id':project,'report_kind':'service','groq_action':'job_confirm','job_id':jid,'confirmation_token':q['confirmation_token']});check('confirm HTTP200 '+lang,r.status==200)
   php("require 'src/Db.php';require 'src/AI/GroqJobRuntime.php';$d=AIVisiory\\Infrastructure\\Db::connect();echo json_encode(AIVisiory\\AI\\GroqJobRuntime::service($d)->execute('"+jid+"',static function(){throw new RuntimeException('synthetic timeout');}));")
   context.add_cookies([{'name':'AIVISIORY_PLATFORM','value':auditor['sid'],'url':base,'httpOnly':True,'sameSite':'Lax'}]);r=context.request.get(base+'/admin/groq-review?lang='+lang);check('auditor denied '+lang,r.status==403)
   context.add_cookies([{'name':'AIVISIORY_PLATFORM','value':operator['sid'],'url':base,'httpOnly':True,'sameSite':'Lax'}]);r=page.goto(base+'/admin/groq-review?lang='+lang);check('operator form HTTP200 '+lang,r.status==200);csrf=page.locator('input[name=csrf]').input_value();r=context.request.post(base+'/admin/groq-review',form={'csrf':'wrong','job_id':jid,'evidence_sha256':'a'*64,'reason':'NO_DELIVERABLE','ack':'yes'});check('review CSRF denied '+lang,r.status==403)
   r=context.request.post(base+'/admin/groq-review',form={'csrf':csrf,'job_id':jid,'evidence_sha256':'a'*64,'reason':'NO_DELIVERABLE'});check('review acknowledgement required '+lang,r.status==403)
   page.fill('input[name=job_id]',jid);page.fill('input[name=evidence_sha256]','a'*64);page.check('input[name=ack]');page.click('button');check('review success announced '+lang,bool(page.locator('[role=status]').inner_text()))
   r=context.request.post(base+'/api/local-reports',data={'csrf':config['csrf'],'project_id':project,'report_kind':'service','groq_action':'job_status','job_id':jid});check('customer sees waived terminal job '+lang,r.status==200 and r.json()['state']=='CANCELLED' and r.json()['error_code']=='GROQ_CUSTOMER_CHARGE_WAIVED')
  balance=php("require 'src/Db.php';$d=AIVisiory\\Infrastructure\\Db::connect();echo json_encode($d->query('SELECT available_cents,reserved_cents FROM wallet_accounts WHERE user_id="+str(u)+"')->fetch(PDO::FETCH_ASSOC));");check('no customer debit after four waivers',int(balance['available_cents'])==10000 and int(balance['reserved_cents'])==0)
  check('no browser JS errors',not errors);browser.close()
 done=True
finally:
 if ids:
  php(f"require 'src/Db.php';$d=AIVisiory\\Infrastructure\\Db::connect();$d->prepare('DELETE FROM groq_execution_jobs WHERE user_id=?')->execute([{ids['user']}]);$d->prepare('DELETE FROM service_runs WHERE user_id=?')->execute([{ids['user']}]);$q=$d->prepare('SELECT id FROM wallet_accounts WHERE user_id=?');$q->execute([{ids['user']}]);$w=$q->fetchColumn();if($w){{foreach(['wallet_reconciliation_audit','wallet_ledger','billable_operations'] as $t)$d->prepare('DELETE FROM '.$t.' WHERE wallet_id=?')->execute([$w]);$d->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$w]);}}echo 'true';")
  fixture('cleanup')
 for ad in locals().get('admins',[]):
  php("require 'src/Db.php';$d=AIVisiory\\Infrastructure\\Db::connect();$d->prepare('DELETE FROM platform_admin_audit WHERE admin_id=?')->execute(["+str(ad['id'])+"]);$d->prepare('DELETE FROM platform_administrators WHERE id=?')->execute(["+str(ad['id'])+"]);echo 'true';")
  cmd(['exec',container,'php','-r',"$p=(session_save_path()?:'/tmp').'/sess_"+ad['sid']+"';if(is_file($p))unlink($p);"])
 if pid and pid.isdigit():cmd(['exec',container,'sh','-c','kill '+pid+'; rm -f '+log])
 for p in private.iterdir():p.unlink()
 private.rmdir();(OUT/'result.json').write_text(json.dumps({'status':'PASS' if done else 'FAIL','checks':checks,'real_provider_calls':0,'scope':'Operator HTTP session fixtures,CSRF,role/acknowledgement,manual waiver and customer status in four locales;no real provider'},ensure_ascii=False,indent=2)+'\n')
print(json.dumps({'status':'PASS','checks':len(checks)}))
