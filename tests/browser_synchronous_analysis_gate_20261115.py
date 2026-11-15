"""Two real PHP HTTP servers,one session,DB barrier and browser error/retry;no providers."""
from pathlib import Path
import concurrent.futures,json,os,secrets,subprocess,sys,time,urllib.request
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[1]
sys.path.insert(0,str(ROOT/'scripts'))
from proof_output_guard import output_directory
OUT=output_directory(ROOT,os.getenv('AIVISIORY_SYNC_HTTP_OUT','verification/synchronous-analysis-gate-2026-11-15/http'))
if any(OUT.iterdir()):raise RuntimeError('NEW_PROOF_REQUIRED')
tag=secrets.token_hex(8);private='/tmp/aivisiory-browser-upload-sync-'+tag+'.json'
D=['docker','--host=unix:///var/run/docker.sock'];C='aivisiory-audit-20261103-scheduler-1';EXEC=['exec','-e','AIVISIORY_DISPOSABLE_DB=YES','-e','AIVISIORY_PILOT_LIMITS=YES','-e','AIVISIORY_BROWSER_FIXTURE_PATH='+private,C]
checks=[];servers=[];ids=None;holder=None;pool=None;future=None;done=False;cleanup=[];page_errors=[]
def command(args):
 p=subprocess.run(D+args,cwd=ROOT,capture_output=True,text=True,timeout=30)
 if p.returncode:raise RuntimeError('LOCAL_COMMAND_FAILED '+p.stderr[-300:])
 return p.stdout.strip()
def fixture(action):return json.loads(command(EXEC+['php','tests/support/BrowserUploadFixture.php',action]))
def support(action):return json.loads(command(EXEC+['php','tests/support/SyncAdmissionHttpFixture20261115.php',action]))
def check(name,ok):
 checks.append({'name':name,'pass':bool(ok)})
 if not ok:raise AssertionError(name)
try:
 networks=json.loads(command(['inspect','--format','{{json .NetworkSettings.Networks}}',C]));addresses=[v['IPAddress'] for v in networks.values() if v.get('IPAddress')]
 if len(addresses)!=1:raise RuntimeError('ONE_LOCAL_ADDRESS_REQUIRED')
 address=addresses[0]
 for i in range(2):
  port=command(EXEC+['php','-r','$s=stream_socket_server("tcp://0.0.0.0:0");echo parse_url("tcp://".stream_socket_get_name($s,false),PHP_URL_PORT);']);log='/tmp/sync-http-'+tag+'-'+str(i)+'.log'
  if not port.isdigit():raise RuntimeError('PORT')
  pid=command(EXEC+['sh','-c','php -S 0.0.0.0:'+port+' -t public scripts/dev_router.php >'+log+' 2>&1 & echo $!'])
  if not pid.isdigit() or int(pid)<2:raise RuntimeError('OWN_PID')
  servers.append({'base':'http://'+address+':'+port+'/aivisiory','pid':pid,'log':log})
 opener=urllib.request.build_opener(urllib.request.ProxyHandler({}))
 for server in servers:
  for _ in range(40):
   try:opener.open(server['base']+'/login?lang=en',timeout=1).close();break
   except OSError:time.sleep(.1)
  else:raise RuntimeError('SERVER_NOT_READY')
 ids=fixture('create');project=ids['projects'][0];a,b=[s['base'] for s in servers]
 with sync_playwright() as p:
  options={'executable_path':'/usr/bin/chromium','headless':True,'args':['--no-sandbox','--disable-dev-shm-usage','--disable-background-networking']}
  if os.getenv('HTTP_PROXY'):options['proxy']={'server':os.environ['HTTP_PROXY'],'bypass':'localhost,127.0.0.1,'+address}
  browser=p.chromium.launch(**options);context=browser.new_context();context.add_cookies([{'name':'PHPSESSID','value':ids['session'],'url':b,'httpOnly':True,'sameSite':'Lax'}]);page=context.new_page();page.set_default_timeout(10000);page.on('pageerror',lambda e:page_errors.append(str(e)));response=page.goto(b+'/analysis-workspace?project_id='+str(project)+'&lang=en');check('workspace200',response.status==200);c=page.locator('#workspace-config').evaluate('(e)=>JSON.parse(e.textContent)');csrf=c['csrf']
  history=[{'date':'2026-01-01','value':100},{'date':'2026-01-02','value':50}];first={'csrf':csrf,'project_id':project,'report_kind':'service','service':'decline_detection','data':{'history':history},'request_key':secrets.token_hex(16),'lang':'en'}
  holder=subprocess.Popen(D+['exec','-i',*EXEC[1:],'php','tests/support/SyncAdmissionHttpFixture20261115.php','row-hold'],cwd=ROOT,stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
  check('own DB barrier ready',holder.stdout.readline().strip()=='ROW_HELD')
  def first_request():
   req=urllib.request.Request(a+'/api/local-reports',data=json.dumps(first).encode(),headers={'Content-Type':'application/json','Cookie':'PHPSESSID='+ids['session']},method='POST')
   with urllib.request.build_opener(urllib.request.ProxyHandler({})).open(req,timeout=40) as r:return r.status,json.loads(r.read())
  pool=concurrent.futures.ThreadPoolExecutor(max_workers=1);future=pool.submit(first_request)
  for _ in range(30):
   if support('held')['held']:break
   time.sleep(.05)
  else:raise RuntimeError('REAL_HTTP_DID_NOT_ACQUIRE_GATE')
  check('real first HTTP pending',not future.done())
  start=time.monotonic();read=context.request.get(b+'/api/local-reports?project_id='+str(project)+'&report_kind=service');check('same-session GET proceeds while analysis blocked',read.status==200 and time.monotonic()-start<3)
  for query in ['report_kind=service&report_id=1&format=pdf','report_kind=service&report_id=1&format=csv','report_kind=service&compare_baseline=1&compare_current=2','report_kind=service&compare_baseline=1&compare_current=2&format=pdf','report_kind=page_set&report_id=1&format=pdf']:
   r=context.request.get(b+'/api/local-reports?project_id='+str(project)+'&'+query)
   check('heavy GET shares POST slot '+query,r.status==429 and r.json()['error']=='SYNCHRONOUS_ANALYSIS_BUSY' and r.headers.get('retry-after')=='1')
   check('busy exports have no download header '+query,'content-disposition' not in r.headers)
  for lang in ['en','ru','uk','ua']:
   nav=context.request.get(b+'/api/local-reports?project_id='+str(project)+'&report_kind=service&report_id=1&format=pdf&lang='+lang,headers={'Sec-Fetch-Mode':'navigate'})
   check('localized navigation busy '+lang,nav.status==429 and 'text/html' in nav.headers.get('content-type','') and 'SYNCHRONOUS_' not in nav.text() and '<main><h1>' in nav.text() and 'content-disposition' not in nav.headers)
   page.goto(b+'/analysis-workspace?project_id='+str(project)+'&lang='+lang);panel=page.locator('#service-form').locator('xpath=ancestor::details[1]');panel.evaluate('(e)=>e.open=true');page.select_option('#service-select','decline_detection');page.fill('#service-field-history',json.dumps(history));c=page.locator('#workspace-config').evaluate('(e)=>JSON.parse(e.textContent)')
   with page.expect_response(lambda r:'/api/local-reports' in r.url and r.request.method=='POST') as response:page.click('#service-run')
   r=response.value;check('cross-server busy429 '+lang,r.status==429 and r.json()['error']=='SYNCHRONOUS_ANALYSIS_BUSY');check('short retry header '+lang,r.headers.get('retry-after')=='1');page.wait_for_function('(text)=>document.getElementById("service-message").textContent===text',arg=c['service_errors']['analysis_busy']);check('localized API and UI '+lang,r.json()['message']==c['service_errors']['analysis_busy']);check('alert and focus '+lang,page.locator('#service-message').evaluate('(e)=>e===document.activeElement&&e.getAttribute("role")==="alert"'))
  for kind in ['local','page_set']:
   r=context.request.post(b+'/api/local-reports',data={'csrf':csrf,'project_id':project,'report_kind':kind});check('same slot covers '+kind,r.status==429 and r.json()['error']=='SYNCHRONOUS_ANALYSIS_BUSY')
  r=context.request.post(b+'/api/local-reports',data={'csrf':csrf,'project_id':project,'report_kind':'service','groq_action':'import'});check('import analysis covered',r.status==429)
  prepare={'csrf':csrf,'project_id':project,'report_kind':'service','groq_action':'prepare','service':'content','facts':[{'source':'USER_INPUT','observed_at':'2026-11-11T00:00:00Z','field':'page_description','value':-0.0}],'lang':'en'}
  r=context.request.post(b+'/api/local-reports',data=prepare);check('provider prepare remains usable without call',r.status==200 and r.json()['provider_called'] is False)
  r=context.request.post(b+'/api/local-reports',data=dict(first,csrf='0'*64));check('CSRF checked before busy',r.status==403)
  check('busy requests persist nothing',support('count')['reports']==0)
  holder.stdin.write('RELEASE\n');holder.stdin.flush();holder.wait(timeout=5);check('barrier no error',holder.returncode==0 and holder.stderr.read()=='');holder=None
  status,saved=future.result(timeout=15);check('first completes once',status==201 and saved['replayed'] is False)
  r=context.request.post(b+'/api/local-reports',data=first);check('retry deduplicates across server/session',r.status==200 and r.json()['replayed'] is True and r.json()['report_id']==saved['report_id'])
  bad=dict(first,request_key=secrets.token_hex(16),data={'history':[]});r=context.request.post(b+'/api/local-reports',data=bad);check('invalid analysis422',r.status==422);check('error releases gate',not support('held')['held'])
  with page.expect_response(lambda r:'/api/local-reports' in r.url and r.request.method=='POST') as retried:page.click('#service-run')
  check('UI retries after slot freed',retried.value.status==201);check('only two successful reports',support('count')['reports']==2)
  urls=support('urls')['url_ids'];html='<html><head><title>Example supplied page</title></head><body><h1>Example page</h1><p>Local supplied text.</p></body></html>'
  local={'csrf':csrf,'project_id':project,'report_kind':'local','url_id':urls[0],'html':html,'request_key':secrets.token_hex(16),'lang':'en'}
  r=context.request.post(b+'/api/local-reports',data=local);check('local analysis saves with gate',r.status==201);check('local success releases gate',not support('held')['held']);r=context.request.post(b+'/api/local-reports',data=local);check('local replay unchanged',r.status==200 and r.json()['replayed'])
  pages={'csrf':csrf,'project_id':project,'report_kind':'page_set','pages':[{'url_id':u,'html':html} for u in urls],'request_key':secrets.token_hex(16),'lang':'ua'}
  r=context.request.post(b+'/api/local-reports',data=pages);check('page-set saves with gate',r.status==201);check('page-set success releases gate',not support('held')['held']);r=context.request.post(b+'/api/local-reports',data=pages);check('page-set replay unchanged',r.status==200 and r.json()['replayed'])
  page_set_id=r.json()['report_id']
  for kind,rid,fmt,mime in [('service',saved['report_id'],'pdf','application/pdf'),('service',saved['report_id'],'csv','text/csv'),('page_set',page_set_id,'pdf','application/pdf')]:
   exported=context.request.get(b+'/api/local-reports?project_id='+str(project)+'&report_kind='+kind+'&report_id='+str(rid)+'&format='+fmt+'&lang=ua')
   check('valid export after release '+kind+fmt,exported.status==200 and mime in exported.headers.get('content-type','') and len(exported.body())>0)
   check('export releases slot '+kind+fmt,not support('held')['held'])
  compared=context.request.get(b+'/api/local-reports?project_id='+str(project)+'&report_kind=service&compare_baseline='+str(saved['report_id'])+'&compare_current='+str(saved['report_id']))
  check('invalid comparison releases slot',compared.status==422 and not support('held')['held'])
  for fmt in ['json','pdf']:
   compared=context.request.get(b+'/api/local-reports?project_id='+str(project)+'&report_kind=service&compare_baseline='+str(saved['report_id'])+'&compare_current='+str(retried.value.json()['report_id'])+'&group_by=__metrics&format='+fmt+'&lang=ru')
   check('valid comparison '+fmt,compared.status==200 and ('application/pdf' if fmt=='pdf' else 'application/json') in compared.headers.get('content-type','') and len(compared.body())>0)
   check('comparison releases slot '+fmt,not support('held')['held'])
  support('worker-hold')
  for lang in ['en','ru','uk','ua']:
   blocked=context.request.get(b+'/api/local-reports?project_id='+str(project)+'&report_kind=service&report_id='+str(saved['report_id'])+'&format=pdf&lang='+lang)
   check('active worker blocks HTTP export '+lang,blocked.status==429 and blocked.json()['error']=='SYNCHRONOUS_ANALYSIS_BUSY' and bool(blocked.json()['message']))
  blocked=context.request.post(b+'/api/local-reports',data=first)
  check('active worker blocks HTTP analysis',blocked.status==429 and blocked.json()['error']=='SYNCHRONOUS_ANALYSIS_BUSY')
  read=context.request.get(b+'/api/local-reports?project_id='+str(project)+'&report_kind=service&report_id='+str(saved['report_id']))
  check('active worker allows ordinary reads',read.status==200)
  support('worker-stop')
  retried_after_worker=context.request.post(b+'/api/local-reports',data=first)
  check('terminal worker releases HTTP admission',retried_after_worker.status==200 and retried_after_worker.json()['replayed'])
  check('no page errors',not page_errors);browser.close()
 done=True
finally:
 if holder:
  try:holder.stdin.write('RELEASE\n');holder.stdin.flush();holder.wait(timeout=5)
  except Exception:holder.kill();holder.wait(timeout=5)
 if future:
  try:future.result(timeout=15)
  except Exception:pass
 if pool:pool.shutdown(wait=True)
 if ids:
  try:support('cleanup');fixture('cleanup')
  except Exception as e:cleanup.append(type(e).__name__)
 for server in servers:
  try:command(['exec',C,'kill',server['pid']]);command(['exec',C,'rm','-f',server['log']])
  except Exception as e:cleanup.append(type(e).__name__)
 (OUT/'browser.json').write_text(json.dumps({'completed':done,'checks':checks,'cleanup_errors':cleanup,'page_errors':page_errors,'scope':'Actual two-server/same-session HTTP,DB-blocked real POST,busy localization/UI/read/control/retry/error cleanup;not queued+sync combined budget or host CPU/RSS guarantee'},ensure_ascii=False,indent=2)+'\n')
 if cleanup:raise RuntimeError('OWN_CLEANUP_FAILED')
print(json.dumps({'status':'PASS','checks':len(checks)}))
