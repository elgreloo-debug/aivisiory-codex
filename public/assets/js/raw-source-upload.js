'use strict';
(()=>{
 const hash=async(file,stop=()=>false)=>{const h=new LargeUploadReader.SHA256(),reader=file.stream().getReader();try{for(;;){if(stop())throw Error('paused');const r=await reader.read();if(stop())throw Error('paused');if(r.done)break;h.update(r.value);}return h.hex();}finally{await reader.cancel().catch(()=>{});reader.releaseLock();}};
 const send=async(url,header,file)=>{const target=new URL(url,location.href);target.searchParams.set('lang',header.lang||'en');const response=await fetch(target,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/vnd.aivisiory.source'},body:new Blob([JSON.stringify(header)+'\n',file])});const body=await response.json();if(!response.ok){const e=Error(body.error||'SERVICE_UNAVAILABLE');e.userMessage=body.message;throw e;}return body;};
 globalThis.RawSourceUpload=Object.freeze({hash,send});
})();
