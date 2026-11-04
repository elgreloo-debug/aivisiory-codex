#!/usr/bin/env python3
"""Four supplied-data services: real SSR/JS, nullable fields, CSV and raw numeric errors."""
from pathlib import Path
import os,json,subprocess,socket,secrets,time,csv,io
from selenium import webdriver
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.chrome.service import Service
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import WebDriverWait
root=Path(__file__).resolve().parents[1];out=root/'verification/report-detail-acceptance-2026-11-04';checks=[];ids=None;driver=None;server=None;completed=False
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
 for lang in ['en','ru','uk']:
  for name,case in fixtures.items():
   driver.get(base+f'/analysis-workspace?project_id={ids["project"]}&lang={lang}')
   driver.execute_script("for(const d of document.querySelectorAll('details'))d.open=true;const s=document.getElementById('service-select');s.value=arguments[0];s.dispatchEvent(new Event('change'));window.__last=null;const original=window.fetch;window.fetch=async(...args)=>{const response=await original(...args);if(args[1]?.method==='POST'&&String(args[0]).includes('local-reports'))window.__last={status:response.status,body:await response.clone().json()};return response;};",case['service'])
   driver.find_element(By.ID,'service-data-file').send_keys(case['path'])
   WebDriverWait(driver,10).until(lambda d:d.execute_script("try{const x=JSON.parse(document.getElementById('service-data').value);return Array.isArray(x.responses)||Array.isArray(x.history)||!!x.observed_at;}catch(_){return false;}"))
   check(name+' ordinary JSON fields editable '+lang,driver.execute_script("return [...document.querySelectorAll('[data-profile-field]')].every(x=>!x.disabled);"))
   driver.find_element(By.ID,'service-run').click();WebDriverWait(driver,20).until(lambda d:d.execute_script('return window.__last!==null'))
   result=driver.execute_script('return window.__last');check(name+' saved '+lang,result['status'] in [200,201]);r=result['body']['saved']['result']
   for path,value in case['expected'].items():
    current=r
    keys=path[1:].split('/') if path.startswith('/') else path.split('.')
    for key in keys:current=current[int(key)] if isinstance(current,list) else current[key]
    check(name+' expected '+path+' '+lang,current==value)
   check(name+' imported source not verified '+lang,r['input_provenance']['independently_verified'] is False)
   rid=result['body']['report_id'];WebDriverWait(driver,10).until(lambda d:str(rid) in d.find_element(By.CSS_SELECTOR,'#service-content h3').text)
   text=driver.find_element(By.ID,'service-content').text;serp={'en':'Imported SERP snapshot','ru':'Снимок SERP из импорта','uk':'Імпортований знімок SERP'}[lang]
   check(name+' correct result kind '+lang,(serp in text)==(name=='rank'))
   if name!='rank':
    section=driver.find_element(By.CSS_SELECTOR,'.supplemental-evidence').text
    check(name+' actual detail visible '+lang,'Acme' in section if name.startswith('ai_') else ('100' in section if name=='growth' else '5' in section))
    if name=='ai_literal':check(name+' citation visible '+lang,'https://other.example/x' in section)
    if name=='ai_many':check(name+' bounded with notice '+lang,'https://extra.example/4/9' in section and 'https://extra.example/5/0' not in section and {'en':'Only part of the evidence','ru':'Показана часть свидетельств','uk':'Показано частину свідчень'}[lang] in section)
    if name=='ai_escape':check(name+' provider is text not image '+lang,not driver.find_elements(By.CSS_SELECTOR,'#service-content img') and '<img src=x onerror=alert(1)>' in section)
   check(name+' dynamic metric rows '+lang,len(driver.find_elements(By.CSS_SELECTOR,'#service-content .metrics>div'))==len(r['metric_provenance']))
   driver.get(base+f'/analysis-workspace?project_id={ids["project"]}&service_report_id={rid}&lang={lang}')
   check(name+' persisted result kind '+lang,(serp in driver.find_element(By.ID,'service-content').text)==(name=='rank'))
   check(name+' persisted SSR metric rows '+lang,len(driver.find_elements(By.CSS_SELECTOR,'#service-content .metrics>div'))==len(r['metric_provenance']))
   for width in [390,1280]:driver.set_window_size(width,900);check(name+' responsive '+str(width)+' '+lang,driver.execute_script('return document.documentElement.scrollWidth<=innerWidth+1'))
   if name=='ai_literal':
    (out/'screenshots').mkdir(exist_ok=True);driver.execute_script("document.querySelector('#service-content').scrollIntoView({block:'start'})");driver.save_screenshot(str(out/'screenshots'/('details-'+lang+'.png')))
 completed=True;print('PASS',len(checks),'report detail browser checks',flush=True)
finally:
 if driver:driver.quit()
 if server:server.terminate();server.wait(timeout=10)
 if ids:
  t=ids['tenant'];u=ids['user'];p=ids['project'];php(f"$db->exec('DELETE FROM service_alerts WHERE project_id={p}');$db->exec('DELETE FROM service_monitor_rules WHERE project_id={p}');$db->exec('DELETE FROM service_runs WHERE project_id={p}');$db->exec('DELETE FROM project_urls WHERE project_id={p}');$db->exec('DELETE FROM project_memberships WHERE project_id={p}');$db->exec('DELETE FROM projects WHERE id={p}');$db->exec('DELETE FROM tenant_memberships WHERE tenant_id={t}');$db->exec('DELETE FROM users WHERE id={u}');$db->exec('DELETE FROM tenants WHERE id={t}');echo 'null';")
 out.mkdir(parents=True,exist_ok=True);(out/'browser.json').write_text(json.dumps({'completed':completed,'scope':'Chromium persisted/dynamic AI/growth/rank evidence and XSS isolation,3 locales,390/1280 widths; no real provider calls','checks':checks},ensure_ascii=False,indent=2)+'\n')
