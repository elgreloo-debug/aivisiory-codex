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
let browser,ws,result;const browserErrors=[];let checks=0;function check(ok,label){assert.ok(ok,label);checks++;}
(async()=>{try{
 const ids=JSON.parse(await next());const host=process.env.AIVISIORY_BROWSER_HOST||'127.0.0.1',base='http://'+host+':'+ids.port;
 browser=cp.spawn(process.env.CHROME_BIN||'/usr/bin/chromium',['--no-proxy-server','--headless=new','--no-sandbox','--disable-dev-shm-usage','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+path.join(temp,'profile'),'about:blank'],{stdio:['ignore','ignore','pipe']});
 ws=new WebSocket(await waitForChromePage(path.join(temp,'profile'),browser));await new Promise((r,j)=>{ws.onopen=r;ws.onerror=j;});
 let seq=0;const pending=new Map(),held=[],historyStatuses=[],heldHistory=[],historyRequests=[];let freezeHistory=false;ws.onmessage=e=>{const m=JSON.parse(e.data);if(m.method==='Fetch.requestPaused'){if(m.params.request.method==='POST')held.push(m.params);else{historyStatuses.push(m.params.responseStatusCode);historyRequests.push(m.params.request.url);if(freezeHistory)heldHistory.push(m.params);else send('Fetch.continueRequest',{requestId:m.params.requestId});}}if(m.method==='Runtime.exceptionThrown'){const error=m.params.exceptionDetails.exception?.description||m.params.exceptionDetails.text;browserErrors.push(error);console.error(error);}if(m.id&&pending.has(m.id)){const h=pending.get(m.id);pending.delete(m.id);m.error?h.reject(Error(m.error.message)):h.resolve(m.result);}};
 const send=(method,params={})=>new Promise((resolve,reject)=>{const id=++seq;pending.set(id,{resolve,reject});ws.send(JSON.stringify({id,method,params}));});
 const evaluate=async(expression)=>{const r=await send('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});if(r.exceptionDetails)throw Error('Browser evaluation failed');return r.result.value;};
 await send('Runtime.enable');await send('Network.enable');await send('Network.setCookie',{name:'PHPSESSID',value:ids.sid,url:base,httpOnly:true,sameSite:'Lax'});



 const context={page_url:'https://example.com/client-cap',metric:'clicks',unit:'count',timezone:'UTC',period:'day',complete:true,source:'USER_DECLARED'};
 const history=n=>Array.from({length:n},(_,i)=>({date:new Date(Date.UTC(2026,0,i+1)).toISOString().slice(0,10),value:i===n-1?80:100}));
 const property='Дані🙂.example';
 let genericQuality={complete:true,sampled:true};
 const dataFor=(n,content)=>({history:history(n),_source_context:{property,timezone:'UTC',filters:[],...(content?{complete:true,sampled:true}:genericQuality)},...(content?{content_context:context}:{})});
 const setData=async data=>evaluate(`document.getElementById('service-data').value=${JSON.stringify(JSON.stringify(data))};document.getElementById('service-data').dispatchEvent(new Event('input',{bubbles:true}))`);
 const ready=()=>until(()=>evaluate("!document.getElementById('service-run').disabled"));
 const putFile=async(n,format,content)=>{
  const data=dataFor(n,content),text='\uFEFF'+(format==='json'?JSON.stringify(data):'date,value\r\n'+data.history.map(p=>p.date+','+p.value).join('\r\n'));
  await evaluate(`(()=>{const transfer=new DataTransfer();transfer.items.add(new File([${JSON.stringify(text)}],'history.${format}',{type:${JSON.stringify(format==='json'?'application/json':'text/csv')}}));const field=document.getElementById('service-data-file');field.files=transfer.files;field.dispatchEvent(new Event('change',{bubbles:true}));})()`);await ready();
 };
 const putInvalidEncoding=async(format,content)=>{
  const data=dataFor(365,content);data._source_context.property='UTF8_PROBE';const source=format==='json'?JSON.stringify(data):'date,value\r\n2026-01-01,10UTF8_PROBE0';
  await evaluate(`(()=>{const source=${JSON.stringify(source)},i=source.indexOf('UTF8_PROBE'),encoder=new TextEncoder(),transfer=new DataTransfer();transfer.items.add(new File([encoder.encode(source.slice(0,i)),new Uint8Array([255]),encoder.encode(source.slice(i+'UTF8_PROBE'.length))],'encoding.${format}',{type:${JSON.stringify(format==='json'?'application/json':'text/csv')}}));const f=document.getElementById('service-data-file');f.files=transfer.files;f.dispatchEvent(new Event('change',{bubbles:true}));})()`);await ready();
 };
 const state=()=>evaluate("({posts:window.__wire.length,wire:window.__wire,valid:document.getElementById('service-data-file').validity.valid,message:document.getElementById('service-message').textContent,role:document.getElementById('service-message').getAttribute('role'),invalid:(document.getElementById('service-field-history')||document.getElementById('service-data')).getAttribute('aria-invalid')})");
 const clearFile=()=>evaluate("document.getElementById('service-data-file').value='';document.getElementById('service-data-file').dispatchEvent(new Event('change',{bubbles:true}))");
 // Literal four-way generic truth table; content permits complete=true and tests sampled suppression.
 const qualityCases={en:{complete:true,sampled:true,suppressed:true,reasons:['DECLARED_SAMPLED']},ru:{complete:false,sampled:false,suppressed:true,reasons:['DECLARED_INCOMPLETE']},uk:{complete:false,sampled:true,suppressed:true,reasons:['DECLARED_INCOMPLETE','DECLARED_SAMPLED']},ua:{complete:true,sampled:false,suppressed:false,reasons:[]}};
 for(const lang of ['en','ru','uk','ua'])for(const content of [false,true]){
  const quality=content?qualityCases.en:qualityCases[lang];genericQuality={complete:quality.complete,sampled:quality.sampled};
  await send('Page.navigate',{url:base+'/__history-fixture?component=cap&project_id='+ids.project+'&lang='+lang});await until(()=>evaluate("document.readyState==='complete'&&!!document.getElementById('service-input-branch')"));
  await evaluate(`document.getElementById('service-input-branch').value=${JSON.stringify(content?'1':'0')};document.getElementById('service-input-branch').dispatchEvent(new Event('change',{bubbles:true}));window.__wire=[];window.__realFetch=window.fetch.bind(window);window.fetch=async(url,options)=>{let entry;if(options?.method==='POST'){const body=JSON.parse(options.body);if(url!=='/aivisiory/api/local-reports')throw Error('UNEXPECTED_POST');entry={url,count:body.data?.history?.length,status:null};window.__wire.push(entry);}const response=await window.__realFetch(url,options);if(entry){const reply=await response.clone().json();entry.status=response.status;entry.points=reply.saved?.result?.metrics?.points_checked;entry.source=reply.saved?.result?.source;entry.alerts=reply.saved?.result?.metrics?.alerts;entry.advice=reply.saved?.result?.recommendations?.length;entry.quality=reply.saved?.result?.detail?.data_quality;entry.property=reply.saved?.result?.metric_provenance?.points_checked?.sample_scope?.source_context?.property;}return response;}`);
  if(!content){
   await setData(dataFor(365,false));const editor=await evaluate("document.getElementById('service-data').value"),before=(await state()).posts;
   await putFile(365,'json',true);
   check(await evaluate("!document.getElementById('service-data-file').validity.valid&&document.getElementById('service-message').textContent===JSON.parse(document.getElementById('workspace-config').textContent).service_errors.input_branch_mismatch"),'content JSON cannot silently downgrade to generic '+lang);
   check(await evaluate("document.getElementById('service-data').value")==editor&&(await state()).posts===before,'branch mismatch preserves editor and never posts '+lang);
   await clearFile();await setData(dataFor(365,true));await evaluate("document.getElementById('service-form').requestSubmit()");await ready();
   check((await state()).posts===before&&await evaluate("document.getElementById('service-message').textContent===JSON.parse(document.getElementById('workspace-config').textContent).service_errors.input_branch_mismatch"),'raw content JSON cannot bypass selected branch guard '+lang);
   await evaluate("document.getElementById('service-input-branch').value='1';document.getElementById('service-input-branch').dispatchEvent(new Event('change',{bubbles:true}))");await putFile(365,'json',true);
   check(await evaluate("document.getElementById('service-data-file').validity.valid&&JSON.parse(document.getElementById('service-data').value).content_context.page_url==='https://example.com/client-cap'")&&(await state()).posts===before,'explicit content selection accepts intact context without auto analysis '+lang);
   await evaluate("document.getElementById('service-input-branch').value='0';document.getElementById('service-input-branch').dispatchEvent(new Event('change',{bubbles:true}))");await clearFile();
  }
  if(content){
   for(const kind of ['null','missing']){
    await setData(dataFor(365,true));const changed=dataFor(365,true);if(kind==='null')changed.content_context=null;else delete changed.content_context;
    const before=(await state()).posts;await setData(changed);
    check(await evaluate("document.getElementById('service-content-page_url').value===''&&document.getElementById('service-content-metric').value===''&&document.getElementById('service-content-timezone').value===''&&!document.getElementById('service-content-complete').checked"),'removed or null imported context clears visible controls '+lang+' '+kind);
    await evaluate("document.getElementById('service-form').requestSubmit()");await ready();check((await state()).posts===before,'missing context cannot submit stale visible values '+lang+' '+kind);
   }
   await setData(dataFor(365,true));await evaluate("document.getElementById('service-content-page_url').value='https://example.com/manual-context';document.getElementById('service-content-page_url').dispatchEvent(new Event('input',{bubbles:true}))");const edited=dataFor(365,true);delete edited.content_context;await setData(edited);
   check(await evaluate("document.getElementById('service-content-page_url').value==='https://example.com/manual-context'&&JSON.parse(document.getElementById('service-field-content_context').value).page_url==='https://example.com/manual-context'"),'explicit manual context survives history-only edits '+lang);
   await setData(dataFor(365,true));check(await evaluate("document.getElementById('service-content-page_url').value==='https://example.com/client-cap'&&document.getElementById('service-content-complete').checked"),'new valid context restores controls '+lang);
  }
  await setData(dataFor(365,content));
  for(const format of ['json','csv']){
   const before=await state(),editor=await evaluate("document.getElementById('service-data').value");await putInvalidEncoding(format,content);let s=await state();
   check(!s.valid&&s.role==='alert'&&s.message.includes('UTF-8'),'malformed UTF-8 '+format+' rejected before normalization '+lang+' '+content);
   await evaluate("document.getElementById('service-form').requestSubmit()");await ready();s=await state();
   check(s.posts===before.posts&&await evaluate("document.getElementById('service-data').value")==editor,'malformed file never posts or replaces existing editor '+lang+' '+content);
  }
  if(lang==='en'&&!content){
   await evaluate("window.__originalArrayBuffer=File.prototype.arrayBuffer;File.prototype.arrayBuffer=function(){if(this.name==='slow.json')return new Promise(resolve=>{window.__releaseSlow=()=>resolve(new Uint8Array([255]).buffer)});return window.__originalArrayBuffer.call(this)};const t=new DataTransfer();t.items.add(new File(['{}'],'slow.json',{type:'application/json'}));document.getElementById('service-data-file').files=t.files;document.getElementById('service-data-file').dispatchEvent(new Event('change',{bubbles:true}))");
   await until(()=>evaluate("typeof window.__releaseSlow==='function'"));check(await evaluate("document.getElementById('service-run').disabled"),'pending byte read disables run');
   await putFile(365,'json',false);const editor=await evaluate("document.getElementById('service-data').value");await evaluate("(async()=>{window.__releaseSlow();await new Promise(r=>setTimeout(r,0));File.prototype.arrayBuffer=window.__originalArrayBuffer})()");
   check(await evaluate("document.getElementById('service-data-file').validity.valid&&document.getElementById('service-message').textContent===''")&&await evaluate("document.getElementById('service-data').value")==editor,'old malformed byte read cannot invalidate newer valid file');
  }
  for(const format of ['json','csv']){
   const before=(await state()).posts;await putFile(366,format,content);let s=await state();
   check(!s.valid&&s.role==='alert'&&s.message.includes('365'),'366-point '+format+' file is blocked with localized row limit '+lang+' '+content);
   await evaluate("document.getElementById('service-form').requestSubmit()");await new Promise(r=>setTimeout(r,100));check((await state()).posts===before,'oversized '+format+' never posts '+lang+' '+content);
   await putFile(365,format,content);s=await state();check(s.valid&&s.posts===before,'365-point '+format+' loads without auto analysis '+lang+' '+content);
   if(format==='json')check(await evaluate("JSON.parse(document.getElementById('service-data').value)._source_context.property")===property,'Unicode source context preserved in imported editor '+lang+' '+content);
   // CSV carries the series only. Replacing the JSON editor to add the
   // missing content context is an explicit manual edit, not a file import.
   const editedCsv=content&&format==='csv';
   if(editedCsv){
    assert.deepEqual(await evaluate("JSON.parse(document.getElementById('service-data').value).history"),history(365));
    await setData(dataFor(365,true));
    check(await evaluate("document.getElementById('service-data-file').files.length===0"),'edited CSV no longer claims a selected file '+lang);
   }
   await evaluate("document.getElementById('service-form').requestSubmit()");await until(async()=>{const x=await state();return x.posts===before+1&&x.wire.at(-1).status!==null;});await ready();s=await state();
   check(s.wire.at(-1).status===201&&s.wire.at(-1).count===365&&s.wire.at(-1).points===365&&s.wire.at(-1).source===(editedCsv?'USER_SUPPLIED_DATA':'USER_IMPORTED'),'365-point '+format+' actual save201 and preserved count '+lang+' '+content);
   check(s.wire.at(-1).alerts===1&&s.wire.at(-1).advice===((format==='json'||content)&&quality.suppressed?0:1),'quality truth table and context-free CSV retain literal advice count '+lang+' '+content+' '+format);
   if(format==='json')check(s.wire.at(-1).quality?.recommendations_suppressed===quality.suppressed&&s.wire.at(-1).quality?.declared_contexts?.dataset?.sampled===quality.sampled&&s.wire.at(-1).quality?.declared_contexts?.dataset?.complete===quality.complete&&JSON.stringify(s.wire.at(-1).quality?.reasons?.map(r=>r.code))===JSON.stringify(quality.reasons),'imported quality flags and exact reasons retained through actual save '+lang+' '+content);
   if(format==='json')check(s.wire.at(-1).property===property,'valid UTF-8 BOM and Unicode source property preserved through real save '+lang+' '+content);
  }
  await clearFile();let before=(await state()).posts;await setData(dataFor(366,content));await evaluate("document.getElementById('service-form').requestSubmit()");await ready();let s=await state();
  check(s.posts===before&&s.invalid==='true'&&s.message.includes('365'),'raw JSON366 blocked before POST '+lang+' '+content);
  await setData(dataFor(365,content));await evaluate(`document.getElementById('service-field-history').value=${JSON.stringify(JSON.stringify(history(366)))};document.getElementById('service-field-history').dispatchEvent(new Event('input',{bubbles:true}));document.getElementById('service-form').requestSubmit()`);await ready();s=await state();
  check(s.posts===before&&s.invalid==='true','profile field366 cannot bypass final collected-data cap '+lang+' '+content);
  const rejected=await evaluate(`(async()=>{const c=JSON.parse(document.getElementById('workspace-config').textContent),key=[...crypto.getRandomValues(new Uint8Array(16))].map(x=>x.toString(16).padStart(2,'0')).join('');const r=await window.__realFetch('/aivisiory/api/local-reports',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({project_id:c.project,csrf:c.csrf,report_kind:'service',service:'decline_detection',lang:c.lang,request_key:key,data:${JSON.stringify(dataFor(366,content))}})});return {status:r.status,error:(await r.json()).error};})()`);
  check(rejected.status===422&&rejected.error==='INVALID_HISTORY','independent server366 guard rejects JS bypass '+lang+' '+content);
  if(lang==='en'&&!content){
   const rejectedBytes=await evaluate(`(async()=>{const c=JSON.parse(document.getElementById('workspace-config').textContent),data=${JSON.stringify(dataFor(365,false))};data._source_context.property='UTF8_PROBE';const key=[...crypto.getRandomValues(new Uint8Array(16))].map(x=>x.toString(16).padStart(2,'0')).join(''),source=JSON.stringify({project_id:c.project,csrf:c.csrf,report_kind:'service',service:'decline_detection',lang:c.lang,request_key:key,data}),i=source.indexOf('UTF8_PROBE'),e=new TextEncoder(),a=e.encode(source.slice(0,i)),b=e.encode(source.slice(i+'UTF8_PROBE'.length)),bytes=new Uint8Array(a.length+1+b.length);bytes.set(a);bytes[a.length]=255;bytes.set(b,a.length+1);const r=await window.__realFetch('/aivisiory/api/local-reports',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:bytes});return {status:r.status,error:(await r.json()).error};})()`);
   check(rejectedBytes.status===422&&rejectedBytes.error==='INVALID_REQUEST','server independently rejects raw malformed UTF-8 JSON');
  }

 }
 await send('Page.navigate',{url:base+'/__history-fixture?component=cap&bad_limit=1&project_id='+ids.project+'&lang=en'});await until(()=>evaluate("document.readyState==='complete'&&!!document.getElementById('service-input-branch')"));
 await evaluate("window.__wire=[];window.fetch=()=>{window.__wire.push(1);throw Error('UNEXPECTED_POST')}");await setData(dataFor(365,false));await evaluate("document.getElementById('service-form').requestSubmit()");await ready();
 check(await evaluate("window.__wire.length===0&&document.getElementById('service-message').getAttribute('role')==='alert'"),'missing registered cap fails closed without dispatch');
 await evaluate("document.getElementById('service-select').add(new Option('GSC','gsc'));document.getElementById('service-select').value='gsc';document.getElementById('service-select').dispatchEvent(new Event('change',{bubbles:true}))");
 const query='пошук🙂',wrapper={provider:'google_gsc',period:{start:'2026-01-01',end:'2026-01-01'},request_context:{dimensions:['date','query','page']},response:{rows:[{keys:['2026-01-01',query,'https://example.com/'],clicks:1,impressions:10,position:1}]}};
 for(const [format,source] of [['json',JSON.stringify(wrapper)],['csv','date,query,url,clicks,impressions,position\r\n2026-01-01,'+query+',https://example.com/,1,10,1']]){
  await evaluate(`(()=>{const t=new DataTransfer();t.items.add(new File([${JSON.stringify('\uFEFF')}+${JSON.stringify(source)}],'gsc.${format}'));const f=document.getElementById('service-data-file');f.files=t.files;f.dispatchEvent(new Event('change',{bubbles:true}));})()`);await ready();
  check(await evaluate(`(()=>{const d=JSON.parse(document.getElementById('service-data').value);return document.getElementById('service-data-file').validity.valid&&(d.provider==='google_gsc'?d.response.rows[0].keys[1]:d.rows[0].query)===${JSON.stringify(query)}&&window.__wire.length===0;})()`),'valid non-decline Unicode/BOM '+format+' normalization remains available');
 }
 check(browserErrors.length===0,'no uncaught browser errors including null context replacement');
 fixture.stdin.end('finish\n');check(await next()==='CLEAN_CAP_SAVES','sixteen explicit365 reports, old history immutable, no jobs/wallet');check(await fixtureDone===0,'fixture cleanup');
 result={status:'PASS',checks,locales:['en','ru','uk','ua'],branches:2,formats:['json','csv'],scope:'actual Chrome/PHP/HTTP/MySQL365-366 plus strict UTF-8/BOM/Unicode source and declared-quality integrity;content context reset/manual retention;16explicit365 saves,8row-cap and1raw-UTF8 server422 controls;controlled stale File.arrayBuffer read;no API response doubles/provider/payment;component fixture not full P05'};

}finally{
 if(browser&&browser.exitCode===null){const exited=new Promise(r=>browser.once('exit',r));if(ws&&ws.readyState===WebSocket.OPEN)ws.send(JSON.stringify({id:999999,method:'Browser.close'}));else browser.kill();const timer=setTimeout(()=>browser.kill(),5000);await exited;clearTimeout(timer);}if(ws)ws.close();
 if(!fixtureExited){fixture.stdin.end('abort\n');await Promise.race([fixtureDone,new Promise(r=>setTimeout(r,5000))]);if(!fixtureExited)fixture.kill();}
 lines.close();fs.rmSync(temp,{recursive:true,force:true,maxRetries:20,retryDelay:200});
}if(result)console.log(JSON.stringify(result));})().catch(e=>{console.error(e.message);process.exitCode=1;});
