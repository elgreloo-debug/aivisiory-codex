"""Actual production form renderer/collector in isolated Chromium, no HTTP or API."""
from pathlib import Path
import json, os, subprocess, tempfile
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[1]
if not __debug__:
 raise RuntimeError('ASSERTIONS_REQUIRED')
OUT=Path(tempfile.mkdtemp(prefix='decline-source-'))
schema=json.loads(subprocess.check_output(['php','-r',r'require "src/ServiceWorkbench/FormSchemas.php";echo json_encode(AIVisiory\ServiceWorkbench\FormSchemas::all()["decline_detection"],JSON_THROW_ON_ERROR);'],cwd=ROOT))
source=(ROOT/'public/assets/js/service-workbench.js').read_text()
functions=source[source.index(' function sourceScopeBuilder('):source.index(' function attributedCountValue(')]
functions+=source[source.index(' function historyDecimal('):source.index(' function preflightHistory(')]
collector=next(line for line in source.splitlines() if line.startswith(' function collectProfileData('))
checks=0
payloads=[]
engine=os.environ.get('DECLINE_BROWSER','chromium')
if engine not in ('chromium','firefox','webkit'):
 raise ValueError(engine)
with sync_playwright() as p:
 browser=getattr(p,engine).launch(headless=os.environ.get('DECLINE_HEADED')!='1',executable_path='/usr/bin/chromium' if engine=='chromium' and Path('/usr/bin/chromium').is_file() and 'CI' not in os.environ else None)
 for lang,width in [(lang,w) for lang in ('en','ru','ua') for w in (390,1280)]:
  page=browser.new_page(viewport={'width':width,'height':844})
  errors=[]
  page.on('pageerror',lambda error:errors.append(str(error)))
  page.set_content('<form><select id="service-select"><option>decline_detection</option></select><input id="selected-url-id" value="0"><div id="service-html-field"><textarea id="service-html"></textarea></div><div id="service-profile-fields"></div></form>')
  page.evaluate('''([schema,lang,functions,collector])=>{window.c={lang};window.by=id=>document.getElementById(id);window.branchSelections={};window.profileSchema=()=>{const i=branchSelections.decline_detection||0;return {...schema.branches[i],branches:schema.branches,branchIndex:i}};window.syncQueryField=()=>{};window.syncProfileFields=()=>{};window.clearFieldError=()=>{};window.invalidateFileRead=()=>{};window.eval(functions+collector);renderServiceProfile();}''',[schema,lang,functions,collector])
  assert page.locator('#service-field-_source_context').input_value()=='';checks+=1
  field=page.locator('#service-field-_source_context')
  assert field.is_visible() and json.loads(field.get_attribute('placeholder'))=={};checks+=1
  field.fill('{"sampled":true}')
  page.locator('#service-field-history').fill('[{"date":"2026-01-01","value":100},{"date":"2026-01-02","value":50}]')
  assert page.evaluate('collectProfileData({})')['_source_context']=={'sampled':True};checks+=1
  page.select_option('#service-input-branch','1')
  f=page.locator('#service-field-_source_context')
  assert f.input_value()=='' and f.get_attribute('required') is None;checks+=1
  example=json.loads(f.get_attribute('placeholder'))
  assert example=={};checks+=1
  assert f.evaluate('(e)=>e.labels.length')==1;checks+=1
  hint=f.get_attribute('aria-describedby');assert hint and page.locator('#'+hint).inner_text();checks+=1
  f.focus();assert f.evaluate('(e)=>document.activeElement===e');checks+=1
  page.locator('#service-field-history').fill('[{"date":"2026-01-01","value":100},{"date":"2026-01-02","value":50}]')
  page.locator('#service-content-page_url').fill('https://example.com/article')
  page.select_option('#service-content-metric','clicks')
  page.locator('#service-content-timezone').fill('UTC')
  page.locator('#service-content-complete').check()
  data=page.evaluate('collectProfileData({})');assert '_source_context' not in data;checks+=1
  actual={'property':'example.com','timezone':'UTC','filters':{'device':'mobile'},'complete':True,'sampled':False}
  assert page.locator('#service-source-complete').is_checked() is False;checks+=1
  assert page.locator('#service-source-sampled').input_value()=='';checks+=1
  page.click('#service-source-apply');assert f.input_value()=='';checks+=1
  # Dismiss the native validation bubble before changing the rejected field.
  page.keyboard.press('Escape')
  page.locator('#service-source-property').fill('example.com')
  page.locator('#service-source-timezone').fill('UTC')
  page.locator('#service-source-filters').fill('device=mobile')
  page.locator('#service-source-complete').check()
  page.select_option('#service-source-sampled','false')
  assert f.input_value()=='';checks+=1
  page.click('#service-source-apply');assert page.evaluate('collectProfileData({})')['_source_context']==actual;checks+=1
  page.locator('#service-source-filters').fill('device=mobile\ndevice=desktop');page.click('#service-source-apply')
  assert page.locator('#service-source-filters').evaluate('(e)=>!e.checkValidity() && document.activeElement===e');checks+=1
  assert page.evaluate('collectProfileData({})')['_source_context']==actual;checks+=1
  page.keyboard.press('Escape')
  filters=page.locator('#service-source-filters')
  filters.click()
  filters.fill('country=UA\ndevice=mobile')
  apply=page.locator('#service-source-apply')
  recovery=os.environ.get('DECLINE_RECOVERY','pointer')
  if recovery=='keyboard':
   for _ in range(3):
    page.keyboard.press('Tab')
   assert apply.evaluate('(e)=>document.activeElement===e')
   page.keyboard.press('Enter')
  elif recovery=='pointer':
   # Move out of the native validation bubble, then follow a real pointer path.
   apply.evaluate("(e)=>e.scrollIntoView({block:'center',behavior:'instant'})")
   box=apply.bounding_box()
   assert box and apply.is_enabled()
   x,y=box['x']+box['width']/2,box['y']+box['height']/2
   assert 0<x<width and 0<y<844
   assert apply.evaluate('(e,[x,y])=>document.elementFromPoint(x,y)===e',[x,y])
   print('pointer',engine,lang,width,x,y,flush=True)
   apply.evaluate("(e)=>e.addEventListener('click',ev=>e.dataset.pointer=String(ev.isTrusted && ev.detail>0),{once:true})")
   page.mouse.move(5,5)
   page.mouse.move(x,y,steps=8)
   page.mouse.down()
   page.mouse.up()
   assert apply.get_attribute("data-pointer")=="true"
  else:
   raise ValueError(recovery)
  assert filters.evaluate('(e)=>e.checkValidity()');checks+=1
  assert page.evaluate('collectProfileData({})')['_source_context']['filters']=={'country':'UA','device':'mobile'};checks+=1
  payloads.append({'locale':lang,'data':page.evaluate('collectProfileData({})')})
  page.evaluate("by('service-field-_source_context').disabled=true;syncSourceBuilder()")
  assert page.locator('#service-source-apply').is_disabled();checks+=1
  page.evaluate("by('service-field-_source_context').disabled=false;syncSourceBuilder()")
  f.fill(json.dumps(actual));assert page.evaluate('collectProfileData({})')['_source_context']==actual;checks+=1
  f.fill('{');code=page.evaluate("()=>{try{collectProfileData({});return null}catch(e){return e.message}}")
  assert code=='INVALID_JSON__source_context' and f.evaluate('(e)=>document.activeElement===e');checks+=1
  f.fill('');assert '_source_context' not in page.evaluate('collectProfileData({})');checks+=1
  page.select_option('#service-input-branch','0');assert page.locator('#service-field-_source_context').input_value()=='';checks+=1
  assert not errors, errors
  page.close()
 browser.close()
r={'status':'PASS','engine':engine,'recovery':recovery,'widths':[390,1280],'checks':checks,'locales':['en','ru','ua'],'scope':'Actual isolated production renderer/collector,label,hint,focus,optional omission,explicit metadata,malformed JSON;builder application,duplicates and native-input disabling;not full HTTP/manual accessibility','provider_calls':0}
(OUT/'payloads.json').write_text(json.dumps(payloads,ensure_ascii=False,indent=2)+'\n')
(OUT/'browser.json').write_text(json.dumps(r,indent=2)+'\n')
print(json.dumps(dict(r,output=str(OUT))))
