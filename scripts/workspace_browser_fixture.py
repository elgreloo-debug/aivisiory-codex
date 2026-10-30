#!/usr/bin/env python3
"""Real Chromium DOM/JS smoke against PHP-rendered workspace and mocked HTTP response.
Not a backend integration or PHP DOM test.
"""
import json, subprocess, pathlib, re, sys
from playwright.sync_api import sync_playwright
ROOT=pathlib.Path(__file__).resolve().parents[1]
page_path=ROOT/'public/local_page_workspace.php'
php_code=("session_id('aivisioryfixture123456789abcdef'); session_start(); "
          "$_SESSION['user_id']=1; $_SESSION['tenant_id']=1; "
          "$_SESSION['authenticated_at']=time(); $_SESSION['last_seen_at']=time(); "
          "session_write_close(); $_GET['lang']=$argv[1]; include $argv[2];")
fixture={'billing_status':'NOT_BILLABLE','charged_cents':0,'result':{'service':'page_bundle','summary':{'findings':2,'p0':1,'p1':1,'p2':0},'metrics':{'title':'','h1_count':0},'recommendations':[{'priority':'P0','finding_code':'MISSING_TITLE','action_code':'ADD_UNIQUE_PAGE_TITLE','evidence':{'title':''}},{'priority':'P1','finding_code':'H1_COUNT','action_code':'REVIEW_PRIMARY_HEADING','evidence':{'h1_count':0}}]}}
checks=0
with sync_playwright() as p:
 browser=p.chromium.launch(executable_path='/usr/bin/chromium',headless=True,args=['--no-sandbox'])
 for lang,expected in [('en','Add a descriptive'),('ru','Добавьте уникальный'),('uk','Додайте унікальний')]:
  result=subprocess.run(['php','-r',php_code,lang,str(page_path)],cwd=ROOT,capture_output=True,text=True,timeout=12)
  assert result.returncode==0,(lang,result.stderr)
  assert '<form id="analysis-form"' in result.stdout,(lang,result.stdout[:200])
  for width in (390,1280):
   context=browser.new_context(viewport={'width':width,'height':850},permissions=['clipboard-read','clipboard-write'])
   page=context.new_page()
   captured=[]
   def handle(route):
    body=route.request.post_data_json
    captured.append(body)
    route.fulfill(status=200,content_type='application/json',body=json.dumps(fixture))
   page.route('**/api/local_analyze.php',handle)
   page.goto('https://fixture.invalid/workspace') if False else None
   # set_content executes the actual PHP-rendered inline JS; set a base URL for fetch.
   page.route('**/*',lambda route: route.fulfill(status=200,body='')) if False else None
   page.set_content('<base href="https://example.test/">'+result.stdout,wait_until='load')
   page.locator('#project').fill('42')
   page.locator('#url').fill('https://example.org/')
   page.locator('#html').fill('<html><body><h1>Test</h1></body></html>')
   page.locator('#run').click()
   page.locator('#results').wait_for(state='visible',timeout=7000)
   assert page.locator('#summary').inner_text().count('2')>=1
   assert expected in page.locator('#actions').inner_text(),(lang,page.locator('#actions').inner_text())
   assert len(captured)==1 and captured[0]['service']=='page_bundle'
   assert captured[0]['project_id']==42 and len(captured[0]['csrf'])==64
   assert not page.locator('#copy-plan').is_hidden()
   assert page.evaluate('document.documentElement.scrollWidth <= window.innerWidth + 1'),(lang,width,'horizontal overflow')
   checks+=7
   context.close()
 browser.close()
print(f'PASS {checks} browser assertions across 3 locales and 2 viewport sizes (MOCKED API; no MySQL/DOM integration)')
# Negative path: ensure API failures do not reveal a result panel.
with sync_playwright() as p:
 browser=p.chromium.launch(executable_path='/usr/bin/chromium',headless=True,args=['--no-sandbox'])
 result=subprocess.run(['php','-r',php_code,'ru',str(page_path)],cwd=ROOT,capture_output=True,text=True,timeout=12)
 context=browser.new_context()
 page=context.new_page()
 page.route('**/api/local_analyze.php',lambda route:route.fulfill(status=403,content_type='application/json',body='{"error":"FORBIDDEN"}'))
 page.set_content('<base href="https://example.test/">'+result.stdout)
 page.locator('#project').fill('1');page.locator('#url').fill('https://example.org/')
 page.locator('#html').fill('<html></html>');page.locator('#run').click()
 page.locator('#message.error').wait_for(timeout=7000)
 assert page.locator('#results').is_hidden()
 assert page.locator('#run').is_enabled()
 context.close();browser.close()
print('PASS 2 browser error-path assertions (403 mocked API)')
