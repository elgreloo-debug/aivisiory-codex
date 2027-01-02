"""Проверки локализации на настоящем iPhone. Все данные относятся к одноразовому стенду."""
import re
import secrets
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import WebDriverWait

NAMES=dict(zip(
    ('dashboard impact projects project pages page_report recommendations competitors monitoring reports history wallet '
     'transactions settings support notifications batch_imports account-security analysis-workspace project-effectiveness '
     'project-seo-comparison seo-action-workspace seo-reports project-archives project-history project-delete account-delete '
     'large-datasets local-page-workspace page-check-history').split(),
    'Обзор|Эффект|Проекты|Проект|Страницы|Отчёт страницы|Рекомендации|Конкуренты|Мониторинг|Отчёты|История|Баланс|Операции|Настройки|Поддержка|Уведомления|Импорт|Безопасность|Анализ|Данные об эффективности|Сравнение SEO|Задачи|Отчёты SEO|Архив|История проекта|Удаление проекта|Удаление аккаунта|Большие файлы|Анализ страницы|Проверки страницы'.split('|'),strict=True))
SAMPLE={'ru':'Ёж Ы Эхо Ъ подъезд съёмка ёжик','uk':"Ґанок Є І Ї Київ п’ять об'єкт звʼязок"}
def require(test):
    if not test:
        raise AssertionError('Проверка не пройдена')

def registration(driver,base,lang,shot):
    find=lambda name:driver.find_element(By.NAME,name)
    driver.get(base+'/register?lang='+lang)
    wait=WebDriverWait(driver,12)
    require(driver.execute_script('return document.documentElement.lang')==lang)
    addr=secrets.token_hex(8)+'@example.invalid'
    password=secrets.token_hex(14)
    for mismatch in (True,False):
        for name,value in [('email',addr),('password',password),('password_confirm',password+('x' if mismatch else ''))]:
            field=find(name)
            field.clear()
            field.send_keys(value)
        driver.find_element(By.CSS_SELECTOR,'form:has(input[name=password_confirm]) button[type=submit]').click()
        selector='.notice.error' if mismatch else '.notice.success'
        notice=wait.until(lambda d:d.find_element(By.CSS_SELECTOR,selector))
        prefix=('Проверьте данные' if lang=='ru' else 'Перевірте дані') if mismatch else (
            'Если действие' if lang=='ru' else 'Якщо дія')
        require(notice.text.startswith(prefix))
        shot(driver,'ошибка-регистрации' if mismatch else 'регистрация')

def language_switch(driver,lang,shot):
    js=driver.execute_script
    find=lambda css:driver.find_element(By.CSS_SELECTOR,css)
    wait=WebDriverWait(driver,14)
    original=js("return document.querySelector('#active-project').value")
    require(original)
    for target in (('uk' if lang=='ru' else 'ru'),lang):
        wait.until(lambda d:d.find_element(By.CSS_SELECTOR,'.av-language > summary')).click()
        find('.av-language a[lang="'+target+'"]').click()
        wait.until(lambda d:js("return document.documentElement.lang===arguments[0] && !!document.querySelector('.av-language')",target))
        require(js("return document.querySelector('#active-project').value")==original)
    driver.refresh()
    wait.until(lambda d:d.find_elements(By.CSS_SELECTOR,'.av-language'))
    require(js("return [document.documentElement.lang,document.querySelector('#active-project').value]")==[lang,original])
    shot(driver,'после-обновления')

def modal(driver,lang,shot):
    wait=WebDriverWait(driver,12)
    js=driver.execute_script
    trigger=wait.until(lambda d:next((e for e in d.find_elements(By.CSS_SELECTOR,'.av-project-find') if e.is_displayed()),None))
    trigger.click()
    field=wait.until(lambda d:d.find_element(By.ID,'av-project-term'))
    text=SAMPLE[lang]
    field.send_keys(text)
    require(field.get_property('value')==text)
    wait.until(lambda d:js("return !!document.querySelector('#av-project-dialog[open] .av-project-status')?.textContent && !document.querySelector('.av-project-hits button')"))
    shot(driver,'поиск-кириллица')
    field.clear()
    field.send_keys('large.example')
    wait.until(lambda d:js("return document.querySelector('.av-project-hits')?.innerText.includes('large.example')"))
    driver.find_element(By.CSS_SELECTOR,'.av-project-head button').click()
    require(not js("return document.querySelector('#av-project-dialog').open"))

def audit(driver,lang):
    result=driver.execute_script("""const main=document.querySelector('main');
    const visible=[...document.querySelectorAll('main,main *,header *,dialog *')].filter(e=>e.getClientRects().length);
    const clipped=visible.filter(e=>e.getBoundingClientRect().height>2 && e.getBoundingClientRect().width>2 && e.children.length===0 && e.innerText?.trim() &&
        e.scrollWidth>e.clientWidth+3 && e.clientWidth>0 && ['clip','hidden'].includes(getComputedStyle(e).overflowX)
        && !e.title && !e.getAttribute('aria-label') && getComputedStyle(e).textOverflow!=='ellipsis');
    return {charset:document.characterSet,text:main.innerText,clipped:clipped.slice(0,6).map(e=>e.innerText.slice(0,80)),
        dates:[...main.querySelectorAll('time')].slice(0,3).map(t=>t.innerText),
        numeric:main.innerText.split('\\n').filter(t=>/[0-9][.,:-][0-9]/.test(t)).slice(0,5).map(t=>t.slice(0,70))}""")
    text=result.pop('text')
    require(result['charset']=='UTF-8' and '\ufffd' not in text and not re.search(r'(?:Р[°-¿]|Ð.|Ñ.){3,}',text))
    foreign=r'[ґєіїҐЄІЇ]|сторінк|проєкт|завантаж|перевір' if lang=='ru' else r'[ыэъёЫЭЪЁ]|страниц|проект|загрузить|проверьте'
    terms=r'(?i)\b(?:submit|cancel|save changes|no results|loading|sign in|next page|settings|previous page)\b|'+foreign
    result['review']=[line[:110] for line in text.splitlines() if line.strip() not in ("Українська","Русский","English") and re.search(terms,line)][:8]
    return result

def fonts(driver):
    import json
    return json.loads(driver.execute_script("""const fields=[...document.querySelectorAll(
      'input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=submit]):not([type=button]),textarea,select,[contenteditable=true],[contenteditable=""]')];
    return JSON.stringify({viewport:document.querySelector('meta[name=viewport]')?.content,
      scale:visualViewport.scale,items:fields.map(e=>{
        let transforms=[],sticky=[];
        for(let a=e;a;a=a.parentElement){
          let s=getComputedStyle(a);
          if(s.transform!=='none'||!['normal','1',undefined].includes(s.zoom))transforms.push([a.tagName,s.transform,s.zoom]);
          if(['fixed','sticky'].includes(s.position))sticky.push(a.id||a.tagName)
        }
        return [e.tagName,e.type||'',e.id||e.name||'',parseFloat(getComputedStyle(e).fontSize),!!e.getClientRects().length,transforms,sticky]
      })})"""))
