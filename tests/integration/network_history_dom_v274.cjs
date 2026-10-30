'use strict';
const fs=require('node:fs'),{JSDOM}=require('jsdom'),input=JSON.parse(fs.readFileSync(0,'utf8')),rows=[];
const dom=new JSDOM(input.html,{url:input.url,runScripts:'outside-only'}),w=dom.window,d=w.document;
const check=(test,ok)=>{rows.push({test,status:ok?'PASS':'FAIL'});if(!ok)throw Error(test);};
const wait=async f=>{for(let i=0;i<250;i++){if(f())return;await new Promise(r=>setTimeout(r,20));}throw Error('Timeout');};
w.fetch=(path,options={})=>{const url=new URL(path,input.url);if(url.origin!==new URL(input.url).origin)throw Error('external request');return fetch(url,{...options,headers:{Cookie:input.cookie}});};
(async()=>{
 w.eval(fs.readFileSync(input.source,'utf8'));
 const list=()=>[...d.querySelectorAll('#network-report-list [data-row]')];check('network initial SSR uses twenty rows',list().length===20);const first=new Set(list().map(n=>n.dataset.row));
 d.querySelector('#network-pages button[data-page="2"]:not([data-append])').click();await wait(()=>list().length===input.total-20);check('network next page replaces slice without overlap',list().every(n=>!first.has(n.dataset.row)));
 d.querySelector('#network-pages button[data-page="1"]').click();await wait(()=>list().length===20);d.querySelector('#network-pages button[data-append="1"]').click();await wait(()=>list().length===input.total);check('network Show more appends distinct server slice',new Set(list().map(n=>n.dataset.row)).size===input.total);
 check('network links retain report type and project',list().every(n=>{const url=new URL(n.querySelector('a').href);return url.searchParams.has('network_report_id')&&url.searchParams.get('project_id')===String(input.project);}));
 d.querySelector('#network-filter input[name=q]').value='not-present-unique';d.getElementById('network-filter').dispatchEvent(new w.Event('submit',{cancelable:true,bubbles:true}));await wait(()=>list().length===0);check('network search fetches a filtered server result',d.querySelector('#network-report-list .empty')&&d.getElementById('network-pages').textContent.includes('0'));
 console.log(JSON.stringify({scope:'jsdom + actual HTTP/MySQL; pagination fixtures copied from a controlled HTTP report, not independent observations',cases:rows}));dom.window.close();
})().catch(e=>{console.log(JSON.stringify({cases:rows,error:e.message}));dom.window.close();process.exitCode=1;});
