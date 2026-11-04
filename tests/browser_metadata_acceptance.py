#!/usr/bin/env python3
"""Real local HTTP/Chromium metadata SSR+JS matrix with disposable records."""
from pathlib import Path
import os,subprocess,json,secrets,socket,time
from selenium import webdriver
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.chrome.service import Service
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import WebDriverWait
root=Path(__file__).resolve().parents[1];out=root/'verification/metadata-acceptance-2026-11-03';checks=[];ids=None;server=None;driver=None;completed=False
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or 'dbname=aivisiory_integration_test;' not in os.getenv('AIVISIORY_DSN',''):raise SystemExit(77)
env=os.environ.copy();env['METADATA_BROWSER_PASSWORD']=secrets.token_hex(24);os.environ['NO_PROXY']=os.getenv('NO_PROXY','')+',localhost,127.0.0.1';os.environ['no_proxy']=os.environ['NO_PROXY']
fixture=json.loads((root/'tests/fixtures/metadata_acceptance_20261103/cases.json').read_text())
def php(code):
 p=subprocess.run(['php'],input='<?php require "src/Db.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();'+code,cwd=root,env=env,text=True,capture_output=True)
 if p.returncode:raise RuntimeError('PHP_FIXTURE_FAILED '+p.stderr[-1000:])
 return json.loads(p.stdout or 'null')
def check(name,ok):
 checks.append({'name':name,'status':'PASS' if ok else 'FAIL'})
 if not ok:raise AssertionError(name)
def verify(name,service,lang,expected):
 states={'en':{'OBSERVED':'Observed','NEEDS_REVIEW':'Needs review','NOT_MEASURED':'Not measured'},'ru':{'OBSERVED':'Наблюдение','NEEDS_REVIEW':'Нужна проверка','NOT_MEASURED':'Не измерено'},'uk':{'OBSERVED':'Спостереження','NEEDS_REVIEW':'Потрібна перевірка','NOT_MEASURED':'Не виміряно'}}[lang]
 ids=['B01','B02'] if service=='metadata' else ['B01','B02','B03','B04']
 for fid in ids:
  article=driver.find_element(By.XPATH,f'//*[@id="service-content"]//article[h5[text()="{fid}"]]')
  check(name+' '+lang+' '+fid,states[expected[fid]['status']] in article.find_element(By.TAG_NAME,'p').text)
  check(name+' '+lang+' translated limit '+fid,bool(article.find_elements(By.CLASS_NAME,'factor-limitation')))
try:
 ids=php(r'''require 'src/ServiceWorkbench/Store.php';$f=json_decode(file_get_contents('tests/fixtures/metadata_acceptance_20261103/cases.json'),true);$tag=bin2hex(random_bytes(8));$db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['Metadata browser '.$tag]);$t=(int)$db->lastInsertId();$email=$tag.'@example.invalid';$db->prepare('INSERT INTO users(email,password_hash) VALUES(?,?)')->execute([$email,password_hash(getenv('METADATA_BROWSER_PASSWORD'),PASSWORD_DEFAULT)]);$u=(int)$db->lastInsertId();$db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$t,$u]);$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,'example.org']);$p=(int)$db->lastInsertId();$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p,$u]);$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,$f['url'],hash('sha256',$f['url'],true)]);$url=(int)$db->lastInsertId();$reports=[];foreach($f['cases'] as $name=>$case)foreach(['metadata','content'] as $service){if($service==='content'&&!in_array($name,['multiple_meaningful_h1','empty_h2_unicode','skipped_level','no_headings','empty_h1_unicode'],true))continue;$rid=\AIVisiory\ServiceWorkbench\Store::save($db,$t,$u,$p,$service,['html'=>$case['html']],bin2hex(random_bytes(16)),'en',$url)['report_id'];$reports[]=['service'=>$service,'case'=>$name,'id'=>$rid];}echo json_encode(['tenant'=>$t,'user'=>$u,'project'=>$p,'url'=>$url,'email'=>$email,'reports'=>$reports]);''')
 with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
 base=f'http://127.0.0.1:{port}/aivisiory';server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(root/'public'),str(root/'scripts/dev_router.php')],cwd=root,env=env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
 for _ in range(50):
  try:
   with socket.create_connection(('127.0.0.1',port),timeout=.2):break
  except OSError:time.sleep(.1)
 options=Options()
 for arg in ['--headless=new','--no-sandbox','--disable-dev-shm-usage','--window-size=1280,900']:options.add_argument(arg)
 driver=webdriver.Chrome(service=Service('/usr/bin/chromedriver'),options=options);driver.set_page_load_timeout(20)
 driver.get(base+'/login?lang=en');driver.find_element(By.NAME,'email').send_keys(ids['email']);driver.find_element(By.NAME,'password').send_keys(env['METADATA_BROWSER_PASSWORD']);driver.find_element(By.CSS_SELECTOR,'form button[type=submit]').click();WebDriverWait(driver,10).until(lambda d:'/dashboard' in d.current_url)
 for lang in ['en','ru','uk']:
  for report in ids['reports']:
   driver.get(base+f'/analysis-workspace?project_id={ids["project"]}&service_report_id={report["id"]}&lang={lang}')
   verify(report['case'],report['service'],lang,fixture['cases'][report['case']]['expected'])
   for width in [390,1280]:
    driver.set_window_size(width,900);check(report['case']+' width '+str(width)+' '+lang,driver.execute_script('return document.documentElement.scrollWidth<=innerWidth+1'))
  names=list(fixture['cases']) if lang=='en' else ['unicode_empty_title','description_name_case_space','escaped_markup_title']
  driver.execute_script("for(const d of document.querySelectorAll('details'))d.open=true")
  driver.find_element(By.CSS_SELECTOR,f'.select-url[data-url-id="{ids["url"]}"]').click()
  for name in names:
   old=driver.find_element(By.CSS_SELECTOR,'#service-content h3').text
   driver.execute_script("const s=document.getElementById('service-select');s.value='metadata';s.dispatchEvent(new Event('change'));document.getElementById('service-data').value='{}';document.getElementById('service-html').value=arguments[0];",fixture['cases'][name]['html'])
   driver.find_element(By.ID,'service-run').click();WebDriverWait(driver,15).until(lambda d:d.execute_script("const h=document.querySelector('#service-content h3');return Boolean(h&&h.textContent&&h.textContent!==arguments[0]);",old))
   verify('dynamic '+name,'metadata',lang,fixture['cases'][name]['expected'])
   if name=='escaped_markup_title':check('encoded title did not become executable markup '+lang,not driver.find_elements(By.CSS_SELECTOR,'#service-content script'))
  driver.execute_script("document.getElementById('service-content').scrollIntoView({block:'start'})");(out/'browser').mkdir(exist_ok=True);driver.save_screenshot(str(out/'browser'/('metadata-'+lang+'.png')))
 completed=True
 print('PASS',len(checks),'Chromium metadata contracts',flush=True)
finally:
 if driver:driver.quit()
 if server:server.terminate();server.wait(timeout=10)
 if ids:
  t=ids['tenant'];u=ids['user'];p=ids['project'];php(f"$db->exec('DELETE FROM service_alerts WHERE project_id={p}');$db->exec('DELETE FROM service_monitor_rules WHERE project_id={p}');$db->exec('DELETE FROM service_runs WHERE project_id={p}');$db->exec('DELETE FROM project_urls WHERE project_id={p}');$db->exec('DELETE FROM project_memberships WHERE project_id={p}');$db->exec('DELETE FROM projects WHERE id={p}');$db->exec('DELETE FROM tenant_memberships WHERE tenant_id={t}');$db->exec('DELETE FROM users WHERE id={u}');$db->exec('DELETE FROM tenants WHERE id={t}');echo 'null';")
 out.mkdir(parents=True,exist_ok=True);(out/'browser.json').write_text(json.dumps({'completed':completed,'scope':'Chromium/PHPdevrouter,24 metadata cases and5 heading cases,3 locales,390/1280 widths and actual JS submit; not full visual/a11y/Firefox/Safari acceptance','checks':checks},ensure_ascii=False,indent=2)+'\n')
