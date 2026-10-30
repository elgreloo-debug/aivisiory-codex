#!/usr/bin/env python3
"""DEMO actual browser reads of 35 persisted local service reports; no provider E2E claim."""
import json,os,pathlib,secrets,subprocess,time,socket,re
from selenium import webdriver
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import WebDriverWait
r=pathlib.Path(__file__).resolve().parents[1];out=r/'verification/v516';checks=[];driver=None;ids=None
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or 'dbname=aivisiory_integration_test;' not in os.getenv('AIVISIORY_DSN',''):raise SystemExit(77)
os.environ['NO_PROXY']=os.getenv('NO_PROXY',os.getenv('no_proxy',''))+',browser,web,runner,localhost,127.0.0.1'
os.environ['no_proxy']=os.environ['NO_PROXY']
password=secrets.token_hex(20);os.environ['AIV_BROWSER_PASSWORD']=password
seed=r'''<?php
require 'src/Db.php';require 'src/ServiceWorkbench/Store.php';$db=\AIVisiory\Infrastructure\Db::connect();$tag=bin2hex(random_bytes(8));
$db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['DEMO browser '.$tag]);$t=(int)$db->lastInsertId();$email='demo-browser-'.$tag.'@example.invalid';
$db->prepare('INSERT INTO users(email,password_hash) VALUES(?,?)')->execute([$email,password_hash(getenv('AIV_BROWSER_PASSWORD'),PASSWORD_DEFAULT)]);$u=(int)$db->lastInsertId();
$db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$t,$u]);$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,'example.org']);$p=(int)$db->lastInsertId();$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p,$u]);$url='https://example.org/page';$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,$url,hash('sha256',$url,true)]);$uid=(int)$db->lastInsertId();
$f=json_decode(file_get_contents('tests/fixtures/service_inputs_v276.json'),true,64,JSON_THROW_ON_ERROR);$runs=[];fwrite(STDERR,json_encode(['tenant'=>$t,'user'=>$u,'project'=>$p,'email'=>$email,'runs'=>[]]));
foreach(json_decode(file_get_contents('config/services.json'),true) as $service){$id=$service['id'];$data=$f['inputs'][$id];if(in_array($id,['reports','seo_copilot','fix_verification'],true))$data['report_id']=$runs['page_seo'];$saved=\AIVisiory\ServiceWorkbench\Store::save($db,$t,$u,$p,$id,$data,bin2hex(random_bytes(16)),'en',$uid);$runs[$id]=$saved['report_id'];}
echo json_encode(['tenant'=>$t,'user'=>$u,'project'=>$p,'email'=>$email,'runs'=>$runs]);
'''
cleanup=r'''<?php require 'src/Db.php';$db=\AIVisiory\Infrastructure\Db::connect();$x=json_decode(getenv('AIV_BROWSER_IDS'),true);foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_jobs','service_alerts','service_monitor_rules','service_runs','project_urls','project_memberships'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$x['project']]);$db->prepare('DELETE FROM projects WHERE id=?')->execute([$x['project']]);$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$x['tenant']]);$db->prepare('DELETE FROM users WHERE id=?')->execute([$x['user']]);$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$x['tenant']]);'''
def check(name,ok):
 checks.append({'name':name,'status':'PASS' if ok else 'FAIL'})
 if not ok:raise AssertionError(name)
try:
 p=subprocess.run(['php'],input=seed,cwd=r,capture_output=True,text=True,timeout=60)
 if p.returncode:
  try: ids=json.loads(p.stderr);os.environ['AIV_BROWSER_IDS']=json.dumps(ids)
  except (ValueError,TypeError):pass
  raise RuntimeError('SEED_FAILED: '+str(re.findall(r'(?:Exception|Error): ([A-Z_]+)',p.stdout+p.stderr)))
 ids=json.loads(p.stdout);os.environ['AIV_BROWSER_IDS']=json.dumps(ids)
 o=Options();o.add_argument('--headless=new');o.add_argument('--no-sandbox');o.add_argument('--proxy-server=direct://');o.set_capability('goog:loggingPrefs',{'browser':'ALL'})
 driver=webdriver.Remote(command_executor='http://browser:9515',options=o);driver.set_window_size(1280,900)
 driver.get('http://web/aivisiory/login?lang=en')
 driver.find_element(By.NAME,'email').send_keys(ids['email']);driver.find_element(By.NAME,'password').send_keys(password)
 driver.find_element(By.CSS_SELECTOR,'form button[type=submit]').click();WebDriverWait(driver,10).until(lambda x:'/dashboard' in x.current_url)
 check('DEMO customer authenticates through Apache', '/dashboard' in driver.current_url)
 for lang in ['en','ru','uk']:
  for service,rid in ids['runs'].items():
   driver.get(f'http://web/aivisiory/analysis-workspace?project_id={ids["project"]}&service_report_id={rid}&lang={lang}')
   text=driver.find_element(By.ID,'service-content').text
   check(f'{service}/{lang}: persisted report and disabled billing visible',service in text and 'DISABLED_UNPRICED' in text)
   check(f'{service}/{lang}: PDF endpoint remains project scoped',f'project_id={ids["project"]}' in driver.find_element(By.ID,'service-pdf').get_attribute('href'))
  driver.save_screenshot(str(out/f'customer-workbench-{lang}.png'))
 driver.get(f'http://web/aivisiory/dashboard/wallet?lang=en');check('wallet renders without real payment activation','AIVisiory' in driver.find_element(By.TAG_NAME,'body').text)
 driver.set_window_size(390,900);driver.get(f'http://web/aivisiory/analysis-workspace?project_id={ids["project"]}&service_report_id={ids["runs"]["page_seo"]}&lang=en')
 check('mobile customer workspace has no horizontal overflow',not driver.execute_script('return document.documentElement.scrollWidth>innerWidth'))
 driver.save_screenshot(str(out/'customer-workbench-mobile.png'))
 driver.set_window_size(1280,900)
 driver.get(f'http://web/aivisiory/analysis-workspace?project_id={ids["project"]}&lang=en')
 driver.find_element(By.CSS_SELECTOR,'#service-workbench > details > summary').click()
 fixture=json.loads((r/'tests/fixtures/service_inputs_v276.json').read_text())['inputs']['keyword_research']
 driver.execute_script("const s=document.getElementById('service-select');s.value='keyword_research';s.dispatchEvent(new Event('change'));const d=document.getElementById('service-data');d.value=arguments[0];d.dispatchEvent(new Event('input'));",json.dumps(fixture))
 driver.find_element(By.ID,'service-run').click()
 WebDriverWait(driver,15).until(lambda d:d.find_element(By.ID,'service-permalink').is_displayed())
 prepare=driver.find_element(By.XPATH,"//button[normalize-space()='Prepare job from report']");prepare.click()
 WebDriverWait(driver,15).until(lambda d:d.find_element(By.ID,'billing-job-id').get_attribute('value').startswith('report-'))
 check('saved report prepares server-bound job through real UI',True)
 check('no severe console errors before deliberate blocked quote',not [x for x in driver.get_log('browser') if x['level']=='SEVERE'])
 driver.find_element(By.ID,'billing-quote-button').click()
 WebDriverWait(driver,10).until(lambda d:bool(d.find_element(By.ID,'billing-status').text))
 check('unverified production price stays blocked',driver.find_element(By.ID,'billing-quote-details').get_attribute('hidden') is not None)
 expected=[x for x in driver.get_log('browser') if x['level']=='SEVERE'];(out/'browser-expected-denials.json').write_text(json.dumps(expected,indent=2))
 check('deliberate quote rejection has no unrelated console errors',all('/api/job-billing' in x['message'] and ('409' in x['message'] or '503' in x['message']) for x in expected))
 driver.find_element(By.XPATH,"//button[normalize-space()='Cancel job']").click()
 WebDriverWait(driver,10).until(lambda d:d.find_element(By.ID,'billing-status').text=='REJECTED')
 check('prepared job cancels through real UI',True)
 WebDriverWait(driver,10).until(lambda d:'Job cancelled' in d.find_element(By.ID,'offline-job-result').text)
 check('cancelled state is localized in job tracker',True)
 first=driver.find_element(By.ID,'billing-job-id').get_attribute('value')
 driver.find_element(By.ID,'service-run').click()
 WebDriverWait(driver,10).until(lambda d:d.find_element(By.ID,'billing-job-id').get_attribute('value')=='')
 driver.find_element(By.XPATH,"//button[normalize-space()='Prepare job from report']").click()
 WebDriverWait(driver,10).until(lambda d:d.find_element(By.ID,'billing-job-id').get_attribute('value').startswith('report-'))
 second=driver.find_element(By.ID,'billing-job-id').get_attribute('value')
 check('intentional repeat analysis creates a new immutable report/job',second!=first)
 run=subprocess.run(['php','scripts/supervise_offline_job.php',str(ids['user']),str(ids['project']),second,'10'],cwd=r,capture_output=True,text=True,timeout=20)
 check('trusted supervisor executes new UI-prepared local job',run.returncode==0)
 WebDriverWait(driver,15).until(lambda d:'Analysis completed' in d.find_element(By.ID,'offline-job-result').text and 'Analysis result' in d.find_element(By.ID,'offline-job-result').text)
 check('live polling shows committed result without a page reload',True)
 driver.save_screenshot(str(out/'customer-job-completed.png'))
 severe=[x for x in driver.get_log('browser') if x.get('level')=='SEVERE']
 (out/'browser-console.json').write_text(json.dumps(severe,indent=2))
 check('authenticated pages have no severe CSP/resource console errors',not severe)
finally:
 if driver:driver.quit()
 if ids:
  subprocess.run(['php'],input=cleanup,cwd=r,capture_output=True,text=True,timeout=30,check=True)
 (out/'browser-authenticated.json').write_text(json.dumps({'scope':'DEMO Chromium + Apache + real disposable MySQL. 35 supplied-data reports, three locales. Does not certify remote providers, every service branch or all factors.','checks':checks,'passed':sum(x['status']=='PASS' for x in checks),'failed':sum(x['status']=='FAIL' for x in checks)},ensure_ascii=False,indent=2))
print(json.dumps({'checks':len(checks)}))
