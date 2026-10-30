'use strict';
const fs=require('node:fs'),path=require('node:path'),{JSDOM}=require('jsdom'),input=JSON.parse(fs.readFileSync(0,'utf8')),rows=[];
const dom=new JSDOM(input.html,{url:input.url,runScripts:'outside-only'}),w=dom.window,d=w.document;
const check=(test,ok)=>{rows.push({test,status:ok?'PASS':'FAIL'});if(!ok)throw Error(test);},wait=async fn=>{for(let i=0;i<250;i++){if(fn())return;await new Promise(r=>setTimeout(r,20));}throw Error('Timeout');};
w.fetch=(p,o={})=>{const u=new URL(p,input.url);if(u.origin!==new URL(input.url).origin)throw Error('External request');return fetch(u,{...o,headers:{...(o.headers||{}),Cookie:input.cookie}});};
(async()=>{
 w.eval(fs.readFileSync(input.source,'utf8'));
 const entries=()=>[...d.querySelectorAll('#service-report-list [data-row]')];check('service history SSR limited to20 rows',entries().length===20);const first=new Set(entries().map(n=>n.dataset.row));
 d.querySelector('#service-pages button[data-page="2"]:not([data-append])').click();await wait(()=>entries().length===input.total-20&&entries().every(n=>!first.has(n.dataset.row)));check('service numeric paging replaces the slice',entries().every(n=>!first.has(n.dataset.row)));
 d.querySelector('#service-pages button[data-page="1"]').click();await wait(()=>entries().length===20&&entries().every(n=>first.has(n.dataset.row)));d.querySelector('#service-pages button[data-append="1"]').click();await wait(()=>entries().length===input.total);check('service Show more appends without duplicates',new Set(entries().map(n=>n.dataset.row)).size===input.total);
 check('main workspace handler ignores new list kind',!d.getElementById('workflow-message').classList.contains('error'));
 d.querySelector('#service-filter input[name=q]').value='not-present';d.getElementById('service-filter').dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));await wait(()=>d.querySelector('#service-report-list .empty'));check('service history search returns fresh empty slice',entries().length===0);
 d.getElementById('service-select').value='gsc';d.getElementById('service-data').value='{}';d.getElementById('service-form').dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));await wait(()=>!d.getElementById('service-pdf').hidden);check('service UI saves missing-data state through real HTTP',d.getElementById('service-content').textContent.includes('USER_SUPPLIED_DATA')&&d.getElementById('service-content').textContent.includes('gsc'));check('service UI links authorized PDF',d.getElementById('service-pdf').href.includes('format=pdf'));
 console.log(JSON.stringify({scope:'jsdom+real HTTP/MySQL; history pagination fixture copies, not independent content analyses',cases:rows}));dom.window.close();
})().catch(e=>{console.log(JSON.stringify({cases:rows,error:e.message}));dom.window.close();process.exitCode=1;});
