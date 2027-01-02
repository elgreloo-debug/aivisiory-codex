"""Касание полей в тестовом кабинете. Не отправляем формы изменения данных."""
import json
import os
import time
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import WebDriverWait
from selenium.webdriver.common.actions.action_builder import ActionBuilder
from selenium.webdriver.common.actions.pointer_input import PointerInput

SELECTOR='input:is([type=text],[type=search],[type=number],[type=tel],[type=email],[type=password],[type=url],:not([type])),textarea,[contenteditable=true],[contenteditable=""]'

def scan(driver,login,paths,lang,base,shot,record,save):
    js=driver.execute_script
    wait=WebDriverWait(driver,12)
    rows=[]
    seen=set()
    driver.get(base+'/login?lang='+lang)
    # Only the setup login uses fixture credentials. No values in the audit log.
    driver.find_element(By.NAME,'email').send_keys(login[0])
    driver.find_element(By.NAME,'password').send_keys(login[1])
    driver.find_element(By.CSS_SELECTOR,'form:has(input[name=password]) button[type=submit]').click()
    wait.until(lambda d:d.find_elements(By.ID,'vision-menu'))
    def measure(el):
        return json.loads(js("""const e=arguments[0],b=e.getBoundingClientRect(),v=visualViewport;
          const s=document.createElement('div');s.style.cssText='position:fixed;padding:env(safe-area-inset-top) env(safe-area-inset-right) env(safe-area-inset-bottom) env(safe-area-inset-left)';
          document.body.append(s);const insets=getComputedStyle(s).padding;s.remove();
          return JSON.stringify({x:b.x,y:b.y,w:b.width,h:b.height,font:getComputedStyle(e).fontSize,
          focused:document.activeElement===e,active:document.activeElement.name||document.activeElement.tagName,
          scale:v.scale,height:v.height,offsetTop:v.offsetTop,innerHeight,innerWidth,scrollY,insets})""",el))
    mode=os.getenv('AV_FIELD_SCOPE','all')
    for orientation in (('LANDSCAPE',) if mode=='wide' else ('PORTRAIT',) if mode=='retry' else ('PORTRAIT','LANDSCAPE')):
        if orientation=='LANDSCAPE':
            driver.orientation=orientation
            wait.until(lambda d:js('return innerWidth>innerHeight'))
        for key,url in paths:
            if key in ('project-effectiveness','page-check-history'):
                continue
            # Optional repeat of shared form controls using the native screen coordinate system.
            if mode=='wide' and key in ('projects','pages','page_report','recommendations','competitors',
                                        'monitoring','reports','history','transactions','analysis-workspace'):
                continue
            targets={'dashboard':('queue_search','project_q'),'wallet':('grid_q',),'support':('tickets_q',),
                     'notifications':('notice_q',),'project-seo-comparison':('report_id',),'seo-reports':('archive_q',),
                     'project-archives':('grid_q',),'project-history':('grid_q',),'account-delete':('password',),
                     'large-datasets':('upload-currency',)}
            if mode=='secure' and key!='account-delete':
                continue
            if mode=='retry' and key not in targets:
                continue
            try:
                driver.get(url+'&lang='+lang)
                wait.until(lambda d:js("return !!document.querySelector('main h1') && document.documentElement.lang===arguments[0]",lang))
                fields=js("""return [...document.querySelectorAll(arguments[0])].map((e,i)=>{
                  const b=e.getBoundingClientRect(),f=e.form;
                  return {el:e,name:e.name||e.id||String(i),type:e.type||e.tagName,form:f?.id||f?.getAttribute('action')?.split('?')[0]||'',
                    visible:!!(b.width && b.height && getComputedStyle(e).visibility==='visible'),
                    disabled:e.disabled||e.readOnly||!!e.closest('[inert]')};
                })""",SELECTOR)
                route=js('return location.pathname')
            except Exception as e:
                rows.append(dict(route=key,orientation=orientation,error=type(e).__name__))
                record('fields',rows)
                continue
            entries={}
            for item in fields:
                if mode=='secure' and item['type']!='password':
                    continue
                if mode=='retry' and item['name'] not in targets[key]:
                    continue
                el=item.pop('el')
                identity=(orientation,route,item['form'],item['name'],item['type'])
                entries[identity]=entries.get(identity,0)+1
                uid=identity+(entries[identity],)
                row=dict(route=key,orientation=orientation,**item)
                rows.append(row)
                if not item['visible'] or item['disabled']:
                    row['skip']='скрыто или недоступно'
                    continue
                if uid in seen:
                    row['skip']='повтор того же поля на том же пути'
                    continue
                name='поле-%03d'%len(rows)
                row['image']=name
                try:
                    js("arguments[0].scrollIntoView({block:'center',behavior:'instant'})",el)
                    time.sleep(.3)
                    row['before']=b=measure(el)
                    x,y=round(b['x']+b['w']/2),round(b['y']+min(b['h']/2,75))
                    if not js('return document.elementFromPoint(arguments[1],arguments[2])===arguments[0]',el,x,y):
                        row['skip']='точка касания перекрыта'
                        continue
                    if mode in ('secure','retry') and b['innerWidth']==390 and b['innerHeight']==663 and b['scale']==1:
                        js('mobile: tap',{'x':x,'y':y+47})
                    elif mode in ('secure','wide') and b['innerWidth']==750 and b['scale']==1 and b['innerHeight'] in (340,390):
                        js('mobile: tap',{'x':x+47,'y':y+390-b['innerHeight']})
                    else:
                        actions=ActionBuilder(driver,mouse=PointerInput('touch','field'))
                        actions.pointer_action.move_to_location(x,y).click()
                        actions.perform()
                    time.sleep(.65)
                    row['during']=measure(el)
                    shot(driver,name)
                    if row['during']['focused']:
                        seen.add(uid)
                except Exception as exc:
                    row['error']=type(exc).__name__
                finally:
                    try:
                        if row.get('during',{}).get('focused'):
                            context=driver.command_executor
                            context._commands['currentFieldContext']=('GET','/session/$sessionId/context')
                            context._commands['selectFieldContext']=('POST','/session/$sessionId/context')
                            web=driver.execute('currentFieldContext')['value']
                            try:
                                driver.execute('selectFieldContext',{'name':'NATIVE_APP'})
                                if mode=='secure':
                                    row['nativeKeyboard']=any(k.is_displayed() for k in driver.find_elements(
                                        'class name','XCUIElementTypeKeyboard'))
                                    shot(driver,name+'-нативная')
                                driver.find_element('accessibility id','Done').click()
                            finally:
                                driver.execute('selectFieldContext',{'name':web})
                            time.sleep(.45)
                        row['after']=measure(el)
                    except Exception as exc:
                        row['closeError']=type(exc).__name__
                    record('fields',rows)
            record('fields',rows)
    save('Касание полей кабинета',status='NOT VERIFIED',note='Требуется просмотр снимков')
