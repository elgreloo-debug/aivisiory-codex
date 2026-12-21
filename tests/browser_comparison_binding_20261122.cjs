'use strict';
// Real Chromium DOM against PHP-rendered history and production comparison JS. No provider/DB calls.
const {waitForChromePage}=require('./support/chrome_cdp_ready_20261122.cjs');
const fs=require('node:fs'),os=require('node:os'),path=require('node:path'),cp=require('node:child_process'),assert=require('node:assert/strict');
const rows=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
const script=fs.readFileSync(process.env.COMPARISON_SCRIPT||path.join(__dirname,'../public/assets/js/dataset-comparison.js'),'utf8');
const dir=fs.mkdtempSync(path.join(os.tmpdir(),'aivisiory-comparison-binding-'));
const chrome=process.env.CHROME_BIN||'/usr/bin/chromium';
(async()=>{try{
 for(const [lang,html] of Object.entries(rows)){
  const form='<form id="dataset-comparison-form"><input name="compare_baseline"><input name="compare_current"><select name="group_by"><option>query</option><option>channel</option><option>__metrics</option></select>'+['query','url','device','country','channel','metric'].map(k=>`<label><input name="filter_${k}"></label>`).join('')+'</form>';
  const test=`(async()=>{try{
   const list=document.getElementById('service-report-list'),form=document.getElementById('dataset-comparison-form');
   function check(ok,label){if(!ok)throw Error(label);}
   const excluded=document.createElement('li');excluded.dataset.row='999';excluded.dataset.service='history';list.append(excluded);await new Promise(r=>setTimeout(r,0));
   for(const row of list.children){const buttons=row.querySelectorAll('button');if(row.dataset.service==='history'){check(buttons.length===0,'unsupported');continue;}check(buttons.length===2,'localized buttons '+row.dataset.service);for(const [i,side] of ['baseline','current'].entries()){form.elements.namedItem('group_by').value='__metrics';buttons[i].click();check(form.elements.namedItem('compare_'+side).value===row.dataset.row,'selected ID');check(form.elements.namedItem('group_by').value===(['page_seo','technical_seo','metadata','content','geo_readiness','schema','images','internal_links','indexability','robots_sitemap','broken_links','post_fix_impact','growth_opportunities','decline_detection'].includes(row.dataset.service)?'__metrics':row.dataset.service==='ga4'?'channel':'query'),'comparison mode');}}
   const added=document.createElement('li');added.dataset.row='99';added.dataset.service='decline_detection';added.innerHTML='<strong>Заголовок без технического ID #99</strong>';list.append(added);await new Promise(r=>setTimeout(r,0));check(added.querySelectorAll('button').length===2,'appended row bound');added.querySelector('button').click();check(form.elements.namedItem('compare_baseline').value==='99','appended selection');
   added.querySelector('strong').textContent='Changed localized title';await new Promise(r=>setTimeout(r,0));check(added.querySelectorAll('button').length===2,'no duplicate buttons');document.getElementById('proof').textContent='PASS';
  }catch(e){document.getElementById('proof').textContent='FAIL '+e.message;}})();`;
  const doc='<!doctype html><meta charset="utf-8">'+form+'<ul id="service-report-list">'+html+'</ul>'+['dataset-comparison-result','dataset-comparison-message','dataset-comparison-pages','dataset-comparison-pdf','dataset-metric-filter'].map(id=>`<div id="${id}"></div>`).join('')+'<script id="workspace-config" type="application/json">'+JSON.stringify({project:7,lang})+'</script><script id="dataset-comparison-text" type="application/json">'+JSON.stringify({baseline:'Before',current:'After'})+'</script><pre id="proof">PENDING</pre><script>'+script+'</script><script>'+test+'</script>';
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
   assert.equal(proof,'PASS','real browser assertions '+lang);
  }finally{if(ws)ws.close();if(browser.exitCode===null){const exited=new Promise(r=>browser.once('exit',r));browser.kill();await exited;}}

 }
 console.log(JSON.stringify({status:'PASS',locales:Object.keys(rows),scope:'PHP-rendered localized history, actual comparison JS, all 17 services, both sides, appended row, unsupported service and duplicate prevention'}));
}finally{fs.rmSync(dir,{recursive:true,force:true,maxRetries:5,retryDelay:100});}})().catch(e=>{console.error(e);process.exitCode=1;});
