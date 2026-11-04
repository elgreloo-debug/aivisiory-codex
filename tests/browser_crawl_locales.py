#!/usr/bin/env python3
"""35 persisted SSR reports in3 locales, real JS submit and mobile component checks."""
from pathlib import Path
import os,json,subprocess,socket,secrets,time
from selenium import webdriver
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.chrome.service import Service
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import WebDriverWait
root=Path(__file__).resolve().parents[1];out=root/'verification/crawl-locales-2026-11-03';checks=[];ids=None;driver=None;server=None
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or 'dbname=aivisiory_integration_test;' not in os.getenv('AIVISIORY_DSN',''):raise SystemExit(77)
env=os.environ.copy();env['SEMANTIC_BROWSER_PASSWORD']=secrets.token_hex(24);os.environ['NO_PROXY']=os.getenv('NO_PROXY','')+',localhost,127.0.0.1';os.environ['no_proxy']=os.environ['NO_PROXY']
def php(code):
 p=subprocess.run(['php'],input='<?php require "src/Db.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();'+code,cwd=root,env=env,text=True,capture_output=True)
 if p.returncode:raise RuntimeError('PHP_FIXTURE_FAILED '+p.stderr[-1000:])
 return json.loads(p.stdout or 'null')
def check(name,ok):
 checks.append({'name':name,'status':'PASS' if ok else 'FAIL'})
 if not ok:raise AssertionError(name)
try:
 ids=php(r'''require 'src/ServiceWorkbench/Store.php';$f=json_decode(file_get_contents('tests/fixtures/semantic_acceptance_20261103/services.json'),true);foreach(['page_seo','technical_seo','robots_sitemap','indexability','fix_verification'] as $service)$f['cases'][$service]['input']['crawl_evidence']=['robots'=>['status'=>200,'observed_at'=>'2026-11-01T00:00:00Z','body'=>"User-agent: *\nDisallow: /private\n"],'sitemap'=>['status'=>200,'observed_at'=>'2026-11-01T00:00:00Z','body'=>'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://example.org/a</loc></url></urlset>']];$tag=bin2hex(random_bytes(8));$db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['Semantic browser '.$tag]);$t=(int)$db->lastInsertId();$email=$tag.'@example.invalid';$db->prepare('INSERT INTO users(email,password_hash) VALUES(?,?)')->execute([$email,password_hash(getenv('SEMANTIC_BROWSER_PASSWORD'),PASSWORD_DEFAULT)]);$u=(int)$db->lastInsertId();$db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$t,$u]);$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,'example.org']);$p=(int)$db->lastInsertId();$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p,$u]);$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,$f['url'],hash('sha256',$f['url'],true)]);$url=(int)$db->lastInsertId();$baseline=\AIVisiory\ServiceWorkbench\Store::save($db,$t,$u,$p,'page_seo',['html'=>$f['html_baseline']],bin2hex(random_bytes(16)),'en',$url)['report_id'];$reports=[];foreach($f['cases'] as $service=>$case){$data=$case['input'];if(in_array($service,['reports','fix_verification'],true))$data['report_id']=$baseline;$rid=\AIVisiory\ServiceWorkbench\Store::save($db,$t,$u,$p,$service,$data,bin2hex(random_bytes(16)),'en',$url)['report_id'];$r=\AIVisiory\ServiceWorkbench\Store::get($db,$t,$u,$p,$rid);$reports[$service]=['id'=>$rid,'checks'=>count($r['result']['checks']),'limits'=>count(array_filter($r['result']['checks'],fn($c)=>isset($c['limitation'])))];}echo json_encode(['tenant'=>$t,'user'=>$u,'project'=>$p,'email'=>$email,'url'=>$url,'reports'=>$reports]);''')
 with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
 base=f'http://127.0.0.1:{port}/aivisiory';server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(root/'public'),str(root/'scripts/dev_router.php')],cwd=root,env=env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
 for _ in range(50):
  try:
   with socket.create_connection(('127.0.0.1',port),timeout=.2):break
  except OSError:time.sleep(.1)
 options=Options()
 for arg in ['--headless=new','--no-sandbox','--disable-dev-shm-usage','--window-size=1280,900']:options.add_argument(arg)
 driver=webdriver.Chrome(service=Service('/usr/bin/chromedriver'),options=options);driver.set_page_load_timeout(20)
 driver.get(base+'/login?lang=en');driver.find_element(By.NAME,'email').send_keys(ids['email']);driver.find_element(By.NAME,'password').send_keys(env['SEMANTIC_BROWSER_PASSWORD']);driver.find_element(By.CSS_SELECTOR,'button[type=submit]').click();WebDriverWait(driver,10).until(lambda d:'/login' not in d.current_url)
 for lang in ['en','ru','uk']:
  for service,report in ids['reports'].items():
   driver.get(base+f'/analysis-workspace?project_id={ids["project"]}&service_report_id={report["id"]}&lang={lang}')
   check(service+' SSR '+lang,len(driver.find_elements(By.CSS_SELECTOR,'#service-content .evidence-item'))==report['checks'])
   check(service+' limitations '+lang,len(driver.find_elements(By.CSS_SELECTOR,'#service-content .factor-limitation'))==report['limits'])
   for width in [390,1280]:
    driver.set_window_size(width,900)
    check(service+' width '+lang+' '+str(width),driver.execute_script('return document.documentElement.scrollWidth<=innerWidth+1'))
  # Real form submission exercises the unmodified customer JS/API path.
  driver.set_window_size(390,900)
  driver.execute_script("for(const d of document.querySelectorAll('details'))d.open=true")
  driver.find_element(By.CSS_SELECTOR,f'.select-url[data-url-id="{ids["url"]}"]').click()
  ga=json.loads((root/'tests/fixtures/semantic_acceptance_20261103/services.json').read_text())['cases']['ga4']['input'];ga['url_dimension']='landingPagePlusQueryString'
  driver.execute_script("const s=document.getElementById('service-select');s.value='ga4';s.dispatchEvent(new Event('change'));const d=document.getElementById('service-data');d.value=arguments[0];d.dispatchEvent(new Event('input'));",json.dumps(ga))
  driver.find_element(By.ID,'service-run').click()
  WebDriverWait(driver,15).until(lambda d:len(d.find_elements(By.CSS_SELECTOR,'#service-content .factor-limitation'))==5)
  check('ga4 dynamic limits '+lang,len(driver.find_elements(By.CSS_SELECTOR,'#service-content .factor-limitation'))==5)
  check('ga4 dynamic evidence '+lang,{e.text for e in driver.find_elements(By.CSS_SELECTOR,'#service-content .evidence-item h5')}=={'H25','H27','H31','O11','O13'})
  expected={'en':'Requires an explicit landingPage','ru':'Требуется явное измерение','uk':'Потрібен явний вимір'}[lang]
  check('ga4 dynamic translated scope '+lang,expected in driver.find_element(By.ID,'service-content').text)
  driver.execute_script("document.getElementById('service-content').scrollIntoView({block:'start'})")
  (out/'browser').mkdir(exist_ok=True);driver.save_screenshot(str(out/'browser'/('ga4-'+lang+'-390.png')))
 print('PASS',len(checks),'Chromium persisted/dynamic service checks',flush=True)
finally:
 if driver:driver.quit()
 if server:server.terminate();server.wait(timeout=10)
 if ids:
  t=ids['tenant'];u=ids['user'];p=ids['project'];php(f"$db->exec('DELETE FROM service_alerts WHERE project_id={p}');$db->exec('DELETE FROM service_monitor_rules WHERE project_id={p}');$db->exec('DELETE FROM service_runs WHERE project_id={p}');$db->exec('DELETE FROM project_urls WHERE project_id={p}');$db->exec('DELETE FROM project_memberships WHERE project_id={p}');$db->exec('DELETE FROM projects WHERE id={p}');$db->exec('DELETE FROM tenant_memberships WHERE tenant_id={t}');$db->exec('DELETE FROM users WHERE id={u}');$db->exec('DELETE FROM tenants WHERE id={t}');echo 'null';")
 out.mkdir(parents=True,exist_ok=True);(out/'browser.json').write_text(json.dumps({'scope':'Chromium/PHPdevrouter,35 saved supplied-data reports,3 locales,390/1280 widths and GA4 real JS submit; no full visual/a11y/Firefox/Safari acceptance','checks':checks},ensure_ascii=False,indent=2)+'\n')
