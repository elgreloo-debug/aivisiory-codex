#!/usr/bin/env python3
"""Actual local-only Chromium evidence for the immutable approved prototype and app."""
import json,pathlib,hashlib
from selenium import webdriver
from selenium.webdriver.chrome.options import Options
root=pathlib.Path(__file__).resolve().parents[1];out=root/'verification/v513/browser';out.mkdir(parents=True,exist_ok=True)
o=Options();o.add_argument('--headless=new');o.add_argument('--no-sandbox');o.add_argument('--disable-dev-shm-usage');o.add_argument('--proxy-server=direct://')
d=webdriver.Remote(command_executor='http://127.0.0.1:9515',options=o);rows=[]
try:
 for width in [390,1280]:
  d.set_window_size(width,900)
  for lang in ['en','ru','ua']:
   for target,url in [('approved','file:///var/www/html/docs/design/AIVisiory_PUBLIC_SITE_DESIGN_PROTOTYPE_v8_13.html'),('app',f'http://web/aivisiory/{lang}/')]:
    d.get(url)
    if target=='approved':d.execute_script('setLanguage(arguments[0]);showPage("home");',lang)
    p=out/f'{target}-{lang}-{width}.png';d.save_screenshot(str(p))
    info=d.execute_script('return {title:document.title,lang:document.documentElement.lang,h1:document.querySelector("h1")?.innerText,bodyWidth:document.documentElement.scrollWidth,viewport:window.innerWidth,buttons:[...document.querySelectorAll("a,button")].filter(x=>x.getBoundingClientRect().width>0).length}')
    rows.append({'target':target,'locale':lang,'width':width,'screenshot':str(p.relative_to(root)),'sha256':hashlib.sha256(p.read_bytes()).hexdigest(),**info})
 (out/'comparison.json').write_text(json.dumps({'scope':'Actual screenshots; geometry observations alone do not certify visual parity','pages':rows},ensure_ascii=False,indent=2))
finally:d.quit()
print(json.dumps({'screenshots':len(rows)}))
