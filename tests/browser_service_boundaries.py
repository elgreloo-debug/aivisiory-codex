#!/usr/bin/env python3
"""Four supplied-data services: real SSR/JS, nullable fields, CSV and raw numeric errors."""
from pathlib import Path
import os,json,subprocess,socket,secrets,time,csv,io
from selenium import webdriver
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.chrome.service import Service
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import WebDriverWait
root=Path(__file__).resolve().parents[1];out=root/'verification/service-boundaries-2026-11-04';checks=[];ids=None;driver=None;server=None;completed=False
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or 'dbname=aivisiory_integration_test;' not in os.getenv('AIVISIORY_DSN',''):raise SystemExit(77)
if (out/'browser.json').exists() and not json.loads((out/'browser.json').read_text()).get('completed') and not (out/'browser-before-sync-fix.json').exists():(out/'browser-before-sync-fix.json').write_bytes((out/'browser.json').read_bytes())
env=os.environ.copy();env['BOUNDARY_BROWSER_PASSWORD']=secrets.token_hex(24);os.environ['NO_PROXY']=os.getenv('NO_PROXY','')+',localhost,127.0.0.1';os.environ['no_proxy']=os.environ['NO_PROXY']
back=json.loads((root/'tests/fixtures/backlinks_acceptance_20261104/cases.json').read_text())['cases'];numeric=json.loads((root/'tests/fixtures/backlinks_acceptance_20261104/numeric-services.json').read_text())['cases'];fixtures={}
for name,case in back.items():
 if 'error' not in case:fixtures['backlinks:'+name]={'service':'backlinks','input':case['input'],'expected':{'metrics.'+k:v for k,v in case['expected'].items()}}
for name in ['rank_same_url_twice','rank_thousand','lab_half','lcp_ms_needs_improvement','fractional_overflow','maximum_widths']:fixtures[numeric[name]['service']+':'+name]=numeric[name]
def php(code):
 p=subprocess.run(['php'],input='<?php require "src/Db.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();'+code,cwd=root,env=env,text=True,capture_output=True)
 if p.returncode:raise RuntimeError('PHP_FIXTURE_FAILED '+p.stderr[-1000:])
 return json.loads(p.stdout or 'null')
def check(name,ok):
 checks.append({'name':name,'status':'PASS' if ok else 'FAIL'})
 if not ok:raise AssertionError(name)
def verify(name,lang,expected):
 for path,value in expected.items():
  if not path.startswith('metrics.'):continue
  key=path[8:]
  text=driver.execute_script("const c=JSON.parse(document.getElementById('workspace-config').textContent),label=arguments[0].split('.').map(k=>c.metric_text[k]||k).join(' · '),row=[...document.querySelectorAll('#service-content .metrics>div')].find(r=>r.querySelector('dt').textContent===label);return row?.querySelector('dd')?.textContent||null",key)
  first=({'en':'Not measured','ru':'Не измерено','uk':'Не виміряно'}[lang] if value is None else ({'en':('Yes' if value else 'No'),'ru':('Да' if value else 'Нет'),'uk':('Так' if value else 'Ні')}[lang] if isinstance(value,bool) else str(value)))
  check(name+' '+path+' '+lang,text is not None and text.startswith(first+' '))
try:
 ids=php(r'''require 'src/ServiceWorkbench/Store.php';$tag=bin2hex(random_bytes(8));$db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['Boundary browser '.$tag]);$t=(int)$db->lastInsertId();$email=$tag.'@example.invalid';$db->prepare('INSERT INTO users(email,password_hash) VALUES(?,?)')->execute([$email,password_hash(getenv('BOUNDARY_BROWSER_PASSWORD'),PASSWORD_DEFAULT)]);$u=(int)$db->lastInsertId();$db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$t,$u]);$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,'example.org']);$p=(int)$db->lastInsertId();$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p,$u]);$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,'https://example.org/item',hash('sha256','https://example.org/item',true)]);$url=(int)$db->lastInsertId();$reports=[];foreach(['cases.json','numeric-services.json'] as $file){$f=json_decode(file_get_contents('tests/fixtures/backlinks_acceptance_20261104/'.$file),true);foreach($f['cases'] as $name=>$case){if(isset($case['error']))continue;$service=$case['service']??'backlinks';if($service!=='backlinks'&&!in_array($name,['rank_same_url_twice','rank_thousand','lab_half','lcp_ms_needs_improvement','fractional_overflow','maximum_widths'],true))continue;$reports[$service.':'.$name]=\AIVisiory\ServiceWorkbench\Store::save($db,$t,$u,$p,$service,$case['input'],bin2hex(random_bytes(16)),'en',$url)['report_id'];}}echo json_encode(['tenant'=>$t,'user'=>$u,'project'=>$p,'url'=>$url,'email'=>$email,'reports'=>$reports]);''')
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
  for name,rid in ids['reports'].items():
   driver.get(base+f'/analysis-workspace?project_id={ids["project"]}&service_report_id={rid}&lang={lang}');verify(name,lang,fixtures[name]['expected'])
   for width in [390,1280]:driver.set_window_size(width,900);check(name+' width '+str(width)+' '+lang,driver.execute_script('return document.documentElement.scrollWidth<=innerWidth+1'))
  driver.execute_script("for(const d of document.querySelectorAll('details'))d.open=true");driver.find_element(By.CSS_SELECTOR,f'.select-url[data-url-id="{ids["url"]}"]').click()
  for name in ['backlinks:mixed_anchors','backlinks:mixed_relations','rank_tracking:rank_same_url_twice','pagespeed:lab_half','mobile:fractional_overflow']:
   case=fixtures[name];old=driver.find_element(By.CSS_SELECTOR,'#service-content h3').text
   driver.execute_script("const s=document.getElementById('service-select');s.value=arguments[0];s.dispatchEvent(new Event('change'));if(arguments[0]==='mobile'){const branch=document.getElementById('service-input-branch');branch.value='1';branch.dispatchEvent(new Event('change'));}const d=document.getElementById('service-data');d.value=arguments[1];d.dispatchEvent(new Event('input'));",case['service'],json.dumps(case['input']))
   driver.find_element(By.ID,'service-run').click();WebDriverWait(driver,20).until(lambda d:d.execute_script("const h=document.querySelector('#service-content h3');return Boolean(h&&h.textContent&&h.textContent!==arguments[0]);",old));verify('dynamic '+name,lang,case['expected'])
  driver.execute_script("const s=document.getElementById('service-select');s.value='backlinks';s.dispatchEvent(new Event('change'));const d=document.getElementById('service-data');d.value=arguments[0];d.dispatchEvent(new Event('input'));",json.dumps(fixtures['backlinks:mixed_relations']['input']))
  partial={k:v for k,v in fixtures['backlinks:explicit_follow']['input'].items() if k!='target_url'}
  driver.execute_script("const d=document.getElementById('service-data');d.value=arguments[0];d.dispatchEvent(new Event('input'));",json.dumps(partial))
  check('old auto-filled target cleared '+lang,driver.find_element(By.ID,'service-field-target_url').get_attribute('value')=='')
  driver.execute_script("const f=document.getElementById('service-field-target_url');f.value=arguments[0];f.dispatchEvent(new Event('input'));const d=document.getElementById('service-data');d.value=arguments[1];d.dispatchEvent(new Event('input'));",back['explicit_follow']['input']['target_url'],json.dumps(partial))
  check('manual context outside JSON preserved '+lang,driver.find_element(By.ID,'service-field-target_url').get_attribute('value')==back['explicit_follow']['input']['target_url'])
  old=driver.find_element(By.CSS_SELECTOR,'#service-content h3').text;driver.find_element(By.ID,'service-run').click();WebDriverWait(driver,20).until(lambda d:d.execute_script("const h=document.querySelector('#service-content h3');return Boolean(h&&h.textContent&&h.textContent!==arguments[0]);",old));verify('manual context '+lang,lang,fixtures['backlinks:explicit_follow']['expected'])
  rid=ids['reports']['backlinks:anchor_500_bytes'];url=base+f'/api/local-reports?project_id={ids["project"]}&report_kind=service&report_id={rid}&format=csv'
  exported=driver.execute_async_script("const done=arguments[arguments.length-1];fetch(arguments[0]).then(async r=>done({status:r.status,type:r.headers.get('Content-Type'),body:await r.text()})).catch(e=>done({error:String(e)}));",url)
  check('500-byte anchor actual CSV '+lang,exported.get('status')==200 and 'text/csv' in exported.get('type','') and 'x'*500 in exported.get('body',''))
  response=driver.execute_async_script("const done=arguments[arguments.length-1],c=JSON.parse(document.getElementById('workspace-config').textContent),key=Array.from(crypto.getRandomValues(new Uint8Array(16))).map(n=>n.toString(16).padStart(2,'0')).join('');let body=JSON.stringify({csrf:c.csrf,project_id:c.project,report_kind:'service',service:'pagespeed',request_key:key,data:{observed_at:'2026-11-01T12:00:00Z',kind:'field_samples',lcp_ms:['NONFINITE_TEST']}}).replace('\"NONFINITE_TEST\"','1e999');fetch('/aivisiory/api/local-reports',{method:'POST',headers:{'Content-Type':'application/json'},body}).then(async r=>done({status:r.status,body:await r.text()})).catch(e=>done({error:String(e)}));")
  check('nonfinite HTTP input controlled error '+lang,response.get('status')==422)
  driver.set_window_size(390,900);driver.execute_script("document.getElementById('service-content').scrollIntoView({block:'start'})");(out/'browser').mkdir(exist_ok=True);driver.save_screenshot(str(out/'browser'/('boundaries-'+lang+'.png')))
 completed=True;print('PASS',len(checks),'Chromium service boundary checks',flush=True)
finally:
 if driver:driver.quit()
 if server:server.terminate();server.wait(timeout=10)
 if ids:
  t=ids['tenant'];u=ids['user'];p=ids['project'];php(f"$db->exec('DELETE FROM service_alerts WHERE project_id={p}');$db->exec('DELETE FROM service_monitor_rules WHERE project_id={p}');$db->exec('DELETE FROM service_runs WHERE project_id={p}');$db->exec('DELETE FROM project_urls WHERE project_id={p}');$db->exec('DELETE FROM project_memberships WHERE project_id={p}');$db->exec('DELETE FROM projects WHERE id={p}');$db->exec('DELETE FROM tenant_memberships WHERE tenant_id={t}');$db->exec('DELETE FROM users WHERE id={u}');$db->exec('DELETE FROM tenants WHERE id={t}');echo 'null';")
 out.mkdir(parents=True,exist_ok=True);(out/'browser.json').write_text(json.dumps({'completed':completed,'scope':'Chromium/PHPdevrouter,nullable backlinks/rank/PageSpeed/mobile,3 locales,390/1280 widths,real JS and CSV,raw invalid numeric JSON; no provider acceptance','checks':checks},ensure_ascii=False,indent=2)+'\n')
