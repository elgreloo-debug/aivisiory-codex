"""Selenium on real iPhones only. No fallback browser, production URL or persistent credentials."""
import json
import os
import re
import secrets
import subprocess
import sys
import languages
import tempfile
import time
from contextlib import contextmanager
from pathlib import Path
from urllib.parse import urlsplit
from urllib.request import urlopen
from browserstack.local import Local
from selenium import webdriver
from selenium.webdriver.remote.client_config import ClientConfig
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import WebDriverWait
from selenium.webdriver.common.actions.action_builder import ActionBuilder
from selenium.webdriver.common.actions.pointer_input import PointerInput
from catalog import api, devices, OUT, record

PORT={'RU':8123,'UA':8124}[os.getenv('AV_MODE','RU')]+(10 if os.getenv('AV_KEYBOARD')=='yes' else 0)
if os.getenv('AV_PICKER_ROTATE')=='yes': PORT+=10
if os.getenv('AV_FIELDS')=='yes': PORT+=20
if os.getenv('AV_FIELD_SCOPE')=='wide': PORT+=10
BASE=f'http://bs-local.com:{PORT}/aivisiory'
HUB='https://hub-cloud.browserstack.com/wd/hub'
EXTRA=['account-security','analysis-workspace','project-effectiveness','project-seo-comparison',
       'seo-action-workspace','seo-reports','project-archives','project-history','project-delete',
       'account-delete','large-datasets','local-page-workspace','page-check-history']
checks=[]
MODE=os.getenv('AV_MODE','RU')
LANG,LOCALE={'RU':('ru','ru-RU'),'UA':('uk','uk-UA')}[MODE]
def require(value, label):
    if not value:
        raise ValueError(label)

def routes(project,report,page):
    paths={r['id']:r['path'] for r in json.loads(Path('config/routes.json').read_text())
           if r['zone']=='customer' and not r['path'].startswith('/api/')}
    paths.update({k:'/'+k for k in EXTRA})
    require(len(paths)==29,'route inventory changed')
    for key,path in paths.items():
        path=path.replace('{id}',str(report if key=='page_report' else project))
        yield key, BASE+path+'?project_id='+str(project)+('&url_id='+str(page) if key=='page-check-history' else '')

@contextmanager
def fixture():
    require(os.environ.get('AIVISIORY_ENV')=='test' and os.environ.get('AIVISIORY_DISPOSABLE_DB')=='YES','test only')
    env={k:v for k,v in os.environ.items() if not k.startswith('BROWSERSTACK_')}
    env['AV_TEST_DIRECTORY']='YES'
    env['AIVISIORY_RATE_SECRET']=secrets.token_hex(32)
    env['AIVISIORY_MAIL_ENCRYPTION_KEY']=secrets.token_hex(32)
    env['AIVISIORY_PUBLIC_URL']=f'http://127.0.0.1:{PORT}/aivisiory'
    with tempfile.TemporaryDirectory() as private:
        php=['php','-d','display_errors=stderr','-d','session.save_path='+private]
        with subprocess.Popen(php+['tests/integration/customer_routes.php'],stdin=subprocess.PIPE,
                              stdout=subprocess.PIPE,env=env) as seed:
            try:
                _,project,report,page=json.loads(seed.stdout.readline())
                login=json.loads(subprocess.check_output(php+['tests/physical/account.php',str(project)],env=env))
                with subprocess.Popen(php+['-S',f'127.0.0.1:{PORT}','-t','public','scripts/dev_router.php'],
                                      stderr=subprocess.DEVNULL,env=env) as web:
                    try:
                        for _ in range(50):
                            require(web.poll() is None,'server exited')
                            try:
                                with urlopen(f'http://127.0.0.1:{PORT}/aivisiory/login',timeout=2) as r:
                                    require(b'name="email"' in r.read(),'login page')
                                break
                            except OSError:
                                time.sleep(.1)
                        else:
                            raise RuntimeError('server readiness')
                        yield login,list(routes(project,report,page))
                    finally:
                        web.terminate()
            finally:
                seed.stdin.close()
                require(seed.wait(timeout=15)==0,'cleanup')

def save(step, **details):
    checks.append(dict(step=step,**details))
    record('checks',checks)
    print(step,details.get('status',''),flush=True)

def screenshot(driver,name):
    data=driver.get_screenshot_as_png()
    require(data.startswith(b'\x89PNG'),'PNG')
    (OUT/(name+'.png')).write_bytes(data)

def verify_session(data,sid,device,ios):
    require(data.get('hashed_id')==sid and data.get('device')==device,'session device')
    require(str(data.get('os','')).lower()=='ios' and str(data.get('os_version')).split('.')[:len(ios.split('.'))]==ios.split('.'),'session iOS')
    require(str(data.get('browser')).lower() in ('iphone','safari','mobile safari'),'session Safari')
    require(str(data.get('real_mobile',True)).lower()=='true','non-physical session')
    require((device,ios) in devices(api('browsers.json')),'real_mobile catalog proof')
    record('session',{**{k:data.get(k) for k in ('hashed_id','device','os','os_version','browser',
           'browser_version','status','duration','created_at','real_mobile')},'catalog_real_mobile':True,'catalog_ios':ios,
           'revision':os.environ.get('GITHUB_SHA')})

def collect(sid,device,ios):
    # The signed URL can point to a processing page until encoding is complete.
    for attempt in range(15):
        if attempt:
            time.sleep(5)
        try:
            data=api('sessions/'+sid+'.json')['automation_session']
            verify_session(data,sid,device,ios)
            url=data.get('video_url') or ''
            parts=urlsplit(url)
            if data.get('status') in ('running','queued') or parts.scheme!='https':
                continue
            if not (parts.hostname or '').endswith(('.browserstack.com','.amazonaws.com')):
                continue
            with urlopen(url,timeout=60) as src:
                header=src.read(32)
                if b'ftyp' not in header:
                    continue
                with tempfile.NamedTemporaryFile(dir=OUT,delete=False) as out:
                    temporary=Path(out.name)
                    try:
                        out.write(header)
                        while chunk:=src.read(1024*256):
                            out.write(chunk)
                        if out.tell()<=32 or (src.headers.get('Content-Length') and
                                int(src.headers['Content-Length'])!=out.tell()):
                            continue
                        out.close()
                        temporary.replace(OUT/'safari.mp4')
                        return
                    finally:
                        temporary.unlink(missing_ok=True)
        except OSError:
            # No URLs or credentials in the report, even on network failure.
            continue
    save('Видеозапись',status='UNAVAILABLE')

def exercise(driver,login,paths):
    wait=WebDriverWait(driver,16)
    find=lambda css: driver.find_element(By.CSS_SELECTOR,css)
    js=driver.execute_script
    driver.set_page_load_timeout(45)
    failed=[]
    def attempt(label,callback):
        try:
            callback(driver,LANG,screenshot)
            save(label,status='PASS')
        except Exception as exc:
            failed.append(label)
            save(label,status='FAIL',error=type(exc).__name__,line=__import__('traceback').extract_tb(exc.__traceback__)[-1].lineno)
            screenshot(driver,label+'-ошибка')
    attempt('Регистрация и сообщение об ошибке',lambda d,l,s:languages.registration(d,BASE,l,s))
    for lang in (LANG,):
        driver.get(dict(paths)['dashboard']+'&lang='+lang)
        wait.until(lambda d: urlsplit(d.current_url).path=='/aivisiory/login')
        require(js('return document.documentElement.lang')==('uk' if lang=='ua' else lang),'login language')
        screenshot(driver,lang+'-login')
    save('Защита кабинета',status='PASS')
    screenshot(driver,'guest')
    email=find('input[name=email]')
    height=js('return visualViewport.height')
    try:
        tap=ActionBuilder(driver,mouse=PointerInput('touch','finger'))
        x,y=js("const b=arguments[0].getBoundingClientRect();return [Math.round(b.x+b.width/2),Math.round(b.y+b.height/2)]",email)
        tap.pointer_action.move_to_location(x,y).click()
        tap.perform()
    except Exception as error:
        save('Касание экрана',status='UNAVAILABLE',error=type(error).__name__)
    if not js('return document.activeElement===arguments[0]',email):
        try:
            js('mobile: tap',{'x':x,'y':y})
        except Exception as error:
            save('Системное касание',status='UNAVAILABLE',error=type(error).__name__)
    if not js('return document.activeElement===arguments[0]',email):
        email.click()
    time.sleep(.8)
    after=js('return visualViewport.height')
    reduced=after<height-90
    require(js('return document.activeElement===arguments[0]',email),'email focus')
    screenshot(driver,'keyboard')
    save('Размер экрана при вводе',before=height,after=after,status='OBSERVED' if reduced else 'UNCONFIRMED')
    email.send_keys(login[0])
    find('input[name=password]').send_keys(login[1])
    find('form:has(input[name=password]) button[type=submit]').click()
    wait.until(lambda d: d.find_elements(By.CSS_SELECTOR,'#vision-menu'))
    save('Авторизация',status='PASS')
    record('locale',json.loads(js("""return JSON.stringify({requested:arguments[0],document:document.documentElement.lang,
        browser:navigator.language,languages:navigator.languages,timezone:Intl.DateTimeFormat().resolvedOptions().timeZone,
        number:(12345.67).toLocaleString(arguments[0]),date:new Date(2026,10,30,14,30).toLocaleString(arguments[0]),
        userAgent:navigator.userAgent})""",LOCALE)))
    driver.get(dict(paths)['dashboard']+'&lang='+LANG)
    wait.until(lambda d:d.find_elements(By.CSS_SELECTOR,'.av-language'))
    attempt('Смена языка и сохранение проекта',languages.language_switch)
    attempt('Окно поиска и кириллический ввод',languages.modal)
    if os.getenv('AV_FOCUSED')=='yes':
        paths=[p for p in paths if p[0] in ('dashboard','analysis-workspace','project-effectiveness','page-check-history','page_report')]
        save('Объём проверки',status='FOCUSED')
    for lang in (LANG,):
        for key,url in paths:
            name=lang+'-'+key
            label=languages.NAMES[key]
            details={}
            try:
                if key in ('project-effectiveness','page-check-history'):
                    js("""window.routeResult=null;fetch(arguments[0]).then(async r=>{
                      window.routeResult=r.ok && (await r.json()) instanceof Object;
                    }).catch(()=>{window.routeResult=false})""",url+'&lang='+lang)
                    wait.until(lambda d:js('return typeof window.routeResult==="boolean"'))
                    ok=js('return window.routeResult')
                    require(ok,'JSON')
                else:
                    driver.get(url+'&lang='+lang)
                    wait.until(lambda d:d.find_elements(By.CSS_SELECTOR,'main h1'))
                    result=js("""const h=document.querySelector('main h1').getBoundingClientRect();
                        const el=document.documentElement;
                        return [el.lang,innerWidth,el.scrollWidth,h.left,h.right,h.height,
                          !!document.querySelector('meta[name=viewport]'), !!document.querySelector('#vision-menu [aria-current]'),
                          /iPhone/.test(navigator.userAgent) && /Safari/.test(navigator.userAgent)]""")
                    locale,width,scroll,left,right,h,viewport,menu,safari=result
                    details=languages.audit(driver,LANG)
                    details['fields']=languages.fonts(driver)
                    screenshot(driver,name)
                    fields=details['fields']
                    require(all(f[3]>=16 for f in fields['items']),'small text')
                    require(abs(fields['scale']-1)<0.01,'unexpected zoom')
                    require('width=device-width' in fields['viewport'] and 'initial-scale=1' in fields['viewport']
                            and not re.search(r'user-scalable\s*=\s*(no|0)|maximum-scale\s*=\s*1(?:\.0+)?(?:,|$)',fields['viewport'],re.I),'viewport')
                    require(locale==('uk' if lang=='ua' else lang) and 0<width<=500 and scroll<=width+1
                            and 0<=left<right<=width+1 and h>0 and viewport and menu and safari,'layout or locale')
                    if key=='dashboard':
                        find('.v-toggle').click()
                        wait.until(lambda d:find('#vision-menu').is_displayed())
                        screenshot(driver,name+'-menu')
                        target=find('#vision-menu a[href*="/analysis-workspace"]')
                        target.click()
                        wait.until(lambda d:d.find_elements(By.ID,'service-select'))
                    if key=='analysis-workspace':
                        find('.v-toggle').click()
                        if not js("return document.querySelector('#client-services').open"):
                            find('#client-services > summary').click()
                        selector='#client-services a[data-key="schema"]'
                        wait.until(lambda d:d.find_elements(By.CSS_SELECTOR,selector))
                        ids=js("""return [...document.querySelectorAll('#client-services a[data-key]')].map(a=>a.dataset.key)""")
                        require({s['id'] for s in json.loads(Path('config/services.json').read_text())}<=set(ids),'directory')
                        group=find(selector).find_element(By.XPATH,'./ancestor::details[1]')
                        if not group.get_property('open'):
                            group.find_element(By.CSS_SELECTOR,'summary').click()
                        find(selector).click()
                        wait.until(lambda d:js("return document.querySelector('#service-select')?.value==='schema' && !!document.querySelector('#service-pages-shared')"))
                        wait.until(lambda d:d.find_elements(By.ID,'service-pages-shared'))
                        if not js("return document.querySelector('#service-pages-shared').open"):
                            find('#service-pages-shared summary').click()
                        wait.until(lambda d:d.find_elements(By.CSS_SELECTOR,'#service-pages-shared li'))
                        screenshot(driver,name+'-schema')
                    if key=='page_report':
                        js('window.scrollTo(0,700)')
                        wait.until(lambda d:js('return scrollY>300'))
                        screenshot(driver,name+'-scroll')
                save(label,status='PASS',route=key,**details)
            except Exception as exc:
                failed.append(name)
                save(label,status='FAIL',route=key,**details,error=type(exc).__name__,line=exc.__traceback__.tb_lineno)
                screenshot(driver,name+'-failed')
    if os.getenv('AV_LANDSCAPE')=='yes':
        driver.orientation='LANDSCAPE'
        wait.until(lambda d:js('return innerWidth>innerHeight'))
        for key,url in paths:
            if key in ('project-effectiveness','page-check-history'):
                continue
            label=languages.NAMES[key]+' · альбомная'
            try:
                driver.get(url+'&lang='+LANG)
                wait.until(lambda d:d.find_elements(By.CSS_SELECTOR,'main h1'))
                fields=languages.fonts(driver)
                screenshot(driver,'landscape-'+LANG+'-'+key)
                ok=js('return innerWidth>innerHeight && document.documentElement.scrollWidth<=innerWidth+1 && document.documentElement.lang===arguments[0]',LANG)
                if not (ok and all(f[3]>=16 for f in fields['items']) and abs(fields['scale']-1)<.01):
                    failed.append(label)
                save(label,status='FAIL' if label in failed else 'PASS',route=key,orientation='landscape',fields=fields)
            except Exception as exc:
                failed.append(label)
                save(label,status='FAIL',error=type(exc).__name__)
        driver.orientation='PORTRAIT'
    require(not failed,'failed routes')
    if not reduced:
        save('Проверить клавиатуру вручную',status='MANUAL_REQUIRED')

def run():
    device,ios=os.environ['DEVICE'],os.environ['IOS']
    require((device,ios) in devices(api('browsers.json')),'no real device')
    plan=api('plan.json')
    require(re.search(r'\b(free|trial)\b',str(plan.get('automate_plan','')),re.I),'trial required')
    require(int(plan.get('parallel_sessions_max_allowed',0))>int(plan.get('parallel_sessions_running',0)),'slot')
    identifier='av'+secrets.token_hex(10)
    config=ClientConfig(remote_server_addr=HUB,username=os.environ['BROWSERSTACK_USERNAME'],
                        password=os.environ['BROWSERSTACK_ACCESS_KEY'],timeout=100)
    options=webdriver.SafariOptions()
    options.set_capability('platformName','iOS')
    options.set_capability('bstack:options',{
        'deviceName':device,'osVersion':ios,'realMobile':'true',
        **({'appiumVersion':'3.9.0'} if os.getenv('AV_APPIUM_39')=='yes' else {}),
        'local':'true','localIdentifier':identifier,'video':'true',
        'networkLogs':'false','debug':'true','projectName':'AIVisiory',
        'buildName':os.environ['GITHUB_SHA'],'sessionName':'Кабинет '+LOCALE})
    tunnel=Local()
    with fixture() as (login,paths):
        try:
            tunnel.start(localIdentifier=identifier,only=f'bs-local.com,{PORT},0',logfile=os.environ['RUNNER_TEMP']+'/'+MODE+'-local.log')
            require(tunnel.isRunning(),'local connection')
            driver=webdriver.Remote(command_executor=HUB,options=options,client_config=config)
            sid=driver.session_id
            passed=False
            try:
                require(re.fullmatch('[a-zA-Z0-9_-]{12,128}',sid),'session id')
                save('Session ID '+sid,status='CREATED')
                verify_session(api('sessions/'+sid+'.json')['automation_session'],sid,device,ios)
                if os.getenv('AV_KEYBOARD') in ('yes','both'):
                    import keyboard
                    if os.getenv('AV_VOICE_IOS')=='yes':
                        import voice_ios
                        voice_ios.check(driver,LANG,BASE,screenshot,record,save)
                    elif os.getenv('AV_SEARCH_IOS')=='yes':
                        import search_ios
                        search_ios.check(driver,login,paths,LANG,BASE,screenshot,record,save)
                    elif os.getenv('AV_FIELDS')=='yes':
                        import fields_ios
                        fields_ios.scan(driver,login,paths,LANG,BASE,screenshot,record,save)
                    elif os.getenv('AV_NATIVE_IOS')=='yes':
                        import native_ios
                        native_ios.audit(driver,LANG,BASE,screenshot,record,save)
                    else:
                        keyboard.check(driver,login,paths,LANG,BASE,screenshot,record,save)
                if os.getenv('AV_KEYBOARD')=='both':
                    driver.delete_all_cookies()
                if os.getenv('AV_KEYBOARD')!='yes':
                    exercise(driver,login,paths)
                passed=not any(c['status'] in ('NOT VERIFIED','MANUAL_REQUIRED') for c in checks)
            except Exception:
                try:
                    screenshot(driver,'stopped')
                    save('Прервано',path=urlsplit(driver.current_url).path[:100])
                except Exception:
                    pass
                raise
            finally:
                try:
                    driver.execute_script('browserstack_executor: '+json.dumps({'action':'setSessionStatus',
                        'arguments':{'status':'passed' if passed else 'failed','reason':'See checks.json'}}))
                finally:
                    try:
                        driver.quit()
                    finally:
                        if re.fullmatch('[a-zA-Z0-9_-]{12,128}',sid):
                            collect(sid,device,ios)
        finally:
            if tunnel.isRunning():
                tunnel.stop()

if __name__=='__main__':
    try:
        run()
    except Exception as exc:
        # Third-party errors can include signed video URLs and HTTP credentials.
        signals=re.findall(r'\b(?:BROWSERSTACK_[A-Z_]+|free|trial|account|plan|automate|time|access|exhausted|limit|expired|parallel|unauthorized|quota|unavailable|timeout|capacity|minutes|queue|invalid|local|tunnel|device)\b',str(exc),re.I)
        save('Итог',status='INCOMPLETE',signals=signals[:12],error=type(exc).__name__,line=__import__('traceback').extract_tb(exc.__traceback__)[-1].lineno,
             reason=str(exc) if type(exc) is ValueError and str(exc) in ('session device','session iOS','session Safari','keyboard not confirmed','failed routes','email focus') else 'see step log')
        sys.exit(1)
    save('Итог',status='NOT VERIFIED' if any(c['status'] in ('NOT VERIFIED','MANUAL_REQUIRED') for c in checks) else 'PASS')
    if checks[-1]['status']!='PASS':
        sys.exit(2)
