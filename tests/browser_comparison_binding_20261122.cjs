'use strict';
// Real Chromium DOM against PHP-rendered history and production comparison JS. No provider/DB calls.
const {waitForChromePage}=require('./support/chrome_cdp_ready_20261122.cjs');
const fs=require('node:fs'),os=require('node:os'),path=require('node:path'),cp=require('node:child_process'),assert=require('node:assert/strict');
const {rows,forms,standalone}=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
const script=fs.readFileSync(process.env.COMPARISON_SCRIPT||path.join(__dirname,'../public/assets/js/dataset-comparison.js'),'utf8');
assert.equal(standalone.length,9);
const dir=fs.mkdtempSync(path.join(os.tmpdir(),'aivisiory-comparison-binding-'));
const chrome=process.env.CHROME_BIN||'/usr/bin/chromium';
(async()=>{try{
 for(const [lang,html] of Object.entries(rows)){
  const form=forms[lang];
  const test=`(async()=>{try{
   const list=document.getElementById('service-report-list'),form=document.getElementById('dataset-comparison-form');
   function check(ok,label){if(!ok)throw Error(label);}
   check(list.children.length===39,'service coverage');
   const standalone=${JSON.stringify(standalone)};
   const texts=JSON.parse(document.querySelector('#dataset-comparison-text').textContent);
   check(texts.standalone.startsWith(${JSON.stringify(({ru:'Для этого',ua:'Для цього',uk:'Для цього',en:'This report'})[lang])}),'localized reason');
   const excluded=document.createElement('li');excluded.dataset.row='999';excluded.dataset.service='history';list.append(excluded);await new Promise(r=>setTimeout(r,0));
   for(const row of list.children){const buttons=row.querySelectorAll('button');if(standalone.includes(row.dataset.service)){check(buttons.length===0&&row.querySelectorAll('[data-comparison-note]').length===1&&row.querySelector('[data-comparison-note]').textContent===texts.standalone,'unsupported');continue;}check(buttons.length===2,'localized buttons '+row.dataset.service);for(const [i,side] of ['baseline','current'].entries()){form.elements.namedItem('group_by').value='__metrics';buttons[i].click();check(form.elements.namedItem('compare_'+side).value===row.dataset.row,'selected ID');check(form.elements.namedItem('group_by').value===(!["gsc","gsc_queries","ga4"].includes(row.dataset.service)?'__metrics':row.dataset.service==='ga4'?'channel':'query'),'comparison mode');}}
   const msg=document.getElementById('dataset-comparison-message'),pdf=document.getElementById('dataset-comparison-pdf');
   const choose=(service,index)=>list.querySelector('[data-service="'+service+'"]').querySelectorAll('button')[index].click();
   let requests=0;
   window.fetch=()=>{requests++;return new Promise(()=>{});};
   for(const left of ['gsc','ga4','metadata'])for(const right of ['gsc','ga4','metadata']){
    if(left===right)continue;
    choose(left,0);choose(right,1);
    pdf.hidden=false;pdf.href='#previous';form.requestSubmit();
    check(!requests&&msg.textContent===texts.pair_type&&msg.getAttribute('role')==='alert','incompatible types');
    check(document.activeElement.name==='compare_current'&&pdf.hidden&&!pdf.hasAttribute('href'),'focus and stale PDF');
   }
   choose('gsc',0);choose('gsc_queries',1);
   form.elements.group_by.value='channel';form.requestSubmit();
   check(!requests&&msg.textContent===texts.group_type&&document.activeElement.name==='group_by'&&document.activeElement.getAttribute('aria-describedby')===msg.id&&document.activeElement.getAttribute('aria-invalid')==='true','wrong grouping');
   const added=document.createElement('li');added.dataset.row='99';added.dataset.service='decline_detection';added.innerHTML='<strong>Заголовок без технического ID #99</strong>';list.append(added);await new Promise(r=>setTimeout(r,0));check(added.querySelectorAll('button').length===2,'appended row bound');added.querySelector('button').click();check(form.elements.namedItem('compare_baseline').value==='99','appended selection');
   added.querySelector('strong').textContent='Changed localized title';await new Promise(r=>setTimeout(r,0));check(added.querySelectorAll('button').length===2,'no duplicate buttons');const manual=form.elements.compare_current;
   manual.value='876';manual.dispatchEvent(new Event('input',{bubbles:true}));
   check(!msg.textContent&&!manual.hasAttribute('aria-invalid')&&!form.elements.group_by.hasAttribute('aria-invalid'),'clear obsolete mismatch');
   form.requestSubmit();check(requests===1,'manual ID resolved by server');
   document.getElementById('proof').textContent='PASS';
  }catch(e){document.getElementById('proof').textContent='FAIL '+e.message;}})();`;
  const doc='<!doctype html><meta charset="utf-8">'+form+'<ul id="service-report-list">'+html+'</ul><script id="workspace-config" type="application/json">'+JSON.stringify({project:7,lang})+'</script><pre id="proof">PENDING</pre><script>'+script+'</script><script>'+test+'</script>';
  const file=path.join(dir,lang+'.html');fs.writeFileSync(file,doc);
  const profile=path.join(dir,'profile-'+lang);
  const browser=cp.spawn(chrome,['--headless=new','--no-sandbox','--disable-dev-shm-usage','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{stdio:['ignore','ignore','pipe']});
  let ws;
  try{
   const until=async(fn)=>{const end=Date.now()+15000;while(Date.now()<end){if(await fn())return;await new Promise(r=>setTimeout(r,50));}throw Error('Browser timeout '+lang);};
   ws=new WebSocket(await waitForChromePage(profile,browser));await new Promise((r,j)=>{ws.onopen=r;ws.onerror=j;});
   let seq=0;const pending=new Map();ws.onmessage=e=>{const m=JSON.parse(e.data);if(m.id&&pending.has(m.id)){const h=pending.get(m.id);pending.delete(m.id);m.error?h.reject(Error(m.error.message)):h.resolve(m.result);}};
   const send=(method,params)=>new Promise((resolve,reject)=>{const id=++seq;pending.set(id,{resolve,reject});ws.send(JSON.stringify({id,method,params}));});
   const tree=await send('Page.getFrameTree',{});await send('Page.setDocumentContent',{frameId:tree.frameTree.frame.id,html:doc});
   let proof;await until(async()=>{const r=await send('Runtime.evaluate',{expression:"document.getElementById('proof')?.textContent",returnByValue:true});proof=r.result.value;return proof&&proof!=='PENDING';});
   assert.equal(proof,'PASS','real browser assertions '+lang+' '+proof);
  }finally{if(ws)ws.close();if(browser.exitCode===null){const exited=new Promise(r=>browser.once('exit',r));browser.kill();await exited;}}

 }
 console.log(JSON.stringify({status:'PASS',locales:Object.keys(rows),scope:'PHP-rendered localized history, actual comparison JS, all 30 services, both sides, appended row, 9 standalone types, 6 mixed pairs, grouping refusal, manual ID and duplicate prevention'}));
}finally{fs.rmSync(dir,{recursive:true,force:true,maxRetries:5,retryDelay:100});}})().catch(e=>{console.error(e);process.exitCode=1;});
