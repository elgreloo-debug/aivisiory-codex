'use strict';
const assert=require('node:assert/strict'),{webcrypto}=require('node:crypto'),{create}=require('../public/assets/js/pending-request.js');
(async()=>{
 let n=0;const map=new Map(),store={getItem:k=>map.get(k)??null,setItem:(k,v)=>map.set(k,v),removeItem:k=>map.delete(k)},name='own-project';
 const manager=(extra={})=>create({name,crypto:webcrypto,storage:()=>store,confirmReset:()=>false,...extra});
 const body='{"csrf":"private-csrf-do-not-store","data":{"html":"private source","page_url":"https://private.invalid/"}}';
 let a=manager(),key=await a.keyFor(body);assert.match(key,/^[a-f0-9]{32}$/);n++;
 assert.equal(await a.keyFor(body),key);n++;
 assert.equal(await manager().keyFor(body),key);n++;
 const raw=map.get(name),record=JSON.parse(raw);assert.deepEqual(Object.keys(record).sort(),['digest','key','version']);n++;assert.match(record.digest,/^[a-f0-9]{64}$/);n++;
 for(const secret of ['private-csrf-do-not-store','private source','https://private.invalid/']){assert(!raw.includes(secret));n++;}
 const changed=await manager().keyFor(body+' ');assert.notEqual(changed,key);n++;a.complete(key);assert.equal(JSON.parse(map.get(name)).key,changed);n++;
 a=manager();key=await a.keyFor(body);a.complete(key);assert.equal(JSON.parse(map.get(name)).key,changed);n++;
 assert.equal(await manager().keyFor(body+" "),changed);n++;a.complete(changed);assert(!map.has(name));n++;
 const parallel=manager();const pair=await Promise.all([parallel.keyFor(body),parallel.keyFor(body)]);assert.equal(pair[0],pair[1]);n++;
 map.set(name,'malformed');await assert.rejects(()=>manager().keyFor(body),/PENDING_STATE_INVALID/);n++;assert.equal(map.get(name),'malformed');n++;
 let confirms=0;await manager({confirmReset:()=>{confirms++;return true;}}).keyFor(body);assert.equal(confirms,1);n++;assert.equal(JSON.parse(map.get(name)).version,1);n++;
 for(const invalid of [JSON.stringify({version:1,key:'a'.repeat(32),digest:'b'.repeat(64),extra:true}),JSON.stringify({version:2,key:'a'.repeat(32),digest:'b'.repeat(64)}),'x'.repeat(1025)]){map.set(name,invalid);await assert.rejects(()=>manager().keyFor(body),/PENDING_STATE_INVALID/);n++;}
 await assert.rejects(()=>manager({storage:()=>{throw Error('blocked');}}).keyFor(body),/PENDING_STATE_UNAVAILABLE/);n++;
 await assert.rejects(()=>manager({storage:()=>({...store,setItem:()=>{throw Error('quota');}}),confirmReset:()=>true}).keyFor(body),/PENDING_STATE_UNAVAILABLE/);n++;
 let touched=false;const fallback=create({name,crypto:{getRandomValues:a=>webcrypto.getRandomValues(a)},storage:()=>{touched=true;throw Error('unused');},confirmReset:()=>false});assert(!fallback.persistent);n++;
 assert.equal(await fallback.keyFor(body),await fallback.keyFor(body));n++;assert(!touched);n++;
 // A fallback browser must also respect an explicitly reported idempotency conflict.
 let fallbackConfirms=0,allowFallbackReset=false;
 const recovery=create({name,crypto:{getRandomValues:a=>webcrypto.getRandomValues(a)},storage:()=>{throw Error('unused');},confirmReset:()=>{fallbackConfirms++;return allowFallbackReset;}});
 const initial=await recovery.keyFor(body);
 recovery.conflict('f'.repeat(32));assert.equal(await recovery.keyFor(body),initial);n++;
 recovery.conflict(initial);await assert.rejects(()=>recovery.keyFor(body),/PENDING_STATE_INVALID/);n++;
 const second=await recovery.keyFor(body+" changed");assert.notEqual(initial,second);n++;
 await assert.rejects(()=>recovery.keyFor(body),/PENDING_STATE_INVALID/);n++;
 assert.equal(second,await recovery.keyFor(body+" changed"));n++;
 assert.equal(fallbackConfirms,2);n++;
 allowFallbackReset=true;const renewed=await recovery.keyFor(body);assert.notEqual(renewed,initial);n++;
 assert.equal(fallbackConfirms,3);n++;recovery.conflict(initial);assert.equal(await recovery.keyFor(body),renewed);n++;
 recovery.complete(renewed);assert.notEqual(await recovery.keyFor(body),renewed);n++;
 const cleanup=manager({confirmReset:()=>true});key=await cleanup.keyFor(body);cleanup.complete(key);cleanup.complete(key);assert(!map.has(name));n++;
 const other=manager({name:'other-project'});key=await other.keyFor(body);const original=manager();const own=await original.keyFor(body);assert.notEqual(key,own);n++;original.complete(own);assert.equal(JSON.parse(map.get('other-project')).key,key);n++;
 const account=manager();const accountKey=await account.keyFor(body);assert.notEqual(await manager().keyFor(body.replace('private-csrf-do-not-store','different-session')),accountKey);n++;
 account.complete(accountKey);account.complete(await account.keyFor(body.replace("private-csrf-do-not-store","different-session")));assert(!map.has(name));n++;
 let read=false;await assert.rejects(()=>manager({crypto:{getRandomValues:a=>webcrypto.getRandomValues(a),subtle:{digest:async()=>{throw Error('digest unavailable');}}},storage:()=>{read=true;return store;}}).keyFor(body),/PENDING_STATE_UNAVAILABLE/);n++;assert(!read);n++;
 const refusedCleanup=manager({storage:()=>({...store,removeItem:()=>{throw Error('blocked');}})});key=await refusedCleanup.keyFor(body);refusedCleanup.complete(key);assert.equal(await manager().keyFor(body),key);n++;
 const conflicted=manager();key=await conflicted.keyFor(body);conflicted.conflict(key);assert.equal(JSON.parse(map.get(name)).version,0);n++;await assert.rejects(()=>conflicted.keyFor(body),/PENDING_STATE_INVALID/);n++;
 const afterConflict=await manager({confirmReset:()=>true}).keyFor(body);assert.notEqual(afterConflict,key);n++;conflicted.conflict(key);assert.equal(JSON.parse(map.get(name)).key,afterConflict);n++;
 const {refusal,refusalText}=require('../public/assets/js/pending-request.js');
 const pending=manager({name:'bounded'});
 const keys=[];
 for(let i=0;i<16;i++)keys.push(await pending.keyFor(body+i));
 await assert.rejects(()=>pending.keyFor(body+'overflow'),/PENDING_STATE_UNAVAILABLE/);n++;
 for(let i=0;i<16;i++){assert.equal(await pending.keyFor(body+i),keys[i]);n++;}
 pending.complete(keys[3]);
 assert(!keys.includes(await pending.keyFor(body+'overflow')));n++;
 for(const [status,error] of [[401,'UNAUTHENTICATED'],[403,'FORBIDDEN'],[413,'REQUEST_TOO_LARGE'],[429,'RATE_LIMIT'],[503,'SERVICE_UNAVAILABLE']]){
  const r=manager({name:'status'+status}),k=await r.keyFor(body);
  const response={status,json:async()=>{throw Error('not JSON');}};
  assert.equal(await refusal(response,r,k),error);n++;
  const retried=await r.keyFor(body);assert.equal(retried===k,status===503);n++;
  assert.equal(await r.keyFor(body),retried);n++;
  await refusal(response,r,retried);
  assert.equal(await r.keyFor(body),retried);n++;
 }
 for(const lang of ['en','ru','uk','ua']){
  const msg=refusalText({lang},'FORM_EXPIRED');
  assert(msg.startsWith(({en:'This form',ru:'Форма устарела',uk:'Форма застаріла',ua:'Форма застаріла'})[lang]));n++;
 }
 console.log(JSON.stringify({status:'PASS',checks:n,scope:'Tab-local pending key,digest privacy,reload reuse,edited input,concurrency,corruption consent,storage failure,fallback, conflict consent and matched cleanup'}));
})().catch(e=>{console.error(e);process.exitCode=1;});
