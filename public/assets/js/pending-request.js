'use strict';
/* Session storage contains only random keys, SHA-256 digests and conflict flags. */
((root)=>{
 function create({name,crypto,storage,confirmReset}){
  const persistent=Boolean(crypto?.subtle&&typeof TextEncoder!=='undefined');
  const memory=new Map(),limit=16;
  // One controller per form. Keep only digests and keys in the live page when Web Crypto is available.
  let needsSync=false;
  const fresh=new Set();
  function remember(rows){
   memory.clear();
   for(const row of rows)memory.set(row.digest,row);
  }
  const randomKey=()=>{const bytes=new Uint8Array(16);crypto.getRandomValues(bytes);return [...bytes].map(b=>b.toString(16).padStart(2,'0')).join('');};
  const valid=row=>row&&typeof row==='object'&&!Array.isArray(row)&&
   Object.keys(row).sort().join(',')==='digest,key,version'&&[0,1].includes(row.version)&&
   typeof row.digest==='string'&&/^[a-f0-9]{64}$/.test(row.digest)&&typeof row.key==='string'&&/^[a-f0-9]{32}$/.test(row.key);
  function read(){
   if(!persistent)return [...memory.values()];
   if(needsSync)write([...memory.values()]);
   const raw=storage().getItem(name);
   if(raw===null){
    const rows=[...memory.values()];
    if(rows.length)write(rows);
    return rows;
   }
   if(raw.length>4096)return null;
   let data;
   try{data=JSON.parse(raw);}catch(_){return null;}
   const rows=Array.isArray(data)?data:[data];
   if(!rows.length||rows.length>limit||!rows.every(valid))return null;
   for(const field of ['digest','key'])if(new Set(rows.map(row=>row[field])).size!==rows.length)return null;
   remember(rows);
   return rows;
  }
  function write(rows){
   if(persistent){
    if(!rows.length)storage().removeItem(name);
    else storage().setItem(name,JSON.stringify(rows.length===1?rows[0]:rows));
   }
   remember(rows);
   needsSync=false;
  }
  async function keyFor(fingerprint){
   let digest=fingerprint,rows;
   try{
    if(persistent)digest=[...new Uint8Array(await crypto.subtle.digest('SHA-256',new TextEncoder().encode(fingerprint)))].map(b=>b.toString(16).padStart(2,'0')).join('');
   }catch(_){throw Error('PENDING_STATE_UNAVAILABLE');}
   try{rows=read();}catch(_){
    const known=memory.get(digest);
    if(known?.version!==1)throw Error('PENDING_STATE_UNAVAILABLE');
    fresh.delete(known.key);
    return known.key;
   }
   if(!rows){
    if(!confirmReset())throw Error('PENDING_STATE_INVALID');
    rows=[];
   }
   const existing=rows.find(row=>row.digest===digest);
   if(existing?.version===1){fresh.delete(existing.key);return existing.key;}
   if(existing){
    if(!confirmReset())throw Error('PENDING_STATE_INVALID');
    rows=rows.filter(row=>row!==existing);
   }
   // Never silently discard another request whose server outcome is unknown.
   if(rows.length>=limit)throw Error('PENDING_STATE_UNAVAILABLE');
   const key=randomKey();
   try{write([...rows,{version:1,key,digest}]);}catch(_){throw Error('PENDING_STATE_UNAVAILABLE');}
   fresh.add(key);
   return key;
  }
  function settle(key,conflicted){
   fresh.delete(key);
   let rows;
   try{rows=read();}catch(_){rows=[...memory.values()];}
   if(!rows?.some(row=>row.key===key))return;
   const next=conflicted?rows.map(row=>row.key===key?{...row,version:0}:row):rows.filter(row=>row.key!==key);
   try{write(next);}catch(_){
    remember(next);
    needsSync=true;
   }
  }
  function rejected(key,status){
   // A refusal on a retry cannot rule out a prior successful commit.
   if(fresh.has(key)&&[0,400,401,403,413,415,422,429].includes(status))settle(key,false);
  }
  return Object.freeze({keyFor,rejected,complete:key=>settle(key,false),conflict:key=>settle(key,true),persistent});
 }
 function forWorkspace(c,scope){
  if(!c.identity_user||!c.project)throw Error('PENDING_STATE_UNAVAILABLE');
  return create({
   name:['aivisiory','pending','v2',c.identity_user,c.project,scope].join(':'),
   crypto:root.crypto,storage:()=>root.sessionStorage,
   confirmReset:()=>root.confirm(c.service_errors?.pending_reset_confirmation||'Check report history before starting a separate analysis. Continue?')
  });
 }
 // A partial response cannot establish whether the report was committed.
 function confirmed(status,data){
  const result=data?.saved?.result;
  return ((status===201&&data?.replayed===false)||(status===200&&data?.replayed===true))&&
   Number.isSafeInteger(data.report_id)&&data.report_id>0&&data.saved?.id===data.report_id&&
   data.billing_status==='NOT_BILLABLE'&&data.charged_cents===0&&
   !!result&&typeof result==='object'&&!Array.isArray(result)&&Object.keys(result).length>0;
 }
 const exported=Object.freeze({create,forWorkspace,confirmed});if(typeof module!=='undefined'&&module.exports)module.exports=exported;else root.AIVPendingRequests=exported;
})(globalThis);
