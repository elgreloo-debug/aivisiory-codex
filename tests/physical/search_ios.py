"""Безопасная отправка GET-поиска тестового проекта через клавиатуру iOS."""
import time
import os
import json
from urllib.parse import urlsplit,parse_qs
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import WebDriverWait
from selenium.webdriver.common.actions.action_builder import ActionBuilder
from selenium.webdriver.common.actions.pointer_input import PointerInput

def check(driver,login,paths,lang,base,shot,record,save):
    js=driver.execute_script
    log=[]
    def note(step,**data):
        log.append(dict(step=step,**data))
        record('search',log)
    def snap(name):
        time.sleep(.7)
        shot(driver,name)
        note(name,metrics=json.loads(js("""const v=visualViewport,e=document.activeElement;
          return JSON.stringify({scale:v.scale,height:v.height,offset:v.offsetTop,innerHeight,scrollY,
          active:e.name||e.id,length:e.value?.length,lang:document.documentElement.lang})""")))
    def attempt(name,fn):
        try:
            result=fn()
            note(name,success=True,count=result if isinstance(result,int) else None)
        except Exception as exc:
            note(name,success=False,error=type(exc).__name__)
    def ext(method,path,**data):
        driver.command_executor._commands['iosKey']=(method,'/session/$sessionId/'+path)
        return driver.execute('iosKey',data)['value']
    def native(name):
        original=ext('GET','context')
        try:
            ext('POST','context',name='NATIVE_APP')
            keys=driver.find_elements('accessibility id',name)
            if keys:
                keys[-1].click()
            return len(keys)
        finally:
            ext('POST','context',name=original)
    def key(name):
        attempt(name,lambda:native(name))
    def touch(field):
        js("arguments[0].scrollIntoView({block:'center',behavior:'instant'})",field)
        time.sleep(.5)
        x,y=js("const b=arguments[0].getBoundingClientRect();return [Math.round(b.x+b.width/2),Math.round(b.y+b.height/2)]",field)
        acts=ActionBuilder(driver,mouse=PointerInput('touch','finger'))
        acts.pointer_action.move_to_location(x,y).click()
        acts.perform()
    def open_search():
        driver.get(dict(paths)['dashboard']+'&lang='+lang)
        field=WebDriverWait(driver,12).until(lambda d:d.find_element(By.ID,'domain-search'))
        if not js("""let e=arguments[0];for(let n=e;n;n=n.parentElement){if(n.tagName==='DETAILS'&&!n.open)return false}return true""",field):
            field.find_element(By.XPATH,'./ancestor::details[1]/summary').click()
        if not js("return arguments[0].form.method==='get' && new URL(arguments[0].form.action).origin===location.origin",field):
            raise ValueError('Только локальная форма поиска')
        touch(field)
        return field
    driver.get(base+'/login?lang='+lang)
    driver.find_element(By.NAME,'email').send_keys(login[0])
    driver.find_element(By.NAME,'password').send_keys(login[1])
    driver.find_element(By.CSS_SELECTOR,'form:has(input[name=password]) button[type=submit]').click()
    WebDriverWait(driver,15).until(lambda d:d.find_elements(By.ID,'vision-menu'))
    if os.getenv('AV_LAYOUTS_ONLY')=='yes':
        field=open_search()
        snap('до-раскладок')
        if js('return document.activeElement===arguments[0] && screen.width===390 && screen.height===844 && visualViewport.height<500',field):
            for label,names,letters in [('RU',('Russian','Русская','Русский'),('Ы','ы')),
                                        ('UA',('Ukrainian','Українська','Украинская'),('Ї','ї'))]:
                js('mobile: touchAndHold',dict(x=42,y=807,duration=2))
                snap('меню-'+label)
                for name in names:
                    key(name)
                    if log[-1].get('count'):
                        break
                else:
                    note('Нет доступного пункта '+label)
                    break
                snap('раскладка-'+label)
                before=field.get_property('value')
                for letter in letters:
                    key(letter)
                    if field.get_property('value')!=before:
                        break
                note('Системная клавиша '+label,confirmed=field.get_property('value') in [before+x for x in letters])
                snap('буква-'+label)
        save('Системные раскладки',status='NOT VERIFIED',note='Сверить меню, клавиши и результат ввода')
        return
    for orientation in ([] if os.getenv('AV_CLIP_ONLY')=='yes' else ['PORTRAIT','LANDSCAPE']):
        if orientation=='LANDSCAPE':
            driver.orientation=orientation
            WebDriverWait(driver,10).until(lambda d:js('return innerWidth>innerHeight'))
        label='портрет' if orientation=='PORTRAIT' else 'альбом'
        field=open_search()
        snap(label+'-поиск')
        if js('return document.activeElement===arguments[0]',field):
            key('s')
            if not field.get_property('value'):
                key('S')
            snap(label+'-ввод')
            before=field.get_property('value')
            key('Search')
            time.sleep(.9)
            if not parse_qs(urlsplit(driver.current_url).query).get('project_search'):
                key('Go')
                time.sleep(.8)
            q=parse_qs(urlsplit(driver.current_url).query)
            note(label+'-отправка',submitted=bool(before) and q.get('project_search')==[before],result=bool(driver.find_elements(By.CSS_SELECTOR,'#project-search [role=status]')))
            snap(label+'-результат')
    driver.orientation='PORTRAIT'
    WebDriverWait(driver,10).until(lambda d:js('return innerWidth<innerHeight'))
    field=open_search()
    snap('буфер-начало')
    key('S')
    key('E')
    if not field.get_property('value'):
        key('s')
    snap('буфер-текст')
    if field.get_property('value') and js('return screen.width===390 && visualViewport.scale===1'):
        original=field.get_property('value')
        rect=js("const r=arguments[0].getBoundingClientRect();return [Math.round(r.left+20),Math.round(r.top+r.height/2+47)]",field)
        attempt('Двойное касание',lambda:js('mobile: doubleTap',dict(x=rect[0],y=rect[1])))
        snap('буфер-меню')
        key('Cut')
        if not log[-1].get('count'):
            key('Select All')
            time.sleep(.6)
            key('Cut')
        time.sleep(.45)
        snap('буфер-вырезать')
        if not field.get_property('value'):
            attempt('Удержание',lambda:js('mobile: touchAndHold',dict(x=rect[0],y=rect[1],duration=1.1)))
            snap('буфер-контекст')
            key('Paste')
            if not log[-1].get('count'):
                for gesture in ('tap','doubleTap'):
                    attempt('Меню вставки '+gesture,lambda:js('mobile: '+gesture,dict(x=rect[0],y=rect[1])))
                    time.sleep(.6)
                    key('Paste')
                    if log[-1].get('count'):
                        break
            time.sleep(.5)
            if not field.get_property('value'):
                key('Allow Paste')
            snap('буфер-вставка')
            note('Сверка текста',matches=field.get_property('value')==original)
        if not field.get_property('value'):
            key('S')
        snap('до-калькулятора')
        draft=field.get_property('value')
        web=ext('GET','context')
        try:
            ext('POST','context',name='NATIVE_APP')
            app='com.apple.Preferences'
            attempt('Настройки',lambda:ext('POST','appium/device/activate_app',bundleId=app,appId=app))
            time.sleep(1)
            attempt('Настройки на экране',lambda:js('mobile: activeAppInfo',{}).get('bundleId')==app)
            attempt('Состояние настроек',lambda:ext('POST','appium/device/app_state',bundleId=app,appId=app))
            attempt('Состояние Safari',lambda:ext('POST','appium/device/app_state',bundleId='com.apple.mobilesafari',appId='com.apple.mobilesafari'))
        finally:
            attempt('Возврат в Safari',lambda:js('mobile: activateApp',{'bundleId':'com.apple.mobilesafari'}))
            ext('POST','context',name=web)
        snap('после-калькулятора')
        note('Черновик поиска',preserved=bool(draft) and driver.find_element(By.ID,'domain-search').get_property('value')==draft)
    if js('return screen.width===390 && visualViewport.height<500'):
        attempt('Меню раскладок',lambda:js('mobile: touchAndHold',dict(x=42,y=807,duration=2)))
        snap('раскладки')
    save('Системные команды в поиске',status='NOT VERIFIED',note='Сверить снимки и search.json')
