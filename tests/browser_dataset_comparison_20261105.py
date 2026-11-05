"""Real local HTTP/Chromium comparison UI, saved data, authorization, locales and exports."""
from pathlib import Path
import base64,json,os,secrets,socket,subprocess,time
from selenium import webdriver
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.chrome.service import Service
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import WebDriverWait
root=Path(__file__).resolve().parents[1];out=root/os.getenv('AIVISIORY_COMPARISON_OUT','verification/dataset-comparison-2026-11-05');checks=[];driver=None;server=None;ids=None;completed=False;smoke=os.getenv('AIVISIORY_COMPARISON_BROWSER_SMOKE')=='YES'
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or 'dbname=aivisiory_integration_test;' not in os.getenv('AIVISIORY_DSN',''):raise SystemExit(77)
if (root/'verification').resolve() not in out.resolve().parents:raise SystemExit('INVALID_OUTPUT_PATH')
out.mkdir(parents=True,exist_ok=True)
if (out/'receipt.json').exists():raise SystemExit('REFUSE_SEALED_OUTPUT')
env=os.environ.copy();env['COMPARISON_TEST_PASSWORD']=secrets.token_hex(24);os.environ['NO_PROXY']=os.getenv('NO_PROXY','')+',127.0.0.1,localhost';os.environ['no_proxy']=os.environ['NO_PROXY']
def php(code):
 pre="require 'src/Db.php';$db=AIVisiory\\Infrastructure\\Db::connect();"
 p=subprocess.run(['php','-r',pre+code],cwd=root,env=env,text=True,capture_output=True)
 if p.returncode:raise RuntimeError(p.stderr)
 return json.loads(p.stdout or 'null')
def check(label,ok):
 checks.append({'name':label,'status':'PASS' if ok else 'FAIL'})
 if not ok:raise AssertionError(label)
def request(path):
 return driver.execute_async_script("const done=arguments[arguments.length-1];fetch(arguments[0],{credentials:'same-origin'}).then(async r=>{const type=r.headers.get('Content-Type')||'';if(type.includes('pdf')){const a=new Uint8Array(await r.arrayBuffer());let binary='';for(const n of a)binary+=String.fromCharCode(n);done({status:r.status,pdf:btoa(binary)});}else done({status:r.status,data:await r.json()});}).catch(e=>done({error:String(e)}));",path)
def submit(a,b,dimension,filters=None):
 driver.execute_script("const f=document.getElementById('dataset-comparison-form');f.elements.compare_baseline.value=arguments[0];f.elements.compare_current.value=arguments[1];f.elements.group_by.value=arguments[2];for(const n of f.querySelectorAll('[name^=filter_]'))n.value='';for(const [key,value] of Object.entries(arguments[3]))f.elements.namedItem('filter_'+key).value=value;f.requestSubmit();",a,b,dimension,filters or {})
 WebDriverWait(driver,20).until(lambda d:d.find_element(By.ID,'dataset-comparison-result').get_attribute('aria-busy') is None)
 return driver.find_element(By.ID,'dataset-comparison-result').text
try:
 ids=php(r'''require 'src/ServiceWorkbench/Store.php';$tag=bin2hex(random_bytes(8));$db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['Compare browser '.$tag]);$t=(int)$db->lastInsertId();$email=$tag.'@example.invalid';$db->prepare('INSERT INTO users(email,password_hash) VALUES(?,?)')->execute([$email,password_hash(getenv('COMPARISON_TEST_PASSWORD'),PASSWORD_DEFAULT)]);$u=(int)$db->lastInsertId();$db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$t,$u]);$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,'example.org']);$p=(int)$db->lastInsertId();$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p,$u]);$f=json_decode(file_get_contents('tests/fixtures/dataset_comparison_20261105/cases.json'),true);$reports=[];foreach(['gsc','ga4'] as $s)foreach(['baseline','current'] as $side)$reports[$s][$side]=AIVisiory\ServiceWorkbench\Store::save($db,$t,$u,$p,$s,$f[$s][$side],bin2hex(random_bytes(16)))['report_id'];$large=$f['gsc']['baseline'];$large['rows']=[];for($i=0;$i<26;$i++){$r=$f['gsc']['baseline']['rows'][0];$r['query']=sprintf('q-%03d',$i);$large['rows'][]=$r;}$reports['large']=AIVisiory\ServiceWorkbench\Store::save($db,$t,$u,$p,'gsc',$large,bin2hex(random_bytes(16)))['report_id'];$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,'https://example.org/a',hash('sha256','https://example.org/a',true)]);$url=(int)$db->lastInsertId();$hf=json_decode(file_get_contents('verification/html-factors-2026-11-05/browser-fixtures.json'),true)['cases']['full'];$reports['html']=AIVisiory\ServiceWorkbench\Store::save($db,$t,$u,$p,'page_seo',$hf['input'],bin2hex(random_bytes(16)),'en',$url)['report_id'];echo json_encode(['tenant'=>$t,'user'=>$u,'project'=>$p,'email'=>$email,'reports'=>$reports]);''')
 with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
 base=f'http://127.0.0.1:{port}/aivisiory';server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(root/'public'),str(root/'scripts/dev_router.php')],cwd=root,env=env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
 for _ in range(60):
  try:
   with socket.create_connection(('127.0.0.1',port),timeout=.2):break
  except OSError:time.sleep(.1)
 options=Options()
 for arg in ['--headless=new','--no-sandbox','--disable-dev-shm-usage','--window-size=1280,900']:options.add_argument(arg)
 driver=webdriver.Chrome(service=Service('/usr/bin/chromedriver'),options=options);driver.set_page_load_timeout(30);driver.set_script_timeout(30)
 driver.get(base+'/login?lang=en');driver.find_element(By.NAME,'email').send_keys(ids['email']);driver.find_element(By.NAME,'password').send_keys(env['COMPARISON_TEST_PASSWORD']);driver.find_element(By.CSS_SELECTOR,'form button[type=submit]').click();WebDriverWait(driver,10).until(lambda d:'/dashboard' in d.current_url)
 for lang in ([] if smoke else ['en','ru','uk']):
  driver.get(base+f'/analysis-workspace?project_id={ids["project"]}&service_report_id={ids["reports"]["html"]}&lang={lang}');driver.execute_script("for(const d of document.querySelectorAll('details'))d.open=true;")
  text=driver.execute_script('return JSON.parse(document.getElementById("dataset-comparison-text").textContent)')
  # Only the shared workspace template changed: explicitly revalidate the previous full HTML case.
  dictionary=driver.execute_script('return JSON.parse(document.getElementById("workspace-config").textContent).factor_presentation.html_local')
  for factor in json.loads((root/'verification/html-factors-2026-11-05/browser-fixtures.json').read_text())['cases']['full']['factor_ids']:
   check('inherited HTML factor '+factor+' '+lang,dictionary['limitations'][factor] in driver.find_element(By.ID,'service-content').text)
  check('comparison form localized '+lang,driver.find_element(By.ID,'dataset-comparison-title').text==text['title'])
  check('all controls labelled '+lang,driver.execute_script("return [...document.querySelectorAll('#dataset-comparison-form input,#dataset-comparison-form select')].every(n=>n.closest('label'));"))
  check('history selection buttons '+lang,len(driver.find_elements(By.CSS_SELECTOR,'#service-report-list button'))>=4)
  ids_g=ids['reports']['gsc'];result=submit(ids_g['baseline'],ids_g['current'],'query')
  check('localized comparison status '+lang,text['states']['PARTIAL_COMPARISON'] in result)
  check('actual query before/after '+lang,'alpha' in result and '5 → 10' in result)
  check('missing group retained '+lang,'old' in result and 'new' in result)
  check('localized limits '+lang,text['page_limit'] in result and text['unverified'] in result)
  check('focus moved to result '+lang,driver.execute_script('return document.activeElement.id')=='dataset-comparison-result')
  pdfurl=driver.find_element(By.ID,'dataset-comparison-pdf').get_attribute('href');export=request(pdfurl);check('authenticated comparison PDF '+lang,export.get('status')==200 and base64.b64decode(export['pdf']).startswith(b'%PDF-'))
  (out/'http-pdf').mkdir(exist_ok=True);(out/'http-pdf'/('gsc-'+lang+'.pdf')).write_bytes(base64.b64decode(export['pdf']))
  field=driver.find_element(By.NAME,'filter_query');field.send_keys('x');check('stale PDF removed after edit '+lang,not driver.find_element(By.ID,'dataset-comparison-pdf').is_displayed())
  result=submit(ids_g['baseline'],ids_g['current'],'query',{'query':'alpha'});check('exact filter '+lang,'alpha' in result and '"query":"beta"' not in result)
  result=submit(ids_g['baseline'],ids_g['current'],'query',{'query':'absent'});check('empty filter state '+lang,text['reasons']['NO_MATCHING_BREAKDOWN'] in result);check('empty filter has no page 1/0 '+lang,' / 0' not in driver.find_element(By.ID,'dataset-comparison-pages').text)
  ga=ids['reports']['ga4'];result=submit(ga['baseline'],ga['current'],'channel');check('GA4 signed revenue '+lang,'100 → -50' in result and 'USD' in result);check('fractional events '+lang,'0.3 → 1' in result)
  large=ids['reports']['large'];submit(large,large,'query');next_button=driver.find_element(By.CSS_SELECTOR,'#dataset-comparison-pages button');next_button.click();WebDriverWait(driver,20).until(lambda d:'q-025' in d.find_element(By.ID,'dataset-comparison-result').text);check('pagination only selected page '+lang,'q-000' not in driver.find_element(By.ID,'dataset-comparison-result').text)
  check('page-bound export '+lang,'comparison_page=2' in driver.find_element(By.ID,'dataset-comparison-pdf').get_attribute('href'))
  submit(ids_g['baseline'],999999999,'query');check('safe error state '+lang,driver.find_element(By.ID,'dataset-comparison-message').text==text['error']);check('no stale result on error '+lang,not driver.find_element(By.ID,'dataset-comparison-result').text)
  for width in [390,1280]:driver.set_window_size(width,900);check('mobile form '+str(width)+' '+lang,driver.execute_script('return document.documentElement.scrollWidth<=innerWidth+1'))
  driver.execute_script("document.querySelector('#dataset-comparison').scrollIntoView({block:'start'})");(out/'screenshots').mkdir(exist_ok=True);driver.save_screenshot(str(out/'screenshots'/('comparison-'+lang+'.png')))
 if smoke:
  driver.get(base+f'/analysis-workspace?project_id={ids["project"]}&lang=en');driver.execute_script("for(const d of document.querySelectorAll('details'))d.open=true;")
  ga=ids['reports']['ga4'];result=submit(ga['baseline'],ga['current'],'channel')
  check('current GA4 signed revenue/currency display','100 → -50 minor currency units USD' in result)
  check('current fractional conversion display','0.3 → 1 count' in result)
  export=request(driver.find_element(By.ID,'dataset-comparison-pdf').get_attribute('href'));check('current GA4 authenticated PDF',export.get('status')==200 and base64.b64decode(export['pdf']).startswith(b'%PDF-'))
  (out/'smoke-pdf').mkdir(exist_ok=True);(out/'smoke-pdf'/'ga4-en.pdf').write_bytes(base64.b64decode(export['pdf']))
 # HTTP inputs must reach server validation, regardless of client controls.
 if not smoke:
  prefix=base+'/api/local-reports?project_id='+str(ids['project'])+'&report_kind=service&compare_baseline='+str(ids['reports']['gsc']['baseline'])+'&compare_current='+str(ids['reports']['gsc']['current'])
  for suffix in ['&group_by=channel','&group_by=query,query','&group_by=query&comparison_page=0','&group_by=query&comparison_filters[query][]=x','&group_by=query&comparison_filters[bogus]=x']:
   response=request(prefix+suffix);check('invalid HTTP '+suffix,response.get('status')==422 and response['data']=={'error':'INVALID_REQUEST'})
 before=php(f"echo json_encode($db->query('SELECT COUNT(*) FROM service_runs WHERE project_id={ids['project']}')->fetchColumn());")
 check('read-only HTTP no report inserted',int(before)==6)
 if not smoke:
  existing=request(base+f'/api/local-reports?project_id={ids["project"]}&report_kind=service&report_id={ids["reports"]["gsc"]["baseline"]}');check('existing report GET preserved',existing.get('status')==200 and existing['data']['result']['service']=='gsc')
  def post(service,data,key):
   return driver.execute_async_script("const done=arguments[arguments.length-1],c=JSON.parse(document.getElementById('workspace-config').textContent);fetch('/aivisiory/api/local-reports',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:c.csrf,project_id:c.project,report_kind:'service',service:arguments[0],data:arguments[1],request_key:arguments[2],lang:c.lang})}).then(async r=>done({status:r.status,data:await r.json()})).catch(e=>done({error:String(e)}));",service,data,key)
  key=secrets.token_hex(16);created=post('history',{},key);check('existing history POST preserved',created.get('status')==201 and created['data']['saved']['result']['metrics']['records']==6)
  replay=post('history',{},key);check('existing POST idempotency preserved',replay.get('status')==200 and replay['data']['report_id']==created['data']['report_id'])
  evil=json.loads((root/'tests/fixtures/dataset_comparison_20261105/cases.json').read_text())['gsc']['baseline'];evil['rows'][0]['query']='<img src=x onerror=alert(1)>';created=post('gsc',evil,secrets.token_hex(16));check('GSC POST for XSS fixture',created.get('status')==201)
  rid=created['data']['report_id'];result=submit(rid,rid,'query');check('XSS label is literal text','<img src=x onerror=alert(1)>' in result and not driver.find_elements(By.CSS_SELECTOR,'#dataset-comparison-result img'))
 completed=True;print('PASS',len(checks),'Chromium/HTTP comparison checks',flush=True)
finally:
 if driver:driver.quit()
 if server:server.terminate();server.wait(timeout=10)
 if ids:
  t,u,p=ids['tenant'],ids['user'],ids['project'];php(f"$db->exec('DELETE FROM service_runs WHERE project_id={p}');$db->exec('DELETE FROM project_urls WHERE project_id={p}');$db->exec('DELETE FROM project_memberships WHERE project_id={p}');$db->exec('DELETE FROM projects WHERE id={p}');$db->exec('DELETE FROM tenant_memberships WHERE tenant_id={t}');$db->exec('DELETE FROM users WHERE id={u}');$db->exec('DELETE FROM tenants WHERE id={t}');echo 'null';")
 (out/('browser-smoke.json' if smoke else 'browser.json')).write_text(json.dumps({'completed':completed,'scope':('Current GA4 currency projection, fractional values and authenticated PDF' if smoke else 'Chromium/local HTTP;3 locales,390/1280,filters/pagination/error/focus/PDF; prior page_seo full-case SSR on modified template'),'checks':checks},ensure_ascii=False,indent=2)+'\n')
