'use strict';
const fs=require('node:fs'),path=require('node:path'),{JSDOM}=require('jsdom'),input=JSON.parse(fs.readFileSync(0,'utf8')),rows=[];
const dom=new JSDOM(input.html,{url:input.url,runScripts:'outside-only'}),w=dom.window,d=w.document;
const check=(test,ok)=>{rows.push({test,status:ok?'PASS':'FAIL'});if(!ok)throw Error(test);},wait=async fn=>{for(let i=0;i<250;i++){if(fn())return;await new Promise(r=>setTimeout(r,20));}throw Error('Timeout');};
w.fetch=(p,o={})=>{const u=new URL(p,input.url);if(u.origin!==new URL(input.url).origin)throw Error('External request');return fetch(u,{...o,headers:{...(o.headers||{}),Cookie:input.cookie}});};
(async()=>{
 w.eval(fs.readFileSync(input.source,'utf8'));w.eval(fs.readFileSync(path.join(path.dirname(input.source),'page-set.js'),'utf8'));
 const entries=()=>[...d.querySelectorAll('#set-report-list [data-row]')];check('set history SSR limited to20 rows',entries().length===20);const first=new Set(entries().map(n=>n.dataset.row));
 d.querySelector('#set-pages button[data-page="2"]:not([data-append])').click();await wait(()=>entries().length===input.total-20);check('set numeric paging replaces the slice',entries().every(n=>!first.has(n.dataset.row)));
 d.querySelector('#set-pages button[data-page="1"]').click();await wait(()=>entries().length===20);d.querySelector('#set-pages button[data-append="1"]').click();await wait(()=>entries().length===input.total);check('set Show more appends without duplicates',new Set(entries().map(n=>n.dataset.row)).size===input.total);
 check('main workspace handler ignores new list kind',!d.getElementById('workflow-message').classList.contains('error'));
 d.querySelector('#set-filter input[name=q]').value='not-present';d.getElementById('set-filter').dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));await wait(()=>d.querySelector('#set-report-list .empty'));check('set history search returns fresh empty slice',entries().length===0);
 console.log(JSON.stringify({scope:'jsdom+real HTTP/MySQL; history pagination fixture copies, not independent content analyses',cases:rows}));dom.window.close();
})().catch(e=>{console.log(JSON.stringify({cases:rows,error:e.message}));dom.window.close();process.exitCode=1;});
