"""Isolated real Chromium renderer; not full HTTP submission acceptance."""
from pathlib import Path
import json
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
schema=json.loads((root/'verification/decline-content-form-2026-11-15/schema.json').read_text())
source=(root/'public/assets/js/service-workbench.js').read_text()
render=source[source.index(' function renderServiceProfile()'):source.index('\n',source.index(' function renderServiceProfile()'))]
checks=0
with sync_playwright() as p:
 browser=p.chromium.launch(executable_path='/usr/bin/chromium',args=['--no-sandbox'])
 for lang in ['en','ru','uk','ua']:
  page=browser.new_page()
  page.set_content('<form><select id="service-select"><option>decline_detection</option></select><input id="selected-url-id" value="0"><div id="service-html-field"><textarea id="service-html"></textarea></div><div id="service-profile-fields"></div></form>')
  page.evaluate('''([schema,lang,render])=>{window.c={lang};window.by=id=>document.getElementById(id);window.branchSelections={};window.profileSchema=()=>{const i=branchSelections.decline_detection||0;return {...schema.branches[i],branches:schema.branches,branchIndex:i}};window.syncQueryField=()=>{};window.syncProfileFields=()=>{};window.clearFieldError=()=>{};window.eval(render);renderServiceProfile();}''',[schema,lang,render])
  assert page.locator('#service-field-content_context').count()==0;checks+=1
  page.select_option('#service-input-branch','1')
  field=page.locator('#service-field-content_context')
  assert field.get_attribute('required') is not None;checks+=1
  assert field.input_value()=='';checks+=1
  assert json.loads(field.get_attribute('placeholder'))['source']=='USER_DECLARED';checks+=1
  hint=field.get_attribute('aria-describedby');assert page.locator('#'+hint).inner_text();checks+=1
  assert field.evaluate('(e)=>e.labels.length')==1;checks+=1
  field.focus();assert field.evaluate('(e)=>document.activeElement===e');checks+=1
  field.fill(json.dumps(schema['branches'][1]['properties']['content_context']['example']))
  assert field.evaluate('(e)=>e.checkValidity()');checks+=1
  page.select_option('#service-input-branch','0');assert page.locator('#service-field-content_context').count()==0;checks+=1
  page.close()
 browser.close()
report={'status':'PASS','checks':checks,'scope':'Actual isolated Chromium rendering,branch switch,locales,required,label,hint,focus,placeholder;not HTTP submit'}
(root/'verification/decline-content-form-2026-11-15/browser.json').write_text(json.dumps(report,indent=2))
print(json.dumps(report))
