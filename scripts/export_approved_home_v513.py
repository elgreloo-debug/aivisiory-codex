import json,pathlib
from selenium import webdriver
from selenium.webdriver.chrome.options import Options
r=pathlib.Path('/var/www/html');o=Options();o.add_argument('--headless=new');o.add_argument('--no-sandbox');o.add_argument('--proxy-server=direct://')
d=webdriver.Remote(command_executor='http://127.0.0.1:9515',options=o)
try:
 d.get('file:///var/www/html/docs/design/AIVisiory_PUBLIC_SITE_DESIGN_PROTOTYPE_v8_13.html')
 print(json.dumps(d.execute_script('return [...document.body.children].map(x=>({tag:x.tagName,id:x.id,cls:x.className})).filter(x=>x.tag!=="SCRIPT")')))
 print(json.dumps(d.execute_script('return [...document.querySelectorAll("[data-page-id]")].map(x=>x.dataset.pageId)')))
 print(json.dumps(d.execute_script('return [...new Set([...document.querySelectorAll("a[data-page]")].map(x=>x.dataset.page))]')))
 out={}
 for lang in ['en','ru','ua']:
  d.execute_script('setLanguage(arguments[0]);showPage("home");',lang)
  out[lang]=d.execute_script('return {head:document.head.innerHTML,body:document.body.innerHTML}')
 (r/'verification/v513/prototype-rendered.json').write_text(json.dumps(out,ensure_ascii=False))
finally:d.quit()
