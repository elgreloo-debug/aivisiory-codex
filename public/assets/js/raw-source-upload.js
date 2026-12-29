'use strict';
(()=>{
 const hash=async(file,stop=()=>false)=>{const h=new LargeUploadReader.SHA256(),reader=file.stream().getReader();try{for(;;){if(stop())throw Error('paused');const r=await reader.read();if(stop())throw Error('paused');if(r.done)break;h.update(r.value);}return h.hex();}finally{await reader.cancel().catch(()=>{});reader.releaseLock();}};
 const receiptMessage=lang=>({
  ru:'Не удалось подтвердить импорт. Проверьте историю перед повторной отправкой.',
  uk:'Не вдалося підтвердити імпорт. Перевірте історію перед повторним надсиланням.',
  en:'Import could not be confirmed. Check history before retrying.'
 }[lang==='ua'?'uk':lang]||'Import could not be confirmed. Check history before retrying.');
 function verify(body,header,file,{kind,id,rows}){
  const result=body?.result;
  const matches=r=>r?.sha256===header.sha256&&r?.request_key===header.request_key&&
    r?.format===header.format&&r?.bytes===file.size;
  const confirmed=matches(body?.source_file)&&result?.state==='COMPLETED'&&
    typeof result.id==='string'&&/^[a-f0-9]{32}$/.test(result.id)&&
    (id==null||result.id===id)&&result.service===header.service&&
    Number.isSafeInteger(rows)&&rows>0&&result.rows===rows&&
    (kind==='batch'?matches(result.metadata?._source_file)&&Number.isSafeInteger(result.report_id)&&result.report_id>0:
     kind==='large'&&matches(result.source_file)&&result.source_sha256===header.sha256);
  if(!confirmed){
   const error=Error('IMPORT_RECEIPT_MISMATCH');
   error.userMessage=receiptMessage(header.lang);
   throw error;
  }
  return body;
 }
 async function send(url,header,file,expected){
  const target=new URL(url,location.href);
  target.searchParams.set('lang',header.lang||'en');
  const response=await fetch(target,{
   method:'POST',credentials:'same-origin',
   headers:{'Content-Type':'application/vnd.aivisiory.source'},
   body:new Blob([JSON.stringify(header)+'\n',file])
  });
  const body=await response.json().catch(()=>null);
  if(!response.ok){
   const e=Error(body?.error||'SERVICE_UNAVAILABLE');
   e.userMessage=body?.message;
   throw e;
  }
  return verify(body,header,file,expected);
 }
 globalThis.RawSourceUpload=Object.freeze({hash,send});
})();
