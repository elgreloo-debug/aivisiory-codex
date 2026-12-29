'use strict';
const {test}=require('node:test'),assert=require('node:assert/strict');
const fs=require('node:fs'),vm=require('node:vm');
const source=fs.readFileSync(__dirname+'/../public/assets/js/offline-billing.js','utf8');
const tick=()=>new Promise(resolve=>setImmediate(resolve));
async function exercise(lang,reservation,change={},mock=false){
 const listeners={},nodes={},requests=[],watched=[];
 const make=()=>({value:'',textContent:'',events:{},hidden:true,disabled:false,
  addEventListener(name,fn){this.events[name]=fn;},setAttribute(){},after(){},prepend(){},append(){}});
 const by=id=>nodes[id]??=make();
 by('workspace-config').textContent=JSON.stringify({lang,project:1,csrf:'local'});
 by('billing-job-id').value='report-1';
 const quote={quote:{client_price_cents:125,currency:'USD'},confirmation_token:'test',
  requires_explicit_confirmation:true,expires_at:Math.floor(Date.now()/1000)+60,mock};
 const document={getElementById:by,createElement:make,
  addEventListener:(name,fn)=>listeners[name]=fn,dispatchEvent:e=>watched.push(e.detail.job_id)};
 const ctx={document,window:{addEventListener(){}},AbortController,setTimeout,clearTimeout,
  setInterval:()=>1,clearInterval(){},CustomEvent:class{constructor(name,data){this.detail=data.detail;}},
  fetch:async(url,options)=>{
   const body=JSON.parse(options.body);requests.push(body);
   return {ok:true,json:async()=>body.action==='quote'?{...quote,...change}:{charged_cents:0,reservation}};
  }};
 vm.runInNewContext(source,ctx);
 by('offline-billing-form').events.submit({preventDefault(){}});await tick();
 const offered=!by('billing-quote-details').hidden;
 const consent=by('billing-consent'),confirm=by('billing-confirm-button');
 confirm.events.click();await tick();assert.equal(requests.length,1);
 consent.checked=true;consent.events.change();confirm.events.click();confirm.events.click();await tick();
 return {offered,requests,watched,message:by('billing-status').textContent,disabled:confirm.disabled};
}
const op={operation_id:1,state:'RESERVED',charged_cents:0,replayed:false};
for(const lang of ['en','ru','ua']){
 for(const [state,pattern] of Object.entries({
  RESERVED:/reserved|зарезервир|зарезервовано/i,CHARGED:/charged|списано/i,
  RUNNING:/in progress|выполняется|виконується/i,CANCELLED:/cancelled|отменено|скасовано/i,
  REVIEW_REQUIRED:/review|разбор|перегляд|розгляд|перевірк/i
 })){
  test(lang+' '+state,async()=>{
   const r=await exercise(lang,{...op,state,replayed:state!=='RESERVED',charged_cents:state==='CHARGED'?125:0});
   assert.equal(r.requests.length,2);assert.equal(r.disabled,true);
   assert.deepEqual(r.watched,['report-1']);assert.match(r.message,pattern);
   if(state==='CHARGED')assert.match(r.message,/1[,.]25/);
  });
 }
}
for(const [i,item] of [null,{}, {...op,state:'UNKNOWN'},{...op,operation_id:0},{...op,charged_cents:5},
 {...op,state:'CHARGED',replayed:true,charged_cents:-1},{...op,state:'CANCELLED'}].entries())
 test('uncertain '+i,async()=>{const r=await exercise('en',item);assert.match(r.message,/history/i);assert.equal(r.disabled,true);});
for(const [i,value] of [{quote:{client_price_cents:-5}},{quote:{client_price_cents:0}},
 {quote:{client_price_cents:100,currency:'EUR'}},{confirmation_token:''},{expires_at:1},
 {requires_explicit_confirmation:false}].entries())
 test('bad quote '+i,async()=>{const r=await exercise('en',op,value);assert.equal(r.offered,false);assert.equal(r.requests.length,1);});
test('test funds stay labeled',async()=>assert.match((await exercise('en',op,{},true)).message,/DEMO/));
