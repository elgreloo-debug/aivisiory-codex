'use strict';
// Actual PHP session, disposable MySQL reports, production JS and production history API.
const {waitForChromePage}=require('./support/chrome_cdp_ready_20261122.cjs');
const fs=require('node:fs'),os=require('node:os'),path=require('node:path'),cp=require('node:child_process'),readline=require('node:readline'),assert=require('node:assert/strict');
const root=path.resolve(__dirname,'..'),temp=fs.mkdtempSync(path.join(os.tmpdir(),'aivisiory-save-race-'));
const container=process.env.AIVISIORY_BROWSER_CONTAINER;
const args=container?['--host=unix:///var/run/docker.sock','exec','-i','-e','AIVISIORY_DISPOSABLE_DB=YES','-e','AIVISIORY_BROWSER_BIND=0.0.0.0',container,'php','tests/support/AuthenticatedHistoryFixture20261122.php','--workbench-save']:['tests/support/AuthenticatedHistoryFixture20261122.php','--workbench-save'];
const fixture=cp.spawn(container?'docker':'php',args,{cwd:root,stdio:['pipe','pipe','inherit']});
const lines=readline.createInterface({input:fixture.stdout}),queue=[],waiting=[];lines.on('line',line=>{if(waiting.length)waiting.shift()(line);else queue.push(line);});
let fixtureExited=false;const fixtureDone=new Promise(r=>fixture.once('exit',code=>{fixtureExited=true;r(code);}));
const next=()=>Promise.race([queue.length?Promise.resolve(queue.shift()):new Promise(r=>waiting.push(r)),new Promise((_,j)=>{const timer=setTimeout(()=>j(Error('Fixture output timeout')),20000);timer.unref();})]);
const until=async(fn)=>{const end=Date.now()+20000;while(Date.now()<end){if(await fn())return;await new Promise(r=>setTimeout(r,60));}throw Error('Browser wait timeout');};
let browser,ws,result;let checks=0;function check(ok,label){assert.ok(ok,label);checks++;}
(async()=>{try{
 const ids=JSON.parse(await next());const host=process.env.AIVISIORY_BROWSER_HOST||'127.0.0.1',base='http://'+host+':'+ids.port;
 browser=cp.spawn(process.env.CHROME_BIN||'/usr/bin/chromium',['--no-proxy-server','--headless=new','--no-sandbox','--disable-dev-shm-usage','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+path.join(temp,'profile'),'about:blank'],{stdio:['ignore','ignore','pipe']});
 ws=new WebSocket(await waitForChromePage(path.join(temp,'profile'),browser));await new Promise((r,j)=>{ws.onopen=r;ws.onerror=j;});
 let seq=0;const pending=new Map(),held=[],historyStatuses=[],heldHistory=[],historyRequests=[];let freezeHistory=false;ws.onmessage=e=>{const m=JSON.parse(e.data);if(m.method==='Fetch.requestPaused'){if(m.params.request.method==='POST')held.push(m.params);else{historyStatuses.push(m.params.responseStatusCode);historyRequests.push(m.params.request.url);if(freezeHistory)heldHistory.push(m.params);else send('Fetch.continueRequest',{requestId:m.params.requestId});}}if(m.method==='Runtime.exceptionThrown')console.error(m.params.exceptionDetails.exception?.description||m.params.exceptionDetails.text);if(m.id&&pending.has(m.id)){const h=pending.get(m.id);pending.delete(m.id);m.error?h.reject(Error(m.error.message)):h.resolve(m.result);}};
 const send=(method,params={})=>new Promise((resolve,reject)=>{const id=++seq;pending.set(id,{resolve,reject});ws.send(JSON.stringify({id,method,params}));});
 const evaluate=async(expression)=>{const r=await send('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});if(r.exceptionDetails)throw Error('Browser evaluation failed');return r.result.value;};
 await send('Runtime.enable');await send('Network.enable');await send('Network.setCookie',{name:'PHPSESSID',value:ids.sid,url:base,httpOnly:true,sameSite:'Lax'});


 const savedNotice={en:'An earlier analysis was saved. Open it from history. Your current input is unchanged.',ru:'Предыдущий анализ сохранён. Откройте его из истории. Текущий ввод сохранён.',uk:'Попередній аналіз збережено. Відкрийте його з історії. Поточне введення збережено.',ua:'Попередній аналіз збережено. Відкрийте його з історії. Поточне введення збережено.'};
 const uncertainNotice={en:'Check the earlier analysis request in history before retrying. Your current input is unchanged.',ru:'Перед повтором проверьте предыдущий запрос анализа в истории. Текущий ввод сохранён.',uk:'Перед повтором перевірте попередній запит аналізу в історії. Поточне введення збережено.',ua:'Перед повтором перевірте попередній запит аналізу в історії. Поточне введення збережено.'};
 const setData=async data=>evaluate(`document.getElementById('service-data').value=${JSON.stringify(JSON.stringify(data))};document.getElementById('service-data').dispatchEvent(new Event('input',{bubbles:true}))`);
 const state=()=>evaluate("({data:document.getElementById('service-data').value,service:document.getElementById('service-select').value,content:document.getElementById('service-content').textContent,pdf:document.getElementById('service-pdf').href,csv:document.getElementById('service-csv').href,permalink:document.getElementById('service-permalink').href,url:location.href,events:window.__saved.length,message:document.getElementById('service-message').textContent,invalid:(document.getElementById('service-field-history')||document.getElementById('service-data')).getAttribute('aria-invalid'),notice:document.getElementById('service-background-status')?.textContent||'',role:document.getElementById('service-background-status')?.getAttribute('role')})");
 const submit=async data=>{await until(()=>evaluate("!document.getElementById('service-run').disabled"));await setData(data);await evaluate("document.getElementById('service-form').requestSubmit()");await until(()=>held.length===1);return held.shift();};
 const release=async pause=>{await send('Fetch.continueResponse',{requestId:pause.requestId});await until(()=>evaluate("!document.getElementById('service-run').disabled"));};
 for(const lang of ['en','ru','uk','ua']){
  await send('Page.navigate',{url:base+'/__history-fixture?component=save&project_id='+ids.project+'&lang='+lang});
  await until(()=>evaluate("document.readyState==='complete'&&!!window.AIVPendingRequests"));
  // Isolate per-tab state while sharing the browser's real recovery store.
  check(await evaluate(`(async()=>{
   const controller=()=>{
    const session=new Map();
    return AIVPendingRequests.create({name:'race-test',crypto,recovery:()=>localStorage,
     storage:()=>({getItem:k=>session.get(k)??null,setItem:(k,v)=>session.set(k,v),removeItem:k=>session.delete(k)}),
     confirmReset:()=>false});
   };
   const first=controller(),peer=controller(),retry=controller();
   const key=await first.keyFor('same');
   if(await peer.keyFor('same')!==key)return false;
   first.rejected(key,403);
   if(await retry.keyFor('same')!==key)return false;
   retry.complete(key);
   const fresh=controller(),next=await fresh.keyFor('same');
   fresh.complete(next);
   return next!==key;
  })()`),'shared recovery survives late refusal '+lang);
  const precisionMessage={en:'rounded',ru:'округлении',uk:'Округлення',ua:'Округлення'}[lang];
  for(const ext of ['csv','json']){
   const source=ext==='csv'?'date,value\n2026-01-01,100\n2026-01-02,80.000000000000001':'{"history":[{"date":"2026-01-01","value":100},{"date":"2026-01-02","value":80.000000000000001}]}';
   await evaluate(`(()=>{
    const input=document.getElementById('service-data-file'),files=new DataTransfer();
    files.items.add(new File([${JSON.stringify(source)}],'decline.${ext}'));
    input.files=files.files;
    input.dispatchEvent(new Event('change',{bubbles:true}));
   })()`);
   await until(()=>evaluate("!document.getElementById('service-run').disabled"));
   check(await evaluate("document.getElementById('service-data-file').validationMessage").then(s=>s.includes(precisionMessage)),'precision warning '+lang+' '+ext);
  }
  await evaluate("document.getElementById('service-data-file').value='';document.getElementById('service-data-file').dispatchEvent(new Event('change',{bubbles:true}))");
  await evaluate("window.__saved=[];document.addEventListener('workbench-saved',e=>window.__saved.push(e.detail.report_id));document.getElementById('service-select').add(new Option('Action plan','action_plan'))");
  await send('Fetch.enable',{patterns:[{urlPattern:'*/aivisiory/api/local-reports*',requestStage:'Response'}]});
  const data={history:[{date:'2026-01-01',value:100},{date:'2026-01-02',value:80}]},changed={history:[{date:'2026-02-01',value:100},{date:'2026-02-02',value:50}]};
  let pause=await submit(data);check(pause.responseStatusCode===201,'real active save201 '+lang);
  // Lose the reply after commit. Neither a rejected edit nor a fresh CSRF token may duplicate the save.
  const original=JSON.parse(pause.request.postData);
  await send('Fetch.failRequest',{requestId:pause.requestId,errorReason:'Failed'});
  await until(()=>evaluate("!document.getElementById('service-run').disabled"));
  if(lang==='uk'||lang==='en'){
   await evaluate('sessionStorage.clear()');
   check(await evaluate('sessionStorage.length===0'),'storage cleared between commit and retry');
  }
  if(lang==='ru'||lang==='ua'){
   const rejected=await submit({history:[{date:'2026-01-01',value:100},{date:'2026-01-01',value:80}]});
   check(rejected.responseStatusCode===422,'unrelated edit rejected '+lang);
   await release(rejected);
  }
  if(lang==='en'||lang==='ua'){
   fixture.stdin.write('rotate-csrf\n');check(await next()==='ROTATED','session token renewed');
   await evaluate('window.__oldPage=true');
   await send('Page.reload',{ignoreCache:true});
   await until(()=>evaluate("!window.__oldPage&&document.readyState==='complete'&&!!window.AIVPendingRequests"));
   await evaluate("window.__saved=[];document.addEventListener('workbench-saved',e=>window.__saved.push(e.detail.report_id));document.getElementById('service-select').add(new Option('Action plan','action_plan'))");
  }
  pause=await submit(data);
  const repeated=JSON.parse(pause.request.postData);
  if(lang==='en'||lang==='ua')check(repeated.csrf!==original.csrf,'new CSRF token submitted');
  check(pause.responseStatusCode===200&&repeated.request_key===original.request_key,'same save replayed '+lang);
  await release(pause);let s=await state();
  check(s.events===1&&s.content.includes('#')&&s.pdf.includes('format=pdf')&&s.csv.includes('format=csv')&&s.permalink===s.url,'active save renders links,URL and source event '+lang);
  pause=await submit(data);check(pause.responseStatusCode===201,'real old save201 '+lang);await setData(changed);let before=await state();await release(pause);s=await state();
  check(s.data===before.data&&s.content===before.content&&s.pdf===before.pdf&&s.csv===before.csv&&s.url===before.url&&s.events===before.events,'late saved report cannot replace edited input/result/links/source '+lang);
  check(s.notice===savedNotice[lang]&&s.role==='status','saved old result remains discoverable '+lang);
  check((await evaluate("document.getElementById('service-report-list').textContent")).includes('decline')||await evaluate("document.getElementById('service-report-list').children.length>0"),'actual history remains available '+lang);
  pause=await submit(data);await setData(changed);await setData(data);before=await state();await release(pause);s=await state();
  check(s.events===before.events&&s.content===before.content&&s.url===before.url,'A-B-A input generation remains authoritative '+lang);
  pause=await submit(data);await evaluate("document.getElementById('service-select').value='action_plan';document.getElementById('service-select').dispatchEvent(new Event('change',{bubbles:true}))");before=await state();await release(pause);s=await state();
  check(s.service==='action_plan'&&s.content===before.content&&s.pdf===before.pdf&&s.url===before.url&&s.events===before.events,'service change survives earlier response '+lang);
  await evaluate("document.getElementById('service-select').value='decline_detection';document.getElementById('service-select').dispatchEvent(new Event('change',{bubbles:true}))");
  // Two rows pass the browser length check; the server rejects their duplicate date.
  const invalid={history:[{date:'2026-01-01',value:100},{date:'2026-01-01',value:80}]};pause=await submit(invalid);check(pause.responseStatusCode===422,'real invalid history422 '+lang);await setData(changed);before=await state();await release(pause);s=await state();
  check(s.message===before.message&&s.invalid===before.invalid&&s.events===before.events&&s.data===before.data,'old failure cannot flag current input '+lang);
  check(s.notice===uncertainNotice[lang],'old error does not falsely claim saved or retry '+lang);
  pause=await submit(invalid);await release(pause);s=await state();check(s.invalid==='true'&&s.message.length>0&&s.events===1,'current validation error remains visible '+lang);
  if(lang==='en'){
   const readsBefore=historyStatuses.length;freezeHistory=true;await evaluate("document.getElementById('service-filter').requestSubmit()");await until(()=>heldHistory.length===1);const oldHistory=heldHistory.shift();
   pause=await submit(data);check(pause.responseStatusCode===201,'save committed while previous history response held');const raw=await send('Fetch.getResponseBody',{requestId:pause.requestId});const saved=JSON.parse(raw.base64Encoded?Buffer.from(raw.body,'base64').toString('utf8'):raw.body);const reportId=saved.report_id;
   await setData(changed);before=await state();await release(pause);freezeHistory=false;await send('Fetch.continueResponse',{requestId:oldHistory.requestId});
   await until(()=>evaluate(`!!document.querySelector('#service-report-list [data-row="${reportId}"]')`)).catch(()=>{throw Error('committed report absent after busy history refresh');});s=await state();
   check(s.data===before.data&&s.content===before.content&&s.events===before.events&&s.url===before.url,'queued history refresh discovers committed report without changing current selection');check(historyStatuses.length===readsBefore+2,'one old read and one coalesced passive refresh only');
  }
  if(lang==='en'){
   const filterReadsBefore=historyStatuses.length;freezeHistory=true;
   await evaluate("document.querySelector('#service-filter [name=q]').value='missing-history-old-filter';document.getElementById('service-filter').requestSubmit()");await until(()=>heldHistory.length===1);const obsolete=heldHistory.shift();
   await evaluate("document.querySelector('#service-filter [name=q]').value='missing-history-intermediate';document.getElementById('service-filter').requestSubmit();document.querySelector('#service-filter [name=q]').value='';document.querySelector('#service-filter [name=sort]').value='oldest';document.getElementById('service-filter').requestSubmit();window.__staleHistoryEmpty=false;window.__historyObserver=new MutationObserver(()=>{if(document.querySelector('#service-report-list .empty'))window.__staleHistoryEmpty=true;});window.__historyObserver.observe(document.getElementById('service-report-list'),{childList:true,subtree:true})");
   before=await state();freezeHistory=false;await send('Fetch.continueResponse',{requestId:obsolete.requestId});
   await until(()=>evaluate(`document.querySelector('#service-report-list [data-row]')?.dataset.row===${JSON.stringify(String(ids.ids[0]))}`)).catch(()=>{throw Error('latest submitted history filter lost while previous load was busy');});s=await state();
   check(historyStatuses.length===filterReadsBefore+2,'two queued filter submissions coalesce to one fresh read');
   const latest=new URL(historyRequests.at(-1));check(latest.searchParams.get('q')===''&&latest.searchParams.get('sort')==='oldest','latest actual HTTP filter/sort wins');
   check(!await evaluate("window.__staleHistoryEmpty"),'obsolete empty result never replaces latest filter view');await evaluate('window.__historyObserver.disconnect()');
   check(s.data===before.data&&s.events===before.events&&s.content===before.content&&s.url===before.url,'history filtering does not replace analysis selection');
   await evaluate("document.querySelector('#service-filter [name=sort]').value='newest';document.getElementById('service-filter').requestSubmit()");
   await until(()=>evaluate(`document.querySelector('#service-report-list [data-row]')?.dataset.row!==${JSON.stringify(String(ids.ids[0]))}`));
  }
  if(lang==='ua'){
   pause=await submit(data);check(pause.responseStatusCode===201,'old analysis committed before revoke');await setData(changed);before=await state();fixture.stdin.write('revoke\n');check(await next()==='REVOKED','real project revocation');await release(pause);s=await state();
   check(s.message===before.message&&s.events===before.events&&s.pdf===before.pdf&&s.data===before.data,'denied passive history refresh cannot overwrite current form');
   check(s.notice===savedNotice[lang],'old committed save remains neutrally acknowledged after history denial');check(historyStatuses.includes(403),'actual denied history HTTP403 observed');
  }
  await send('Fetch.disable');
 }
 fixture.stdin.end('finish\n');check(await next()==='CLEAN_EXPLICIT_SAVES','eighteen explicit saved reports, old history immutable, no jobs/wallet');check(await fixtureDone===0,'fixture cleanup');
 result={status:'PASS',checks,locales:['en','ru','uk','ua'],scope:'actual Chrome/PHP session/HTTP/MySQL save201 and invalid422 held at response stage; edited input, A-B-A, service changes and latest submitted history filters; no response doubles or financial dispatch; fixture page, not full workspace acceptance'};

}finally{
 if(browser&&browser.exitCode===null){const exited=new Promise(r=>browser.once('exit',r));if(ws&&ws.readyState===WebSocket.OPEN)ws.send(JSON.stringify({id:999999,method:'Browser.close'}));else browser.kill();const timer=setTimeout(()=>browser.kill(),5000);await exited;clearTimeout(timer);}if(ws)ws.close();
 if(!fixtureExited){fixture.stdin.end('abort\n');await Promise.race([fixtureDone,new Promise(r=>setTimeout(r,5000))]);if(!fixtureExited)fixture.kill();}
 lines.close();fs.rmSync(temp,{recursive:true,force:true,maxRetries:20,retryDelay:200});
}if(result)console.log(JSON.stringify(result));})().catch(e=>{console.error(e.message);process.exitCode=1;});
