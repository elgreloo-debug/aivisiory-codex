"""Own disposable MySQL + actual HTTP/Chromium; injected provider only."""
import json,os,secrets,subprocess,tempfile,time,urllib.request,datetime
from pathlib import Path
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[1];OUT=ROOT/os.getenv('AIVISIORY_GROQ_JOB_UI_OUT','verification/groq-job-ui-2026-11-11/browser')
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
 server_exec=[x.replace('AIVISIORY_GROQ_TEST_MODE=YES','AIVISIORY_GROQ_TEST_MODE=NO') for x in EXEC] if os.getenv('AIVISIORY_GROQ_DISABLED_RECOVERY_ONLY')=='YES' else EXEC
 pid=cmd(server_exec+['sh','-c','php -S 0.0.0.0:'+port+' -t public scripts/dev_router.php >'+log+' 2>&1 & echo $!']);base='http://'+address+':'+port+'/aivisiory'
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
  if os.getenv('AIVISIORY_GROQ_DISABLED_RECOVERY_ONLY')=='YES':
   (private/'facts.json').write_text(json.dumps(facts));(private/'facts.json').chmod(0o600)
   for lang in ['en','ru','uk','ua']:
    seeded=php("require 'src/Db.php';require 'src/AI/GroqJobRuntime.php';$d=AIVisiory\\Infrastructure\\Db::connect();$jobs=AIVisiory\\AI\\GroqJobRuntime::service($d);$facts=json_decode(file_get_contents('"+cp+"/facts.json'),true);$q=$jobs->quote("+str(ids['tenant'])+","+str(u)+","+str(project)+",'content',$facts,bin2hex(random_bytes(16)));echo json_encode($jobs->confirm("+str(ids['tenant'])+","+str(u)+","+str(project)+",$q['job_id'],$q['confirmation_token']));")
    jid=seeded['job_id'];page.goto(base+'/analysis-workspace?project_id='+str(project)+'&lang='+lang);page.locator('#groq-job').evaluate('(x)=>x.open=true');config=json.loads(page.locator('#workspace-config').text_content());t=json.loads(page.locator('#groq-job-text').text_content())
    check('disabled creation hidden '+lang,page.locator('#groq-job-create').is_hidden() and page.locator('#groq-job-quote').is_disabled());check('recovery available while dispatch disabled '+lang,page.locator('#groq-job-load').is_enabled());page.fill('#groq-job-id',jid);page.click('#groq-job-load');page.get_by_text(t['QUEUED']+' '+t['test'],exact=True).wait_for();check('disabled-mode consent remains blocked '+lang,page.locator('#groq-job-confirm').is_disabled());page.click('#groq-job-cancel');page.get_by_text(t['CANCELLED']+' '+t['test'],exact=True).wait_for();page.click('#groq-job-new');check('another lookup focused '+lang,page.locator('#groq-job-id').evaluate('(x)=>x===document.activeElement'))
    denied=context.request.post(base+'/api/local-reports',data={'csrf':config['csrf'],'project_id':project,'report_kind':'service','groq_action':'job_quote','service':'content','facts':facts,'request_key':secrets.token_hex(16)});check('backend also blocks new quote '+lang,denied.status==503)
    for width in [390,1280]:page.set_viewport_size({'width':width,'height':900});check('disabled recovery responsive '+lang+str(width),page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'))
   balance=php("require 'src/Db.php';$d=AIVisiory\\Infrastructure\\Db::connect();echo json_encode($d->query('SELECT available_cents,reserved_cents FROM wallet_accounts WHERE user_id="+str(u)+"')->fetch(PDO::FETCH_ASSOC));");check('all unstarted reserves released',int(balance['available_cents'])==10000 and int(balance['reserved_cents'])==0)
  else:
   for lang in ['en','ru','uk','ua']:
    page.goto(base+'/analysis-workspace?project_id='+str(project)+'&lang='+lang);page.locator('#groq-job').evaluate('(x)=>x.open=true');t=json.loads(page.locator('#groq-job-text').text_content());config=json.loads(page.locator('#workspace-config').text_content())
    check('confirm initially disabled '+lang,page.locator('#groq-job-confirm').is_disabled());page.fill('#groq-job-facts','{}');page.click('#groq-job-quote');page.get_by_text(t['error'],exact=True).wait_for();check('validation announced and focused '+lang,page.locator('#groq-job-message').evaluate('(x)=>x===document.activeElement&&x.getAttribute("role")==="alert"'))
    for s in ([] if os.getenv('AIVISIORY_GROQ_BOUNDARIES_ONLY')=='YES' else json.loads(os.getenv('AIVISIORY_GROQ_UI_SERVICES',json.dumps(services)))):
     page.select_option('#groq-job-service',s);page.fill('#groq-job-facts',json.dumps(facts));page.click('#groq-job-quote');page.wait_for_function('()=>!document.getElementById("groq-job-consent").disabled');jid=page.input_value('#groq-job-id');check('price precedes consent '+lang+s,'0' in page.locator('#groq-job-price').inner_text() and page.locator('#groq-job-confirm').is_disabled());check('input frozen '+lang+s,page.locator('#groq-job-facts').is_disabled())
     page.check('#groq-job-consent');page.click('#groq-job-confirm');page.get_by_text(t['QUEUED']+' '+t['test'],exact=True).wait_for()
     reply={'id':'chatcmpl-ui-'+secrets.token_hex(16),'object':'chat.completion','model':'openai/gpt-oss-120b','choices':[{'index':0,'finish_reason':'stop','message':{'role':'assistant','content':json.dumps({'findings':[{'finding':'Review supplied field','evidence_refs':['fact_0'],'confidence':'LOW','recommendation':'Review this supplied observation','verification_method':'Compare with its source'}]})}}],'usage':{'prompt_tokens':100,'completion_tokens':50,'total_tokens':150}}
     (private/'reply.json').write_text(json.dumps(reply));(private/'reply.json').chmod(0o600)
     result=php("require 'src/Db.php';require 'src/AI/GroqJobRuntime.php';$d=AIVisiory\\Infrastructure\\Db::connect();$jobs=AIVisiory\\AI\\GroqJobRuntime::service($d);echo json_encode($jobs->execute('"+jid+"',fn()=>file_get_contents('"+cp+"/reply.json')));")
     check('atomic completion '+lang+s,result['state']=='SUCCEEDED');page.click('#groq-job-refresh');page.locator('#groq-job-report').wait_for(state='visible');check('report same origin '+lang+s,page.locator('#groq-job-report').get_attribute('href').startswith(base.split('/aivisiory')[0]+'/aivisiory/analysis-workspace?'))
     page.click('#groq-job-new')
    if os.getenv('AIVISIORY_GROQ_BOUNDARIES_ONLY')=='YES':
     page.fill('#groq-job-facts',json.dumps(facts));lost_ids=[]
     def lose(route):
      r=route.fetch();lost_ids.append(r.json()['job_id']);route.abort()
     page.route('**/api/local-reports',lose);page.click('#groq-job-quote');page.get_by_text(t['offline'],exact=True).wait_for();check('lost quote locks source '+lang,page.locator('#groq-job-facts').is_disabled());page.unroute('**/api/local-reports',lose);page.click('#groq-job-quote');page.wait_for_function('()=>!document.getElementById("groq-job-consent").disabled');jid=page.input_value('#groq-job-id');check('lost quote replay same job '+lang,lost_ids==[jid])
     page.check('#groq-job-consent');page.route('**/api/local-reports',lose);page.click('#groq-job-confirm');page.get_by_text(t['offline'],exact=True).wait_for();page.unroute('**/api/local-reports',lose);page.click('#groq-job-refresh');page.get_by_text(t['QUEUED']+' '+t['test'],exact=True).wait_for();check('lost confirmation recovered by status '+lang,lost_ids==[jid,jid]);page.click('#groq-job-cancel');page.get_by_text(t['CANCELLED']+' '+t['test'],exact=True).wait_for();check('cancel prevents confirmation '+lang,page.locator('#groq-job-confirm').is_disabled());page.click('#groq-job-new')
     # Reload and resume using a job ID without storing facts or consent in local storage.
     page.fill('#groq-job-facts',json.dumps(facts));page.click('#groq-job-quote');page.wait_for_function('()=>!document.getElementById("groq-job-consent").disabled');jid=page.input_value('#groq-job-id');page.reload();page.locator('#groq-job').evaluate('(x)=>x.open=true');page.fill('#groq-job-id',jid);page.route('**/api/local-reports',lose);page.click('#groq-job-load');page.get_by_text(t['offline'],exact=True).wait_for();page.unroute('**/api/local-reports',lose);check('lost lookup stays retryable '+lang,page.locator('#groq-job-load').is_enabled());page.click('#groq-job-load');page.get_by_text(t['QUOTED']+' '+t['test'],exact=True).wait_for();check('lookup does not invent consent '+lang,page.locator('#groq-job-confirm').is_disabled());page.click('#groq-job-cancel');page.get_by_text(t['CANCELLED']+' '+t['test'],exact=True).wait_for();page.click('#groq-job-new')
    for field in ['service','facts','id','consent']:check('accessible label '+lang+field,page.locator('label[for="groq-job-'+field+'"]').count()==1)
    for width in [390,1280]:page.set_viewport_size({'width':width,'height':900});check('responsive '+lang+str(width),page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'))
  body={'csrf':'wrong','project_id':project,'report_kind':'service','groq_action':'job_status','job_id':jid};r=context.request.post(base+'/api/local-reports',data=body);check('CSRF denied',r.status==403)
  body['csrf']=config['csrf'];body['client_price_cents']=1;r=context.request.post(base+'/api/local-reports',data=body);check('client price rejected',r.status==422)
  check('no browser JS errors',not errors);browser.close()
 done=True
finally:
 if ids:
  php(f"require 'src/Db.php';$d=AIVisiory\\Infrastructure\\Db::connect();$d->prepare('DELETE FROM groq_execution_jobs WHERE user_id=?')->execute([{ids['user']}]);$d->prepare('DELETE FROM service_runs WHERE user_id=?')->execute([{ids['user']}]);$q=$d->prepare('SELECT id FROM wallet_accounts WHERE user_id=?');$q->execute([{ids['user']}]);$w=$q->fetchColumn();if($w){{foreach(['wallet_reconciliation_audit','wallet_ledger','billable_operations'] as $t)$d->prepare('DELETE FROM '.$t.' WHERE wallet_id=?')->execute([$w]);$d->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$w]);}}echo 'true';")
  fixture('cleanup')
 if pid and pid.isdigit():cmd(['exec',container,'sh','-c','kill '+pid+'; rm -f '+log])
 for p in private.iterdir():p.unlink()
 private.rmdir();(OUT/'result.json').write_text(json.dumps({'status':'PASS' if done else 'FAIL','checks':checks,'real_provider_calls':0,'scope':'36 synthetic UI-to-HTTP-to-DB-to-injected-worker executions;not live model quality or manual accessibility'},ensure_ascii=False,indent=2)+'\n')
print(json.dumps({'status':'PASS','checks':len(checks)}))
