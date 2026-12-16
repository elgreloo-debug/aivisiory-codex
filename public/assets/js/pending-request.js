'use strict';
/* Only a random key and SHA-256 are stored; source data never leaves memory here. */
((root)=>{
 function create({name,crypto,storage,confirmReset}){
  let memory=null;const persistent=Boolean(crypto?.subtle&&typeof TextEncoder!=='undefined');
  const randomKey=()=>{const bytes=new Uint8Array(16);crypto.getRandomValues(bytes);return [...bytes].map(b=>b.toString(16).padStart(2,'0')).join('');};
  const valid=value=>value&&typeof value==='object'&&!Array.isArray(value)&&Object.keys(value).sort().join(',')==='digest,key,version'&&value.version===1&&/^[a-f0-9]{64}$/.test(value.digest)&&/^[a-f0-9]{32}$/.test(value.key);
  async function keyFor(fingerprint){
   if(!persistent){
    if(memory?.conflicted){
     if(!confirmReset())throw Error('PENDING_STATE_INVALID');
     memory=null;
    }
    if(!memory||memory.fingerprint!==fingerprint)memory={fingerprint,key:randomKey()};
    return memory.key;
   }
   let digest;
   try{digest=[...new Uint8Array(await crypto.subtle.digest('SHA-256',new TextEncoder().encode(fingerprint)))].map(b=>b.toString(16).padStart(2,'0')).join('');}
   catch(_){throw Error('PENDING_STATE_UNAVAILABLE');}
   let store,raw,saved=null;
   try{store=storage();raw=store.getItem(name);if(raw!==null&&raw.length<=1024){try{saved=JSON.parse(raw);}catch(_){}}}
   catch(_){throw Error('PENDING_STATE_UNAVAILABLE');}
   if(raw!==null&&!valid(saved)&&memory?.fingerprint!==fingerprint){
    if(!confirmReset())throw Error('PENDING_STATE_INVALID');
    try{store.removeItem(name);}catch(_){throw Error('PENDING_STATE_UNAVAILABLE');}
   }
   const key=memory?.fingerprint===fingerprint?memory.key:valid(saved)&&saved.digest===digest?saved.key:randomKey();
   try{store.setItem(name,JSON.stringify({version:1,key,digest}));}catch(_){throw Error('PENDING_STATE_UNAVAILABLE');}
   memory={fingerprint,key};return key;
  }
  function complete(key){
   if(memory?.key===key)memory=null;
   if(!persistent)return;
   try{const store=storage(),raw=store.getItem(name);if(raw&&raw.length<=1024){const saved=JSON.parse(raw);if(valid(saved)&&saved.key===key)store.removeItem(name);}}catch(_){}
  }
  function conflict(key){
   if(!persistent){if(memory?.key===key)memory.conflicted=true;return;}
   if(memory?.key===key)memory=null;
   try{const store=storage(),raw=store.getItem(name);if(raw&&raw.length<=1024){const saved=JSON.parse(raw);if(valid(saved)&&saved.key===key)store.setItem(name,JSON.stringify({...saved,version:0}));}}catch(_){}
  }
  return Object.freeze({keyFor,complete,conflict,persistent});
 }
 const exported=Object.freeze({create});if(typeof module!=='undefined'&&module.exports)module.exports=exported;else root.AIVPendingRequests=exported;
})(globalThis);
