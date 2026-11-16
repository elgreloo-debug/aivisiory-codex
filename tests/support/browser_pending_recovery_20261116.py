"""Real Chromium form/HTTP commits; simulate only loss of the already committed response."""
import json,os,urllib.parse
from playwright.sync_api import sync_playwright

def run_recovery(base,state,report_count):
 checks=[];profiles=[];page_errors=[]
 def check(name,ok):
  checks.append({'name':name,'pass':bool(ok)})
  if not ok:raise AssertionError(name)
 with sync_playwright() as p:
  options={'executable_path':'/usr/bin/chromium','headless':True,'args':['--no-sandbox','--disable-dev-shm-usage','--disable-background-networking']}
  if os.getenv('HTTP_PROXY'):options['proxy']={'server':os.environ['HTTP_PROXY'],'bypass':'localhost,127.0.0.1,'+urllib.parse.urlsplit(base).hostname}
  browser=p.chromium.launch(**options)
  try:
   context=browser.new_context(viewport={'width':390,'height':844})
   context.add_cookies([{'name':'PHPSESSID','value':state['session'],'url':base,'httpOnly':True,'sameSite':'Lax'}])
   page=context.new_page();page.set_default_timeout(15000);page.on('pageerror',lambda error:page_errors.append(str(error)))
   for locale in ['en','ru','ua']:
    for fault in ['503','network','changed_input']:
     response=page.goto(base+'/analysis-workspace?project_id='+str(state['projects'][0])+'&lang='+locale)
     check(locale+fault+' real workspace loaded',response.status==200 and page.locator('#workspace-config').count()==1)
     panel=page.locator('#service-form').locator('xpath=ancestor::details[1]')
     if not panel.evaluate('(e)=>e.open'):panel.locator('summary').first.click()
     page.select_option('#service-select','decline_detection');page.select_option('#service-input-branch','1')
     content={'page_url':'https://example.com/'+locale+'/'+fault,'metric':'clicks','unit':'count','timezone':'UTC','period':'day','complete':True,'source':'USER_DECLARED'}
     history=[{'date':'2026-01-01','value':100},{'date':'2026-01-02','value':50}]
     page.fill('#service-field-history',json.dumps(history));page.fill('#service-content-page_url',content['page_url']);page.select_option('#service-content-metric',content['metric']);page.fill('#service-content-timezone',content['timezone']);page.check('#service-content-complete')
     labels=page.locator('#workspace-config').evaluate('(e)=>JSON.parse(e.textContent).service_text')
     bodies=[];committed=[]
     def intercept(route):
      if route.request.method!='POST':route.continue_();return
      bodies.append(route.request.post_data_json)
      response=route.fetch();answer=response.json();committed.append({'status':response.status,'id':answer.get('report_id'),'replayed':answer.get('replayed')})
      if len(bodies)==1:
       check(locale+fault+' server really saved before response fault',response.status==201 and answer.get('charged_cents')==0)
       if fault=='network':route.abort('failed')
       else:route.fulfill(status=503,content_type='application/json',body=json.dumps({'error':'SERVICE_UNAVAILABLE'}))
      else:route.fulfill(response=response)
     page.route('**/api/local-reports*',intercept)
     before=report_count();page.click('#service-run')
     page.wait_for_function('()=>document.getElementById("service-form").getAttribute("aria-busy")==="false"')
     check(locale+fault+' visible recoverable error',page.locator('#service-message').is_visible() and bool(page.locator('#service-message').inner_text().strip()) and page.locator('#service-run').is_enabled())
     check(locale+fault+' one actual saved report behind error',len(bodies)==1 and report_count()==before+1)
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
     profiles.append({'locale':locale,'fault':fault,'first_commit_status':committed[0]['status'],'retry_status':committed[1]['status'],'same_key':bodies[0]['request_key']==bodies[1]['request_key'],'no_duplicate_for_identical_input':fault=='changed_input' or report_count()==before+1})
     page.unroute('**/api/local-reports*',intercept)
   check('no JavaScript page exceptions',not page_errors)
  finally:browser.close()
 return {'checks':checks,'profiles':profiles,'page_errors':page_errors,'scope':'Same-page manual retry after real committed response replaced503/aborted;changed input intentionally gets new key. Chromium EN/RU/UA,not reload/tab-close or all service clients.'}
