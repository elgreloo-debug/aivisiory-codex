'use strict';
// Actual PHP session, disposable MySQL reports, production JS and production history API.
const {waitForChromePage}=require('./support/chrome_cdp_ready_20261122.cjs');
const fs=require('node:fs'),os=require('node:os'),path=require('node:path'),cp=require('node:child_process'),readline=require('node:readline'),assert=require('node:assert/strict');
const root=path.resolve(__dirname,'..'),temp=fs.mkdtempSync(path.join(os.tmpdir(),'aivisiory-auth-history-'));
const container=process.env.AIVISIORY_BROWSER_CONTAINER;
const args=container?['--host=unix:///var/run/docker.sock','exec','-i','-e','AIVISIORY_DISPOSABLE_DB=YES','-e','AIVISIORY_BROWSER_BIND=0.0.0.0',container,'php','tests/support/AuthenticatedHistoryFixture20261122.php']:['tests/support/AuthenticatedHistoryFixture20261122.php'];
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
 let seq=0;const pending=new Map();ws.onmessage=e=>{const m=JSON.parse(e.data);if(m.method==='Runtime.exceptionThrown')console.error(m.params.exceptionDetails.exception?.description||m.params.exceptionDetails.text);if(m.id&&pending.has(m.id)){const h=pending.get(m.id);pending.delete(m.id);m.error?h.reject(Error(m.error.message)):h.resolve(m.result);}};
 const send=(method,params={})=>new Promise((resolve,reject)=>{const id=++seq;pending.set(id,{resolve,reject});ws.send(JSON.stringify({id,method,params}));});
 const evaluate=async(expression)=>{const r=await send('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});if(r.exceptionDetails)throw Error('Browser evaluation failed');return r.result.value;};
 await send('Runtime.enable');await send('Network.enable');await send('Network.setCookie',{name:'PHPSESSID',value:ids.sid,url:base,httpOnly:true,sameSite:'Lax'});
 const api=base+'/aivisiory/api/local-reports?report_kind=service&project_id='+ids.project;
 check((await fetch(api)).status===401,'anonymous API denied');
 for(const lang of ['en','ru','uk','ua']){
  const navigation=await send('Page.navigate',{url:base+'/__history-fixture?project_id='+ids.project+'&lang='+lang});if(navigation.errorText)throw Error('Navigation '+navigation.errorText);
  await until(()=>evaluate("document.readyState==='complete'&&document.querySelectorAll('#service-report-list [data-row] button').length===40"));
  check(await evaluate("document.querySelectorAll('#service-report-list [data-row]').length===20"),'server first page '+lang);
  check(await evaluate(`(()=>{const button=document.querySelector('#service-pages button[data-append]');
   const icon=button.querySelector('[aria-hidden="true"]');if(!icon)return false;
   icon.click();return button.disabled&&button.getAttribute('aria-busy')==='true';})()`),'append icon and loading state '+lang);
  await until(()=>evaluate("document.querySelectorAll('#service-report-list [data-row]').length===21"));
  const state=await evaluate(`(()=>{const rows=[...document.querySelectorAll('#service-report-list [data-row]')];return rows.map(r=>({id:Number(r.dataset.row),service:r.dataset.service,buttons:r.querySelectorAll('button').length}));})()`);
  check(state.every(r=>r.service==='decline_detection'&&r.buttons===2),'Fetch rows carry ID and bound controls '+lang);
  check(new Set(state.map(r=>r.id)).size===21&&!state.some(r=>r.id===ids.foreign),'no duplicate or other-user rows '+lang);
  check(state[state.length-1].id===ids.ids[0],'stable descending page boundary '+lang);
  await evaluate("(()=>{const r=document.querySelector('#service-report-list [data-row]:last-child');r.querySelector('button').click();r.querySelectorAll('button')[1].click();})()");
  check(await evaluate(`(()=>{const f=document.getElementById('dataset-comparison-form');return f.elements.namedItem('compare_baseline').value==='${ids.ids[0]}'&&f.elements.namedItem('compare_current').value==='${ids.ids[0]}'&&f.elements.namedItem('group_by').value==='__metrics';})()`),'Fetch row selection '+lang);
  await evaluate(`(()=>{const f=document.getElementById('dataset-comparison-form');f.elements.namedItem('compare_current').value='${ids.ids[1]}';f.requestSubmit();})()`);
  await until(()=>evaluate("document.querySelector('#dataset-comparison-result h4')!==null&&!document.getElementById('dataset-comparison-pdf').hidden"));
  check(await evaluate("[...document.querySelectorAll('#dataset-comparison-result p')].some(p=>p.textContent.includes('[alerts]')&&p.textContent.includes('1 → 1'))"),'independent one-alert comparison oracle '+lang);
  check(await evaluate(`document.querySelector('#dataset-comparison-result h4').textContent.includes('${ids.ids[0]} → ${ids.ids[1]}')`),'compared selected saved IDs '+lang);
  await evaluate(`(()=>{const f=document.getElementById('dataset-comparison-form'),field=f.elements.namedItem('compare_current');field.value='${ids.foreign}';field.dispatchEvent(new Event('input',{bubbles:true}));})()`);
  check(await evaluate("document.getElementById('dataset-comparison-pdf').hidden&&document.getElementById('dataset-comparison-result').children.length===0"),'editing invalidates old result/export '+lang);
  await evaluate("document.getElementById('dataset-comparison-form').requestSubmit()");
  await until(()=>evaluate("!document.querySelector('#dataset-comparison-form input').disabled&&document.getElementById('dataset-comparison-message').textContent.length>0"));
  check(await evaluate("document.getElementById('dataset-comparison-pdf').hidden&&document.getElementById('dataset-comparison-result').children.length===0"),'foreign comparison leaves no stale result/export '+lang);
  check(await evaluate(`(async()=>{const r=await fetch('/aivisiory/api/local-reports?report_kind=service&project_id=${ids.project}&compare_baseline=${ids.ids[0]}&compare_current=${ids.foreign}&group_by=__metrics');const data=await r.json();return [403,404].includes(r.status)&&!Object.hasOwn(data,'comparison');})()`),'foreign comparison API explicitly denies without data '+lang);
  await evaluate(`(()=>{const f=document.getElementById('dataset-comparison-form');f.elements.namedItem('compare_current').value='${ids.ids[1]}';f.requestSubmit();})()`);
  await until(()=>evaluate("document.querySelector('#dataset-comparison-result h4')!==null&&!document.getElementById('dataset-comparison-pdf').hidden"));
  check(await evaluate("[...document.querySelectorAll('#dataset-comparison-result p')].some(p=>p.textContent.includes('[alerts]')&&p.textContent.includes('1 → 1'))"),'comparison recovers after denial '+lang);
  // Exercise replacement mode and server allowlisted sort, retaining comparison bindings.
  await evaluate("(()=>{const f=document.getElementById('service-filter');f.elements.namedItem('sort').value='oldest';f.requestSubmit();})()");
  await until(()=>evaluate(`Number(document.querySelector('#service-report-list [data-row]')?.dataset.row)===${ids.ids[0]}&&document.querySelectorAll('#service-report-list [data-row]').length===20`));
  check(await evaluate("document.querySelectorAll('#service-report-list [data-row] button').length===40"),'replacement controls '+lang);
  // Exercise live search, localized label matching and filter changes without submitting.
  await evaluate(`(()=>{const q=document.querySelector('#service-filter [name=q]');
   q.value='not-found';q.dispatchEvent(new Event('input',{bubbles:true}));
   q.value='#${ids.ids[20]}';q.dispatchEvent(new Event('input',{bubbles:true}));})()`);
  await until(()=>evaluate(`document.querySelectorAll('#service-report-list [data-row]').length===1&&
   Number(document.querySelector('#service-report-list [data-row]')?.dataset.row)===${ids.ids[20]}`));
  check(await evaluate("!document.querySelector('#service-pages [data-append]')"),'single live result '+lang);
  await evaluate(`(()=>{const q=document.querySelector('#service-filter [name=q]');
   const cfg=JSON.parse(document.getElementById('workspace-config').textContent);
   q.value=cfg.service_catalog.decline_detection['title_${lang==='ua'?'uk':lang}'].toUpperCase();
   q.dispatchEvent(new Event('input',{bubbles:true}));})()`);
  await until(()=>evaluate("document.querySelectorAll('#service-report-list [data-row]').length===20"));
  await evaluate("(()=>{const s=document.querySelector('#service-filter [name=sort]');s.value='newest';s.dispatchEvent(new Event('change',{bubbles:true}));})()");
  await until(()=>evaluate(`Number(document.querySelector('#service-report-list [data-row]')?.dataset.row)===${ids.ids[20]}`));
  check(await evaluate(`(async()=>{const historyUrl='/aivisiory/api/local-reports?report_kind=service&project_id=${ids.project}&lang=${lang}';
   for(const sort of ['id_asc','id_desc','service_asc','service_desc','state_asc','state_desc','most_issues','fewest_issues']){
    const r=await fetch(historyUrl+'&sort='+sort+'&snapshot=${ids.ids[19]}');
    if(!r.ok)return false;
    const data=await r.json();
    if(data.total!==20||data.items.length!==20||data.snapshot!==${ids.ids[19]}||
      data.items.some(row=>Number(row.id)>${ids.ids[19]}))return false;
   }
   return (await fetch(historyUrl+'&snapshot=-1')).status===422;
  })()`),'bounded sorted history and invalid snapshot '+lang);
  check(await evaluate(`(async()=>{const r=await fetch('/aivisiory/api/local-reports?report_kind=service&project_id=${ids.project}&report_id=${ids.foreign}');return r.status===404||r.status===403;})()`),'other-user report denied '+lang);
 }
 fixture.stdin.write('revoke\n');check(await next()==='REVOKED','membership revoked');
 check(await evaluate(`(async()=>{const r=await fetch('/aivisiory/api/local-reports?report_kind=service&project_id=${ids.project}');return r.status===403;})()`),'revoked membership denied');
 await evaluate("document.getElementById('dataset-comparison-form').requestSubmit()");
 await until(()=>evaluate("!document.querySelector('#dataset-comparison-form input').disabled&&document.getElementById('dataset-comparison-message').textContent.length>0"));
 check(await evaluate("document.getElementById('dataset-comparison-pdf').hidden&&document.getElementById('dataset-comparison-result').children.length===0"),'revoked comparison clears stale result/export');
 fixture.stdin.write('finish\n');fixture.stdin.end();check(await next()==='CLEAN_READONLY','stored report JSON unchanged');check(await fixtureDone===0,'fixture cleanup complete');
 result={status:'PASS',checks,locales:['en','ru','uk','ua'],scope:'authenticated real HTTP/Fetch/MySQL history append, replacement/sort, comparison numeric result, denial/recovery, stale result/export invalidation, user isolation and membership revocation; fixture page, not full workspace acceptance'};
}finally{
 if(browser&&browser.exitCode===null){const exited=new Promise(r=>browser.once('exit',r));if(ws&&ws.readyState===WebSocket.OPEN)ws.send(JSON.stringify({id:999999,method:'Browser.close'}));else browser.kill();const timer=setTimeout(()=>browser.kill(),5000);await exited;clearTimeout(timer);}if(ws)ws.close();
 if(!fixtureExited){fixture.stdin.end('finish\n');await Promise.race([fixtureDone,new Promise(r=>setTimeout(r,5000))]);if(!fixtureExited)fixture.kill();}
 lines.close();fs.rmSync(temp,{recursive:true,force:true,maxRetries:20,retryDelay:200});
}if(result)console.log(JSON.stringify(result));})().catch(e=>{console.error(e.message);process.exitCode=1;});
