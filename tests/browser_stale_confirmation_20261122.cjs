'use strict';
// Production UI/history in real Chrome. Financial/history responses are doubles; no payment API is called.
const fs=require('node:fs'),path=require('node:path'),os=require('node:os'),cp=require('node:child_process'),http=require('node:http'),assert=require('node:assert/strict');
const {waitForChromePage}=require('./support/chrome_cdp_ready_20261122.cjs');
const script=fs.readFileSync(process.env.BILLING_SCRIPT||path.join(__dirname,'../public/assets/js/offline-billing.js'),'utf8'),history=fs.readFileSync(path.join(__dirname,'../public/assets/js/job-history.js'),'utf8');
const temp=fs.mkdtempSync(path.join(os.tmpdir(),'aivisiory-confirm-race-'));let html='',checks=0;
const server=http.createServer((req,res)=>{res.setHeader('Content-Type','text/html; charset=UTF-8');res.end(html);});
const errors={en:'Request failed. Check the job and try again.',ru:'Запрос не выполнен. Проверьте задание и повторите.',uk:'Запит не виконано. Перевірте завдання та повторіть.',ua:'Запит не виконано. Перевірте завдання та повторіть.'};
const notices={en:'Check the confirmation outcome for job-A in history. Your current selection is unchanged.',ru:'Проверьте результат подтверждения job-A в истории. Текущий выбор сохранён.',uk:'Перевірте результат підтвердження job-A в історії. Поточний вибір збережено.',ua:'Перевірте результат підтвердження job-A в історії. Поточний вибір збережено.'};
const until=async(fn)=>{const end=Date.now()+15000;while(Date.now()<end){if(await fn())return;await new Promise(r=>setTimeout(r,40));}throw Error('Confirmation UI timeout');};
function check(ok,label){assert.ok(ok,label);checks++;}
(async()=>{try{await new Promise(r=>server.listen(0,'127.0.0.1',r));for(const [lang,genericError] of Object.entries(errors)){
 const profile=path.join(temp,lang),browser=cp.spawn(process.env.CHROME_BIN||'/usr/bin/chromium',['--headless=new','--no-sandbox','--no-proxy-server','--disable-dev-shm-usage','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{stdio:['ignore','ignore','pipe']});let ws;
 try{
  ws=new WebSocket(await waitForChromePage(profile,browser));await new Promise((r,j)=>{ws.onopen=r;ws.onerror=j;});let seq=0;const pending=new Map();ws.onmessage=e=>{const m=JSON.parse(e.data);if(m.id&&pending.has(m.id)){const h=pending.get(m.id);pending.delete(m.id);m.error?h.reject(Error(m.error.message)):h.resolve(m.result);}};
  const send=(method,params={})=>new Promise((resolve,reject)=>{const id=++seq;pending.set(id,{resolve,reject});ws.send(JSON.stringify({id,method,params}));});
  const evaluate=async(expression)=>{const r=await send('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});if(r.exceptionDetails)throw Error('Confirmation evaluation failed');return r.result.value;};
  html='<!doctype html><meta charset="utf-8"><form id="offline-billing-form"><input id="billing-job-id"><div id="billing-quote-details" hidden><span id="billing-price"></span><input type="checkbox" id="billing-consent"><button id="billing-confirm-button" type="button" disabled>Confirm</button></div><button id="billing-quote-button">Quote</button></form><p id="billing-status"></p><div id="offline-job-lookup"><input id="offline-job-id"></div><script id="workspace-config" type="application/json">'+JSON.stringify({project:7,identity_user:11,csrf:'ui-only-no-server',lang,mock_enabled:false})+'</script><script>window.__calls=[];window.__pending=[];window.__watch=[];window.__background=[];window.__reads=0;document.addEventListener("workbench-job-watch",e=>window.__watch.push(e.detail.job_id));document.addEventListener("workbench-job-background-change",e=>window.__background.push(e.detail.job_id));window.fetch=(url,options)=>{if(String(url).includes("offline-jobs?")){window.__reads++;if(window.__holdHistory)return new Promise(resolve=>window.__holdHistory.push({url:String(url),resolve}));return Promise.resolve(new Response(JSON.stringify({items:[{job_id:"job-A",status:"VALIDATED",billing_status:"NOT_BILLABLE",refunded_cents:0}],page:1,pages:1,total:1}),{status:200}));}const p=JSON.parse(options.body);window.__calls.push({url,job:p.job_id,action:p.action,token:p.confirmation_token});if(p.action==="quote")return Promise.resolve(new Response(JSON.stringify({quote:{client_price_cents:1000},confirmation_token:"fixture-token-A",expires_at:Math.floor(Date.now()/1000)+3600}),{status:200}));return new Promise((resolve,reject)=>window.__pending.push({resolve,reject}));};</script><script>'+script+'</script><script>'+history+'</script>';
  await send('Page.navigate',{url:'http://127.0.0.1:'+server.address().port+'/?lang='+lang});await until(()=>evaluate("document.readyState==='complete'&&!!document.getElementById('billing-prepare')&&window.__reads>=1"));
  const select=async job=>evaluate(`document.getElementById('billing-job-id').value=${JSON.stringify(job)};document.getElementById('billing-job-id').dispatchEvent(new Event('input',{bubbles:true}))`);
  const begin=async()=>{await select('job-A');await evaluate("document.getElementById('offline-billing-form').requestSubmit()");await until(()=>evaluate("!document.getElementById('billing-quote-details').hidden"));await evaluate("document.getElementById('billing-consent').checked=true;document.getElementById('billing-consent').dispatchEvent(new Event('change'));document.getElementById('billing-confirm-button').click()");await until(()=>evaluate("window.__pending.length===1"));};
  const state=async()=>evaluate("({job:document.getElementById('billing-job-id').value,message:document.getElementById('billing-status').textContent,notice:document.getElementById('billing-background-status')?.textContent||'',role:document.getElementById('billing-background-status')?.getAttribute('role'),background:window.__background.length,watch:window.__watch.length,reads:window.__reads,hidden:document.getElementById('billing-quote-details').hidden,consent:document.getElementById('billing-consent').checked,confirm:document.getElementById('billing-confirm-button').disabled,calls:window.__calls})");
  const release=async failure=>evaluate(failure?"window.__pending.shift().reject(Error('fixture network uncertainty'))":"window.__pending.shift().resolve(new Response(JSON.stringify({reservation:{state:'RESERVED'}}),{status:200}))");
  // The explicitly authorized old operation may have completed: keep it discoverable without selecting it.
  await begin();await select('job-B');let before=await state();await release(false);await until(async()=>{const s=await state();return s.message!==before.message||s.background>before.background;});let s=await state();
  check(s.job==='job-B'&&s.message===before.message&&s.watch===before.watch,'late confirmation success does not mark or watch new job '+lang);
  check(s.notice===notices[lang]&&s.role==='status'&&s.background===before.background+1,'old confirmation outcome remains visible/accessibly announced '+lang);
  check(s.calls.at(-1).job==='job-A'&&s.calls.at(-1).token==='fixture-token-A','original confirmed job/token retained '+lang);
  await until(async()=>{const t=await state();return t.reads>before.reads;});check((await state()).job==='job-B','passive history refresh preserves selection '+lang);
  await begin();await select('job-B');before=await state();await release(true);await until(async()=>{const t=await state();return t.message!==before.message||t.background>before.background;});s=await state();
  check(s.job==='job-B'&&s.message===before.message&&s.watch===before.watch&&s.notice===notices[lang],'uncertain old result does not claim failed/refunded/new-job reservation '+lang);
  check(s.hidden&&!s.consent&&s.confirm,'stale confirmation does not restore consent '+lang);
  await begin();before=await state();await release(true);await until(()=>evaluate("document.getElementById('billing-status').textContent==="+JSON.stringify(genericError)));s=await state();
  check(s.watch===before.watch+1&&s.background===before.background,'current failure keeps existing visible/status behavior '+lang);
  await begin();before=await state();await release(false);await until(async()=>{const t=await state();return t.watch>before.watch;});s=await state();
  check(s.job==='job-A'&&s.background===before.background,'current success keeps existing watch behavior '+lang);
  await begin();await evaluate('document.dispatchEvent(new CustomEvent("workbench-saved",{detail:{report_id:88,data:{history:[]},lang:'+JSON.stringify(lang)+'}}))');before=await state();await release(false);await until(async()=>{const t=await state();return t.background>before.background;});s=await state();
  check(s.job===''&&s.message===before.message&&s.watch===before.watch&&s.confirm&&!s.consent,'new saved report is not overwritten by old confirmation '+lang);
  await begin();await evaluate("document.dispatchEvent(new CustomEvent('workbench-job-watch',{detail:{job_id:'job-B'}}))");before=await state();await release(false);await until(async()=>{const t=await state();return t.background>before.background;});s=await state();
  check(s.job==='job-B'&&s.message===before.message&&s.watch===before.watch,'explicit history selection remains authoritative '+lang);
  await begin();await select('job-B');await select('job-A');before=await state();await release(false);await until(async()=>{const t=await state();return t.background>before.background;});s=await state();
  check(s.job==='job-A'&&s.message===before.message&&s.watch===before.watch,'selection generation protects A-B-A context change '+lang);
  check(s.calls.length===14&&s.calls.filter(c=>c.action==='confirm').length===7&&s.calls.every(c=>c.url==='/aivisiory/api/job-billing'&&['quote','confirm'].includes(c.action)),'only explicit fixture confirmations, no auto retry/cancel/refund '+lang);
  const cancelBegin=async()=>{await select('job-A');await evaluate("document.getElementById('billing-cancel').click()");await until(()=>evaluate("window.__pending.length===1"));};
  const cancelRelease=async failure=>evaluate(failure?"window.__pending.shift().reject(Error('fixture cancellation uncertainty'))":"window.__pending.shift().resolve(new Response(JSON.stringify({job:{job_id:'job-A',status:'REJECTED'}}),{status:200}))");
  for(const failure of [false,true]){
   await cancelBegin();await select('job-B');before=await state();await cancelRelease(failure);await until(async()=>{const t=await state();return t.message!==before.message||t.background>before.background;});s=await state();
   check(s.job==='job-B'&&s.message===before.message&&s.watch===before.watch,'late cancellation preserves new job for success/error '+lang+' '+failure);
   check(s.notice===({en:'Check the cancellation outcome for job-A in history. Your current selection is unchanged.',ru:'Проверьте результат отмены job-A в истории. Текущий выбор сохранён.',uk:'Перевірте результат скасування job-A в історії. Поточний вибір збережено.',ua:'Перевірте результат скасування job-A в історії. Поточний вибір збережено.'})[lang]&&s.role==='status','neutral cancellation outcome notice '+lang+' '+failure);
   await until(async()=>{const t=await state();return t.reads>before.reads;});check((await state()).job==='job-B','cancellation refresh does not select old job '+lang+' '+failure);
  }
  for(const failure of [false,true]){
   await cancelBegin();before=await state();await cancelRelease(failure);await until(async()=>{const t=await state();return t.watch>before.watch;});s=await state();
   check(s.job==='job-A'&&s.message===(failure?genericError:({en:'Cancelled',ru:'Отменено',uk:'Скасовано',ua:'Скасовано'})[lang])&&s.background===before.background,'current cancellation success/error remains visible '+lang+' '+failure);
  }
  for(const change of ["document.dispatchEvent(new CustomEvent('workbench-saved',{detail:{report_id:99}}))","document.dispatchEvent(new CustomEvent('workbench-job-watch',{detail:{job_id:'job-B'}}))"]){
   await cancelBegin();await evaluate(change);before=await state();await cancelRelease(false);await until(async()=>{const t=await state();return t.background>before.background;});s=await state();
   check(s.job===before.job&&s.message===before.message&&s.watch===before.watch&&s.hidden&&!s.consent,'saved report/history choice survives late cancellation '+lang);
  }
  await cancelBegin();await select('job-B');await select('job-A');before=await state();await cancelRelease(false);await until(async()=>{const t=await state();return t.background>before.background;});s=await state();
  check(s.message===before.message&&s.watch===before.watch,'A-B-A cancellation selection generation '+lang);
  check(s.calls.length===21&&s.calls.slice(14).every(c=>c.url==='/aivisiory/api/offline-jobs'&&c.action==='cancel'&&c.job==='job-A'),'only seven explicit fixture cancellations, no retries or refund requests '+lang);
  await evaluate("window.__holdHistory=[];document.querySelector('#job-history > button').click()");
  await until(()=>evaluate("window.__holdHistory.length===1"));
  await evaluate("(()=>{const filter=document.querySelector('#job-history select');filter.value='FAILED';filter.dispatchEvent(new Event('change'));})()");
  check(await evaluate("window.__holdHistory.length===2&&new URL(window.__holdHistory[1].url,location.href).searchParams.get('status')==='FAILED'"),'latest job filter starts during in-flight refresh '+lang);
  const historyReply=async(index,job,page,pages,status=200)=>evaluate(`window.__holdHistory[${index}].resolve(new Response(JSON.stringify({items:[{job_id:${JSON.stringify(job)},status:'FAILED'}],page:${page},pages:${pages},total:3}),{status:${status}}))`);
  await historyReply(1,'new-filter',1,3);
  await until(()=>evaluate("document.querySelector('#job-history-list').textContent.includes('new-filter')"));
  await historyReply(0,'stale-filter',1,1);
  await evaluate("new Promise(resolve=>setTimeout(resolve,50))");
  check(await evaluate("document.querySelector('#job-history-list').textContent.includes('new-filter')&&!document.querySelector('#job-history nav button:last-child').disabled"),'late old filter cannot overwrite result or pagination '+lang);
  await evaluate("document.querySelector('#job-history nav button:last-child').click()");
  check(await evaluate("new URL(window.__holdHistory[2].url,location.href).searchParams.get('page')==='2'"),'first next requests page two '+lang);
  await historyReply(2,'unavailable',2,3,503);
  await until(()=>evaluate("!document.querySelector('#job-history nav button:last-child').disabled"));
  check(await evaluate("document.querySelector('#job-history-list').textContent.includes('new-filter')&&document.querySelector('#job-history nav button:first-child').disabled"),'page failure preserves committed rows and pagination '+lang);
  await evaluate("document.querySelector('#job-history nav button:last-child').click()");
  check(await evaluate("new URL(window.__holdHistory[3].url,location.href).searchParams.get('page')==='2'"),'retry does not skip a page '+lang);
  await historyReply(3,'page-two',2,3);
  await until(()=>evaluate("document.querySelector('#job-history-list').textContent.includes('page-two')"));
  check(await evaluate("!document.querySelector('#job-history nav button:first-child').disabled"),'page two commits after success '+lang);


 }finally{if(browser.exitCode===null){const exited=new Promise(r=>browser.once('exit',r));if(ws&&ws.readyState===WebSocket.OPEN)ws.send(JSON.stringify({id:999999,method:'Browser.close'}));else browser.kill();const timer=setTimeout(()=>browser.kill(),5000);await exited;clearTimeout(timer);}if(ws)ws.close();}
}}finally{await new Promise(r=>server.close(r));fs.rmSync(temp,{recursive:true,force:true,maxRetries:20,retryDelay:200});}
console.log(JSON.stringify({status:'PASS',checks,locales:Object.keys(errors),scope:'real Chrome UI/history with financial and history response doubles; stale confirmation/cancellation awareness, preserved new selection, latest job filter and retriable pagination, no real API/charge or automatic retry/refund'}));})().catch(e=>{console.error(e.message);process.exitCode=1;});
