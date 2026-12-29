'use strict';
// Real Chrome/production UI with deferred response doubles. No financial endpoint is contacted.
const {waitForChromePage}=require('./support/chrome_cdp_ready_20261122.cjs');
const fs=require('node:fs'),path=require('node:path'),os=require('node:os'),cp=require('node:child_process'),assert=require('node:assert/strict');
const script=fs.readFileSync(process.env.BILLING_SCRIPT||path.join(__dirname,'../public/assets/js/offline-billing.js'),'utf8');
const temp=fs.mkdtempSync(path.join(os.tmpdir(),'aivisiory-quote-race-'));let checks=0;
const errors={en:'Request failed. Check the job and try again.',ru:'Запрос не выполнен. Проверьте задание и повторите.',uk:'Запит не виконано. Перевірте завдання та повторіть.',ua:'Запит не виконано. Перевірте завдання та повторіть.'};
const until=async(fn)=>{const end=Date.now()+15000;while(Date.now()<end){if(await fn())return;await new Promise(r=>setTimeout(r,40));}throw Error('Quote UI timeout');};
function check(ok,label){assert.ok(ok,label);checks++;}
(async()=>{try{for(const [lang,genericError] of Object.entries(errors)){
 const profile=path.join(temp,lang),browser=cp.spawn(process.env.CHROME_BIN||'/usr/bin/chromium',['--headless=new','--no-sandbox','--no-proxy-server','--disable-dev-shm-usage','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{stdio:['ignore','ignore','pipe']});let ws;
 try{
  ws=new WebSocket(await waitForChromePage(profile,browser));await new Promise((r,j)=>{ws.onopen=r;ws.onerror=j;});
  let seq=0;const pending=new Map();ws.onmessage=e=>{const m=JSON.parse(e.data);if(m.id&&pending.has(m.id)){const h=pending.get(m.id);pending.delete(m.id);m.error?h.reject(Error(m.error.message)):h.resolve(m.result);}};
  const send=(method,params={})=>new Promise((resolve,reject)=>{const id=++seq;pending.set(id,{resolve,reject});ws.send(JSON.stringify({id,method,params}));});
  const evaluate=async(expression)=>{const r=await send('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});if(r.exceptionDetails)throw Error('Quote evaluation failed');return r.result.value;};
  const doc='<!doctype html><meta charset="utf-8"><form id="offline-billing-form"><input id="billing-job-id"><div id="billing-quote-details" hidden><span id="billing-price"></span><input type="checkbox" id="billing-consent"><button id="billing-confirm-button" type="button" disabled>Confirm</button></div><button id="billing-quote-button">Quote</button></form><p id="billing-status"></p><script id="workspace-config" type="application/json">'+JSON.stringify({project:7,csrf:'ui-only-no-server',lang,mock_enabled:false})+'</script><script>window.__calls=[];window.__wait=[];window.__watch=[];document.addEventListener("workbench-job-watch",e=>window.__watch.push(e.detail.job_id));window.fetch=(url,options)=>new Promise((resolve,reject)=>{const p=JSON.parse(options.body);window.__calls.push({url,action:p.action,job:p.job_id});window.__wait.push({resolve,reject});});</script><script>'+script+'</script>';
  const tree=await send('Page.getFrameTree');await send('Page.setDocumentContent',{frameId:tree.frameTree.frame.id,html:doc});
  const select=async(job,event=true)=>evaluate(`document.getElementById('billing-job-id').value=${JSON.stringify(job)};`+(event?"document.getElementById('billing-job-id').dispatchEvent(new Event('input',{bubbles:true}))":""));
  const submit=async()=>evaluate("document.getElementById('offline-billing-form').requestSubmit()");
  const reply=async amount=>evaluate(`window.__wait.shift().resolve(new Response(JSON.stringify({quote:{client_price_cents:${amount},currency:"USD"},mock:false,requires_explicit_confirmation:true,confirmation_token:'fixture-only-token',expires_at:Math.floor(Date.now()/1000)+3600}),{status:200,headers:{'Content-Type':'application/json'}}))`);
  const reject=async()=>evaluate("window.__wait.shift().reject(Error('fixture-only network failure'))");
  const settle=async()=>until(()=>evaluate("!document.getElementById('billing-quote-button').disabled&&window.__wait.length===0"));
  const state=async()=>evaluate("({job:document.getElementById('billing-job-id').value,hidden:document.getElementById('billing-quote-details').hidden,price:document.getElementById('billing-price').textContent,confirm:document.getElementById('billing-confirm-button').disabled,consent:document.getElementById('billing-consent').checked,message:document.getElementById('billing-status').textContent,calls:window.__calls,watch:window.__watch,mock:!!document.getElementById('billing-mock-fund')})");
  await select('job-A');await submit();await select('job-B');await reply(1000);await settle();let s=await state();
  check(s.job==='job-B'&&s.hidden&&s.price===''&&s.confirm&&!s.consent,'stale quote not offered for new job '+lang);
  check(s.calls.length===1&&s.calls[0].job==='job-A'&&s.watch.length===0,'no auto re-quote after selection '+lang);
  await submit();await reply(4000);await settle();s=await state();
  check(!s.hidden&&s.price.includes('40')&&!s.price.includes('10')&&s.job==='job-B'&&s.confirm&&!s.consent,'fresh job price needs fresh consent '+lang);
  await evaluate("document.getElementById('billing-consent').checked=true;document.getElementById('billing-consent').dispatchEvent(new Event('change'))");
  check(!(await state()).confirm&&(await state()).calls.length===2,'explicit consent enables confirmation without dispatch '+lang);
  await select('job-A');await submit();await select('job-B');await reject();await settle();s=await state();
  check(s.message===''&&s.hidden&&s.confirm&&s.watch.length===0,'old quote error cannot overwrite new selection '+lang);
  await submit();await reject();await settle();s=await state();
  check(s.message===genericError&&s.hidden&&s.confirm&&s.watch.length===1,'current quote failure remains visible '+lang);
  await select('job-A');await submit();await evaluate('document.dispatchEvent(new CustomEvent("workbench-saved",{detail:{report_id:77,data:{history:[]},lang:'+JSON.stringify(lang)+'}}))');await reply(1000);await settle();s=await state();
  check(s.job===''&&s.hidden&&s.price===''&&s.confirm&&!s.consent&&s.message===''&&s.watch.length===1,'new saved report discards old quote '+lang);
  await select('job-A');await submit();await evaluate("document.dispatchEvent(new CustomEvent('workbench-job-watch',{detail:{job_id:'job-B'}}))");const before=await state();await reply(1000);await settle();s=await state();
  check(s.job==='job-B'&&s.hidden&&s.confirm&&s.message===before.message&&s.watch.length===before.watch.length,'history selection discards old quote '+lang);
  await select('job-A');await submit();await select('job-B',false);await reply(1000);await settle();s=await state();
  check(s.job==='job-B'&&s.hidden&&s.price===''&&s.confirm,'request-bound job identity also protects direct field replacement '+lang);
  check(s.calls.length===7&&s.calls.every(c=>c.url==='/aivisiory/api/job-billing'&&c.action==='quote')&&!s.mock,'only explicit fixture quotes, no confirmation or fund dispatch '+lang);
 }finally{
  if(browser.exitCode===null){const exited=new Promise(r=>browser.once('exit',r));if(ws&&ws.readyState===WebSocket.OPEN)ws.send(JSON.stringify({id:999999,method:'Browser.close'}));else browser.kill();const timer=setTimeout(()=>browser.kill(),5000);await exited;clearTimeout(timer);}if(ws)ws.close();
 }
}}finally{fs.rmSync(temp,{recursive:true,force:true,maxRetries:20,retryDelay:200});}
console.log(JSON.stringify({status:'PASS',checks,locales:Object.keys(errors),scope:'real Chrome production quote UI with deferred response doubles; latest job/report selection, current-error control, fresh consent, no real financial endpoints or charges'}));})().catch(e=>{console.error(e.message);process.exitCode=1;});
