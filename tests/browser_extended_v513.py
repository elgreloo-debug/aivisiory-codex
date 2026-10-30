#!/usr/bin/env python3
"""Real JS syntax and accessible navigation checks; internal-only browser network."""
import json,pathlib,urllib.request
from selenium import webdriver
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.common.keys import Keys
r=pathlib.Path(__file__).resolve().parents[1];out=r/'verification/v513';checks=[]
def check(name,ok):
 checks.append({'name':name,'status':'PASS' if ok else 'FAIL'})
 if not ok:raise AssertionError(name)
o=Options();o.add_argument('--headless=new');o.add_argument('--no-sandbox');o.add_argument('--proxy-server=direct://')
d=webdriver.Remote(command_executor='http://127.0.0.1:9515',options=o)
try:
 d.get('http://web/aivisiory/en/')
 d.command_executor._commands['cdp']=('POST','/session/$sessionId/goog/cdp/execute')
 for p in sorted((r/'public/assets/js').glob('*.js')):
  if p.name=='server-tables.js':
   result=d.execute_async_script('const done=arguments[arguments.length-1];import(arguments[0]).then(()=>done(true)).catch(()=>done(false));','http://web/aivisiory/assets/js/'+p.name)
   check('ES module imports: '+p.name,result);continue
  response=d.execute('cdp',{'cmd':'Runtime.compileScript','params':{'expression':p.read_text(),'sourceURL':p.name,'persistScript':False}})['value']
  check('JavaScript parses: '+p.name,not response.get('exceptionDetails'))
 d.set_window_size(390,900);d.get('http://web/aivisiory/en/')
 button=d.find_element('id','hamb');button.click()
 check('mobile navigation expands with accessible state',button.get_attribute('aria-expanded')=='true' and d.find_element('id','navlinks').is_displayed())
 button.send_keys(Keys.ESCAPE)
 check('Escape closes mobile navigation',button.get_attribute('aria-expanded')=='false')
 d.execute_script('const s=document.getElementById("lang");s.value="ua";s.dispatchEvent(new Event("change"));')
 from selenium.webdriver.support.ui import WebDriverWait
 WebDriverWait(d,10).until(lambda x: '/ua/' in x.current_url)
 check('language selector navigates to Ukrainian server page','/ua/' in d.current_url and d.find_element('tag name','html').get_attribute('lang')=='uk')
 for lang in ['en','ru','ua']:
  d.get('http://web/aivisiory/'+lang+'/')
  check(lang+' primary CTA uses actual server route',all('/register' in a.get_attribute('href') or '/login' in a.get_attribute('href') for a in d.find_elements('css selector','.navactions a')))
finally:
 d.quit();(out/'browser-extended.json').write_text(json.dumps({'checks':checks,'passed':sum(x['status']=='PASS' for x in checks),'failed':sum(x['status']=='FAIL' for x in checks)},indent=2))
print(json.dumps({'checks':len(checks)}))
