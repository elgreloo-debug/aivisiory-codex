"""Bounded real-browser acceptance of dataset view/delete forms; no million-row rerun."""
from pathlib import Path
import json,os,secrets,subprocess,socket,time
from selenium import webdriver
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.chrome.service import Service
from selenium.webdriver.common.by import By
from selenium.webdriver.common.keys import Keys
from selenium.webdriver.support.ui import Select,WebDriverWait
ROOT=Path(__file__).resolve().parents[1];OUT=ROOT/'verification/eight-tasks-2026-11-06/browser'
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or 'dbname=aivisiory_integration_test;' not in os.getenv('AIVISIORY_DSN',''):raise SystemExit(77)
if (OUT.parent/'receipt.json').exists() or OUT.exists():raise SystemExit('REFUSE_EXISTING_BROWSER_PROOF')
OUT.mkdir();env=os.environ.copy();env['AIVISIORY_LARGE_DATASET_ENABLED']='YES';env['EIGHT_BROWSER_PASSWORD']=secrets.token_hex(24);env['NO_PROXY']=env.get('NO_PROXY','')+',localhost,127.0.0.1';env['no_proxy']=env['NO_PROXY'];driver=None;server=None;ids=None;checks=[];audits=[];completed=False
texts=json.loads((ROOT/'config/large_dataset_text_20261106.json').read_text());axe=(ROOT/'.local/test-tools/axe-4.10.3.min.js').read_text()
def php(code):
 r=subprocess.run(['php','-d','zend.exception_ignore_args=1'],input='<?php require "src/Db.php";$db=AIVisiory\\Infrastructure\\Db::connect();'+code,cwd=ROOT,env=env,text=True,capture_output=True)
 if r.returncode:raise RuntimeError('FIXTURE_PHP_FAILED '+r.stderr[-500:])
 return json.loads(r.stdout or 'null')
def check(name,value):
 checks.append({'name':name,'status':'PASS' if value else 'FAIL'})
 if not value:raise AssertionError(name)
def wait_message():WebDriverWait(driver,10).until(lambda d:d.find_element(By.ID,'dataset-message').text!='' and d.find_element(By.ID,'dataset-results').get_attribute('aria-busy')=='false')
def show(action):
 Select(driver.find_element(By.ID,'dataset-action')).select_by_value(action);driver.find_element(By.ID,'dataset-load').send_keys(Keys.ENTER);WebDriverWait(driver,15).until(lambda d:d.find_element(By.ID,'dataset-status').text==texts[lang]['ui']['loaded'])
try:
 ids=php(r'''require 'tests/support/LargeDatasetFixture.php';$f=new LargeDatasetFixture();$db->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash(getenv('EIGHT_BROWSER_PASSWORD'),PASSWORD_DEFAULT),$f->user]);$q=$db->prepare('SELECT email FROM users WHERE id=?');$q->execute([$f->user]);$email=$q->fetchColumn();$meta=['start'=>'2026-10-01','end'=>'2026-10-31'];$hash=str_repeat('a',64);$rows=[];for($i=0;$i<26;$i++)$rows[]=['date'=>'2026-10-20','query'=>$i===0?'<img src=x onerror=alert(1)>':'query'.$i,'url'=>'https://example.org/'.$i,'clicks'=>1,'impressions'=>2,'position'=>3];$p=$f->projects[0];$a=AIVisiory\ServiceWorkbench\LargeDataset::create($db,$f->tenant,$f->user,$p,'gsc',$meta,$hash,bin2hex(random_bytes(16)));AIVisiory\ServiceWorkbench\LargeDataset::append($db,$f->tenant,$f->user,$p,$a['id'],0,$rows);AIVisiory\ServiceWorkbench\LargeDataset::finish($db,$f->tenant,$f->user,$p,$a['id'],26,1,$hash);echo json_encode(['tenant'=>$f->tenant,'user'=>$f->user,'other'=>$f->other,'projects'=>$f->projects,'email'=>$email,'dataset'=>$a['id']]);''')
 with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
 base=f'http://127.0.0.1:{port}/aivisiory';server=subprocess.Popen(['php','-d','zend.exception_ignore_args=1','-S',f'127.0.0.1:{port}','-t','public','scripts/dev_router.php'],cwd=ROOT,env=env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
 for _ in range(50):
  try:
   with socket.create_connection(('127.0.0.1',port),timeout=.1):break
  except OSError:time.sleep(.1)
 options=Options()
 for arg in ['--headless=new','--no-sandbox','--disable-dev-shm-usage','--window-size=1280,900']:options.add_argument(arg)
 driver=webdriver.Chrome(service=Service('/usr/bin/chromedriver'),options=options);driver.set_page_load_timeout(30);driver.get(base+'/login?lang=en');driver.find_element(By.NAME,'email').send_keys(ids['email']);driver.find_element(By.NAME,'password').send_keys(env['EIGHT_BROWSER_PASSWORD']);driver.find_element(By.CSS_SELECTOR,'form button[type=submit]').click();WebDriverWait(driver,10).until(lambda d:'/login' not in d.current_url)
 for lang in ['en','ru','uk']:
  t=texts[lang]['ui'];driver.get(base+f'/large-datasets?project_id={ids["projects"][0]}&lang={lang}');check('HTML locale '+lang,driver.find_element(By.TAG_NAME,'html').get_attribute('lang')==lang)
  check('labels '+lang,driver.execute_script("return [...document.querySelectorAll('select,input')].every(x=>document.querySelector('label[for=\"'+x.id+'\"]'));"))
  driver.find_element(By.ID,'dataset-load').send_keys(Keys.ENTER);wait_message();check('required dataset error '+lang,driver.find_element(By.ID,'dataset-message').text==t['choose']);check('invalid field focus '+lang,driver.execute_script('return document.activeElement.id')=='dataset-select');check('invalid described '+lang,'dataset-message' in driver.find_element(By.ID,'dataset-select').get_attribute('aria-describedby'))
  check('keyboard focus visible '+lang,driver.execute_script("return getComputedStyle(document.getElementById('dataset-select')).outlineStyle!=='none';"))
  Select(driver.find_element(By.ID,'dataset-select')).select_by_value(ids['dataset']);driver.find_element(By.ID,'dataset-select').send_keys(Keys.TAB);check('native keyboard order '+lang,driver.execute_script('return document.activeElement.id')=='dataset-action');show('summary');check('localized metrics '+lang,t['clicks'] in driver.find_element(By.ID,'result-content').text)
  show('rows');check('first row page '+lang,len(driver.find_elements(By.CSS_SELECTOR,'#result-content tbody tr'))==25);check('hostile query is text '+lang,not driver.find_elements(By.CSS_SELECTOR,'#result-content img'));check('table headers '+lang,driver.execute_script("return [...document.querySelectorAll('#result-content th')].every(x=>x.scope==='col')&&document.querySelector('#result-content caption').textContent.length>0;"));driver.find_element(By.ID,'dataset-next').send_keys(Keys.ENTER);WebDriverWait(driver,10).until(lambda d:len(d.find_elements(By.CSS_SELECTOR,'#result-content tbody tr'))==1);check('next cursor page '+lang,not driver.find_element(By.ID,'dataset-next').is_displayed())
  driver.find_element(By.ID,'dataset-erase').send_keys(Keys.ENTER);wait_message();check('delete confirmation error '+lang,driver.find_element(By.ID,'dataset-message').text==t['confirm']);check('confirmation focus '+lang,driver.execute_script('return document.activeElement.id')=='dataset-confirm');driver.find_element(By.ID,'dataset-confirm').send_keys(Keys.SPACE);check('checkbox keyboard '+lang,driver.find_element(By.ID,'dataset-confirm').is_selected());Select(driver.find_element(By.ID,'dataset-action')).select_by_value('groups');check('confirmation resets on context change '+lang,not driver.find_element(By.ID,'dataset-confirm').is_selected());show('groups')
  php(f"$db->exec('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id={ids['projects'][0]} AND user_id={ids['user']}');echo 'null';")
  driver.find_element(By.ID,'dataset-load').send_keys(Keys.ENTER);wait_message();check('localized revoked error '+lang,driver.find_element(By.ID,'dataset-message').text==texts[lang]['errors']['forbidden']);check('error alert focus '+lang,driver.execute_script('return document.activeElement.id')=='dataset-message');ax=driver.execute_cdp_cmd('Accessibility.getFullAXTree',{})['nodes'];check('accessible alert live region '+lang,any(n.get('role',{}).get('value')=='alert' and any(p.get('name')=='live' and p.get('value',{}).get('value')=='assertive' for p in n.get('properties',[])) for n in ax));php(f"$db->exec('UPDATE project_memberships SET revoked_at=NULL WHERE project_id={ids['projects'][0]} AND user_id={ids['user']}');echo 'null';")
  driver.execute_script("window.savedFetch=window.fetch;window.fetch=()=>Promise.reject(new TypeError('TECHNICAL_SENTINEL_SECRET'));");driver.find_element(By.ID,'dataset-load').send_keys(Keys.ENTER);wait_message();check('network error has no technical leak '+lang,driver.find_element(By.ID,'dataset-message').text==texts[lang]['errors']['unavailable']);driver.execute_script('window.fetch=window.savedFetch;window.dispatchEvent(new Event("offline"));');check('offline announcement '+lang,driver.find_element(By.ID,'dataset-message').text==t['offline']);check('offline selection preserved '+lang,driver.find_element(By.ID,'dataset-select').get_attribute('value')==ids['dataset']);driver.execute_script('window.dispatchEvent(new Event("online"));');check('online status '+lang,driver.find_element(By.ID,'dataset-status').text==t['online'])
  for width in [390,1280]:driver.set_window_size(width,900);check('viewport '+lang+' '+str(width),driver.execute_script('return document.documentElement.scrollWidth<=innerWidth+1'))
  driver.execute_script(axe);audit=driver.execute_async_script("const done=arguments[arguments.length-1];axe.run(document,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}},(e,r)=>done(e?{error:String(e)}:{violations:r.violations.map(x=>({id:x.id,impact:x.impact,targets:x.nodes.map(n=>n.target)}))}));");audits.append({'lang':lang,'result':audit});check('axe chosen forms '+lang,not audit.get('error') and not audit['violations'])
  (OUT/'screenshots').mkdir(exist_ok=True);driver.save_screenshot(str(OUT/'screenshots'/('forms-'+lang+'.png')))
 # Actual confirmed delete once, after all locale/read/accessibility checks.
 driver.find_element(By.ID,'dataset-confirm').send_keys(Keys.SPACE);driver.find_element(By.ID,'dataset-erase').send_keys(Keys.ENTER);WebDriverWait(driver,15).until(lambda d:d.find_element(By.ID,'dataset-status').text==texts['uk']['ui']['deleted']);check('confirmed deletion UI',len(driver.find_elements(By.CSS_SELECTOR,'#dataset-select option'))==1)
 count=php(f"$q=$db->prepare('SELECT COUNT(*) FROM large_datasets WHERE id=?');$q->execute(['{ids['dataset']}']);echo json_encode((int)$q->fetchColumn());");check('confirmed deletion persisted',count==0);completed=True
finally:
 if driver:driver.quit()
 if server:server.terminate();server.wait(timeout=10)
 if ids:php("require 'tests/support/LargeDatasetFixture.php';$f=(new ReflectionClass('LargeDatasetFixture'))->newInstanceWithoutConstructor();$f->db=$db;$f->tenant="+str(ids['tenant'])+";$f->user="+str(ids['user'])+";$f->other="+str(ids['other'])+";$f->projects="+json.dumps(ids['projects'])+";$f->cleanup();echo 'null';")
 (OUT/'browser.json').write_text(json.dumps({'completed':completed,'scope':'Two selected forms: dataset view and confirmed delete,EN/RU/UA,keyboard/focus/labels/live alerts,390/1280px,real local HTTP and axe. Not full product or manual screen-reader certification.','checks':checks,'axe':audits},ensure_ascii=False,indent=2)+'\n')
print(json.dumps({'status':'PASS','checks':len(checks),'locales':3}))
