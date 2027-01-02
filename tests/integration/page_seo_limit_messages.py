"""Component tests for localized workbench limits and session retry keys.
Run from the repository root with Playwright and CHROME_BIN. No network.
"""
from playwright.sync_api import sync_playwright
from pathlib import Path
import os
if not __debug__: raise RuntimeError('Assertions required')
src=Path('public/assets/js/service-workbench.js').read_text()
parts=[line for line in src.splitlines() if line.startswith((' const errors=', ' const numericErrors=', ' function clearFieldError',' const show=', ' const fail='))]
field_errors=src[src.index(' function fieldErrorText('):src.index(' const fail=')]
limits=src[src.index(' const analysisLimits='):src.index(' const errors=')]
script='\n'.join([limits,field_errors,*parts])
with sync_playwright() as pw:
 b=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
 page=b.new_page(viewport={'width':390,'height':820})
 page.route('**/*',lambda r:r.fulfill(body='<form id="service-form"><div id="service-message"></div><details><textarea id="service-html" aria-describedby="hint"></textarea></details></form>',content_type='text/html'))
 page.goto('http://localhost/test')
 page.evaluate('src=>{new Function(src)}',src)
 for lang,mem,title in [('en','history','2,000'),('ru','историю','2 000'),('uk','історію','2 000'),('ua','історію','2 000')]:
  page.add_script_tag(content='(()=>{const c={lang:"'+lang+'"},by=id=>document.getElementById(id);'+script+'\nwindow.testFail=fail;})();')
  page.evaluate("testFail('CONTENT_LIMIT_EXCEEDED')")
  field=page.locator('#service-html')
  assert field.is_visible() and field.evaluate('e=>e===document.activeElement') and field.get_attribute('aria-describedby')=='hint service-message'
  assert title in page.get_by_role('alert').inner_text()
  page.evaluate("testFail('ANALYSIS_MEMORY_LIMIT')")
  assert field.get_attribute('aria-describedby')=='hint' and page.get_by_role('alert').evaluate('e=>e===document.activeElement') and mem in page.get_by_role('alert').inner_text()
 def init():
  page.add_script_tag(path='public/assets/js/pending-request.js')
  page.evaluate("window.pending=AIVPendingRequests.create({name:'test',crypto,storage:()=>sessionStorage,confirmReset:()=>false});void 0")
 init()
 assert page.evaluate('''()=>{
  const schedule=window.setTimeout,cancel=window.clearTimeout,timers=new Map();
  try{
   window.setTimeout=(fn,ms)=>{const key=Symbol();timers.set(key,{fn,ms});return key};
   window.clearTimeout=key=>timers.delete(key);
   const done=AIVPendingRequests.deadline(),waiting=AIVPendingRequests.deadline();
   done.clear();
   if(timers.size!==1)return false;
   const timer=[...timers.values()][0];
   timer.fn();
   waiting.clear();
   return timer.ms===65000 && waiting.signal.aborted && !done.signal.aborted && timers.size===0;
  }finally{window.setTimeout=schedule;window.clearTimeout=cancel;}
 }''')
 print('PASS save timer cleanup and isolation across concurrent requests')
 key=page.evaluate("pending.keyFor('request')")
 page.reload()
 init()
 assert key==page.evaluate("pending.keyFor('request')")
 page.evaluate("key=>pending.complete(key)",key)
 assert key!=page.evaluate("pending.keyFor('request')")
 print('PASS 4 locales x 2 errors, focus, aria, retry after reload, new key on completion')
 # Resolving one edit must not discard another pending save or cross identities.
 assert page.evaluate('''async () => {
  const make=(identity_user,project,scope)=>AIVPendingRequests.forWorkspace({identity_user,project},scope);
  const first=make(1,2,'service');
  const original=await first.keyFor('private-html');
  const edit=await first.keyFor('rejected');
  first.complete(edit);
  if(await make(1,2,'service').keyFor('private-html')!==original)return false;
  const keys=[original];
  for(const store of [make(2,2,'service'),make(1,3,'service'),make(1,2,'page_set'),make(1,2,'page')])
   keys.push(await store.keyFor('private-html'));
  if(new Set(keys).size!==5||JSON.stringify(sessionStorage).includes('private-html'))return false;
  const local=AIVPendingRequests.create({name:'fallback',crypto:{getRandomValues:b=>crypto.getRandomValues(b)},confirmReset:()=>false});
  const key=await local.keyFor('unchanged');
  local.complete(await local.keyFor('invalid'));
  return !local.persistent&&await local.keyFor('unchanged')===key;
 }''')
 # A live page can retry a known key while durable storage is cleared or inaccessible.
 assert page.evaluate('''async () => {
  const api=AIVPendingRequests;
  let raw=null,blocked=false;
  const storage=()=>{if(blocked)throw Error('blocked');return {
   getItem:()=>raw,setItem:(_,value)=>{raw=value;},removeItem:()=>{raw=null;}
  }};
  const pending=api.create({name:'test',crypto,storage,confirmReset:()=>false});
  const key=await pending.keyFor('original');
  raw=null;
  if(await pending.keyFor('original')!==key||!raw)return false;
  pending.rejected(key,422);
  blocked=true;
  if(await pending.keyFor('original')!==key)return false;
  try{await pending.keyFor('new');return false;}catch(e){if(e.message!=='PENDING_STATE_UNAVAILABLE')return false;}
  pending.complete(key);
  blocked=false;
  const fresh=await pending.keyFor('original');
  if(fresh===key)return false;
  pending.complete(fresh);
  for(let i=0;i<32;i++)pending.rejected(await pending.keyFor('edit'+i),i%2?422:429);
  if(raw!==null)return false;
  const receipt={report_id:1,replayed:false,saved:{id:1,result:{source:'local'}},billing_status:'NOT_BILLABLE',charged_cents:0};
  return api.confirmed(201,receipt)&&api.confirmed(200,{...receipt,replayed:true})&&
    !api.confirmed(201,{...receipt,report_id:undefined})&&!api.confirmed(201,{...receipt,report_id:2})&&
    !api.confirmed(201,{...receipt,charged_cents:1})&&!api.confirmed(200,receipt);
 }''')
 # Claim the same pending save in two tabs, then close both before delivery.
 context=b.new_context(viewport={'width':390,'height':820})
 def new_tab():
  tab=context.new_page()
  tab.route('**/*',lambda r:r.fulfill(body='<main></main>',content_type='text/html'))
  tab.goto('http://localhost/retry')
  tab.add_script_tag(path='public/assets/js/pending-request.js')
  tab.evaluate('''() => {
   window.create=(identity_user=71,project=19)=>AIVPendingRequests.forWorkspace({identity_user,project},'service');
   window.client=create();
   window.claim=()=>client.keyFor('private-content-for-recovery');
  }''')
  return tab
 # A late refusal in the first tab cannot disprove a save in another tab.
 for status in [403,422,429,0]:
  owner,peer=new_tab(),new_tab()
  key=owner.evaluate('claim()')
  assert peer.evaluate('claim()')==key
  owner.evaluate('([key,status])=>client.rejected(key,status)',[key,status])
  owner.close()
  peer.close()
  reopened=new_tab()
  assert reopened.evaluate('claim()')==key,('lost shared key after refusal',status)
  reopened.evaluate('key=>client.complete(key)',key)
  reopened.close()
 # A definitive refusal without another claimant still frees the slot.
 solo=new_tab()
 key=solo.evaluate('claim()')
 solo.evaluate('key=>client.rejected(key,422)',key)
 assert solo.evaluate('claim()')!=key
 solo.evaluate('async()=>client.complete(await claim())')
 solo.close()
 print('PASS shared refusal and single-tab refusal')
 one,two=new_tab(),new_tab()
 one.evaluate('void (window.first=claim())')
 two.evaluate('void (window.second=claim())')
 original=one.evaluate('first')
 assert two.evaluate('second')==original
 assert 'private-content-for-recovery' not in one.evaluate('JSON.stringify(localStorage)')
 one.close()
 two.close()
 next_tab=new_tab()
 assert next_tab.evaluate('claim()')==original
 for args in ['72,19','71,20']:
  assert next_tab.evaluate('create('+args+").keyFor('private-content-for-recovery')")!=original
 next_tab.evaluate('key=>client.complete(key)',original)
 assert original not in next_tab.evaluate('JSON.stringify(localStorage)')
 assert next_tab.evaluate('claim()')!=original
 next_tab.evaluate('''() => {
  for(const slot of Object.keys(localStorage)){
   if(slot.startsWith('aivisiory:recovery:v1:')){
    const record=JSON.parse(localStorage[slot]);
    localStorage[slot]=JSON.stringify({...record,until:Date.now()-1});
   }
  }
  localStorage.setItem('other-app','keep');
 }''')
 next_tab.close()
 after_expiry=new_tab()
 assert after_expiry.evaluate("Object.keys(localStorage).every(k=>!k.startsWith('aivisiory:recovery:v1:'))")
 assert after_expiry.evaluate("localStorage.getItem('other-app')")=='keep'
 print('PASS cross-tab, reopen, isolation, completion, expiry, unrelated storage')
 b.close()
