#!/usr/bin/env python3
"""Local Chromium privacy form/keyboard/mobile acceptance on disposable fixtures."""
from pathlib import Path
import os,subprocess,json,secrets,socket,time
from selenium import webdriver
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.chrome.service import Service
from selenium.webdriver.common.by import By
from selenium.webdriver.common.keys import Keys
from selenium.webdriver.support.ui import WebDriverWait
root=Path(__file__).resolve().parents[1];out=root/'verification/offline-lifecycle-2026-11-03';checks=[];ids=None;server=None;driver=None
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or 'dbname=aivisiory_integration_test;' not in os.getenv('AIVISIORY_DSN',''):raise SystemExit(77)
env=os.environ.copy();env['PRIVACY_BROWSER_PASSWORD']=secrets.token_hex(24);os.environ['NO_PROXY']=os.getenv('NO_PROXY','')+',localhost,127.0.0.1';os.environ['no_proxy']=os.environ['NO_PROXY']
def php(code):
 p=subprocess.run(['php'],input='<?php require "src/Db.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();'+code,cwd=root,env=env,text=True,capture_output=True)
 if p.returncode:raise RuntimeError('PHP_FIXTURE_FAILED')
 return json.loads(p.stdout or 'null')
def check(name,ok):
 checks.append({'name':name,'status':'PASS' if ok else 'FAIL'})
 if not ok:raise AssertionError(name)
try:
 ids=php(r'''$tag=bin2hex(random_bytes(8));$db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['Privacy browser '.$tag]);$t=(int)$db->lastInsertId();$email=$tag.'@example.invalid';$db->prepare('INSERT INTO users(email,password_hash) VALUES(?,?)')->execute([$email,password_hash(getenv('PRIVACY_BROWSER_PASSWORD'),PASSWORD_DEFAULT)]);$u=(int)$db->lastInsertId();$db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$t,$u]);$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,'example.org']);$p=(int)$db->lastInsertId();$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p,$u]);echo json_encode(['tenant'=>$t,'user'=>$u,'project'=>$p,'email'=>$email]);''')
 with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
 base=f'http://127.0.0.1:{port}/aivisiory';server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(root/'public'),str(root/'scripts/dev_router.php')],cwd=root,env=env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
 for _ in range(50):
  try:socket.create_connection(('127.0.0.1',port),.2).close();break
  except OSError:time.sleep(.1)
 options=Options();options.add_argument('--headless=new');options.add_argument('--no-sandbox');options.add_argument('--disable-dev-shm-usage');options.set_capability('goog:loggingPrefs',{'browser':'ALL'});driver=webdriver.Chrome(service=Service('/usr/bin/chromedriver'),options=options);driver.set_window_size(1280,900)
 driver.get(base+'/login?lang=en');driver.find_element(By.NAME,'email').send_keys(ids['email']);driver.find_element(By.NAME,'password').send_keys(env['PRIVACY_BROWSER_PASSWORD']);driver.find_element(By.CSS_SELECTOR,'form button[type=submit]').click();WebDriverWait(driver,10).until(lambda d:'/dashboard' in d.current_url);check('customer login in Chromium',True)
 driver.find_element(By.CSS_SELECTOR,'form[data-project-confirm] button').click();alert=WebDriverWait(driver,5).until(lambda d:d.switch_to.alert);check('archive confirmation displayed',bool(alert.text));alert.dismiss();check('dismiss retains working project',len(driver.find_elements(By.CSS_SELECTOR,'form[data-project-confirm]'))==1)
 driver.find_element(By.CSS_SELECTOR,'form[data-project-confirm] button').click();WebDriverWait(driver,5).until(lambda d:d.switch_to.alert).accept();WebDriverWait(driver,10).until(lambda d:not d.find_elements(By.CSS_SELECTOR,'form[data-project-confirm]'));check('archive confirmed',True)
 for lang in ['en','ru','uk']:
  for width in [390,1280]:
   driver.set_window_size(width,900);driver.get(base+f'/project-delete?project_id={ids["project"]}&lang={lang}');check(f'{lang}/{width} localized preview',driver.find_element(By.TAG_NAME,'html').get_attribute('lang')==lang)
   check(f'{lang}/{width} no horizontal overflow',not driver.execute_script('return document.documentElement.scrollWidth>innerWidth'))
   check(f'{lang}/{width} confirmation initially invalid',not driver.execute_script('return document.querySelector("form").checkValidity()'))
   check(f'{lang}/{width} field accessible label',driver.execute_script('return !!document.querySelector("input[name=confirmation]").closest("label")'))
   driver.find_element(By.TAG_NAME,'body').send_keys(Keys.TAB)
   for _ in range(8):
    if driver.switch_to.active_element.get_attribute('name')=='confirmation':break
    driver.switch_to.active_element.send_keys(Keys.TAB)
   check(f'{lang}/{width} hostname keyboard reachable',driver.switch_to.active_element.get_attribute('name')=='confirmation');driver.save_screenshot(str(out/f'project-removal-{lang}-{width}.png'))
 driver.set_window_size(1280,900);driver.get(base+f'/project-delete?project_id={ids["project"]}&lang=en');driver.find_element(By.NAME,'confirmation').send_keys('wrong.example');driver.find_element(By.NAME,'confirm').click();driver.find_element(By.CSS_SELECTOR,'form button').click();WebDriverWait(driver,10).until(lambda d:d.find_elements(By.CSS_SELECTOR,'[role=alert]'));check('invalid hostname keeps recoverable form',bool(driver.find_elements(By.NAME,'confirmation')) and 'exactly' in driver.find_element(By.CSS_SELECTOR,'[role=alert]').text)
 driver.find_element(By.NAME,'confirmation').send_keys('example.org');driver.find_element(By.NAME,'confirm').click();driver.find_element(By.CSS_SELECTOR,'form button').click();WebDriverWait(driver,10).until(lambda d:d.find_elements(By.CSS_SELECTOR,'[role=status]'));check('confirmed purge through UI',driver.find_element(By.CSS_SELECTOR,'[role=status]').text=='Removal completed')
 for lang in ['en','ru','uk']:
  driver.set_window_size(390,900);driver.get(base+'/account-delete?lang='+lang);check(lang+' account disclosure and password',bool(driver.find_elements(By.NAME,'password')) and not driver.execute_script('return document.documentElement.scrollWidth>innerWidth'));driver.save_screenshot(str(out/f'account-closure-{lang}.png'))
 driver.get(base+'/account-delete?lang=en');driver.find_element(By.NAME,'confirmation').send_keys(ids['email']);driver.find_element(By.NAME,'password').send_keys('wrong');driver.find_element(By.NAME,'confirm').click();driver.find_element(By.CSS_SELECTOR,'form button').click();WebDriverWait(driver,10).until(lambda d:d.find_elements(By.CSS_SELECTOR,'[role=alert]'));check('password error keeps recovery form',bool(driver.find_elements(By.NAME,'password')))
 driver.find_element(By.NAME,'confirmation').send_keys(ids['email']);driver.find_element(By.NAME,'password').send_keys(env['PRIVACY_BROWSER_PASSWORD']);driver.find_element(By.NAME,'confirm').click();driver.find_element(By.CSS_SELECTOR,'form button').click();WebDriverWait(driver,10).until(lambda d:d.find_elements(By.CSS_SELECTOR,'[role=status]'));check('account closure through UI',bool(driver.find_elements(By.CSS_SELECTOR,'a[href*="/login"]')))
 driver.get(base+'/dashboard');check('closed session redirects to login','/login' in driver.current_url)
 print('PASS',len(checks),'Chromium lifecycle checks')
finally:
 if driver:driver.quit()
 if server:server.terminate();server.wait(timeout=10)
 if ids:
  t=ids['tenant'];u=ids['user'];p=ids['project'];php(f"$db->exec('DELETE FROM data_deletion_events WHERE tenant_id={t} OR (scope=\"ACCOUNT\" AND subject_id={u})');$db->exec('DELETE FROM project_lifecycle_events WHERE tenant_id={t}');$db->exec('DELETE FROM project_memberships WHERE tenant_id={t}');$db->exec('DELETE FROM projects WHERE tenant_id={t}');$db->exec('DELETE FROM tenant_memberships WHERE tenant_id={t}');$db->exec('DELETE FROM users WHERE id={u}');$db->exec('DELETE FROM tenants WHERE id={t}');echo 'null';")
 out.mkdir(exist_ok=True,parents=True);(out/'browser.json').write_text(json.dumps({'scope':'Chromium, PHP dev router, disposable fixtures; no Safari/Firefox/screen-reader acceptance','checks':checks},ensure_ascii=False,indent=2)+'\n')
