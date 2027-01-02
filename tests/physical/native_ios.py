"""Нативные действия в изолированной сессии Safari. Не читаем содержимое буфера."""
import base64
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
        note(name,metrics=js("""const v=visualViewport,e=document.activeElement,r=e.getBoundingClientRect();
           return {height:v.height,scale:v.scale,offset:v.offsetTop,innerHeight,scrollY,
             field:e.name||e.id, length:e.value?.length,top:r.top,bottom:r.bottom,lang:document.documentElement.lang}"""))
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
    driver.find_element(By.NAME,'email').click()
    snap('02-поле')
    def keyboard():
        return js('return screen.width===390 && screen.height===844 && visualViewport.scale===1 && visualViewport.height>420 && visualViewport.height<455')
    if keyboard():
        mobile('tap',x=20,y=580)
        snap('03-клавиша')
        mobile('tap',x=90,y=200)
        snap('04-фон')
    if not keyboard():
        driver.find_element(By.NAME,'email').click()
        time.sleep(.7)
    mobile('isKeyboardShown')
    attempt('GET is_keyboard_shown',lambda:extension('GET','appium/device/is_keyboard_shown'))
    if original and original!='NATIVE_APP' and 'NATIVE_APP' in (contexts or []):
        try:
            extension('POST','context',{'name':'NATIVE_APP'})
            for key in ['XCUIElementTypeKeyboard','XCUIElementTypeKey','XCUIElementTypeButton']:
                attempt('Найти '+key,lambda:len(driver.find_elements('class name',key)))
            for name in ['Next','Go','Done','Search','Next keyboard','Paste']:
                attempt('Элемент '+name,lambda:len(driver.find_elements('accessibility id',name)))
        finally:
            extension('POST','context',{'name':original})
    text='Проверка' if lang=='ru' else 'Перевірка'
    encoded=base64.b64encode(text.encode()).decode()
    attempt('POST set_clipboard',lambda:extension('POST','appium/device/set_clipboard',{'content':encoded,'contentType':'plaintext'}))
    mobile('setPasteboard',content=text,encoding='utf-8')
    if keyboard():
        mobile('tap',x=41,y=530)
        snap('05-следующее')
        mobile('tap',x=340,y=744)
        snap('06-переход')
    mobile('hideKeyboard')
    driver.get(base+'/login?lang='+lang)
    mobile('backgroundApp',seconds=2)
    attempt('07-возврат',lambda:snap('07-возврат'))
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
