'use strict';
(()=>{
 const c=JSON.parse(document.getElementById('large-dataset-config').textContent),t=c.upload,by=id=>document.getElementById(id),R=globalThis.LargeUploadReader;
 const slot=`aivisiory:large-upload:v1:${c.tenant_id}:${c.user_id}:${c.project_id}`;let busy=false,stopped=false,pausable=false,pending=null;
 class UploadError extends Error {constructor(message,field){super(message);this.field=field;}}
 try{const saved=JSON.parse(localStorage.getItem(slot)||'null');if(saved&&saved.version===1&&/^[a-f0-9]{32}$/.test(saved.key)&&/^[a-f0-9]{64}$/.test(saved.hash))pending=saved;}catch{by('upload-storage').textContent=t.storage;}
 function save(){try{if(pending)localStorage.setItem(slot,JSON.stringify(pending));else localStorage.removeItem(slot);}catch{by('upload-storage').textContent=t.storage;}}
 function message(text){by('upload-status').textContent=text;}
 function clear(){by('upload-error').textContent='';for(const id of ['upload-file','upload-start','upload-end','upload-currency','upload-confirm']){by(id).removeAttribute('aria-invalid');by(id).removeAttribute('aria-describedby');}by('upload-file').setAttribute('aria-describedby','upload-help');}
 function error(e){message('');by('upload-error').textContent=e.message==='ROW_LIMIT'?c.row_limit_error:e instanceof UploadError?e.message:(t[e.message]||c.fallback);const fieldId=e.field||(['size','format','encoding','record','depth','limit','empty','native_size','ROW_LIMIT'].includes(e.message)?'upload-file':null),field=by(fieldId||'upload-error');if(fieldId){field.setAttribute('aria-invalid','true');field.setAttribute('aria-describedby',fieldId==='upload-file'?'upload-help upload-error':'upload-error');}field.focus();}
 function working(value,allowPause=false){busy=value;pausable=value&&allowPause;by('upload-controls').disabled=value;by('upload-pause').disabled=!pausable||stopped;by('upload-discard').disabled=value;by('dataset-controls').disabled=value;by('delete-controls').disabled=value;by('dataset-upload').setAttribute('aria-busy',String(value));}
 function checkPause(){if(stopped)throw Error('paused');}
 function lockPause(){checkPause();pausable=false;by('upload-pause').disabled=true;}
 async function api(action,extra={},post=true){const controller=new AbortController(),timer=setTimeout(()=>controller.abort(),action==='erase'?180000:20000);try{const data={project_id:c.project_id,lang:c.lang,action,...extra};const response=await fetch('/aivisiory/api/large-datasets'+(post?'':'?'+new URLSearchParams(data)),post?{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({...data,csrf:c.csrf}),signal:controller.signal}:{signal:controller.signal});const body=await response.json();if(!response.ok)throw new UploadError(typeof body.message==='string'?body.message:c.fallback);return body;}catch(e){if(e instanceof UploadError)throw e;throw new UploadError(navigator.onLine?c.fallback:c.text.offline);}finally{clearTimeout(timer);}}
 const random=()=>Array.from(crypto.getRandomValues(new Uint8Array(16)),n=>n.toString(16).padStart(2,'0')).join('');
 async function refresh(){const result=await api('list',{},false);c.items=result.items;window.dispatchEvent(new CustomEvent('large-datasets-changed',{detail:result.items}));}
 const same=(a,b)=>a.service===b.service&&JSON.stringify(a.metadata)===JSON.stringify(b.metadata)&&a.hash===b.hash;
 for(const id of ['upload-file','upload-start','upload-end','upload-currency','upload-confirm']){
  by(id).addEventListener('input',()=>{if(!busy&&(by(id).hasAttribute('aria-invalid')||(id==='upload-start'&&by('upload-end').hasAttribute('aria-invalid'))))clear();});
 }
 by('dataset-upload').addEventListener('submit',async e=>{e.preventDefault();if(busy)return;clear();const file=by('upload-file').files[0];if(!file){error(new UploadError(t.choose_file,'upload-file'));return;}if(file.size===0){error(new UploadError(t.empty,'upload-file'));return;}try{SourceFilePreflight.validate(file,c.source_file_bytes);}catch(problem){error(problem.message==='FILE_SIZE'?new UploadError(t.source_size,'upload-file'):problem);return;}
  const service=by('upload-service').value,metadata={start:by('upload-start').value,end:by('upload-end').value};if(!by('upload-start').validity.valid||!metadata.start){error(new UploadError(t.settings,'upload-start'));return;}if(!by('upload-end').validity.valid||!metadata.end||metadata.end<metadata.start){error(new UploadError(t.settings,'upload-end'));return;}if(service==='ga4'){metadata.currency=by('upload-currency').value;if(!/^[A-Z]{3}$/.test(metadata.currency)){error(new UploadError(t.settings,'upload-currency'));return;}}
  stopped=false;working(true,true);by('upload-confirm').checked=false;
  try{
   let percent=-1;message(t.scan);by('upload-progress').value=0;const info=await R.inspect(file,()=>stopped,value=>{const next=Math.floor(value*100);if(next!==percent){percent=next;by('upload-progress').value=next;}},c.row_limit);if(stopped)throw Error('paused');
   if(info.native){if(info.service!==service||info.native.header.period?.start!==metadata.start||info.native.header.period?.end!==metadata.end||(service==='ga4'&&info.native.header.response?.metadata?.currencyCode!==metadata.currency))throw new UploadError(t.settings,'upload-file');}
   const createMetadata=info.native?{...metadata,native:info.native}:metadata;
   if(pending?.id){await refresh();checkPause();if(!c.items.some(item=>item.id===pending.id)){pending=null;save();}}
   const candidate={version:1,key:random(),hash:info.hash,service,metadata};if(pending&&!same(pending,candidate))throw new UploadError(t.mismatch,'upload-file');
   if(!pending){const open=c.items.find(item=>item.state==='OPEN');if(open){const state=await api('status',{id:open.id},false);checkPause();if(state.source_sha256!==info.hash||open.service!==service||open.period.start!==metadata.start||open.period.end!==metadata.end||(open.currency||null)!==(metadata.currency||null))throw new UploadError(t.mismatch,'upload-file');candidate.id=open.id;}pending=candidate;save();}
   checkPause();if(c.raw_source){if(pending.id){const prior=await api('status',{id:pending.id},false);if(!prior.source_file)throw new UploadError(c.raw_source_error,'upload-file');pending.key=prior.source_file.request_key;}
    lockPause();const done=await RawSourceUpload.send('/aivisiory/api/large-datasets',{csrf:c.csrf,project_id:c.project_id,service,metadata,request_key:pending.key,format:R.format(file),lang:c.lang,sha256:info.hash},file,{kind:'large',id:pending.id,rows:info.rows});pending.id=done.result.id;save();pending=null;save();by('upload-progress').value=100;message(t.done);await refresh();return;}
   const state=pending.id?await api('status',{id:pending.id},false):await api('create',{service,metadata:createMetadata,source_sha256:info.hash,request_key:pending.key});pending.id=state.id;save();if(state.source_sha256!==info.hash)throw new UploadError(t.mismatch,'upload-file');
   if(state.state!=='COMPLETED'){
    checkPause();let sequence=0,count=0;by('upload-progress').value=0;
    for await(const chunk of R.chunks(file,()=>stopped,undefined,info)){if(stopped)throw Error('paused');const ack=await api('append',{id:pending.id,sequence,...chunk.payload});sequence++;count+=chunk.rows;by('upload-progress').value=count/info.rows*100;message(`${t.sending}: ${Math.max(count,ack.rows)} / ${info.rows}`);if(stopped)throw Error('paused');}
    lockPause();await api('finish',{id:pending.id,rows:info.rows,chunks:info.chunks,source_sha256:info.hash});
   }
   pausable=false;by('upload-pause').disabled=true;pending=null;save();by('upload-progress').value=100;message(t.done);await refresh();
  }catch(err){working(false);if(err.message==='paused'){message(t.paused);}else error(err.message==='IMPORT_RECEIPT_MISMATCH'?new UploadError(err.userMessage):err);}finally{working(false);}
 });
 by('upload-pause').addEventListener('click',()=>{if(!busy||!pausable||stopped)return;stopped=true;by('upload-pause').disabled=true;});
 by('upload-discard-form').addEventListener('submit',async e=>{e.preventDefault();if(busy)return;clear();if(!by('upload-confirm').checked){error(new UploadError(t.cancel_needed,'upload-confirm'));return;}working(true);try{
  // Consume confirmation once. A refreshed list must never retarget it.
  by('upload-confirm').checked=false;
  const visible=c.items.filter(item=>item.state==='OPEN');
  const expected=pending?.id||(visible.length===1?visible[0].id:null);
  await refresh();
  const open=c.items.filter(item=>item.state==='OPEN');
  if(expected&&!open.some(item=>item.id===expected)){
   if(pending?.id===expected){pending=null;save();}
   throw new UploadError(t.no_pending);
  }
  if(!expected&&!pending)throw new UploadError(t.no_pending);
  if(!expected&&!open.length){pending=null;save();message(t.discarded);return;}
  if(!expected&&open.length!==1)throw new UploadError(t.mismatch);
  const item=expected?open.find(row=>row.id===expected):open[0];
  const id=item.id;
  if(pending&&(pending.service!==item.service||pending.metadata?.start!==item.period?.start||
     pending.metadata?.end!==item.period?.end||(pending.metadata?.currency||null)!==(item.currency||null)))
   throw new UploadError(t.mismatch);
  const state=await api('status',{id},false);
  if(state.id!==id||state.state!=='OPEN'||state.service!==item.service)throw new UploadError(t.no_pending);
  if(pending&&state.source_sha256!==pending.hash)throw new UploadError(t.mismatch);
  await api('erase',{id,expected_state:'OPEN',confirmation:'DELETE LARGE DATASET'});pending=null;save();by('upload-confirm').checked=false;by('upload-progress').value=0;await refresh();message(t.discarded);
 }catch(err){error(err);}finally{working(false);}});
 window.addEventListener('offline',()=>{if(busy&&pausable){stopped=true;by('upload-pause').disabled=true;}});if(pending)message(t.paused);
})();
