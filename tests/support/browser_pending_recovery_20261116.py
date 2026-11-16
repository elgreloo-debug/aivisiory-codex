"""Real Chromium form/HTTP commits; simulate only loss of the already committed response."""
import json,os,urllib.parse
from playwright.sync_api import sync_playwright

def run_recovery(base,state,report_count,reload=False,storage_only=False,security_only=False):
 checks=[];profiles=[];page_errors=[]
 def check(name,ok):
  checks.append({'name':name,'pass':bool(ok)})
  if not ok:raise AssertionError(name)
 with sync_playwright() as p:
  options={'executable_path':'/usr/bin/chromium','headless':True,'args':['--no-sandbox','--disable-dev-shm-usage','--disable-background-networking']}
  if reload:options['args'].append('--unsafely-treat-insecure-origin-as-secure='+urllib.parse.urlunsplit((*urllib.parse.urlsplit(base)[:2],'','','')))
  if os.getenv('HTTP_PROXY'):options['proxy']={'server':os.environ['HTTP_PROXY'],'bypass':'localhost,127.0.0.1,'+urllib.parse.urlsplit(base).hostname}
  browser=p.chromium.launch(**options)
  try:
   context=browser.new_context(viewport={'width':390,'height':844})
   context.add_cookies([{'name':'PHPSESSID','value':state['session'],'url':base,'httpOnly':True,'sameSite':'Lax'}])
   page=context.new_page();page.set_default_timeout(15000);page.on('pageerror',lambda error:page_errors.append(str(error)))
   for locale in ['en','ru','ua']:
    for fault in (['security'] if security_only else ['storage'] if storage_only else ['503','network','changed_input','invalid_json','invalid_shape'] if reload else ['503','network','changed_input']):
     response=page.goto(base+'/analysis-workspace?project_id='+str(state['projects'][0])+'&lang='+locale)
     check(locale+fault+' real workspace loaded',response.status==200 and page.locator('#workspace-config').count()==1)
     panel=page.locator('#service-form').locator('xpath=ancestor::details[1]')
     if not panel.evaluate('(e)=>e.open'):panel.locator('summary').first.click()
     page.select_option('#service-select','decline_detection');page.select_option('#service-input-branch','1')
     content={'page_url':'https://example.com/'+locale+'/'+fault,'metric':'clicks','unit':'count','timezone':'UTC','period':'day','complete':True,'source':'USER_DECLARED'}
     history=[{'date':'2026-01-01','value':100},{'date':'2026-01-02','value':50}]
     page.fill('#service-field-history',json.dumps(history));page.fill('#service-content-page_url',content['page_url']);page.select_option('#service-content-metric',content['metric']);page.fill('#service-content-timezone',content['timezone']);page.check('#service-content-complete')
     labels=page.locator('#workspace-config').evaluate('(e)=>JSON.parse(e.textContent).service_text')
     if security_only:
      cache='aivisiory:pending:v1:'+str(state['projects'][0]);before=report_count();requests=[]
      listener=lambda request,events=requests:events.append(request.post_data_json) if request.method=='POST' and '/api/local-reports' in request.url else None
      page.on('request',listener)
      page.evaluate('()=>{window.__ownDigest=crypto.subtle.digest.bind(crypto.subtle);crypto.subtle.digest=async(...args)=>{window.__ownDigestEntered=true;await new Promise(resolve=>window.__releaseOwnDigest=resolve);return window.__ownDigest(...args);};}')
      page.click('#service-run');page.wait_for_function('()=>window.__ownDigestEntered===true')
      page.locator('#service-form').evaluate('(e)=>e.dispatchEvent(new Event("submit",{bubbles:true,cancelable:true}))')
      check(locale+' preparing key blocks duplicate submit',not requests and page.locator('#service-run').is_disabled())
      page.evaluate('()=>{crypto.subtle.digest=window.__ownDigest;window.__releaseOwnDigest();}')
      page.wait_for_function('(message)=>document.getElementById("service-message").textContent===message',arg=labels['saved'])
      check(locale+' duplicate submit yields one report',len(requests)==1 and report_count()==before+1)
      rid=int(urllib.parse.parse_qs(urllib.parse.urlsplit(page.locator('#service-permalink').get_attribute('href')).query)['service_report_id'][0])
      report_url=base+'/api/local-reports?'+urllib.parse.urlencode({'project_id':state['projects'][0],'report_kind':'service','report_id':rid});original=page.request.get(report_url).body()
      fake=json.loads(json.dumps(requests[0]));fake['data']['history'][1]['value']=30
      page.evaluate('async({body,key})=>{const requestKey=body.request_key;delete body.request_key;const digest=[...new Uint8Array(await crypto.subtle.digest("SHA-256",new TextEncoder().encode(JSON.stringify(body))))].map(b=>b.toString(16).padStart(2,"0")).join("");sessionStorage.setItem(key,JSON.stringify({version:1,key:requestKey,digest}));}',{'body':fake,'key':cache})
      page.fill('#service-field-history',json.dumps(fake['data']['history']))
      with page.expect_response(lambda r:'/api/local-reports' in r.url and r.request.method=='POST') as response:page.click('#service-run')
      check(locale+' forged cache cannot overwrite report',response.value.status==409 and response.value.json()=={'error':'IDEMPOTENCY_CONFLICT'})
      page.wait_for_function('()=>document.getElementById("service-form").getAttribute("aria-busy")==="false"')
      check(locale+' conflict preserves original bytes and row count',page.request.get(report_url).body()==original and report_count()==before+1)
      check(locale+' conflict invalidates unsafe cached association',page.evaluate('(key)=>JSON.parse(sessionStorage.getItem(key)).version',cache)==0)
      page.once('dialog',lambda dialog:dialog.dismiss());page.click('#service-run');page.wait_for_function('()=>document.getElementById("service-form").getAttribute("aria-busy")==="false"')
      check(locale+' conflict reset requires consent without POST',len(requests)==2 and report_count()==before+1)
      page.once('dialog',lambda dialog:dialog.accept());page.click('#service-run');page.wait_for_function('(message)=>document.getElementById("service-message").textContent===message',arg=labels['saved'])
      check(locale+' explicit new analysis gets new key once',len(requests)==3 and requests[-1]['request_key']!=requests[0]['request_key'] and report_count()==before+2)
      check(locale+' explicit new analysis retains original report',page.request.get(report_url).body()==original)
      page.remove_listener('request',listener);profiles.append({'locale':locale,'double_submit_one_report':True,'forged_association_409':True,'explicit_reset_required':True});continue
     if storage_only:
      cache='aivisiory:pending:v1:'+str(state['projects'][0]);before=report_count();requests=[]
      listener=lambda request,events=requests:events.append(request.url) if request.method=='POST' and '/api/local-reports' in request.url else None
      page.on('request',listener)
      page.evaluate('(key)=>sessionStorage.setItem(key,"malformed")',cache)
      page.once('dialog',lambda dialog:dialog.dismiss());page.click('#service-run')
      page.wait_for_function('()=>document.getElementById("service-form").getAttribute("aria-busy")==="false"')
      check(locale+' corrupt cache rejected without POST',not requests and report_count()==before)
      check(locale+' cancelled reset preserves unknown attempt',page.evaluate('(key)=>sessionStorage.getItem(key)',cache)=='malformed')
      check(locale+' invalid state has localized message',page.locator('#service-message').inner_text()==page.locator('#workspace-config').evaluate('(e)=>JSON.parse(e.textContent).service_errors.pending_invalid'))
      page.once('dialog',lambda dialog:dialog.accept());page.click('#service-run')
      page.wait_for_function('(message)=>document.getElementById("service-message").textContent===message',arg=labels['saved'])
      check(locale+' explicit reset saves once',len(requests)==1 and report_count()==before+1)
      check(locale+' successful reset removes own cache',page.evaluate('(key)=>sessionStorage.getItem(key)',cache) is None)
      page.fill('#service-field-history',json.dumps([{'date':'2026-01-01','value':100},{'date':'2026-01-02','value':30}]))
      page.evaluate('()=>{window.__ownStorage=sessionStorage;Object.defineProperty(window,"sessionStorage",{configurable:true,get(){throw new DOMException("blocked","SecurityError");}});}')
      page.click('#service-run');page.wait_for_function('()=>document.getElementById("service-form").getAttribute("aria-busy")==="false"')
      check(locale+' blocked storage sends no POST',len(requests)==1 and report_count()==before+1)
      check(locale+' blocked storage localized',page.locator('#service-message').inner_text()==page.locator('#workspace-config').evaluate('(e)=>JSON.parse(e.textContent).service_errors.pending_storage'))
      page.evaluate('()=>{const s=window.__ownStorage;Object.defineProperty(window,"sessionStorage",{configurable:true,value:{getItem:s.getItem.bind(s),removeItem:s.removeItem.bind(s),setItem(){throw new DOMException("quota","QuotaExceededError");}}});}')
      page.click('#service-run');page.wait_for_function('()=>document.getElementById("service-form").getAttribute("aria-busy")==="false"')
      check(locale+' full storage sends no POST',len(requests)==1 and report_count()==before+1)
      check(locale+' full storage localized',page.locator('#service-message').inner_text()==page.locator('#workspace-config').evaluate('(e)=>JSON.parse(e.textContent).service_errors.pending_storage'))
      check(locale+' failures release busy state',page.locator('#service-run').is_enabled())
      page.remove_listener('request',listener);profiles.append({'locale':locale,'corruption_requires_consent':True,'blocked_and_quota_no_POST':True});continue
     bodies=[];committed=[]
     def intercept(route):
      if route.request.method!='POST':route.continue_();return
      bodies.append(route.request.post_data_json)
      response=route.fetch();answer=response.json();committed.append({'status':response.status,'id':answer.get('report_id'),'replayed':answer.get('replayed')})
      if len(bodies)==1:
       check(locale+fault+' server really saved before response fault',response.status==201 and answer.get('charged_cents')==0)
       if fault=='network':route.abort('failed')
       elif fault=='invalid_json':route.fulfill(status=200,content_type='application/json',body='{')
       elif fault=='invalid_shape':route.fulfill(status=200,content_type='application/json',body='{}')
       else:route.fulfill(status=503,content_type='application/json',body=json.dumps({'error':'SERVICE_UNAVAILABLE'}))
      else:route.fulfill(response=response)
     page.route('**/api/local-reports*',intercept)
     before=report_count();page.click('#service-run')
     page.wait_for_function('()=>document.getElementById("service-form").getAttribute("aria-busy")==="false"')
     check(locale+fault+' visible recoverable error',page.locator('#service-message').is_visible() and bool(page.locator('#service-message').inner_text().strip()) and page.locator('#service-run').is_enabled())
     check(locale+fault+' one actual saved report behind error',len(bodies)==1 and report_count()==before+1)
     if reload:
      cache='aivisiory:pending:v1:'+str(state['projects'][0])
      raw=page.evaluate('(key)=>sessionStorage.getItem(key)',cache);record=json.loads(raw)
      check(locale+fault+' persisted only digest key version',set(record)=={'version','key','digest'} and record['key']==bodies[0]['request_key'] and len(record['digest'])==64)
      csrf=page.locator('#workspace-config').evaluate('(e)=>JSON.parse(e.textContent).csrf')
      check(locale+fault+' raw data and csrf absent from storage',content['page_url'] not in raw and csrf not in raw and 'history' not in raw)
      page.reload();check(locale+fault+' reload does not send POST',len(bodies)==1)
      panel=page.locator('#service-form').locator('xpath=ancestor::details[1]')
      if not panel.evaluate('(e)=>e.open'):panel.locator('summary').first.click()
      page.select_option('#service-select','decline_detection');page.select_option('#service-input-branch','1')
      page.fill('#service-field-history',json.dumps(history));page.fill('#service-content-page_url',content['page_url']);page.select_option('#service-content-metric',content['metric']);page.fill('#service-content-timezone',content['timezone']);page.check('#service-content-complete')
     if fault=='changed_input':history[1]['value']=40;page.fill('#service-field-history',json.dumps(history))
     page.click('#service-run');page.wait_for_function('(message)=>document.getElementById("service-message").textContent===message',arg=labels['saved'])
     check(locale+fault+' exactly one manual retry',len(bodies)==2)
     if fault=='changed_input':
      check(locale+fault+' edited data gets new key and report',bodies[0]['request_key']!=bodies[1]['request_key'] and committed[1]['status']==201 and committed[1]['id']!=committed[0]['id'] and not committed[1]['replayed'])
      check(locale+fault+' deliberate second input creates only second report',report_count()==before+2)
     else:
      check(locale+fault+' same body retains key and reconciles report',bodies[0]==bodies[1] and committed[1]['status']==200 and committed[1]['replayed'] and committed[1]['id']==committed[0]['id'])
      check(locale+fault+' no duplicate report',report_count()==before+1)
     check(locale+fault+' saved result visible',content['page_url'] in page.locator('#service-content').inner_text() and not page.locator('#service-permalink').is_hidden())
     if reload:check(locale+fault+' confirmed result clears own pending record',page.evaluate('(key)=>sessionStorage.getItem(key)',cache) is None)
     profiles.append({'locale':locale,'fault':fault,'first_commit_status':committed[0]['status'],'retry_status':committed[1]['status'],'same_key':bodies[0]['request_key']==bodies[1]['request_key'],'no_duplicate_for_identical_input':fault=='changed_input' or report_count()==before+1})
     page.unroute('**/api/local-reports*',intercept)
   check('no JavaScript page exceptions',not page_errors)
  finally:browser.close()
 return {'checks':checks,'profiles':profiles,'page_errors':page_errors,'reload_test_context':'Chromium trusted private test origin enables WebCrypto;not TLS deployment verification' if reload else None,'scope':('Secure-context Chromium delayed key preparation and duplicate submit,forged cache association rejected409,explicit reset required EN/RU/UA' if security_only else 'Actual secure-context Chromium storage corruption/consent/read denial/writequota EN/RU/UA,no POST on failed safe-key preparation' if storage_only else 'Same-tab reload explicit retry EN/RU/UA after real commits with503/network/invalidJSON/invalidshape and edited input;only hashed fingerprint persisted;not tab-close or other browsers' if reload else 'Same-page manual retry after real committed response replaced503/aborted;changed input intentionally gets new key. Chromium EN/RU/UA,not reload/tab-close or all service clients.')}
