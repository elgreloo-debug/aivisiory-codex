"""Отдельный протокол iOS. Вывод о клавиатуре требует просмотра снимков и записи."""
import json
import os
import time
from selenium.webdriver.common.by import By
from selenium.webdriver.common.keys import Keys
from selenium.webdriver.common.actions.action_builder import ActionBuilder
from selenium.webdriver.common.actions.pointer_input import PointerInput
from selenium.webdriver.support.ui import WebDriverWait

TEXT={'ru':'Привет! Проверка экранной клавиатуры. Ёжик, подъезд, объявление, быстрый поиск, 1234567890.',
      'uk':'Привіт! Перевірка екранної клавіатури. Ґанок, їжак, Україна, Європа, п’ять, об’єкт, 1234567890.'}

def check(driver,login,paths,lang,base,shot,record,save):
    events=[]
    wait=WebDriverWait(driver,12)
    js=driver.execute_script
    find=lambda selector:driver.find_element(By.CSS_SELECTOR,selector)
    def measure(name,selector):
        time.sleep(.7)
        values=json.loads(js("""const e=document.querySelector(arguments[0]),v=visualViewport;
        const box=n=>{if(!n)return null;const b=n.getBoundingClientRect();
          return {x:b.left,y:b.top,w:b.width,h:b.height,top:b.top-v.offsetTop,bottomGap:v.height+v.offsetTop-b.bottom}};
        const safe=document.createElement('div');safe.style.cssText='position:fixed;visibility:hidden;padding:env(safe-area-inset-top) env(safe-area-inset-right) env(safe-area-inset-bottom) env(safe-area-inset-left)';
        document.body.append(safe);const inset=getComputedStyle(safe).padding;safe.remove();
        return JSON.stringify({at:Date.now(),innerHeight,innerWidth,scrollY,scrollX,offsetTop:v.offsetTop,
          height:v.height,width:v.width,scale:v.scale,
          documentActiveElement:[document.activeElement.tagName,document.activeElement.id,document.activeElement.name||''],
          documentWidth:document.documentElement.scrollWidth,documentHeight:document.documentElement.scrollHeight,field:box(e),focus:e===document.activeElement,
          dialog:box(e.closest('dialog')),more:box(e.closest('dialog')?.querySelector('.av-project-next:not([hidden])')),
          results:box(e.closest('dialog')?.querySelector('.av-project-hits')),
          listScroll:e.closest('dialog')?.querySelector('.av-project-hits')?.scrollTop,
          dialogScroll:e.closest('dialog')?.scrollTop,
          active:box(document.activeElement),font:getComputedStyle(e).fontSize,safePadding:inset,
          button:box(e.closest('form')?.querySelector('button[type=submit]')),lang:document.documentElement.lang,
          locale:navigator.language,agent:navigator.userAgent,length:e.value?.length??null})""",selector))
        values['viewport']=js("return document.querySelector('meta[name=viewport]').content")
        values['frames']=json.loads(js('return JSON.stringify(window.avFrames||[])'))
        js('window.avFrames=[]')
        events.append(dict(name=name,**values))
        record('viewport',events)
        shot(driver,name)
    def watch(css):
        js("""const e=document.querySelector(arguments[0]); window.avFrames=[];
          const start=performance.now();
          function sample(now){
            const v=visualViewport,b=e.getBoundingClientRect();
            window.avFrames.push([Math.round(now-start),v.scale,v.height,v.offsetTop,innerHeight,scrollY,
                b.x+scrollX,b.y+scrollY,b.width,b.height,e===document.activeElement]);
            if(now-start<1800)requestAnimationFrame(sample);
          }
          requestAnimationFrame(sample)""",css)
    def tap(css):
        watch(css)
        x,y=js("""const n=document.querySelector(arguments[0]);const r=n.getBoundingClientRect();
            if(r.bottom<0||r.top>=innerHeight)n.scrollIntoView({block:'center',behavior:'instant'});
            const b=n.getBoundingClientRect();return [Math.round(b.x+b.width/2),Math.round(b.y+b.height/2)]""",css)
        actions=ActionBuilder(driver,mouse=PointerInput('touch','finger'))
        actions.pointer_action.move_to_location(x,y).click()
        actions.perform()
    def track(label,fn):
        try:
            fn()
            save(label,status='NOT VERIFIED',note='Нужен визуальный контроль')
        except Exception as exc:
            save(label,status='NOT VERIFIED',error=type(exc).__name__)
            shot(driver,label+'-проверить')
    email='input[name=email]'
    pwd='input[name=password]'
    def whitespace():
        x,y=js('''const r=document.querySelector('main section').getBoundingClientRect();
            const x=Math.round(Math.max(3,r.left+5)),y=Math.round(visualViewport.height/2);
            const hit=document.elementFromPoint(x,y+visualViewport.offsetTop);
            return hit && !hit.closest('button,a,input,label,select,textarea')?[x,y]:[-1,-1]''')
        if x<0:raise ValueError('Касание может попасть на элемент управления')
        action=ActionBuilder(driver,mouse=PointerInput('touch','outside'))
        action.pointer_action.move_to_location(x,y).click()
        action.perform()
    def close_cases(prefix):
        measure(prefix+'-до',email)
        tap(email)
        measure(prefix+'-касание',email)
        whitespace()
        measure(prefix+'-свободное-место',email)
        if not js("return document.activeElement===arguments[0]",find(email)):
            tap(email)
        measure(prefix+'-снова',email)
        watch(email)
        find('main h1').click()
        measure(prefix+'-заголовок',email)
        time.sleep(.7)
        measure(prefix+'-стабилизация',email)
    def entry():
        measure('01-до',email)
        tap(email)
        measure('02-касание',email)
        tap(pwd)
        measure('03-пароль',pwd)
        find('main h1').click()
        measure('04-после',pwd)
        tap(email)
        measure('05-повтор',email)
        find(email).send_keys(login[0])
        find(pwd).send_keys(login[1])
        measure('06-перед-отправкой',pwd)
    driver.get(base+'/login?lang='+lang)
    only_picker=os.getenv('AV_PICKER_ONLY')=='yes'
    if not only_picker:
        track('Портретная форма входа',lambda:close_cases('вход-портрет'))
    def done():
        driver.get(base+'/login?lang='+lang)
        tap(email)
        measure('done-до',email)
        size=js('return [screen.width,screen.height,visualViewport.height]')
        # Position of the iOS 18 Done button verified on the 390 x 844 test device.
        if size[:2]!=[390,844] or not 435<size[2]<445:
            raise ValueError('Нет подтверждённых координат')
        watch(email)
        js('mobile: tap',{'x':361,'y':534})
        measure('done-после',email)
    if not only_picker:
        track('Кнопка Done',done)
    def horizontal():
        driver.orientation='LANDSCAPE'
        wait.until(lambda d:js('return innerWidth>innerHeight'))
        driver.get(base+'/login?lang='+lang)
        close_cases('вход-альбом')
    if not only_picker:
        track('Альбомная форма входа',horizontal)
        driver.orientation='PORTRAIT'
        wait.until(lambda d:js('return innerWidth<innerHeight'))
        driver.get(base+'/login?lang='+lang)
        track('Форма входа',entry)
    if not find(pwd).get_property('value'):
        driver.get(base+'/login?lang='+lang)
        find(email).send_keys(login[0])
        find(pwd).send_keys(login[1])
    find('form:has(input[name=password]) button[type=submit]').click()
    wait.until(lambda d:d.find_elements(By.ID,'vision-menu'))
    driver.get(dict(paths)['dashboard']+'&lang='+lang)
    def modal():
        trigger=wait.until(lambda d:next((item for item in d.find_elements(By.CSS_SELECTOR,'.av-project-find')
                                         if item.is_displayed() and item.is_enabled()),None))
        trigger.click()
        wait.until(lambda d:js("return !!document.querySelector('#av-project-dialog[open] .av-project-hits button')"))
        term='#av-project-term'
        measure('07-окно',term)
        # On iPhone 14 the native origin includes Safari's top status bar.
        if js("return innerWidth===390 && innerHeight===663 && visualViewport.scale===1"):
            watch(term)
            point=js("""const b=document.querySelector(arguments[0]).getBoundingClientRect();
                return {x:Math.round(b.x+b.width/2),y:47+Math.round(b.y+b.height/2)}""",term)
            js('mobile: tap',point)
        else:
            tap(term)
        measure('07b-касание-поиска',term)
        opened=events[-1]
        if os.getenv('AV_PICKER_ROTATE')=='yes':
            if opened.get('results') and opened['results']['h']>150:
                rect=opened['results']
                x=round(rect['x']+rect['w']/2)
                y=round(rect['y']+rect['h']-32)
                gesture=ActionBuilder(driver,mouse=PointerInput('touch','list'),duration=350)
                gesture.pointer_action.move_to_location(x,y).pointer_down().pause(.15)
                gesture.pointer_action.move_to_location(x,y-95).release()
                gesture.perform()
                measure('07c-прокрутка',term)
            try:
                driver.orientation='LANDSCAPE'
                wait.until(lambda d:js('return innerWidth>innerHeight'))
                measure('07d-поворот',term)
                find(term).send_keys('site')
                wait.until(lambda d:js("return !!document.querySelector('.av-project-hits button')"))
                measure('07e-фильтр',term)
                for sample in events[-2:]:
                    if sample['height']>=115 and sample['scale']==1:
                        if sample['results']['h']<43 or sample['results']['bottomGap'] < max(0,sample['dialog']['bottomGap'])-1:
                            raise AssertionError('Не виден первый проект в альбомной ориентации')
            finally:
                driver.orientation='PORTRAIT'
                wait.until(lambda d:js('return innerWidth<innerHeight'))
            measure('07f-возврат',term)
            if find(term).get_property('value')!='site':
                raise AssertionError('Потерян запрос при смене ориентации')
            find(term).clear()
        watch(term)
        find(term).send_keys('Поиск' if lang=='ru' else 'Пошук')
        measure('08-поиск',term)
        y=lambda e:e['field']['y']+e['scrollY']
        if abs(y(events[-1])-y(opened))>1:
            raise AssertionError('Скачок поля поиска при фильтрации')
        if opened['height']>=320 and opened['scale']==1 and opened['more']:
            if opened['more']['bottomGap'] < -1 or opened['results']['h'] < 43:
                raise AssertionError('Выдача или кнопка продолжения скрыта')
        find('.av-project-head button').click()
        wait.until(lambda d:js("return !document.querySelector('#av-project-dialog').open"))
        measure('08b-закрытие-диалога','.av-project-find')
    track('Поиск в диалоге',modal)
    if only_picker:
        return
    message='textarea[name=message]'
    driver.get(dict(paths)['support']+'&lang='+lang)
    def input_text():
        measure('09-сообщение',message)
        tap(message)
        measure('10-ввод',message)
        field=find(message)
        text=TEXT[lang]
        field.send_keys(text)
        if field.get_property('value')!=text:raise ValueError('текст')
        field.send_keys(Keys.BACKSPACE)
        if field.get_property('value')!=text[:-1]:raise ValueError('удаление')
        field.send_keys('. '+text)
        if field.get_property('value')!=text+' '+text:raise ValueError('правка')
        measure('11-правка',message)
        js('window.scrollBy(0,-95)')
        measure('12-прокрутка',message)
        watch(message)
        find('main h1').click()
        measure('13-закрытие',message)
    track('Кириллица и правка',input_text)
    def landscape():
        driver.orientation='LANDSCAPE'
        wait.until(lambda d:js('return innerWidth>innerHeight'))
        measure('14-горизонтально',message)
        tap(message)
        measure('15-горизонтально-ввод',message)
        find('main h1').click()
        measure('16-горизонтально-после',message)
        driver.orientation='PORTRAIT'
    track('Альбомная ориентация',landscape)
    save('Системная клавиатура',status='NOT VERIFIED',note='Требуется просмотр видео и снимков')
