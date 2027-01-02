"""Отдельный протокол iOS. Вывод о клавиатуре требует просмотра снимков и записи."""
import json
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
          height:v.height,width:v.width,scale:v.scale,field:box(e),focus:e===document.activeElement,
          active:box(document.activeElement),font:getComputedStyle(e).fontSize,safePadding:inset,
          button:box(e.closest('form')?.querySelector('button[type=submit]')),lang:document.documentElement.lang,
          locale:navigator.language,agent:navigator.userAgent,length:e.value.length})""",selector))
        events.append(dict(name=name,**values))
        record('viewport',events)
        shot(driver,name)
    def tap(css):
        x,y=js("""const n=document.querySelector(arguments[0]);n.scrollIntoView({block:'center',behavior:'instant'});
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
    def entry():
        measure('01-до',email)
        tap(email)
        measure('02-касание',email)
        tap(pwd)
        measure('03-пароль',pwd)
        tap('h1')
        measure('04-после',pwd)
        tap(email)
        measure('05-повтор',email)
        find(email).send_keys(login[0])
        find(pwd).send_keys(login[1])
        measure('06-перед-отправкой',pwd)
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
        wait.until(lambda d:d.find_element(By.CSS_SELECTOR,'.av-project-find')).click()
        term='#av-project-term'
        measure('07-окно',term)
        tap(term)
        find(term).send_keys('Поиск' if lang=='ru' else 'Пошук')
        measure('08-поиск',term)
        find('.av-project-head button').click()
    track('Поиск в диалоге',modal)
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
