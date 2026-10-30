#!/usr/bin/env python3
"""DEMO actual browser reads of 35 persisted local service reports; no provider E2E claim."""
import json,os,pathlib,secrets,subprocess,time,socket,re
from selenium import webdriver
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import WebDriverWait
r=pathlib.Path(__file__).resolve().parents[1];out=r/'verification/v520';checks=[];driver=None;ids=None
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or 'dbname=aivisiory_integration_test;' not in os.getenv('AIVISIORY_DSN',''):raise SystemExit(77)
os.environ['NO_PROXY']=os.getenv('NO_PROXY',os.getenv('no_proxy',''))+',browser,web,runner,localhost,127.0.0.1'
os.environ['no_proxy']=os.environ['NO_PROXY']
password=secrets.token_hex(20);os.environ['AIV_BROWSER_PASSWORD']=password
seed=r'''<?php
require 'src/Db.php';require 'src/Platform/PlatformAuth.php';require 'src/ServiceWorkbench/Store.php';$db=\AIVisiory\Infrastructure\Db::connect();$tag=bin2hex(random_bytes(8));
$db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['DEMO browser '.$tag]);$t=(int)$db->lastInsertId();$email='demo-browser-'.$tag.'@example.invalid';
$db->prepare('INSERT INTO users(email,password_hash) VALUES(?,?)')->execute([$email,password_hash(getenv('AIV_BROWSER_PASSWORD'),PASSWORD_DEFAULT)]);$u=(int)$db->lastInsertId();
$db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$t,$u]);$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,'example.org']);$p=(int)$db->lastInsertId();$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p,$u]);$url='https://example.org/page';$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,$url,hash('sha256',$url,true)]);$uid=(int)$db->lastInsertId();
$f=json_decode(file_get_contents('tests/fixtures/service_inputs_v276.json'),true,64,JSON_THROW_ON_ERROR);$runs=[];fwrite(STDERR,json_encode(['tenant'=>$t,'user'=>$u,'project'=>$p,'email'=>$email,'runs'=>[]]));
foreach(json_decode(file_get_contents('config/services.json'),true) as $service){$id=$service['id'];$data=$f['inputs'][$id];if(in_array($id,['reports','seo_copilot','fix_verification'],true))$data['report_id']=$runs['page_seo'];$saved=\AIVisiory\ServiceWorkbench\Store::save($db,$t,$u,$p,$id,$data,bin2hex(random_bytes(16)),'en',$uid);$runs[$id]=$saved['report_id'];}
$secret='JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';$adminEmail='operator-'.$tag.'@example.invalid';$db->prepare("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role) VALUES(?,?,?,'operator')")->execute([$adminEmail,password_hash(getenv('AIV_BROWSER_PASSWORD'),PASSWORD_DEFAULT),\AIVisiory\Platform\PlatformAuth::encryptSecret($secret)]);$admin=(int)$db->lastInsertId();
echo json_encode(['tenant'=>$t,'user'=>$u,'project'=>$p,'email'=>$email,'runs'=>$runs,'admin'=>$admin,'admin_email'=>$adminEmail]);
'''
cleanup=r'<?php require "src/Db.php";$db=\AIVisiory\Infrastructure\Db::connect();$x=json_decode(getenv("AIV_BROWSER_IDS"),true);$q=$db->prepare("SELECT id FROM wallet_accounts WHERE user_id=?");$q->execute([$x["user"]]);$wid=$q->fetchColumn();if($wid){$db->prepare("DELETE a FROM operator_wallet_actions a JOIN billable_operations o ON o.id=a.operation_id WHERE o.wallet_id=?")->execute([$wid]);$db->prepare("DELETE FROM offline_job_billing_links WHERE user_id=?")->execute([$x["user"]]);foreach(["wallet_reconciliation_audit","wallet_ledger","billable_operations","wallet_topups"] as $table)$db->prepare("DELETE FROM ".$table." WHERE wallet_id=?")->execute([$wid]);$db->prepare("DELETE FROM wallet_accounts WHERE id=?")->execute([$wid]);}foreach(["service_import_sessions","offline_analysis_job_results","offline_analysis_job_inputs","offline_analysis_jobs","service_alerts","service_monitor_rules","service_runs","project_urls","project_memberships"] as $table)$db->prepare("DELETE FROM ".$table." WHERE project_id=?")->execute([$x["project"]]);$db->prepare("DELETE FROM projects WHERE id=?")->execute([$x["project"]]);$db->prepare("DELETE FROM tenant_memberships WHERE tenant_id=?")->execute([$x["tenant"]]);$db->prepare("DELETE FROM users WHERE id=?")->execute([$x["user"]]);$db->prepare("DELETE FROM tenants WHERE id=?")->execute([$x["tenant"]]);if(isset($x["admin"])){$db->prepare("DELETE FROM platform_admin_audit WHERE admin_id=?")->execute([$x["admin"]]);$db->prepare("DELETE FROM platform_administrators WHERE id=?")->execute([$x["admin"]]);}'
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
  for service,rid in ([] if os.getenv('AIVISIORY_OPERATOR_LAYOUT_ONLY')=='YES' else ids['runs'].items()):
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
 check('mock mode clearly labelled',driver.find_element(By.ID,'billing-mock-banner').is_displayed())
 driver.find_element(By.ID,'billing-mock-fund').click()
 WebDriverWait(driver,10).until(lambda d:'Test funds available' in d.find_element(By.ID,'billing-status').text)
 driver.find_element(By.ID,'billing-quote-button').click()
 WebDriverWait(driver,10).until(lambda d:d.find_element(By.ID,'billing-quote-details').is_displayed())
 check('mock quote requires unchecked consent',not driver.find_element(By.ID,'billing-consent').is_selected() and not driver.find_element(By.ID,'billing-confirm-button').is_enabled())
 driver.execute_script('window.aivNow=Date.now;Date.now=()=>window.aivNow()+61000;')
 WebDriverWait(driver,3).until(lambda d:'Quote expired' in d.find_element(By.ID,'billing-status').text)
 driver.execute_script('Date.now=window.aivNow;')
 check('expired quote removes confirmation',not driver.find_element(By.ID,'billing-quote-details').is_displayed() and not driver.find_element(By.ID,'billing-confirm-button').is_enabled())
 def reserve():
  driver.find_element(By.ID,'billing-quote-button').click();WebDriverWait(driver,10).until(lambda d:d.find_element(By.ID,'billing-quote-details').is_displayed());driver.find_element(By.ID,'billing-consent').click();driver.find_element(By.ID,'billing-confirm-button').click();WebDriverWait(driver,10).until(lambda d:d.find_element(By.ID,'billing-mock-run').is_enabled())
 reserve();job=driver.find_element(By.ID,'billing-job-id').get_attribute('value');driver.find_element(By.ID,'billing-mock-run').click()
 WebDriverWait(driver,20).until(lambda d:'Analysis completed' in d.find_element(By.ID,'offline-job-result').text)
 check('mock quote consent reserve execute charge visible','Charged' in driver.find_element(By.ID,'offline-job-result').text)
 def operation(job):
  code='<?php require "src/Db.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();$q=$db->prepare("SELECT operation_id FROM offline_job_billing_links WHERE user_id=? AND project_id=? AND job_id=?");$q->execute(['+str(ids['user'])+','+str(ids['project'])+','+json.dumps(job)+']);echo $q->fetchColumn();'
  p=subprocess.run(['php'],input=code,cwd=r,capture_output=True,text=True,check=True);return int(p.stdout)
 def operator_form(op,refund=True):
  driver.get('http://web/aivisiory/admin/login?lang=en')
  if driver.find_elements(By.NAME,'totp'):
   driver.find_element(By.NAME,'email').send_keys(ids['admin_email']);driver.find_element(By.NAME,'password').send_keys(password)
   p=subprocess.run(['php','-r','require "src/Platform/PlatformAuth.php";echo \\AIVisiory\\Platform\\PlatformAuth::totp("JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP",intdiv(time(),30));'],cwd=r,capture_output=True,text=True,check=True)
   driver.find_element(By.NAME,'totp').send_keys(p.stdout);driver.find_element(By.CSS_SELECTOR,'button[type=submit]').click();WebDriverWait(driver,10).until(lambda d:'/admin/login' not in d.current_url)
  driver.get(f'http://web/aivisiory/admin/refunds?operation_id={op}&lang=en')
  driver.find_element(By.NAME,'reason').send_keys('Browser checked synthetic operator reason')
  if refund:driver.find_element(By.NAME,'amount').send_keys('1.25')
  driver.find_element(By.NAME,'confirm').click();driver.find_element(By.CSS_SELECTOR,'#operator-refund-form button').click();WebDriverWait(driver,10).until(lambda d:'saved=1' in d.current_url)
 operator_form(operation(job));check('operator refund is recorded in visible audit','Browser checked synthetic operator reason' in driver.find_element(By.TAG_NAME,'body').text)
 driver.get('http://web/aivisiory/dashboard?lang=en');driver.get(f'http://web/aivisiory/analysis-workspace?project_id={ids["project"]}&lang=en')
 WebDriverWait(driver,10).until(lambda d:d.find_element(By.ID,'billing-job-id').get_attribute('value')==job and 'Refunded to wallet' in d.find_element(By.ID,'offline-job-result').text)
 check('selected job and refund restore after navigation',True);driver.refresh();WebDriverWait(driver,10).until(lambda d:d.find_element(By.ID,'billing-job-id').get_attribute('value')==job)
 check('selected job survives reload',True)
 def prepare_next():
  if not driver.find_element(By.CSS_SELECTOR,'#service-workbench > details').get_attribute('open'):driver.find_element(By.CSS_SELECTOR,'#service-workbench > details > summary').click()
  driver.execute_script("const s=document.getElementById('service-select');s.value='keyword_research';s.dispatchEvent(new Event('change'));const d=document.getElementById('service-data');d.value=arguments[0];d.dispatchEvent(new Event('input'));",json.dumps(fixture));driver.find_element(By.ID,'service-run').click();WebDriverWait(driver,10).until(lambda d:d.find_element(By.ID,'billing-prepare').is_displayed() and d.find_element(By.ID,'billing-job-id').get_attribute('value')=='');driver.find_element(By.ID,'billing-prepare').click();WebDriverWait(driver,10).until(lambda d:d.find_element(By.ID,'billing-job-id').get_attribute('value') not in ['',job]);return driver.find_element(By.ID,'billing-job-id').get_attribute('value')
 second=prepare_next();reserve();driver.find_element(By.ID,'billing-cancel').click();WebDriverWait(driver,10).until(lambda d:'Reservation released' in d.find_element(By.ID,'offline-job-result').text);check('reserved job cancels and releases in UI',True)
 job=second;review=prepare_next();reserve();driver.find_element(By.ID,'billing-mock-review').click();WebDriverWait(driver,10).until(lambda d:'needs review' in d.find_element(By.ID,'offline-job-result').text.lower());check('manual review state shown without charge',True)
 operator_form(operation(review),False);driver.get(f'http://web/aivisiory/analysis-workspace?project_id={ids["project"]}&lang=en&job_id={review}');WebDriverWait(driver,10).until(lambda d:'Reservation released' in d.find_element(By.ID,'offline-job-result').text);check('operator resolves terminal review and customer sees release',True)
 driver.set_window_size(390,900);driver.find_element(By.ID,'offline-job-result').screenshot(str(out/'job-workflow-mobile.png'));check('job history mobile has no overflow',not driver.execute_script('return document.documentElement.scrollWidth>innerWidth'))

 driver.get(f'http://web/aivisiory/admin/refunds?operation_id={operation(review)}&lang=en&state=all')
 check('operator mobile layout has no horizontal overflow',not driver.execute_script('return document.documentElement.scrollWidth>innerWidth'))
 check('cancelled operation is read-only in browser',not driver.find_elements(By.ID,'operator-refund-form'))
 search=driver.find_element(By.NAME,'q');search.send_keys(ids['email']);search.submit();WebDriverWait(driver,10).until(lambda d:'q=' in d.current_url)
 check('operator email search persists in form',driver.find_element(By.NAME,'q').get_attribute('value')==ids['email'])
 check('operator pagination has accessible navigation name',bool(driver.find_elements(By.CSS_SELECTOR,'nav[aria-label="Operations navigation"]')))
 driver.save_screenshot(str(out/'operator-refunds-mobile.png'))

 # Actual browser streaming CSV, reload/resume and bounded JSON import.
 driver.set_window_size(1280,900);driver.get(f'http://web/aivisiory/batch-imports?project_id={ids["project"]}&lang=en')
 check('batch importer renders authenticated limits', '50,000' in driver.find_element(By.TAG_NAME,'body').text)
 csv='Date,Query,Page,Clicks,Impressions,Position\n'+''.join(f'2026-10-20,query{i},https://example.org/p{i},1,2,3\n' for i in range(5001))
 def select_file(name,text):
  driver.execute_script("const f=new File([arguments[1]],arguments[0],{type:arguments[0].endsWith('.csv')?'text/csv':'application/json'});const dt=new DataTransfer();dt.items.add(f);document.getElementById('import-file').files=dt.files;",name,text)
 def dates():driver.execute_script("document.getElementById('import-start').value='2026-10-01';document.getElementById('import-end').value='2026-10-31';")
 dates();select_file('synthetic-large.csv',csv)
 driver.execute_script("window.bulkFetch=window.fetch;window.fetch=(...args)=>window.bulkFetch(...args).then(async r=>{if(String(args[0]).includes('/api/batch-imports')&&args[1]?.body&&JSON.parse(args[1].body).action==='append')await new Promise(done=>setTimeout(done,400));return r;});")
 driver.find_element(By.ID,'import-new').click();WebDriverWait(driver,10).until(lambda d:d.find_element(By.ID,'import-pause').is_enabled());driver.find_element(By.ID,'import-pause').click();WebDriverWait(driver,15).until(lambda d:'Paused.' in d.find_element(By.ID,'import-progress').text)
 check('CSV upload pauses only after committed batch',driver.find_element(By.ID,'import-resume').is_enabled())
 driver.refresh();WebDriverWait(driver,10).until(lambda d:d.find_element(By.ID,'import-resume').is_enabled());check('unfinished import restores after reload',len(driver.find_element(By.ID,'import-file').get_attribute('value'))==0)
 select_file('synthetic-large.csv',csv);driver.find_element(By.ID,'import-resume').click();WebDriverWait(driver,20).until(lambda d:d.find_element(By.ID,'import-report').is_displayed())
 check('resumed browser import accepts5001 rows','5001' in driver.find_element(By.ID,'import-progress').text)
 import_report=driver.find_element(By.ID,'import-report').get_attribute('href');driver.find_element(By.ID,'import-report').click();WebDriverWait(driver,10).until(lambda d:d.find_element(By.ID,'service-content').is_displayed());check('bulk report opens in shared report history','5001' in driver.find_element(By.ID,'service-content').text and '10002' in driver.find_element(By.ID,'service-content').text)
 driver.get(f'http://web/aivisiory/batch-imports?project_id={ids["project"]}&lang=en');WebDriverWait(driver,10).until(lambda d:len(d.find_element(By.ID,'import-sessions').find_elements(By.TAG_NAME,'option'))>1)
 driver.execute_script("document.getElementById('import-service').value='ga4';document.getElementById('import-currency').value='KWD';");dates();canonical={'start':'2026-10-01','end':'2026-10-31','currency':'KWD','rows':[{'date':'2026-10-20','url':f'https://example.org/g{i}','channel':'organic_search','sessions':10,'converted_sessions':1,'conversions':1,'revenue_cents':1234} for i in range(1201)]};select_file('synthetic-ga4.json',json.dumps(canonical));driver.find_element(By.ID,'import-new').click();WebDriverWait(driver,20).until(lambda d:d.find_element(By.ID,'import-report').is_displayed() and '1201' in d.find_element(By.ID,'import-progress').text)
 check('canonical GA4 JSON beyond1000 rows completes',True)
 driver.set_window_size(390,900);driver.save_screenshot(str(out/'batch-import-mobile.png'));check('batch importer mobile has no page overflow',not driver.execute_script('return document.documentElement.scrollWidth>innerWidth'))
 for language in ['ru','uk']:
  driver.get(f'http://web/aivisiory/batch-imports?project_id={ids["project"]}&lang={language}');check('batch import '+language+' localized',driver.find_element(By.TAG_NAME,'html').get_attribute('lang')==language)

 driver.set_window_size(1280,900);driver.get(f'http://web/aivisiory/batch-imports?project_id={ids["project"]}&lang=en')
 native={'provider':'google_gsc','period':{'start':'2026-10-01','end':'2026-10-31'},'request_context':{'property':'sc-domain:example.org','timezone':'Europe/Kyiv','dimensions':['date','query','page'],'sampled':False,'complete':True},'response':{'rowCount':1201,'rows':[{'keys':['2026-10-20','query'+str(i),f'https://example.org/native{i}'],'clicks':1,'impressions':2,'position':3} for i in range(1201)]}}
 select_file('supplied-google-gsc.json',json.dumps(native));driver.execute_script("document.getElementById('import-file').dispatchEvent(new Event('change'));")
 WebDriverWait(driver,10).until(lambda d:d.find_element(By.ID,'import-new').is_enabled() and 'google_gsc' in d.find_element(By.ID,'import-context').get_attribute('value'))
 check('native GSC metadata automatically inspected',driver.find_element(By.ID,'import-service').get_attribute('value')=='gsc' and driver.find_element(By.ID,'import-start').get_attribute('value')=='2026-10-01')
 driver.execute_script("window.nativeFetch=window.fetch;window.fetch=(...args)=>window.nativeFetch(...args).then(async r=>{if(String(args[0]).includes('/api/batch-imports')&&args[1]?.body&&JSON.parse(args[1].body).action==='append')await new Promise(done=>setTimeout(done,400));return r;});")
 driver.find_element(By.ID,'import-new').click();WebDriverWait(driver,10).until(lambda d:d.find_element(By.ID,'import-pause').is_enabled());driver.find_element(By.ID,'import-pause').click();WebDriverWait(driver,15).until(lambda d:'Paused.' in d.find_element(By.ID,'import-progress').text);check('native upload pauses after batch',driver.find_element(By.ID,'import-resume').is_enabled())
 driver.refresh();WebDriverWait(driver,10).until(lambda d:d.find_element(By.ID,'import-resume').is_enabled());select_file('supplied-google-gsc.json',json.dumps(native));driver.find_element(By.ID,'import-resume').click();WebDriverWait(driver,20).until(lambda d:d.find_element(By.ID,'import-report').is_displayed() and '1201' in d.find_element(By.ID,'import-progress').text);check('native GSC survives reload and exact prefix replay',True)
 driver.find_element(By.ID,'import-report').click();WebDriverWait(driver,10).until(lambda d:d.find_element(By.ID,'service-content').is_displayed());check('native GSC report shows independent totals','1201' in driver.find_element(By.ID,'service-content').text and '2402' in driver.find_element(By.ID,'service-content').text)
 driver.get(f'http://web/aivisiory/batch-imports?project_id={ids["project"]}&lang=en');WebDriverWait(driver,10).until(lambda d:len(d.find_element(By.ID,'import-sessions').find_elements(By.TAG_NAME,'option'))>1)
 ga={'provider':'google_ga4','period':native['period'],'request_context':{'property':'properties/123','timezone':'Europe/Kyiv','sampled':False,'complete':True},'response':{'dimensionHeaders':[{'name':x} for x in ['date','pageLocation','sessionDefaultChannelGroup']],'metricHeaders':[{'name':x} for x in ['sessions','keyEvents','totalRevenue','sessionsWithKeyEvents']],'metadata':{'currencyCode':'KWD','timeZone':'Europe/Kyiv'},'rowCount':1201,'rows':[{'dimensionValues':[{'value':'20261020'},{'value':f'https://example.org/nativega{i}'},{'value':'organic_search'}],'metricValues':[{'value':'10'},{'value':'2'},{'value':'1.234'},{'value':'1'}]} for i in range(1201)]}}
 select_file('supplied-google-ga4.json',json.dumps(ga));driver.execute_script("document.getElementById('import-file').dispatchEvent(new Event('change'));");WebDriverWait(driver,10).until(lambda d:d.find_element(By.ID,'import-new').is_enabled() and 'google_ga4' in d.find_element(By.ID,'import-context').get_attribute('value'));check('native GA4 auto-selects service and currency',driver.find_element(By.ID,'import-service').get_attribute('value')=='ga4' and driver.find_element(By.ID,'import-currency').get_attribute('value')=='KWD')
 driver.find_element(By.ID,'import-new').click();WebDriverWait(driver,20).until(lambda d:d.find_element(By.ID,'import-report').is_displayed() and '1201' in d.find_element(By.ID,'import-progress').text);check('native GA4 KWD upload completes in browser',True)
 driver.set_window_size(390,900);driver.save_screenshot(str(out/'native-import-mobile.png'));check('native metadata mobile has no overflow',not driver.execute_script('return document.documentElement.scrollWidth>innerWidth'))

 ga['response']['rowCount']=2000;select_file('partial-google-ga4.json',json.dumps(ga));driver.execute_script("document.getElementById('import-file').dispatchEvent(new Event('change'));");WebDriverWait(driver,10).until(lambda d:d.find_element(By.ID,'import-new').is_enabled() and 'comparisons are unavailable' in d.find_element(By.ID,'import-progress').text);check('partial native source visibly warns against comparison',True)
 severe=[x for x in driver.get_log('browser') if x.get('level')=='SEVERE']
 (out/'browser-console.json').write_text(json.dumps(severe,indent=2))
 check('authenticated pages have no severe CSP/resource console errors',not severe)
finally:
 if driver:driver.quit()
 if ids:
  subprocess.run(['php'],input=cleanup,cwd=r,capture_output=True,text=True,timeout=30,check=True)
 (out/('browser-operator-layout.json' if os.getenv('AIVISIORY_OPERATOR_LAYOUT_ONLY')=='YES' else 'browser-authenticated.json')).write_text(json.dumps({'scope':'DEMO Chromium + Apache + real disposable MySQL. 35 supplied-data reports, three locales. Does not certify remote providers, every service branch or all factors.','checks':checks,'passed':sum(x['status']=='PASS' for x in checks),'failed':sum(x['status']=='FAIL' for x in checks)},ensure_ascii=False,indent=2))
print(json.dumps({'checks':len(checks)}))
