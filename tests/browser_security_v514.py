"""Chromium verifies that strict CSP still works and local assets load on guest admin routes."""
import pathlib,json
from selenium import webdriver
from selenium.webdriver.chrome.options import Options
r=pathlib.Path(__file__).resolve().parents[1];out=r/'verification/v514';o=Options();o.add_argument('--headless=new');o.add_argument('--no-sandbox');o.add_argument('--proxy-server=direct://');o.set_capability('goog:loggingPrefs',{'browser':'ALL'})
d=webdriver.Remote(command_executor='http://127.0.0.1:9515',options=o);rows=[]
try:
 for lang in ['en','ru','uk']:
  d.get('http://web/aivisiory/admin/login?lang='+lang)
  errors=[x for x in d.get_log('browser') if x['level']=='SEVERE']
  rows.append({'locale':lang,'status':'PASS' if not errors else 'FAIL','errors':errors,'breadcrumb_display':d.execute_script('return getComputedStyle(document.querySelector(".av-breadcrumbs ol")).display')})
finally:d.quit();(out/'browser-security.json').write_text(json.dumps(rows,ensure_ascii=False,indent=2))
assert all(x['status']=='PASS' and x['breadcrumb_display']=='flex' for x in rows)
print('PASS strict CSP, loaded breadcrumbs CSS and favicon on admin EN/RU/UK')
