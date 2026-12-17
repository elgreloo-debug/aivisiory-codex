'use strict';
/* Session storage contains only random keys, SHA-256 digests and conflict flags. */
((root)=>{
 function create({name,crypto,storage,confirmReset}){
  const persistent=Boolean(crypto?.subtle&&typeof TextEncoder!=='undefined');
  const memory=new Map(),limit=16;
  const randomKey=()=>{const bytes=new Uint8Array(16);crypto.getRandomValues(bytes);return [...bytes].map(b=>b.toString(16).padStart(2,'0')).join('');};
  const valid=row=>row&&typeof row==='object'&&!Array.isArray(row)&&
   Object.keys(row).sort().join(',')==='digest,key,version'&&[0,1].includes(row.version)&&
   typeof row.digest==='string'&&/^[a-f0-9]{64}$/.test(row.digest)&&typeof row.key==='string'&&/^[a-f0-9]{32}$/.test(row.key);
  function read(){
   if(!persistent)return [...memory.values()];
   const raw=storage().getItem(name);
   if(raw===null)return [];
   if(raw.length>4096)return null;
   let data;
   try{data=JSON.parse(raw);}catch(_){return null;}
   const rows=Array.isArray(data)?data:[data];
   if(!rows.length||rows.length>limit||!rows.every(valid))return null;
   for(const field of ['digest','key'])if(new Set(rows.map(row=>row[field])).size!==rows.length)return null;
   return rows;
  }
  function write(rows){
   if(!persistent){
    memory.clear();
    for(const row of rows)memory.set(row.digest,row);
   }else if(!rows.length)storage().removeItem(name);
   else storage().setItem(name,JSON.stringify(rows.length===1?rows[0]:rows));
  }
  async function keyFor(fingerprint){
   let digest=fingerprint,rows;
   try{
    if(persistent)digest=[...new Uint8Array(await crypto.subtle.digest('SHA-256',new TextEncoder().encode(fingerprint)))].map(b=>b.toString(16).padStart(2,'0')).join('');
    rows=read();
   }catch(_){throw Error('PENDING_STATE_UNAVAILABLE');}
   if(!rows){
    if(!confirmReset())throw Error('PENDING_STATE_INVALID');
    rows=[];
   }
   const existing=rows.find(row=>row.digest===digest);
   if(existing?.version===1)return existing.key;
   if(existing){
    if(!confirmReset())throw Error('PENDING_STATE_INVALID');
    rows=rows.filter(row=>row!==existing);
   }
   // Never silently discard another request whose server outcome is unknown.
   if(rows.length>=limit)throw Error('PENDING_STATE_UNAVAILABLE');
   const key=randomKey();
   try{write([...rows,{version:1,key,digest}]);}catch(_){throw Error('PENDING_STATE_UNAVAILABLE');}
   return key;
  }
  function settle(key,conflicted){
   try{
    const rows=read();
    if(!rows?.some(row=>row.key===key))return;
    write(conflicted?rows.map(row=>row.key===key?{...row,version:0}:row):rows.filter(row=>row.key!==key));
   }catch(_){/* Preserve the last durable key if storage becomes unavailable. */}
  }
  return Object.freeze({keyFor,complete:key=>settle(key,false),conflict:key=>settle(key,true),persistent});
 }
 function forWorkspace(c,scope){
  if(!c.identity_user||!c.project)throw Error('PENDING_STATE_UNAVAILABLE');
  return create({
   name:['aivisiory','pending','v2',c.identity_user,c.project,scope].join(':'),
   crypto:root.crypto,storage:()=>root.sessionStorage,
   confirmReset:()=>root.confirm(c.service_errors?.pending_reset_confirmation||'Check report history before starting a separate analysis. Continue?')
  });
 }
 const exported=Object.freeze({create,forWorkspace});if(typeof module!=='undefined'&&module.exports)module.exports=exported;else root.AIVPendingRequests=exported;
})(globalThis);
