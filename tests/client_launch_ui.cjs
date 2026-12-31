'use strict';
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const read=name=>fs.readFileSync(__dirname+'/../public/assets/js/'+name+'.js','utf8');
class Element{
 constructor(tag){this.tag=tag;this.children=[];this.textContent='';this.value='';this.events={};}
 setAttribute(k,v){this[k]=v;}
 append(n){if(typeof n==='string')this.textContent+=n;else this.children.push(n);}
 replaceChildren(){this.children=[];}
 addEventListener(k,f){this.events[k]=f;}
 all(){return [this,...this.children.flatMap(n=>n.all())];}
 get content(){return {querySelectorAll:()=>[],querySelector:s=>s==='h1'?{textContent:'Tea'}:null,textContent:'Tea'};}
}
async function check(lang){
 const ids=Object.fromEntries(['client-launch','workspace-config','selected-url-id','selected-url','analysis-html'].map(id=>[id,new Element('div')]));
 const root=ids['client-launch'],page=ids['selected-url-id'],html=ids['analysis-html'];
 page.value='5';ids['selected-url'].textContent='https://example.org/item';
 ids['workspace-config'].textContent=JSON.stringify({project:7,identity_user:10,lang,csrf:'fake'});
 const calls=[];
 const storage=()=>{const m=new Map();return {get length(){return m.size;},key:i=>[...m.keys()][i],getItem:k=>m.get(k)??null,setItem:(k,v)=>m.set(k,v),removeItem:k=>m.delete(k)};};
 const context={localStorage:storage(),sessionStorage:storage(),document:{getElementById:id=>ids[id],createElement:tag=>new Element(tag),querySelectorAll:()=>[]},
  URLSearchParams,URL,AbortSignal,TextEncoder,crypto:require('node:crypto').webcrypto,
  fetch:async(path,opt)=>{
   assert.equal(path,'/aivisiory/api/local-reports');
   const input=JSON.parse(opt.body);calls.push(input);
   if(calls.length===2)return {ok:false,status:500};
   const result={project_id:7,url:ids['selected-url'].textContent,service:input.service,status:'PARTIAL',billing_status:'NOT_BILLABLE',
    checks:[],recommendations:[{evidence:{rule:'MISSING_TITLE'},problem:'Missing title',priority:'P1',recommended_fix:'Write a title'}]};
   return {ok:true,status:201,json:async()=>({saved:{result,id:3,url_id:input.url_id,page_url:result.url},report_id:3,replayed:false,billing_status:'NOT_BILLABLE',charged_cents:0})};
  }};
 vm.createContext(context);
 for(const file of ['pending-request','client-batch','client-insights','client-launch'])vm.runInContext(read(file),context);
 const [start,retry]=root.all().filter(n=>n.tag==='button');
 assert(start.disabled);
 html.value='<h1>Tea</h1>';html.events.input();assert(!start.disabled);
 const launching=start.onclick();
 assert.equal(start['aria-busy'],'true');
 await start.onclick();
 await launching;
 assert.equal(start['aria-busy'],'false');
 assert.equal(calls.length,12);assert(!retry.hidden);
 assert(root.all().some(n=>n.id==='client-brief'));
 const resuming=retry.onclick();
 assert.equal(retry['aria-busy'],'true');
 await resuming;
 assert.equal(retry['aria-busy'],'false');assert.equal(calls.length,13);
 assert.equal(calls[1].service,calls[12].service);
 assert.equal(calls[1].request_key,calls[12].request_key);
 assert(retry.hidden);assert.equal(root.all().find(n=>n.tag==='progress').value,100);
 page.value='6';page.events.change();
 assert(start.disabled);assert(!root.all().some(n=>n.id==='client-brief'));
 page.value='5';page.dataset={restoredDraft:'1'};page.events.change();assert(!start.disabled);
 ids['selected-url'].textContent+='?variant=2';page.dataset.restoredDraft='0';page.events.change();assert(start.disabled);
}
(async()=>{for(const lang of ['en','uk','ru'])await check(lang);console.log('PASS client launch EN UK RU, report rendering, retry key, page reset');})().catch(e=>{console.error(e);process.exitCode=1;});
