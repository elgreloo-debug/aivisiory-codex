"""Нативные действия в изолированной сессии Safari. Не читаем содержимое буфера."""
import base64
import os
import json
import re
import time
from selenium.webdriver.common.actions.action_builder import ActionBuilder
from selenium.webdriver.common.actions.pointer_input import PointerInput
from selenium.webdriver.common.by import By

def audit(driver,lang,base,shot,record,save):
    log=[]
    js=driver.execute_script
    def note(action,**data):
        log.append(dict(action=action,**data))
        record('native',log)
    def attempt(name,fn):
        try:
            result=fn()
            note(name,accepted=True,result=result if isinstance(result,(bool,int)) else None)
            return result
        except Exception as exc:
            msg=str(getattr(exc,'msg','')).splitlines()
            msg=msg[0][:180] if msg else ''
            if re.search(r'https?:|@|token|secret|key=|sessionId',msg,re.I):
                msg='Подробности исключены из журнала'
            note(name,accepted=False,error=type(exc).__name__,message=msg)
    def extension(method,path,data=None):
        driver.command_executor._commands['iosProbe']=(method,'/session/$sessionId/'+path)
        return driver.execute('iosProbe',data or {})['value']
    def mobile(name,**params):
        return attempt(name,lambda:js('mobile: '+name,params))
    def snap(name):
        time.sleep(.8)
        shot(driver,name)
        note(name,metrics=json.loads(js("""const v=visualViewport,e=document.activeElement,r=e.getBoundingClientRect();
           return JSON.stringify({height:v.height,scale:v.scale,offset:v.offsetTop,innerHeight,scrollY,
             field:e.name||e.id, length:e.value?.length,top:r.top,bottom:r.bottom,lang:document.documentElement.lang})""")))
    driver.get(base+'/login?lang='+lang)
    note('Сессия',capabilities={k:v for k,v in driver.capabilities.items() if k in (
        'browserName','platformName','platformVersion','automationName','appium:automationName','appium:platformVersion')})
    contexts=attempt('GET contexts',lambda:extension('GET','contexts'))
    original=attempt('GET context',lambda:extension('GET','context'))
    note('Нативный контекст',available='NATIVE_APP' in (contexts or []))
    mobile('getContexts')
    mobile('isVoiceOverRunning')
    mobile('getAccessibilitySettings')
    mobile('isKeyboardShown')
    snap('01-до')
    def touch_email():
        field=driver.find_element(By.NAME,'email')
        pos=js("const r=arguments[0].getBoundingClientRect();return [Math.round(r.x+r.width/2),Math.round(r.y+r.height/2)]",field)
        actions=ActionBuilder(driver,mouse=PointerInput('touch','email'))
        actions.pointer_action.move_to_location(*pos).click()
        actions.perform()
    touch_email()
    snap('02-поле')
    def keyboard():
        return js('return screen.width===390 && screen.height===844 && visualViewport.scale===1 && visualViewport.height>420 && visualViewport.height<455')
    if keyboard():
        mobile('tap',x=20,y=580)
        snap('03-клавиша')
        mobile('tap',x=24,y=239)
        snap('04-фон')
    if os.getenv('AV_BLANK_TAPS')=='yes':
        if not keyboard():
            save('Касания отступов',status='NOT VERIFIED',note='Проверить исходный размер клавиатуры')
            return
        # Unoccupied padding beside the heading, card and form, excluding text and controls.
        for x,y in [(355,98),(190,222),(10,340),(365,340)]:
            if not keyboard():
                break
            tag=js("""const x=arguments[0],y=arguments[1]-47+visualViewport.offsetTop;
                const e=document.elementFromPoint(x,y);
                if(!e || e.closest('label,input,textarea,button,a,select,[role=button]'))return '';
                const r=document.createRange();r.selectNodeContents(e);
                return [...r.getClientRects()].some(b=>b.x<=x && b.right>=x && b.top<=y && b.bottom>=y && b.height<30)?'':e.tagName""",x,y)
            note('Пустое место',x=x,y=y,tag=tag)
            if tag:
                mobile('tap',x=x,y=y)
                snap('отступ-%s'%x)
        snap('после-касания')
        save('Касания отступов',status='NOT VERIFIED',note='Проверить снимки')
        return
    if not keyboard():
        touch_email()
        time.sleep(.7)
    mobile('isKeyboardShown')
    attempt('GET is_keyboard_shown',lambda:extension('GET','appium/device/is_keyboard_shown'))
    if original and original!='NATIVE_APP' and 'NATIVE_APP' in (contexts or []):
        try:
            extension('POST','context',{'name':'NATIVE_APP'})
            for key in ['XCUIElementTypeKeyboard','XCUIElementTypeKey','XCUIElementTypeButton']:
                attempt('Найти '+key,lambda:len(extension('POST','elements',{'using':'class name','value':key})))
            for name in ['Next','Go','go','Done','Search','Next keyboard','Paste','VoiceOver','Switch to next keyboard']:
                attempt('Элемент '+name,lambda:len(driver.find_elements('accessibility id',name)))
        finally:
            extension('POST','context',{'name':original})
    text='Проверка' if lang=='ru' else 'Перевірка'
    encoded=base64.b64encode(text.encode()).decode()
    attempt('POST set_clipboard',lambda:extension('POST','appium/device/set_clipboard',{'content':encoded,'contentType':'plaintext'}))
    clipboard_set=log[-1].get('accepted')
    mobile('setPasteboard',content=text,encoding='utf-8')
    if clipboard_set and keyboard() and original and 'NATIVE_APP' in (contexts or []):
        mobile('touchAndHold',x=83,y=268,duration=1.2)
        try:
            extension('POST','context',{'name':'NATIVE_APP'})
            def paste():
                entries=driver.find_elements('accessibility id','Paste')
                if entries:
                    entries[0].click()
                return len(entries)
            attempt('Системная вставка',paste)
        finally:
            extension('POST','context',{'name':original})
        note('Контроль вставки',matches=js('return document.activeElement.value?.includes(arguments[0])===true',text))
        snap('04b-вставка')
    if keyboard():
        mobile('tap',x=44,y=805)
        snap('04c-раскладка')
        mobile('tap',x=44,y=805)
        snap('04d-раскладка')

    if keyboard():
        mobile('tap',x=68,y=530)
        snap('05-следующее')
        mobile('tap',x=340,y=744)
        snap('06-переход')
    mobile('hideKeyboard')
    driver.get(base+'/login?lang='+lang)
    touch_email()
    time.sleep(.8)
    if keyboard():
        mobile('tap',x=20,y=580)
    snap('06b-до-ухода')
    draft=js('return document.querySelector("input[name=email]").value')
    mobile('backgroundApp',seconds=3)
    note('Черновик',preserved=bool(draft) and js('return document.querySelector("input[name=email]").value===arguments[0]',draft))
    attempt('07-возврат',lambda:snap('07-возврат'))
    mobile("hideKeyboard")
    time.sleep(.8)
    def pinch():
        first=PointerInput('touch','left')
        second=PointerInput('touch','right')
        gestures=ActionBuilder(driver,mouse=first)
        gestures.devices.append(second)
        for finger,x,end in [(first,165,60),(second,225,330)]:
            finger.create_pointer_move(duration=0,x=x,y=245)
            finger.create_pointer_down(button=0)
            finger.create_pointer_move(duration=550,x=end,y=245)
            finger.create_pointer_up(button=0)
        gestures.perform()
    attempt('W3C multi-touch',pinch)
    snap('08-жест')
    if js('return visualViewport.scale<1.05'):
        mobile('pinch',scale=1.6,velocity=1.0)
        snap('09-жест')
    save('Нативные действия iOS',status='NOT VERIFIED',note='Сверить native.json и снимки')
