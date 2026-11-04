#!/usr/bin/env python3
"""Four supplied-data services: real SSR/JS, nullable fields, CSV and raw numeric errors."""
from pathlib import Path
import os,json,subprocess,socket,secrets,time,csv,io
from selenium import webdriver
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.chrome.service import Service
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import WebDriverWait
root=Path(__file__).resolve().parents[1];out=root/'verification/analytics-browser-2026-11-04';checks=[];ids=None;driver=None;server=None;completed=False
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or 'dbname=aivisiory_integration_test;' not in os.getenv('AIVISIORY_DSN',''):raise SystemExit(77)
if (out/'browser.json').exists() and not json.loads((out/'browser.json').read_text()).get('completed') and not (out/'browser-first-run.json').exists():(out/'browser-first-run.json').write_bytes((out/'browser.json').read_bytes())
env=os.environ.copy();env['BOUNDARY_BROWSER_PASSWORD']=secrets.token_hex(24);os.environ['NO_PROXY']=os.getenv('NO_PROXY','')+',localhost,127.0.0.1';os.environ['no_proxy']=os.environ['NO_PROXY']
source=json.loads((root/'tests/fixtures/analytics_acceptance_20261104/cases.json').read_text())['cases']
fixtures={}
for service,name in [('gsc','gsc_weighted'),('ga4','ga4_fractional_signed')]:
 data=source[name]['input'];rows=data['rows'];period={k:data[k] for k in ['start','end']}
 context={'property':'sc-domain:example.org' if service=='gsc' else 'properties/123','timezone':'Europe/Kyiv','complete':True,'sampled':False}
 if service=='gsc':
  dims=['query','page','date','device','country'];context['dimensions']=dims
  native={'provider':'google_gsc','period':period,'request_context':context,'response':{'rowCount':len(rows),'rows':[{'keys':[r['query'],r['url'],r['date'],r['device'],r['country']],'clicks':r['clicks'],'impressions':r['impressions'],'position':r['position']} for r in rows]}}
 else:
  dims=['date','pageLocation','sessionDefaultChannelGroup'];metrics=['sessions','sessionsWithKeyEvents','keyEvents','totalRevenue']
  native={'provider':'google_ga4','period':period,'request_context':context,'response':{'rowCount':len(rows),'metadata':{'currencyCode':'USD','timeZone':'Europe/Kyiv'},'dimensionHeaders':[{'name':k} for k in dims],'metricHeaders':[{'name':k} for k in metrics],'rows':[{'dimensionValues':[{'value':r['date']},{'value':r['url']},{'value':r['channel']}],'metricValues':[{'value':str(r['sessions'])},{'value':str(r['converted_sessions'])},{'value':str(r['conversions'])},{'value':format(r['revenue_cents']/100,'.2f')}]} for r in rows]}}
 expected={k[8:]:v for k,v in source[name]['expected'].items() if k.startswith('metrics.')}
 fixtures[service+'_native']={'service':service,'input':native,'expected':expected,'complete':True}
 stream=io.StringIO();columns=list(rows[0]);columns=columns+(['currency'] if service=='ga4' else []);writer=csv.DictWriter(stream,fieldnames=columns);writer.writeheader()
 for row in rows:writer.writerow(row|({'currency':'USD'} if service=='ga4' else {}))
 fixtures[service+'_csv']={'service':service,'csv':stream.getvalue(),'expected':expected}
from copy import deepcopy
for name,service,change in [('offset','gsc','offset'),('lost_rows','ga4','lost'),('wrong_property','gsc','property'),('timezone_conflict','ga4','zone'),('wrong_total','ga4','total')]:
 case=deepcopy(fixtures[service+'_native']);data=case['input']
 if change=='offset':data['request_context']['startRow']=1;case['complete']=False
 if change=='lost':data['response']['metadata']['dataLossFromOtherRow']=True;case['complete']=False
 if change=='property':data['request_context']['property']='sc-domain:other.example';case['error']='NATIVE_PROPERTY_URL_MISMATCH'
 if change=='zone':data['response']['metadata']['timeZone']='UTC';case['error']='NATIVE_TIMEZONE_MISMATCH'
 if change=='total':data['response']['rowCount']=1;case['error']='NATIVE_ROW_COUNT_MISMATCH'
 fixtures[name]=case
upload_dir=out/'uploads';upload_dir.mkdir(parents=True,exist_ok=True)
for name,case in fixtures.items():
 path=upload_dir/(name+('.csv' if 'csv' in case else '.json'));path.write_text(case.get('csv') or json.dumps(case['input'],ensure_ascii=False));case['path']=str(path)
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
 saved_count=0
 for lang in ['en','ru','uk']:
  for name,case in fixtures.items():
   driver.get(base+f'/analysis-workspace?project_id={ids["project"]}&lang={lang}')
   driver.execute_script("for(const d of document.querySelectorAll('details'))d.open=true;const s=document.getElementById('service-select');s.value=arguments[0];s.dispatchEvent(new Event('change'));window.__last=null;const original=window.fetch;window.fetch=async(...args)=>{const response=await original(...args);if(args[1]?.method==='POST'&&String(args[0]).includes('local-reports')){window.__last={status:response.status,body:await response.clone().json(),provider:JSON.parse(args[1].body).data.provider||null};}return response;};",case['service'])
   driver.find_element(By.ID,'service-data-file').send_keys(case['path'])
   WebDriverWait(driver,10).until(lambda d:d.execute_script("try{const x=JSON.parse(document.getElementById('service-data').value);return Array.isArray(x.rows)||!!x.provider;}catch(_){return false;}"))
   if 'csv' not in case:
    check(name+' original wrapper retained '+lang,driver.execute_script("return JSON.parse(document.getElementById('service-data').value).provider===arguments[0]",case['input']['provider']))
    check(name+' normalized preview disabled '+lang,driver.execute_script("const f=[...document.querySelectorAll('[data-profile-field]')];return f.length>0&&f.every(x=>x.disabled);"))
   driver.find_element(By.ID,'service-run').click()
   WebDriverWait(driver,20).until(lambda d:d.execute_script('return window.__last!==null'))
   result=driver.execute_script('return window.__last')
   if 'error' in case:
    check(name+' controlled 422 '+lang,result['status']==422)
    check(name+' public validation error '+lang,result['body'].get('error')=='INVALID_REQUEST')
    check(name+' failed input not saved '+lang,php(f"echo json_encode((int)$db->query('SELECT COUNT(*) FROM service_runs WHERE project_id={ids['project']}')->fetchColumn());")==saved_count)
    continue
   check(name+' successful POST '+lang,result['status'] in [200,201])
   r=result['body']['saved']['result'];saved_count+=1
   for key,value in case['expected'].items():check(name+' metric '+key+' '+lang,r['metrics'][key]==value)
   check(name+' source remains unverified '+lang,r['input_provenance']['independently_verified'] is False and r['source']=='USER_IMPORTED')
   if 'complete' in case:
    key='clicks' if case['service']=='gsc' else 'sessions';ctx=r['metric_provenance'][key]['sample_scope']['source_context']
    check(name+' canonical completeness '+lang,ctx['complete']==case['complete'])
   WebDriverWait(driver,10).until(lambda d:d.find_elements(By.CSS_SELECTOR,'#service-content .metrics>div'))
   check(name+' visible period '+lang,'2026-10-01 - 2026-10-31' in driver.find_element(By.ID,'service-content').text)
   for width in [390,1280]:driver.set_window_size(width,900);check(name+' responsive '+str(width)+' '+lang,driver.execute_script('return document.documentElement.scrollWidth<=innerWidth+1'))
   if name=='ga4_native':
    (out/'screenshots').mkdir(exist_ok=True);driver.save_screenshot(str(out/'screenshots'/('ga4-'+lang+'.png')))
 completed=True;print('PASS',len(checks),'analytics browser checks',flush=True)
finally:
 if driver:driver.quit()
 if server:server.terminate();server.wait(timeout=10)
 if ids:
  t=ids['tenant'];u=ids['user'];p=ids['project'];php(f"$db->exec('DELETE FROM service_alerts WHERE project_id={p}');$db->exec('DELETE FROM service_monitor_rules WHERE project_id={p}');$db->exec('DELETE FROM service_runs WHERE project_id={p}');$db->exec('DELETE FROM project_urls WHERE project_id={p}');$db->exec('DELETE FROM project_memberships WHERE project_id={p}');$db->exec('DELETE FROM projects WHERE id={p}');$db->exec('DELETE FROM tenant_memberships WHERE tenant_id={t}');$db->exec('DELETE FROM users WHERE id={u}');$db->exec('DELETE FROM tenants WHERE id={t}');echo 'null';")
 out.mkdir(parents=True,exist_ok=True);(out/'browser.json').write_text(json.dumps({'completed':completed,'scope':'Chromium real file uploads, canonical server normalization, GSC/GA4 CSV/native JSON,3 locales,390/1280 widths; no provider authentication','checks':checks},ensure_ascii=False,indent=2)+'\n')
