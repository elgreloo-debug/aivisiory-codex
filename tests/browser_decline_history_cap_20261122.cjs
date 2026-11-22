'use strict';
// Actual PHP session, disposable MySQL reports, production JS and production history API.
const {waitForChromePage}=require('./support/chrome_cdp_ready_20261122.cjs');
const fs=require('node:fs'),os=require('node:os'),path=require('node:path'),cp=require('node:child_process'),readline=require('node:readline'),assert=require('node:assert/strict');
const root=path.resolve(__dirname,'..'),temp=fs.mkdtempSync(path.join(os.tmpdir(),'aivisiory-history-cap-'));
const container=process.env.AIVISIORY_BROWSER_CONTAINER;
const args=container?['--host=unix:///var/run/docker.sock','exec','-i','-e','AIVISIORY_DISPOSABLE_DB=YES','-e','AIVISIORY_BROWSER_BIND=0.0.0.0',container,'php','tests/support/AuthenticatedHistoryFixture20261122.php','--workbench-cap']:['tests/support/AuthenticatedHistoryFixture20261122.php','--workbench-cap'];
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



 const context={page_url:'https://example.com/client-cap',metric:'clicks',unit:'count',timezone:'UTC',period:'day',complete:true,source:'USER_DECLARED'};
 const history=n=>Array.from({length:n},(_,i)=>({date:new Date(Date.UTC(2026,0,i+1)).toISOString().slice(0,10),value:100}));
 const dataFor=(n,content)=>({history:history(n),...(content?{content_context:context}:{})});
 const setData=async data=>evaluate(`document.getElementById('service-data').value=${JSON.stringify(JSON.stringify(data))};document.getElementById('service-data').dispatchEvent(new Event('input',{bubbles:true}))`);
 const ready=()=>until(()=>evaluate("!document.getElementById('service-run').disabled"));
 const putFile=async(n,format,content)=>{
  const data=dataFor(n,content),text=format==='json'?JSON.stringify(data):'date,value\r\n'+data.history.map(p=>p.date+','+p.value).join('\r\n');
  await evaluate(`(()=>{const transfer=new DataTransfer();transfer.items.add(new File([${JSON.stringify(text)}],'history.${format}',{type:${JSON.stringify(format==='json'?'application/json':'text/csv')}}));const field=document.getElementById('service-data-file');field.files=transfer.files;field.dispatchEvent(new Event('change',{bubbles:true}));})()`);await ready();
 };
 const state=()=>evaluate("({posts:window.__wire.length,wire:window.__wire,valid:document.getElementById('service-data-file').validity.valid,message:document.getElementById('service-message').textContent,role:document.getElementById('service-message').getAttribute('role'),invalid:(document.getElementById('service-field-history')||document.getElementById('service-data')).getAttribute('aria-invalid')})");
 const clearFile=()=>evaluate("document.getElementById('service-data-file').value='';document.getElementById('service-data-file').dispatchEvent(new Event('change',{bubbles:true}))");
 for(const lang of ['en','ru','uk','ua'])for(const content of [false,true]){
  await send('Page.navigate',{url:base+'/__history-fixture?component=cap&project_id='+ids.project+'&lang='+lang});await until(()=>evaluate("document.readyState==='complete'&&!!document.getElementById('service-input-branch')"));
  await evaluate(`document.getElementById('service-input-branch').value=${JSON.stringify(content?'1':'0')};document.getElementById('service-input-branch').dispatchEvent(new Event('change',{bubbles:true}));window.__wire=[];window.__realFetch=window.fetch.bind(window);window.fetch=async(url,options)=>{let entry;if(options?.method==='POST'){const body=JSON.parse(options.body);if(url!=='/aivisiory/api/local-reports')throw Error('UNEXPECTED_POST');entry={url,count:body.data?.history?.length,status:null};window.__wire.push(entry);}const response=await window.__realFetch(url,options);if(entry){const reply=await response.clone().json();entry.status=response.status;entry.points=reply.saved?.result?.metrics?.points_checked;entry.source=reply.saved?.result?.source;}return response;}`);
  for(const format of ['json','csv']){
   const before=(await state()).posts;await putFile(366,format,content);let s=await state();
   check(!s.valid&&s.role==='alert'&&s.message.includes('365'),'366-point '+format+' file is blocked with localized row limit '+lang+' '+content);
   await evaluate("document.getElementById('service-form').requestSubmit()");await new Promise(r=>setTimeout(r,100));check((await state()).posts===before,'oversized '+format+' never posts '+lang+' '+content);
   await putFile(365,format,content);s=await state();check(s.valid&&s.posts===before,'365-point '+format+' loads without auto analysis '+lang+' '+content);
   if(content&&format==='csv')await setData(dataFor(365,true));
   await evaluate("document.getElementById('service-form').requestSubmit()");await until(async()=>{const x=await state();return x.posts===before+1&&x.wire.at(-1).status!==null;});await ready();s=await state();
   check(s.wire.at(-1).status===201&&s.wire.at(-1).count===365&&s.wire.at(-1).points===365&&s.wire.at(-1).source==='USER_IMPORTED','365-point '+format+' actual save201 and preserved count '+lang+' '+content);
  }
  await clearFile();let before=(await state()).posts;await setData(dataFor(366,content));await evaluate("document.getElementById('service-form').requestSubmit()");await ready();let s=await state();
  check(s.posts===before&&s.invalid==='true'&&s.message.includes('365'),'raw JSON366 blocked before POST '+lang+' '+content);
  await setData(dataFor(365,content));await evaluate(`document.getElementById('service-field-history').value=${JSON.stringify(JSON.stringify(history(366)))};document.getElementById('service-field-history').dispatchEvent(new Event('input',{bubbles:true}));document.getElementById('service-form').requestSubmit()`);await ready();s=await state();
  check(s.posts===before&&s.invalid==='true','profile field366 cannot bypass final collected-data cap '+lang+' '+content);
  const rejected=await evaluate(`(async()=>{const c=JSON.parse(document.getElementById('workspace-config').textContent),key=[...crypto.getRandomValues(new Uint8Array(16))].map(x=>x.toString(16).padStart(2,'0')).join('');const r=await window.__realFetch('/aivisiory/api/local-reports',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({project_id:c.project,csrf:c.csrf,report_kind:'service',service:'decline_detection',lang:c.lang,request_key:key,data:${JSON.stringify(dataFor(366,content))}})});return {status:r.status,error:(await r.json()).error};})()`);
  check(rejected.status===422&&rejected.error==='INVALID_HISTORY','independent server366 guard rejects JS bypass '+lang+' '+content);
 }
 await send('Page.navigate',{url:base+'/__history-fixture?component=cap&bad_limit=1&project_id='+ids.project+'&lang=en'});await until(()=>evaluate("document.readyState==='complete'&&!!document.getElementById('service-input-branch')"));
 await evaluate("window.__wire=[];window.fetch=()=>{window.__wire.push(1);throw Error('UNEXPECTED_POST')}");await setData(dataFor(365,false));await evaluate("document.getElementById('service-form').requestSubmit()");await ready();
 check(await evaluate("window.__wire.length===0&&document.getElementById('service-message').getAttribute('role')==='alert'"),'missing registered cap fails closed without dispatch');
 fixture.stdin.end('finish\n');check(await next()==='CLEAN_CAP_SAVES','sixteen explicit365 reports, old history immutable, no jobs/wallet');check(await fixtureDone===0,'fixture cleanup');
 result={status:'PASS',checks,locales:['en','ru','uk','ua'],branches:2,formats:['json','csv'],scope:'actual Chrome/PHP/HTTP/MySQL365-366 file and collected-input preflight;16explicit365 saves;8direct server422 bypass rejections;no response doubles/provider/payment;component fixture not full P05'};

}finally{
 if(browser&&browser.exitCode===null){const exited=new Promise(r=>browser.once('exit',r));if(ws&&ws.readyState===WebSocket.OPEN)ws.send(JSON.stringify({id:999999,method:'Browser.close'}));else browser.kill();const timer=setTimeout(()=>browser.kill(),5000);await exited;clearTimeout(timer);}if(ws)ws.close();
 if(!fixtureExited){fixture.stdin.end('abort\n');await Promise.race([fixtureDone,new Promise(r=>setTimeout(r,5000))]);if(!fixtureExited)fixture.kill();}
 lines.close();fs.rmSync(temp,{recursive:true,force:true,maxRetries:20,retryDelay:200});
}if(result)console.log(JSON.stringify(result));})().catch(e=>{console.error(e.message);process.exitCode=1;});
