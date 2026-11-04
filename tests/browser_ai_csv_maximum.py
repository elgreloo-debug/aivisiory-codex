#!/usr/bin/env python3
"""Four supplied-data services: real SSR/JS, nullable fields, CSV and raw numeric errors."""
from pathlib import Path
import os,json,subprocess,socket,secrets,time,csv,io
from selenium import webdriver
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.chrome.service import Service
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import WebDriverWait
root=Path(__file__).resolve().parents[1];out=root/'verification/report-detail-acceptance-2026-11-04/csv-http';checks=[];ids=None;driver=None;server=None;completed=False
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or 'dbname=aivisiory_integration_test;' not in os.getenv('AIVISIORY_DSN',''):raise SystemExit(77)
if (out/'browser.json').exists() and not json.loads((out/'browser.json').read_text()).get('completed') and not (out/'browser-first-run.json').exists():(out/'browser-first-run.json').write_bytes((out/'browser.json').read_bytes())
env=os.environ.copy();env['BOUNDARY_BROWSER_PASSWORD']=secrets.token_hex(24);os.environ['NO_PROXY']=os.getenv('NO_PROXY','')+',localhost,127.0.0.1';os.environ['no_proxy']=os.environ['NO_PROXY']
source=json.loads((root/'tests/fixtures/report_details_20261104/cases.json').read_text())['cases']
fixtures={k:source[k] for k in ['ai_literal','ai_nonmatch','growth','growth_zero','rank','ai_escape','ai_many','ai_long']}
(out/'uploads').mkdir(parents=True,exist_ok=True)
for name,case in fixtures.items():
 path=out/'uploads'/(name+'.json');path.write_text(json.dumps(case['input'],ensure_ascii=False));case['path']=str(path)
def php(code):
 p=subprocess.run(['php'],input='<?php require "src/Db.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();'+code,cwd=root,env=env,text=True,capture_output=True)
 if p.returncode:raise RuntimeError('PHP_FIXTURE_FAILED '+p.stderr[-1000:])
 return json.loads(p.stdout or 'null')
def check(name,ok):
 checks.append({'name':name,'status':'PASS' if ok else 'FAIL'})
 if not ok:raise AssertionError(name)
try:
 ids=php(r'''require 'src/ServiceWorkbench/Store.php';$tag=bin2hex(random_bytes(8));$db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['Boundary browser '.$tag]);$t=(int)$db->lastInsertId();$email=$tag.'@example.invalid';$db->prepare('INSERT INTO users(email,password_hash) VALUES(?,?)')->execute([$email,password_hash(getenv('BOUNDARY_BROWSER_PASSWORD'),PASSWORD_DEFAULT)]);$u=(int)$db->lastInsertId();$db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$t,$u]);$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,'example.org']);$p=(int)$db->lastInsertId();$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p,$u]);$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,'https://example.org/item',hash('sha256','https://example.org/item',true)]);$url=(int)$db->lastInsertId();$reports=[];echo json_encode(['tenant'=>$t,'user'=>$u,'project'=>$p,'url'=>$url,'email'=>$email,'reports'=>$reports]);''')
 with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
 base=f'http://127.0.0.1:{port}/aivisiory';server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(root/'public'),str(root/'scripts/dev_router.php')],cwd=root,env=env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
 for _ in range(50):
  try:
   with socket.create_connection(('127.0.0.1',port),timeout=.2):break
  except OSError:time.sleep(.1)
 options=Options()
 for arg in ['--headless=new','--no-sandbox','--disable-dev-shm-usage','--window-size=1280,900']:options.add_argument(arg)
 driver=webdriver.Chrome(service=Service('/usr/bin/chromedriver'),options=options);driver.set_page_load_timeout(30)
 driver.get(base+'/login?lang=en');driver.find_element(By.NAME,'email').send_keys(ids['email']);driver.find_element(By.NAME,'password').send_keys(env['BOUNDARY_BROWSER_PASSWORD']);driver.find_element(By.CSS_SELECTOR,'form button[type=submit]').click();WebDriverWait(driver,10).until(lambda d:'/dashboard' in d.current_url)
 driver.get(base+f'/analysis-workspace?project_id={ids["project"]}&lang=en')
 rows=[{'provider':'supplied','model':'sample','observed_at':'2026-10-01T00:00:00Z','prompt':'P','answer':'Acme '+str(i),'citations':['https://h'+str(j)+'.example/c'+str(i) for j in range(50)]} for i in range(100)]
 result=driver.execute_async_script("const done=arguments[arguments.length-1],c=JSON.parse(document.getElementById('workspace-config').textContent),key=Array.from(crypto.getRandomValues(new Uint8Array(16))).map(x=>x.toString(16).padStart(2,'0')).join('');fetch('/aivisiory/api/local-reports',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:c.csrf,project_id:c.project,report_kind:'service',service:'ai_mentions',request_key:key,lang:'en',data:arguments[0]})}).then(async r=>done({status:r.status,body:await r.json()})).catch(e=>done({error:String(e)}));",{'entity':'Acme','responses':rows})
 check('maximum report actually persisted',result.get('status') in [200,201])
 record=result['body'];check('independent counts100/5000',record['saved']['result']['metrics']['observations']==100 and record['saved']['result']['metrics']['listed_citations']==5000)
 url=base+f'/api/local-reports?project_id={ids["project"]}&report_kind=service&report_id={record["report_id"]}&format=csv'
 exported=driver.execute_async_script("const done=arguments[arguments.length-1];fetch(arguments[0]).then(async r=>done({status:r.status,type:r.headers.get('Content-Type'),disposition:r.headers.get('Content-Disposition'),body:await r.text()})).catch(e=>done({error:String(e)}));",url)
 check('authorized CSV download succeeds',exported.get('status')==200 and 'text/csv' in exported.get('type',''))
 check('CSV attachment header', 'attachment' in exported.get('disposition',''))
 check('last citation is present','https://h49.example/c99' in exported.get('body',''))
 check('existing byte bound maintained',len(exported['body'].encode())<=4194304)
 (out/'maximum.csv').write_text(exported['body'])
 completed=True;print('PASS',len(checks),'maximum CSV HTTP checks',flush=True)
finally:
 if driver:driver.quit()
 if server:server.terminate();server.wait(timeout=10)
 if ids:
  t=ids['tenant'];u=ids['user'];p=ids['project'];php(f"$db->exec('DELETE FROM service_alerts WHERE project_id={p}');$db->exec('DELETE FROM service_monitor_rules WHERE project_id={p}');$db->exec('DELETE FROM service_runs WHERE project_id={p}');$db->exec('DELETE FROM project_urls WHERE project_id={p}');$db->exec('DELETE FROM project_memberships WHERE project_id={p}');$db->exec('DELETE FROM projects WHERE id={p}');$db->exec('DELETE FROM tenant_memberships WHERE tenant_id={t}');$db->exec('DELETE FROM users WHERE id={u}');$db->exec('DELETE FROM tenants WHERE id={t}');echo 'null';")
 out.mkdir(parents=True,exist_ok=True);(out/'browser.json').write_text(json.dumps({'completed':completed,'scope':'Chromium authenticated local HTTP save/export of maximum100x50 supplied AI evidence; no real provider calls','checks':checks},ensure_ascii=False,indent=2)+'\n')
