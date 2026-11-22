'use strict';
// Actual PHP session, disposable MySQL reports, production JS and production history API.
const fs=require('node:fs'),os=require('node:os'),path=require('node:path'),cp=require('node:child_process'),readline=require('node:readline'),assert=require('node:assert/strict');
const root=path.resolve(__dirname,'..'),temp=fs.mkdtempSync(path.join(os.tmpdir(),'aivisiory-prepare-race-'));
const container=process.env.AIVISIORY_BROWSER_CONTAINER;
const args=container?['--host=unix:///var/run/docker.sock','exec','-i','-e','AIVISIORY_DISPOSABLE_DB=YES','-e','AIVISIORY_BROWSER_BIND=0.0.0.0',container,'php','tests/support/AuthenticatedHistoryFixture20261122.php','--method-preparation']:['tests/support/AuthenticatedHistoryFixture20261122.php','--method-preparation'];
const fixture=cp.spawn(container?'docker':'php',args,{cwd:root,stdio:['pipe','pipe','inherit']});
const lines=readline.createInterface({input:fixture.stdout}),queue=[],waiting=[];lines.on('line',line=>{if(waiting.length)waiting.shift()(line);else queue.push(line);});
let fixtureExited=false;const fixtureDone=new Promise(r=>fixture.once('exit',code=>{fixtureExited=true;r(code);}));
const next=()=>Promise.race([queue.length?Promise.resolve(queue.shift()):new Promise(r=>waiting.push(r)),new Promise((_,j)=>{const timer=setTimeout(()=>j(Error('Fixture output timeout')),20000);timer.unref();})]);
const until=async(fn)=>{const end=Date.now()+20000;while(Date.now()<end){if(await fn())return;await new Promise(r=>setTimeout(r,60));}throw Error('Browser wait timeout');};
let browser,ws,result;let checks=0;function check(ok,label){assert.ok(ok,label);checks++;}
(async()=>{try{
 const ids=JSON.parse(await next());const host=process.env.AIVISIORY_BROWSER_HOST||'127.0.0.1',base='http://'+host+':'+ids.port;
 browser=cp.spawn(process.env.CHROME_BIN||'/usr/bin/chromium',['--no-proxy-server','--headless=new','--no-sandbox','--disable-dev-shm-usage','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+path.join(temp,'profile'),'about:blank'],{stdio:'ignore'});
 const portFile=path.join(temp,'profile','DevToolsActivePort');await until(()=>fs.existsSync(portFile));const port=fs.readFileSync(portFile,'utf8').split('\n')[0];const targets=await(await fetch('http://127.0.0.1:'+port+'/json/list')).json();
 ws=new WebSocket(targets.find(x=>x.type==='page').webSocketDebuggerUrl);await new Promise((r,j)=>{ws.onopen=r;ws.onerror=j;});
 let seq=0;const pending=new Map(),held=[];ws.onmessage=e=>{const m=JSON.parse(e.data);if(m.method==='Fetch.requestPaused')held.push(m.params);if(m.method==='Runtime.exceptionThrown')console.error(m.params.exceptionDetails.exception?.description||m.params.exceptionDetails.text);if(m.id&&pending.has(m.id)){const h=pending.get(m.id);pending.delete(m.id);m.error?h.reject(Error(m.error.message)):h.resolve(m.result);}};
 const send=(method,params={})=>new Promise((resolve,reject)=>{const id=++seq;pending.set(id,{resolve,reject});ws.send(JSON.stringify({id,method,params}));});
 const evaluate=async(expression)=>{const r=await send('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});if(r.exceptionDetails)throw Error('Browser evaluation failed');return r.result.value;};
 await send('Runtime.enable');await send('Network.enable');await send('Network.setCookie',{name:'PHPSESSID',value:ids.sid,url:base,httpOnly:true,sameSite:'Lax'});

 assert.deepEqual(Object.keys(ids.profiles),['en','ru','uk','ua'],'required method fixture profiles');
 const guidance={en:'This report uses an earlier calculation method. Run a new analysis before preparing a job. The saved report is unchanged.',ru:'В отчёте использована предыдущая методика расчёта. Выполните новый анализ перед подготовкой задания. Сохранённый отчёт не изменён.',uk:'У звіті використано попередню методику розрахунку. Виконайте новий аналіз перед підготовкою завдання. Збережений звіт не змінено.',ua:'У звіті використано попередню методику розрахунку. Виконайте новий аналіз перед підготовкою завдання. Збережений звіт не змінено.'};
 for(const [lang,profile] of Object.entries(ids.profiles)){
  await send('Page.navigate',{url:base+'/__history-fixture?component=billing&project_id='+ids.project+'&lang='+lang});
  await until(()=>evaluate("document.readyState==='complete'&&!!document.getElementById('billing-prepare')"));
  await evaluate(`(()=>{window.__wire=[];window.__watch=[];window.__forbidden=[];document.addEventListener('workbench-job-watch',e=>window.__watch.push(e.detail.job_id));const original=window.fetch;window.fetch=async(url,options)=>{const p=JSON.parse(options?.body||'{}');if(String(url)!=='/aivisiory/api/offline-jobs'||p.action!=='from_report'){window.__forbidden.push(String(url));throw Error('UNEXPECTED_API_DISPATCH');}const r=await original(url,options),data=await r.clone().json();window.__wire.push({report:p.report_id,status:r.status,error:data.error,job:data.job?.job_id,charged:data.charged_cents});return r;};})()`);
  const select=async kind=>evaluate('document.dispatchEvent(new CustomEvent("workbench-saved",{detail:'+JSON.stringify({report_id:profile[kind],data:ids.input,lang})+'}))');
  const click=async()=>evaluate("document.getElementById('billing-prepare').click()");
  const settle=async count=>until(()=>evaluate(`window.__wire.length===${count}&&!document.getElementById('billing-prepare').disabled`));
  const state=async()=>evaluate("({hidden:document.getElementById('billing-prepare').hidden,job:document.getElementById('billing-job-id').value,message:document.getElementById('billing-status').textContent,watch:window.__watch.length,calls:window.__wire.length,wire:window.__wire,forbidden:window.__forbidden.length})");
  await select('legacy');await click();await settle(1);let current=await state();
  check(current.wire[0].status===409&&current.wire[0].error==='REPORT_METHOD_CHANGED'&&current.message===guidance[lang]&&current.hidden,'real method response localized '+lang);
  check(current.watch===0&&current.forbidden===0&&current.calls===1,'no automatic method retry/billing dispatch '+lang);
  await select('current');await click();await settle(2);current=await state();
  check(current.job==='report-'+profile.current&&current.wire[1].status===200&&current.wire[1].charged===0,'fresh report prepares through real API '+lang);
  let count=2;
  const hold=async(kind,status)=>{held.length=0;await send('Fetch.enable',{patterns:[{urlPattern:'*/aivisiory/api/offline-jobs',requestStage:'Response'}]});await select(kind);await click();await until(()=>held.length===1);check(held[0].responseStatusCode===status,'held real HTTP response '+status+' '+lang);return held[0].requestId;};
  const release=async request=>{await send('Fetch.continueRequest',{requestId:request});await send('Fetch.disable');await settle(++count);};
  // Real legacy error has completed server-side, but must not invalidate the newer saved report.
  let request=await hold('legacy',409);await select('replacement');let before=await state();await release(request);current=await state();
  check(!current.hidden&&current.job===''&&current.message===''&&current.watch===before.watch,'stale error preserves newer report selection '+lang);
  await click();await settle(++count);current=await state();check(current.job==='report-'+profile.replacement&&current.wire.at(-1).report===profile.replacement,'new selection recovers after stale error '+lang);
  // A legitimate old preparation may remain in the backend; its response must not bind the new selection.
  request=await hold('current',200);await select('replacement');before=await state();await release(request);current=await state();
  check(!current.hidden&&current.job===''&&current.message===''&&current.watch===before.watch,'stale success cannot bind old job '+lang);
  await click();await settle(++count);current=await state();check(current.job==='report-'+profile.replacement,'explicit new preparation remains available '+lang);
  request=await hold('current',200);await evaluate(`document.getElementById('billing-job-id').value='report-${profile.replacement}';document.getElementById('billing-job-id').dispatchEvent(new Event('input',{bubbles:true}))`);before=await state();await release(request);current=await state();
  check(current.job==='report-'+profile.replacement&&current.message===''&&current.watch===before.watch,'manual job selection not overwritten '+lang);
  request=await hold('current',200);await evaluate('document.dispatchEvent(new CustomEvent("workbench-job-watch",{detail:{job_id:'+JSON.stringify('report-'+profile.replacement)+'}}))');before=await state();await release(request);current=await state();
  check(current.job===before.job&&current.message===before.message&&current.watch===before.watch,'history selection not overwritten '+lang);
  check(current.forbidden===0&&current.calls===count&&current.wire.every(r=>r.status===409||r.status===200),'no added retry or quote/confirm request '+lang);
  fixture.stdin.write('clear-method-jobs\n');check(await next()==='CLEAN_JOBS 2','only two current VALIDATED jobs, no billing links/wallet '+lang);
 }
 fixture.stdin.write('finish\n');fixture.stdin.end();check(await next()==='CLEAN_READONLY','old and new saved JSON unchanged');check(await fixtureDone===0,'fixture cleanup completed');
 result={status:'PASS',checks,locales:Object.keys(ids.profiles),scope:'real Chrome/PHP-session/HTTP/MySQL method guidance and delayed real-response selection races; no response doubles, no financial dispatch, fixture page rather than full workspace'};

}finally{
 if(browser&&browser.exitCode===null){const exited=new Promise(r=>browser.once('exit',r));if(ws&&ws.readyState===WebSocket.OPEN)ws.send(JSON.stringify({id:999999,method:'Browser.close'}));else browser.kill();const timer=setTimeout(()=>browser.kill(),5000);await exited;clearTimeout(timer);}if(ws)ws.close();
 if(!fixtureExited){fixture.stdin.end('finish\n');await Promise.race([fixtureDone,new Promise(r=>setTimeout(r,5000))]);if(!fixtureExited)fixture.kill();}
 lines.close();fs.rmSync(temp,{recursive:true,force:true,maxRetries:20,retryDelay:200});
}if(result)console.log(JSON.stringify(result));})().catch(e=>{console.error(e.message);process.exitCode=1;});
