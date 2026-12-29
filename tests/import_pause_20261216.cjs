'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const root=process.env.AIVISIORY_TEST_SOURCE_ROOT||path.resolve(__dirname,'..');
const source=name=>fs.readFileSync(path.join(root,'public/assets/js',name+'.js'),'utf8');
const run=(name,ctx)=>vm.runInContext(source(name),ctx,{filename:name+'.js'});
const defer=()=>{let resolve;const promise=new Promise(r=>{resolve=r;});return {promise,resolve};};
const until=async fn=>{for(let i=0;i<1500;i++){if(fn())return;await new Promise(r=>setTimeout(r,1));}throw Error('condition not reached');};
let checks=0,failures=0;
async function profile(name,test){let timer;try{await Promise.race([test(),new Promise((_,reject)=>{timer=setTimeout(()=>reject(Error('profile timeout')),3000);})]);checks++;console.log('PASS '+name);}catch(e){failures++;console.error('FAIL '+name+': '+e.message);}finally{clearTimeout(timer);}}
function harness(kind,{raw=false,hold=null,preexisting=false,finalRead=false,saved=null,listed=null,realReceipt=false,incomplete=1}={}){
 const large=kind==='large',els=new Map(),requests=[],writes=[],storage=new Map(),gate=defer(),started=defer();
 const pause=large?'upload-pause':'import-pause',status=large?'upload-status':'import-progress',submit=large?'dataset-upload':'batch-import-form';
 function element(id){if(!els.has(id))els.set(id,{id,disabled:false,hidden:false,value:'',textContent:'',checked:false,options:[],files:[{name:'rows.csv',size:100}],validity:{valid:true},parentNode:{},events:{},addEventListener(k,fn){this.events[k]=fn;},append(o){this.options.push(o);},attributes:new Map(),
  setAttribute(key,value){this.attributes.set(key,String(value));},
  getAttribute(key){return this.attributes.get(key)??null;},
  removeAttribute(key){this.attributes.delete(key);},
  focus(){},after(){}});
  return els.get(id);
 }
 const m={start:'2026-10-01',end:'2026-10-31'},hash='a'.repeat(64),state={id:'test-id',service:'gsc',state:'OPEN',metadata:m,rows:1,source_sha256:hash};
 const open={...state,period:m,currency:null};
 if(saved)storage.set('aivisiory:large-upload:v1:1:1:2',JSON.stringify({
  version:1,key:'b'.repeat(32),hash,metadata:m,service:'gsc',...saved
 }));
 for(const [id,value] of Object.entries({'import-service':'gsc','import-currency':'USD','import-start':m.start,'import-end':m.end,'upload-service':'gsc','upload-start':m.start,'upload-end':m.end}))element(id).value=value;
 const config={lang:'en',user:1,project:2,tenant_id:1,user_id:1,project_id:2,csrf:'mock',row_limit:10,source_file_bytes:1000,raw_source:raw,items:preexisting?[open]:[],upload:{scan:'scan',done:'done',paused:'paused',sending:'sending',settings:'settings'},text:{offline:'offline'},fallback:'error'};
 element(large?'large-dataset-config':'batch-config').textContent=JSON.stringify(config);
 const response=body=>({ok:true,json:async()=>body});
 const stall=async action=>{if(hold===action){started.resolve();await gate.promise;}};
 const store={getItem:k=>storage.get(k)||null,setItem:(k,v)=>storage.set(k,v),removeItem:k=>storage.delete(k)};
 const ctx=vm.createContext({document:{getElementById:id=>id==='workspace-sign-in'?null:element(id),createElement:()=>element('option'+els.size)},sessionStorage:store,localStorage:store,navigator:{onLine:true},window:{addEventListener(){},dispatchEvent(){},confirm:()=>true},CustomEvent:class{},URLSearchParams,AbortController,setTimeout:(fn,ms)=>{const t=setTimeout(fn,ms);t.unref();return t;},clearTimeout,crypto:require('node:crypto').webcrypto,console,
 fetch:async(url,opts={})=>{const data=opts.body?JSON.parse(opts.body):Object.fromEntries(new URL(url,'https://example.test').searchParams),action=data.action||'status';requests.push(action);if(opts.body)writes.push(data);await stall(action);return response(action==='list'?{items:listed??(preexisting?[open]:[])}:action==='finish'?{...state,state:'COMPLETED'}:state);},
 BatchImportReader:{nativeInfo:async()=>null,async *chunks(){yield {rows:1,payload:{}};if(finalRead)await stall('eof');}},
 LargeUploadReader:{inspect:async()=>({hash,rows:1,chunks:1}),format:()=> 'csv',async *chunks(){yield {rows:1,payload:{}};if(finalRead)await stall('eof');}},
 RawSourceUpload:{hash:async()=>{await stall('hash');return hash;},send:async()=>{requests.push('raw');await stall('raw');return {result:{...state,state:'COMPLETED'}};}}});
 if(realReceipt){
  Object.assign(ctx,{URL,Blob,location:{href:'https://example.test/'},LargeUploadReader:{
   ...ctx.LargeUploadReader,SHA256:class{update(){}hex(){return hash;}}
  }});
  const original=ctx.fetch;
  const input=Object.assign(new Blob(['example']),{name:'rows.csv'});
  element(large?'upload-file':'import-file').files=[input];
  ctx.fetch=async(url,opts)=>{
   if(!(opts?.body instanceof Blob))return original(url,opts);
   const header=JSON.parse((await opts.body.text()).split('\n')[0]);
   writes.push(header);
   const receipt={sha256:hash,request_key:header.request_key,format:'csv',bytes:input.size};
   const result={...state,service:header.service,id:'d'.repeat(32),state:'COMPLETED',source_file:receipt,
    metadata:{...header.metadata,_source_file:receipt},report_id:10};
   return response({result,source_file:writes.length<=incomplete?null:receipt});
  };
  run('raw-source-upload',ctx);
 }
 ctx.TextEncoder=TextEncoder;
 if(!large)run('pending-request',ctx);
 run('source-file-preflight',ctx);run(large?'large-upload':'batch-imports',ctx);
 return {element,requests,writes,storage,started,gate,pause:()=>element(pause).events.click(),pauseDisabled:()=>element(pause).disabled,
  begin:()=>element(submit).events.submit({preventDefault(){}}),message:()=>element(status).textContent,
  completed:()=>until(()=>element(large?'upload-controls':'import-new').disabled===false)};
}
(async()=>{
 await profile('row preflight paused at asynchronous EOF',async()=>{
  const ctx=vm.createContext({});run('source-file-preflight',ctx);let paused=false,closed=false;
  async function* iterator(){try{yield {rows:1};paused=true;}finally{closed=true;}}
  await assert.rejects(ctx.SourceFilePreflight.countChunks(iterator(),2,()=>paused),/paused/);assert.equal(closed,true);
 });
 await profile('raw hashing paused at asynchronous EOF, reader released',async()=>{
  let paused=false,cancelled=false,released=false;const ctx=vm.createContext({LargeUploadReader:{SHA256:class{update(){}hex(){return 'hash';}}}});run('raw-source-upload',ctx);
  const reader={read:async()=>{paused=true;return {done:true};},cancel:async()=>{cancelled=true;},releaseLock:()=>{released=true;}};
  await assert.rejects(ctx.RawSourceUpload.hash({stream:()=>({getReader:()=>reader})},()=>paused),/paused/);assert.ok(cancelled&&released);
 });
 for(const kind of ['batch','large']){
  await profile(kind+' raw request cannot report false pause after atomic send',async()=>{
   const h=harness(kind,{raw:true,hold:'raw'});h.begin();await h.started.promise;assert.equal(h.pauseDisabled(),true);h.pause();h.gate.resolve();await h.completed();assert.match(h.message(),/done|Import completed/);assert.deepEqual(h.requests.filter(x=>x==='raw'),['raw']);assert.ok(!Array.from(h.storage.keys()).some(k=>kind==='large'?k.startsWith('aivisiory:large-upload:'):k.endsWith(':raw')));
  });
  await profile(kind+' finalization is atomic, pause disabled',async()=>{
   const h=harness(kind,{hold:'finish'});h.begin();await h.started.promise;assert.equal(h.pauseDisabled(),true);h.pause();h.gate.resolve();await h.completed();assert.match(h.message(),/done|Import completed/);
  });
  await profile(kind+' pause during create allows no append or finish',async()=>{
   const h=harness(kind,{hold:'create'});h.begin();await h.started.promise;assert.equal(h.pauseDisabled(),false);h.pause();h.gate.resolve();await h.completed();assert.match(h.message(),/paused|Paused/);assert.ok(!h.requests.includes('append')&&!h.requests.includes('finish'));
  });
  await profile(kind+' pause during append prevents finish',async()=>{
   const h=harness(kind,{hold:'append'});h.begin();await h.started.promise;h.pause();h.gate.resolve();await h.completed();assert.match(h.message(),/paused|Paused/);assert.ok(!h.requests.includes('finish'));
  });
 }
 await profile('batch pause during preflight EOF prevents create',async()=>{
  const h=harness('batch',{hold:'eof',finalRead:true});h.begin();await h.started.promise;h.pause();h.gate.resolve();await h.completed();assert.match(h.message(),/Paused/);assert.ok(!h.requests.includes('create'));
 });
 await profile('batch raw hash pause prevents raw send',async()=>{
  const h=harness('batch',{raw:true,hold:'hash'});h.begin();await h.started.promise;h.pause();h.gate.resolve();await h.completed();assert.match(h.message(),/Paused/);assert.ok(!h.requests.includes('raw'));
 });
 await profile('large pause while reconciling open dataset prevents writes',async()=>{
  const h=harness('large',{preexisting:true,hold:'status'});h.begin();await h.started.promise;h.pause();h.gate.resolve();await h.completed();assert.match(h.message(),/paused/);assert.ok(!h.requests.some(x=>['create','append','finish','raw'].includes(x)));
 });
 for(const kind of ['batch','large']){
  await profile(kind+' receipt mismatch retains key until confirmed retry',async()=>{
   const h=harness(kind,{raw:true,realReceipt:true});
   h.begin();await h.completed();
   const slot=()=>Array.from(h.storage.keys()).find(k=>kind==='large'?k.startsWith('aivisiory:large-upload:'):k.endsWith(':raw'));
   assert.ok(slot());
   assert.match(kind==='large'?h.element('upload-error').textContent:h.message(),/Check history/);
   h.begin();await h.completed();
   assert.equal(h.writes.length,2);
   assert.match(h.writes[0].request_key,/^[0-9a-f]{32}$/);
   assert.equal(h.writes[0].request_key,h.writes[1].request_key);
   assert.match(h.message(),/done|Import completed/);
   assert.equal(slot(),undefined);
  });
 }
 for(const [field,next] of [['start','2026-09-01'],['service','ga4'],['context','{"property":"private.test"}']]){
  await profile('batch independent keys for changed '+field,async()=>{
   const h=harness('batch',{raw:true,realReceipt:true,incomplete:2});
   const input=h.element('import-'+field),original=input.value;
   const send=async()=>{h.begin();await h.completed();};
   await send();input.value=next;await send();
   assert.equal(h.writes.length,2);
   assert.notEqual(h.writes[0].request_key,h.writes[1].request_key);
   assert.ok(!JSON.stringify([...h.storage]).includes('private.test'));
   input.value=original;await send();
   assert.equal(h.writes[2].request_key,h.writes[0].request_key);
   input.value=next;await send();
   assert.equal(h.writes[3].request_key,h.writes[1].request_key);
   assert.ok(![...h.storage.keys()].some(k=>k.endsWith(':raw')));
  });
 }
 for(const [label,options,erase] of [
  ['missing saved id',{preexisting:true,saved:{id:'gone'}},false],
  ['different file',{preexisting:true,saved:{id:'test-id',hash:'c'.repeat(64)}},false],
  ['same file with different period',{preexisting:true,saved:{metadata:{start:'2026-09-01',end:'2026-09-30'}}},false],
  ['replacement after confirmation',{preexisting:true,listed:[{id:'other',state:'OPEN'}]},false],
  ['visible open upload',{preexisting:true},true],
  ['verified saved id',{preexisting:true,saved:{id:'test-id'}},true],
  ['lost create response',{preexisting:true,saved:{}},true]
 ]){
  await profile('discard '+label,async()=>{
   const h=harness('large',options);
   h.element('upload-confirm').checked=true;
   await h.element('upload-discard-form').events.submit({preventDefault(){}});
   assert.equal(h.requests.filter(a=>a==='erase').length,erase?1:0);
   if(erase){
    const request=h.writes.find(data=>data.action==='erase');
    assert.equal(request.id,'test-id');
    assert.equal(request.expected_state,'OPEN');
   }
   assert.equal(h.element('upload-confirm').checked,false);
  });
 }
 await profile('batch locks cancel while switching sessions',async()=>{
  const h=harness('batch',{preexisting:true,hold:'status'});
  const select=h.element('import-sessions');
  await until(()=>select.value==='test-id');
  select.value='other';
  const switching=select.events.change();
  await h.started.promise;
  const locked=h.element('import-cancel').disabled;
  await h.element('import-cancel').events.click();
  h.gate.resolve();await switching;
  assert.equal(locked,true);
  assert.ok(!h.requests.includes('cancel'));
  assert.equal(select.value,'');
  assert.equal(h.element('import-resume').disabled,true);
 });
 console.log(JSON.stringify({status:failures?'FAIL':'PASS',profiles:checks,failures,scope:'real JavaScript in Node, deferred transport/DOM doubles; no PHP/MySQL/browser'}));if(failures)process.exitCode=1;
})().catch(e=>{console.error(e);process.exitCode=1;});
