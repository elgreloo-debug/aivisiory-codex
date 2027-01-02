'use strict';
/* Session storage contains only random keys, SHA-256 digests and conflict flags. */
((root)=>{
 const prefix='aivisiory:recovery:v1:',ttl=24*60*60*1000;
 const hex=bytes=>[...new Uint8Array(bytes)].map(b=>b.toString(16).padStart(2,'0')).join('');
 // Keep the deadline through body decoding. Aborting a read cannot undo a commit.
 function deadline(){
  const controller=new AbortController();
  const timer=setTimeout(()=>controller.abort(),65000);
  return {signal:controller.signal,clear:()=>clearTimeout(timer)};
 }
 function timeoutText(lang){
  if(lang==='ru')return 'Ответ не получен. Проверьте историю или повторите с теми же данными. Сохранённый отчёт откроется без дублирования.';
  if(lang==='ua'||lang==='uk')return 'Відповідь не надійшла. Перевірте історію або повторіть із тими самими даними. Збережений звіт відкриється без дублювання.';
  return 'No response received. Check history or retry with the same input. An existing report will reopen without a duplicate.';
 }
 function create({name,crypto,storage,confirmReset,recovery}){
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
  const slots=new Map();
  function recover(slot){
   if(!slot)return null;
   let raw;
   try{raw=recovery().getItem(slot);}catch(_){return null;}
   if(raw===null)return null;
   let entry;
   try{if(raw.length<256)entry=JSON.parse(raw);}catch(_){}
   if(!entry||typeof entry.key!=='string'||!/^[a-f0-9]{32}$/.test(entry.key)||
      !Number.isSafeInteger(entry.until)||entry.until>Date.now()+ttl){
    if(!confirmReset())throw Error('PENDING_STATE_INVALID');
    return null;
   }
   return entry.until>Date.now()?entry.key:null;
  }
  function backup(slot,key){
   if(!slot)return;
   slots.set(key,slot);
   try{
    const store=recovery();
    store.setItem(slot,JSON.stringify({key,until:Date.now()+ttl}));
   }catch(_){/* The tab still holds its own retry key. */}
  }
  function markShared(slot,key){
   if(!slot)return;
   try{
    const store=recovery(),entry=JSON.parse(store.getItem(slot));
    if(entry?.key===key&&!entry.shared){
     // Another tab may have committed even if the original sender gets a refusal.
     store.setItem(slot,JSON.stringify({key,until:entry.until,shared:true}));
    }
   }catch(_){/* Keep the tab's own key if shared storage is unavailable. */}
  }
  function forget(key,refused){
   const slot=slots.get(key);
   if(!slot)return;
   slots.delete(key);
   const remove=()=>{
    try{
     const store=recovery(),entry=JSON.parse(store.getItem(slot));
     if(entry?.key===key&&!(refused&&entry.shared))store.removeItem(slot);
    }catch(_){}
   };
   // Serialize a refusal with another tab's read and claim of the same key.
   if(refused&&root.navigator?.locks?.request){
    root.navigator.locks.request(slot,remove).catch(()=>{});
   }else remove();
  }
  async function keyFor(fingerprint){
   let digest=fingerprint,slot=null;
   try{
    if(persistent){
     const hash=async value=>hex(await crypto.subtle.digest('SHA-256',new TextEncoder().encode(value)));
     digest=await hash(fingerprint);
     // Hash the scope too. No user IDs, input, cookies or CSRF values are stored here.
     if(recovery)slot=prefix+await hash(name+'|'+digest);
    }
   }catch(_){throw Error('PENDING_STATE_UNAVAILABLE');}
   const claim=()=>claimKey(digest,slot);
   return slot&&root.navigator?.locks?.request?root.navigator.locks.request(slot,claim):claim();
  }
  function claimKey(digest,slot){
   let rows;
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
   if(existing?.version===1){
    fresh.delete(existing.key);
    if(slot){slots.set(existing.key,slot);markShared(slot,existing.key);}
    return existing.key;
   }
   if(existing){
    if(!confirmReset())throw Error('PENDING_STATE_INVALID');
    rows=rows.filter(row=>row!==existing);
   }
   // Never silently discard another request whose server outcome is unknown.
   if(rows.length>=limit)throw Error('PENDING_STATE_UNAVAILABLE');
   const recovered=existing?null:recover(slot);
   const key=recovered||randomKey();
   try{write([...rows,{version:1,key,digest}]);}catch(_){throw Error('PENDING_STATE_UNAVAILABLE');}
   if(recovered){slots.set(key,slot);markShared(slot,key);}
   else{fresh.add(key);backup(slot,key);}
   return key;
  }
  function settle(key,conflicted,refused=false){
   fresh.delete(key);
   forget(key,refused);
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
   if(fresh.has(key)&&[0,400,401,403,413,415,422,429].includes(status))settle(key,false,true);
  }
  return Object.freeze({keyFor,rejected,complete:key=>settle(key,false),conflict:key=>settle(key,true),persistent});
 }
 function forWorkspace(c,scope){
  if(!c.identity_user||!c.project)throw Error('PENDING_STATE_UNAVAILABLE');
  // Remove expired entries on workspace startup, without touching unrelated storage.
  try{
   const store=root.localStorage;
   for(let i=store.length-1;i>=0;i--){
    const slot=store.key(i);
    if(!slot?.startsWith(prefix))continue;
    const raw=store.getItem(slot);
    try{
     const entry=JSON.parse(raw);
     if(entry?.until<=Date.now()&&store.getItem(slot)===raw)store.removeItem(slot);
    }catch(_){}
   }
  }catch(_){}
  return create({
   name:['aivisiory','pending','v2',c.identity_user,c.project,scope].join(':'),
   crypto:root.crypto,storage:()=>root.sessionStorage,recovery:()=>root.localStorage,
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
 function reportFailure(status,body){
  if(status===401)return 'UNAUTHENTICATED';
  if(status===403)return body?.reason==='FORM_EXPIRED'?'FORM_EXPIRED':'FORBIDDEN';
  if(status===429)return body?.error==='SYNCHRONOUS_ANALYSIS_BUSY'?'SYNCHRONOUS_ANALYSIS_BUSY':'RATE_LIMIT';
  if(status===413)return 'REQUEST_TOO_LARGE';
  return typeof body?.error==='string'&&body.error?body.error:'SERVICE_UNAVAILABLE';
 }
 const expiredForm={
   en:'This form has expired. Copy your input before refreshing the page. Check report history before submitting again.',
   ru:'Форма устарела. Скопируйте введённые данные перед обновлением страницы. Перед повторной отправкой проверьте историю отчётов.',
   uk:'Форма застаріла. Скопіюйте введені дані перед оновленням сторінки. Перед повторним надсиланням перевірте історію звітів.'
 };
 async function refusal(response,retry,key,messageId){
  const body=await response.json().catch(()=>null);
  retry.rejected(key,response.status);
  if(response.status===409&&body?.error==='IDEMPOTENCY_CONFLICT')retry.conflict(key);
  const code=reportFailure(response.status,body);
  if(code==='UNAUTHENTICATED'&&root.document){
   const link=root.document.getElementById('workspace-sign-in');
   if(link){
    const target=root.document.getElementById(messageId);
    if(target)target.after(link);
    link.hidden=false;
   }
  }
  return code;
 }
 function refusalText(c,code){
  const e=c.service_errors||{};
  switch(code){
   case 'FORM_EXPIRED':return expiredForm[c.lang==='ua'?'uk':c.lang]||expiredForm.en;
   case 'UNAUTHENTICATED':return e.unauthenticated;
   case 'FORBIDDEN':return e.forbidden;
   case 'RATE_LIMIT':return e.rate_limit;
   case 'SYNCHRONOUS_ANALYSIS_BUSY':return e.analysis_busy;
   case 'REQUEST_TOO_LARGE':return e.request_size;
   default:return null;
  }
 }
 if(root.document?.getElementById('workspace-sign-in')){
  // Never restore a cached workspace under a different signed-in account.
  root.addEventListener('pagehide',event=>{if(event.persisted)root.document.body.hidden=true;});
  root.addEventListener('pageshow',event=>{if(event.persisted)root.location.reload();});
 }
 const exported=Object.freeze({create,forWorkspace,confirmed,refusal,refusalText,deadline,timeoutText});if(typeof module!=='undefined'&&module.exports)module.exports=exported;else root.AIVPendingRequests=exported;
})(globalThis);
