#!/usr/bin/env python3
"""Shared V8.13 chrome and responsive/keyboard smoke for real public routes."""
import json,pathlib
from urllib.parse import urlsplit
from selenium import webdriver
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.common.by import By
from selenium.webdriver.common.keys import Keys
from selenium.webdriver.support.ui import WebDriverWait
r=pathlib.Path(__file__).resolve().parents[1];out=r/'verification/v516';checks=[]
def check(name,ok):
 checks.append({'name':name,'status':'PASS' if ok else 'FAIL'})
 if not ok:raise AssertionError(name)
o=Options();o.add_argument('--headless=new');o.add_argument('--no-sandbox');o.add_argument('--proxy-server=direct://');o.set_capability('goog:loggingPrefs',{'browser':'ALL'})
d=webdriver.Remote(command_executor='http://127.0.0.1:9515',options=o)
try:
 pages=json.loads((r/'content/public/pages.json').read_text());pages['blog']={}
 for lang in ['en','ru','ua']:
  for width in [390,768,1280]:
   d.set_window_size(width,900)
   for page in pages:
    path='' if page=='home' else 'features/competitor-analysis' if page=='competitor' else 'features/'+page[8:] if page.startswith('feature_') else page
    d.get(f'http://web/aivisiory/{lang}/{path}')
    check(f'{lang}/{page}/{width}: localized approved navigation',len(d.find_elements(By.ID,'navlinks'))==1 and d.find_element(By.TAG_NAME,'html').get_attribute('lang')==('uk' if lang=='ua' else lang))
    check(f'{lang}/{page}/{width}: content present and no overflow',bool(d.find_element(By.TAG_NAME,'h1').text) and not d.execute_script('return document.documentElement.scrollWidth>innerWidth'))
   d.get(f'http://web/aivisiory/{lang}/pricing');d.save_screenshot(str(out/f'public-pricing-{lang}-{width}.png'))
  d.set_window_size(390,900);d.get(f'http://web/aivisiory/{lang}/pricing')
  d.find_element(By.TAG_NAME,'body').send_keys(Keys.TAB)
  check(lang+': skip link is keyboard reachable',d.switch_to.active_element.get_attribute('class')=='skip-link')
  d.switch_to.active_element.send_keys(Keys.ENTER)
  check(lang+': skip link moves focus to content',d.switch_to.active_element.get_attribute('id')=='main-content')
  menu=d.find_element(By.ID,'hamb');menu.click();menu.send_keys(Keys.ESCAPE)
  check(lang+': Escape closes mobile menu and returns focus',menu.get_attribute('aria-expanded')=='false' and d.switch_to.active_element==menu)
 d.execute_script("const s=document.getElementById('lang');s.value='en';s.dispatchEvent(new Event('change'));")
 WebDriverWait(d,10).until(lambda x:urlsplit(x.current_url).path == '/aivisiory/pricing')
 check('locale switch preserves interior route',urlsplit(d.current_url).path == '/aivisiory/pricing')
 errors=[x for x in d.get_log('browser') if x['level']=='SEVERE'];(out/'browser-public-errors.json').write_text(json.dumps(errors,indent=2));check('no severe public CSP/resource errors',not errors)
finally:
 d.quit();(out/'browser-public.json').write_text(json.dumps({'scope':'Shared approved V8.13 chrome; route, responsive, locale and keyboard checks. Not pixel-perfect acceptance of every prototype section.','checks':checks,'passed':sum(x['status']=='PASS' for x in checks),'failed':sum(x['status']=='FAIL' for x in checks)},ensure_ascii=False,indent=2))
print(json.dumps({'checks':len(checks)}))
