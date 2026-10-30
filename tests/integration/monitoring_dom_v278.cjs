'use strict';
const fs=require('node:fs'),{JSDOM}=require('jsdom'),input=JSON.parse(fs.readFileSync(0,'utf8')),rows=[];
const dom=new JSDOM(input.html,{url:input.url,runScripts:'outside-only'}),w=dom.window,d=w.document;
const check=(test,ok)=>{rows.push({test,status:ok?'PASS':'FAIL'});if(!ok)throw Error(test);};
const wait=async fn=>{for(let i=0;i<300;i++){if(fn())return;await new Promise(r=>setTimeout(r,20));}throw Error('Timeout');};
let lose=false,keys=[];w.fetch=async(p,o={})=>{const u=new URL(p,input.url);if(u.origin!==new URL(input.url).origin)throw Error('External request');const r=await fetch(u,{...o,headers:{...(o.headers||{}),Cookie:input.cookie}});if(o.method==='POST'){const b=JSON.parse(o.body);if(b.request_key){keys.push(b.request_key);if(lose){lose=false;await r.arrayBuffer();throw Error('Simulated response loss after actual save');}}}return r;};
(async()=>{
 w.eval(fs.readFileSync(input.source,'utf8'));d.getElementById('monitor-refresh').click();await wait(()=>d.querySelector('#monitor-rules [data-id]')&&d.querySelector('#monitor-alerts [data-id]'));check('rules and local alerts fetched from actual SQL',true);
 const f=d.getElementById('monitor-form');f.elements.rule_key.value='dom-threshold';f.elements.threshold.value='1000';f.elements.interval_seconds.value='60';lose=true;f.dispatchEvent(new w.Event('submit',{cancelable:true}));await wait(()=>!d.getElementById('monitor-save').disabled&&d.getElementById('monitor-message').textContent.includes('Unable'));check('lost save response shown honestly',keys.length===1);
 f.dispatchEvent(new w.Event('submit',{cancelable:true}));await wait(()=>d.querySelectorAll('#monitor-rules [data-id]').length===2);check('retry uses same durable request key',keys.length===2&&keys[0]===keys[1]);check('retry does not create duplicate monitor',d.querySelectorAll('#monitor-rules [data-id]').length===2);
 let b=d.querySelector('#monitor-rules button[data-toggle]'),id=b.dataset.toggle;b.click();await wait(()=>d.querySelector('#monitor-rules button[data-toggle="'+id+'"][data-enabled="1"]'));check('pause reflected by server and UI',true);
 d.querySelector('#monitor-rules button[data-toggle="'+id+'"]').click();await wait(()=>d.querySelector('#monitor-rules button[data-toggle="'+id+'"][data-enabled="0"]'));check('resume reflected by server and UI',true);
 check('delivery limitation visible',d.getElementById('monitor-panel').textContent.includes('no email is sent'));
 console.log(JSON.stringify({scope:'jsdom and real authenticated HTTP/PDO, no real browser/provider/SMTP',cases:rows}));dom.window.close();
})().catch(e=>{console.log(JSON.stringify({cases:rows,error:e.message}));dom.window.close();process.exitCode=1;});
