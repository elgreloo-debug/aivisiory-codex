#!/usr/bin/env python3
"""Four supplied-data services: real SSR/JS, nullable fields, CSV and raw numeric errors."""
from pathlib import Path
import os,json,subprocess,socket,secrets,time,csv,io
from selenium import webdriver
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.chrome.service import Service
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import WebDriverWait
root=Path(__file__).resolve().parents[1];out=root/'verification/accessibility-forms-2026-11-04';checks=[];ids=None;driver=None;server=None;completed=False
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or 'dbname=aivisiory_integration_test;' not in os.getenv('AIVISIORY_DSN',''):raise SystemExit(77)
if (out/'browser.json').exists() and not json.loads((out/'browser.json').read_text()).get('completed') and not (out/'browser-first-run.json').exists():(out/'browser-first-run.json').write_bytes((out/'browser.json').read_bytes())
env=os.environ.copy();env['BOUNDARY_BROWSER_PASSWORD']=secrets.token_hex(24);os.environ['NO_PROXY']=os.getenv('NO_PROXY','')+',localhost,127.0.0.1';os.environ['no_proxy']=os.environ['NO_PROXY']
audits=[];axe_source=(root/'.local/test-tools/axe-4.10.3.min.js').read_text();(out).mkdir(parents=True,exist_ok=True)
def php(code):
 p=subprocess.run(['php'],input='<?php require "src/Db.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();'+code,cwd=root,env=env,text=True,capture_output=True)
 if p.returncode:raise RuntimeError('PHP_FIXTURE_FAILED '+p.stderr[-1000:])
 return json.loads(p.stdout or 'null')
def check(name,ok):
 checks.append({'name':name,'status':'PASS' if ok else 'FAIL'})
 if not ok:raise AssertionError(name)
def audit(name):
 driver.execute_script(axe_source)
 result=driver.execute_async_script("const done=arguments[arguments.length-1];axe.run(document,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21aa','wcag22aa']}}).then(r=>done({version:axe.version,passed:r.passes.length,violations:r.violations.map(v=>({id:v.id,impact:v.impact,help:v.help,nodes:v.nodes.map(n=>({target:n.target,summary:n.failureSummary}))})),incomplete:r.incomplete.map(v=>({id:v.id,nodes:v.nodes.map(n=>{let e;try{e=document.querySelector(n.target[0]);}catch(_){}if(!e)return {target:n.target};const c=getComputedStyle(e),p=getComputedStyle(e,'::placeholder'),bg=[];for(let x=e;x;x=x.parentElement){const s=getComputedStyle(x);bg.push({color:s.backgroundColor,image:s.backgroundImage,opacity:s.opacity});}const previous=[scrollX,scrollY];e.scrollIntoView({block:'center',inline:'nearest'});const r=e.getBoundingClientRect(),points=[[.5,.5],[.1,.1],[.9,.1],[.1,.9],[.9,.9]],hits=points.map(([x,y])=>{const hit=document.elementFromPoint(r.left+r.width*x,r.top+r.height*y);return hit===e||e.contains(hit);});scrollTo(previous[0],previous[1]);return {target:n.target,summary:n.failureSummary,visibleHitSamples:hits,foreground:c.color,placeholder:p.color,placeholderOpacity:p.opacity,placeholderShown:e.matches(':placeholder-shown'),hasValue:Boolean(e.value),hasPlaceholder:Boolean(e.getAttribute('placeholder')),fontSize:c.fontSize,fontWeight:c.fontWeight,backgrounds:bg};})}))})).catch(e=>done({error:String(e)}));")
 if result.get('error'):raise RuntimeError(result['error'])
 audits.append({'state':name,**result});checks.append({'name':name,'status':'PASS' if not result['violations'] else 'FAIL'})
 if len(audits)%10==0:print('audited',len(audits),'states',flush=True)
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
 driver.set_script_timeout(40)
 services=[r['id'] for r in json.loads((root/'config/services.json').read_text())]
 from selenium.webdriver.common.keys import Keys
 fixture=json.loads((root/'tests/fixtures/analytics_acceptance_20261104/cases.json').read_text())['cases']['gsc_weighted']['input']
 for lang in ['en','ru','uk']:
  driver.get(base+f'/analysis-workspace?project_id={ids["project"]}&lang={lang}')
  driver.execute_script("for(const d of document.querySelectorAll('details'))d.open=true")
  check('service form is visible '+lang,driver.find_element(By.ID,'service-select').is_displayed())
  options=driver.execute_script("return [...document.querySelectorAll('#service-select option')].map(o=>o.value)")
  check('all35 service forms available '+lang,set(services)<=set(options))
  for sid in services:
   driver.execute_script("const s=document.getElementById('service-select');s.value=arguments[0];s.dispatchEvent(new Event('change'));",sid)
   audit(lang+':empty-form:'+sid)
  driver.find_element(By.ID,'service-select').click();driver.find_element(By.ID,'service-select').send_keys(Keys.TAB)
  check('keyboard reaches next form control '+lang,driver.execute_script("return document.activeElement&&['INPUT','SELECT','TEXTAREA','BUTTON'].includes(document.activeElement.tagName)"))
  driver.execute_script("const s=document.getElementById('service-select');s.value='gsc';s.dispatchEvent(new Event('change'));const d=document.getElementById('service-data');d.value=arguments[0];d.dispatchEvent(new Event('input',{bubbles:true}));",json.dumps(fixture))
  driver.execute_cdp_cmd('Network.enable',{});driver.execute_cdp_cmd('Network.emulateNetworkConditions',{'offline':False,'latency':5000,'downloadThroughput':-1,'uploadThroughput':-1})
  driver.find_element(By.ID,'service-run').click();audit(lang+':loading')
  driver.execute_cdp_cmd('Network.emulateNetworkConditions',{'offline':False,'latency':0,'downloadThroughput':-1,'uploadThroughput':-1})
  WebDriverWait(driver,30).until(lambda d:d.find_elements(By.CSS_SELECTOR,'#service-content .metrics>div') and d.find_element(By.ID,'service-run').is_enabled())
  audit(lang+':report')
  driver.execute_script("const d=document.getElementById('service-data');d.value='{';d.dispatchEvent(new Event('input',{bubbles:true}));document.getElementById('service-run').click();")
  WebDriverWait(driver,10).until(lambda d:d.execute_script("const c=JSON.parse(document.getElementById('workspace-config').textContent);return document.getElementById('service-message').textContent===c.service_errors.invalid_json"))
  check('JSON error is associated and focused '+lang,driver.execute_script("const f=document.getElementById('service-data'),m=document.getElementById('service-message');return f.getAttribute('aria-invalid')==='true'&&(f.getAttribute('aria-describedby')||'').split(/\\s+/).includes('service-message')&&document.activeElement===f&&m.getAttribute('role')==='alert'"))
  audit(lang+':invalid-json')
  driver.execute_script("const d=document.getElementById('service-data');d.value=arguments[0];d.dispatchEvent(new Event('input',{bubbles:true}));",json.dumps(fixture))
  check('edited JSON error is cleared '+lang,driver.find_element(By.ID,'service-data').get_attribute('aria-invalid')!='true')
  driver.execute_script("const f=document.getElementById('service-field-rows');f.value='{';f.dispatchEvent(new Event('input',{bubbles:true}));document.getElementById('service-run').click()")
  WebDriverWait(driver,10).until(lambda d:d.find_element(By.ID,'service-field-rows').get_attribute('aria-invalid')=='true')
  check('profile JSON error is focused '+lang,driver.execute_script("return document.activeElement===document.getElementById('service-field-rows')"))
  audit(lang+':profile-json-error')
  driver.execute_script("const d=document.getElementById('service-data');d.value=arguments[0];d.dispatchEvent(new Event('input',{bubbles:true}));",json.dumps(fixture))
  check('profile error corrected through JSON is cleared '+lang,driver.find_element(By.ID,'service-field-rows').get_attribute('aria-invalid')!='true')
  (out/'uploads').mkdir(exist_ok=True);bad=out/'uploads/bad.json';bad.write_text('{');driver.find_element(By.ID,'service-data-file').send_keys(str(bad))
  WebDriverWait(driver,10).until(lambda d:d.find_element(By.ID,'service-data-file').get_attribute('aria-invalid')=='true')
  check('file parse error is focused '+lang,driver.execute_script("return document.activeElement===document.getElementById('service-data-file')"))
  audit(lang+':file-json-error')
  valid=json.loads(json.dumps(fixture));valid['rows'][0]['clicks']=3;good=out/'uploads/good.json';good.write_text(json.dumps(valid));driver.find_element(By.ID,'service-data-file').send_keys(str(good))
  WebDriverWait(driver,10).until(lambda d:d.execute_script("try{return JSON.parse(document.getElementById('service-data').value).rows[0].clicks===3}catch(_){return false}"))
  check('valid file clears error '+lang,driver.find_element(By.ID,'service-data-file').get_attribute('aria-invalid')!='true')

  driver.execute_script("const d=document.getElementById('service-data');d.value=arguments[0];d.dispatchEvent(new Event('input',{bubbles:true}));",json.dumps(fixture))
  driver.execute_cdp_cmd('Network.emulateNetworkConditions',{'offline':True,'latency':0,'downloadThroughput':-1,'uploadThroughput':-1})
  driver.find_element(By.ID,'service-run').click();WebDriverWait(driver,10).until(lambda d:d.execute_script("const c=JSON.parse(document.getElementById('workspace-config').textContent);return document.getElementById('service-message').textContent===c.service_errors.network"))
  audit(lang+':offline-error')
  driver.execute_cdp_cmd('Network.emulateNetworkConditions',{'offline':False,'latency':0,'downloadThroughput':-1,'uploadThroughput':-1})
 completed=True
 if any(row['violations'] for row in audits):raise AssertionError('WCAG violations found; see axe-report.json')
 print('PASS',len(audits),'axe accessibility states',flush=True)
finally:
 (out/'axe-report.json').write_text(json.dumps({'completed':completed,'scope':'Automated axe WCAG A/AA rules only; not screen-reader/full WCAG certification','audits':audits},ensure_ascii=False,indent=2)+'\n')
 if driver:driver.quit()
 if server:server.terminate();server.wait(timeout=10)
 if ids:
  t=ids['tenant'];u=ids['user'];p=ids['project'];php(f"$db->exec('DELETE FROM service_alerts WHERE project_id={p}');$db->exec('DELETE FROM service_monitor_rules WHERE project_id={p}');$db->exec('DELETE FROM service_runs WHERE project_id={p}');$db->exec('DELETE FROM project_urls WHERE project_id={p}');$db->exec('DELETE FROM project_memberships WHERE project_id={p}');$db->exec('DELETE FROM projects WHERE id={p}');$db->exec('DELETE FROM tenant_memberships WHERE tenant_id={t}');$db->exec('DELETE FROM users WHERE id={u}');$db->exec('DELETE FROM tenants WHERE id={t}');echo 'null';")
 out.mkdir(parents=True,exist_ok=True);(out/'browser.json').write_text(json.dumps({'completed':completed,'scope':'Chromium axe automated WCAG forms and report/loading/validation/offline states; no real provider calls','checks':checks},ensure_ascii=False,indent=2)+'\n')
