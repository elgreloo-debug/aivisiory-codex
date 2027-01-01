"""Isolated real Chromium renderer; not full HTTP submission acceptance."""
from pathlib import Path
import json
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
schema=json.loads((root/'verification/decline-content-form-2026-11-15/schema.json').read_text())
source=(root/'public/assets/js/service-workbench.js').read_text()
# Load the real introduction helper and the complete multiline field renderer.
intro = source[source.index(' function pageCopy('):source.index(' function localizedResult(')]
render = intro + source[source.index(' function sourceScopeBuilder('):source.index(' function attributedCountValue(')]
checks=0
with sync_playwright() as p:
 browser=p.chromium.launch(executable_path='/usr/bin/chromium',args=['--no-sandbox'])
 for lang in ['en','ru','uk','ua']:
  page=browser.new_page()
  page.set_content('<form><select id="service-select"><option>decline_detection</option></select><input id="selected-url-id" value="0"><div id="service-html-field"><textarea id="service-html"></textarea></div><div id="service-profile-fields"></div></form>')
  page.evaluate('''([schema,lang,render])=>{window.c={lang};window.by=id=>document.getElementById(id);window.branchSelections={};window.profileSchema=()=>{const i=branchSelections.decline_detection||0;return {...schema.branches[i],branches:schema.branches,branchIndex:i}};window.syncCsvTemplate=()=>{};window.syncQueryField=()=>{};window.syncProfileFields=()=>{};window.clearFieldError=()=>{};window.invalidateFileRead=()=>{};window.eval(render);renderServiceProfile();}''',[schema,lang,render])
  assert page.locator('#service-field-content_context').count()==0;checks+=1
  page.select_option('#service-input-branch','1')
  field=page.locator('#service-field-content_context')
  assert field.is_hidden() and field.input_value()=='';checks+=1
  values={'page_url':'https://example.org/page','metric':'clicks','timezone':'Europe/Kyiv','complete':True}
  for key,value in values.items():
   control=page.locator('#service-content-'+key)
   assert control.is_visible() and control.evaluate('(e)=>e.required && e.labels.length===1');checks+=1
   hint=control.get_attribute('aria-describedby');assert hint and page.locator('#'+hint).inner_text();checks+=1
   control.focus();assert control.evaluate('(e)=>document.activeElement===e');checks+=1
   if key=='complete':control.check()
   elif key=='metric':control.select_option(value)
   else:control.fill(value)
   assert control.evaluate('(e)=>e.checkValidity()');checks+=1
  assert json.loads(field.input_value())==dict(values,source='USER_DECLARED',unit='count',period='day');checks+=1
  page.select_option('#service-input-branch','0');assert page.locator('#service-field-content_context').count()==0;checks+=1
  page.close()
 browser.close()
report={'status':'PASS','checks':checks,'scope':'Actual isolated Chromium rendering,branch switch,locales,required,label,hint,focus,typed values,serialized context;not HTTP submit'}

print(json.dumps(report))
