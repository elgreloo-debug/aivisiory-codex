'use strict';
// Notify other tabs after a successful sign-in. Never store identity, credentials or report data.
(()=>{
 const signal=document.currentScript.dataset.signin==='1';
 const key='aivisiory:signin:v1';
 let redirected=false;
 function retire(){
  if(redirected)return;
  redirected=true;
  document.documentElement.hidden=true;
  location.replace('/aivisiory/dashboard?lang='+encodeURIComponent(document.documentElement.lang||'en'));
 }
 let channel;
 try{
  channel=new BroadcastChannel(key);
  channel.onmessage=event=>{if(event.data==='signin')retire();};
 }catch(_){}
 let generation;
 try{
  if(signal)localStorage.setItem(key,Array.from(crypto.getRandomValues(new Uint32Array(4))).join('-'));
  generation=localStorage.getItem(key);
  function check(){
   try{if(localStorage.getItem(key)!==generation)retire();}catch(_){}
  }
  window.addEventListener('storage',e=>{if(e.key===key)check();});
  window.addEventListener('pageshow',check);
  document.addEventListener('visibilitychange',check);
 }catch(_){}
 if(signal)channel?.postMessage('signin');
 const dashboard=document.currentScript.dataset.dashboardTab;
 if(dashboard){
  let pending=false;
  async function refreshRole(){
   if(document.hidden||pending||redirected)return;
   pending=true;
   try{
    const result=await fetch('/aivisiory/dashboard',{headers:{'X-Dashboard-Tab':dashboard},cache:'no-store',redirect:'error'});
    if([401,403].includes(result.status))retire();
   }catch(_){/* Offline. All privileged requests still revalidate on the server. */}
   finally{pending=false;}
  }
  document.addEventListener('visibilitychange',refreshRole);
  window.addEventListener('focus',refreshRole);
  window.addEventListener('pageshow',event=>{if(event.persisted)refreshRole();});
 }
})();

// Manual JSON requires opt-in. Ordinary sign-in may carry the current report ID and list filters.
// The key remains in the authorized PHP session, never in Web Storage or the URL.
(()=>{
 const script=document.currentScript,slot='aivisiory:manual-draft:v1';
 const signIn=script.dataset.signin==='1',key=script.dataset.draftKey,restore=script.dataset.restoreKey;
 script.removeAttribute('data-draft-key');script.removeAttribute('data-restore-key');
 const viewSlot='aivisiory:workspace-view:v1';
 const filterSlot=viewSlot+':filters';
 let saved,viewPacket;
 try{
  viewPacket=sessionStorage.getItem(signIn?viewSlot:filterSlot);
  sessionStorage.removeItem(filterSlot);
  if(signIn)sessionStorage.removeItem(viewSlot);
 }catch(_){}
 if(signIn){
  try{saved=sessionStorage.getItem(slot);sessionStorage.removeItem(slot);}catch(_){}
 }
 if(!key)return;
 const by=id=>document.getElementById(id),link=by('workspace-sign-in'),field=by('service-data');
 if(!link||!field)return;
 const token=new URL(link.href).searchParams.get('resume');
 const lang=document.documentElement.lang;
 const [label,failure,restored,again]=({
  ru:['Войти и восстановить введённый JSON','Не удалось восстановить данные.','Черновик восстановлен. Проверьте данные и историю перед отправкой.','Перед входом скопируйте JSON. Файлы нужно выбрать заново.'],
  uk:['Увійти й відновити введений JSON','Не вдалося відновити дані.','Чернетку відновлено. Перевірте дані й історію перед надсиланням.','Перед входом скопіюйте JSON. Файли слід вибрати знову.']
 })[lang]||['Sign in and restore typed JSON','Could not restore input.','Draft restored. Check the input and history before submitting.','Copy JSON before signing in. Select files again.'];
 const announce=(text,error)=>{
  const note=document.createElement('p');note.setAttribute('role',error?'alert':'status');
  note.textContent=text;note.tabIndex=-1;link.after(note);note.focus();
 };
 const decode=value=>Uint8Array.from(atob(value),v=>v.charCodeAt(0));
 const importKey=(value,usage)=>crypto.subtle.importKey('raw',decode(value),'AES-GCM',false,[usage]);
 const button=document.createElement('button');button.id='workspace-restore';button.type='button';button.textContent=label;
 const eligible=()=>!link.hidden&&field.value.trim()&&!by('service-data-file')?.files.length;
 function update(){button.hidden=!eligible();if(!button.hidden)link.after(button);}
 new MutationObserver(update).observe(link,{attributes:true,attributeFilter:['hidden']});
 by('service-form').addEventListener('input',update);
 function gcm(iv,purpose){
  // Leave pre-existing manual drafts readable across a release. A view and
  // its follow-up filters are valid only at their respective recovery steps.
  return purpose?{name:'AES-GCM',iv,additionalData:new TextEncoder().encode(purpose)}:{name:'AES-GCM',iv};
 }
 async function seal(draft,purpose){
   const iv=crypto.getRandomValues(new Uint8Array(12));
   const cipher=new Uint8Array(await crypto.subtle.encrypt(gcm(iv,purpose),await importKey(key,'encrypt'),
    new TextEncoder().encode(JSON.stringify(draft))));
   let binary='';
   for(let i=0;i<cipher.length;i+=8192)binary+=String.fromCharCode(...cipher.subarray(i,i+8192));
   return JSON.stringify({iv:Array.from(iv),cipher:btoa(binary)});
 }
 async function unseal(saved,secret,purpose){
   const packet=JSON.parse(saved);
   const plain=await crypto.subtle.decrypt(gcm(new Uint8Array(packet.iv),purpose),
    await importKey(secret,'decrypt'),decode(packet.cipher));
   return JSON.parse(new TextDecoder().decode(plain));
 }
 // Only the current tab can resume a report. Keep the query and filters out of
 // the sign-in URL, and never carry report data or a caller-provided redirect.
 const reportKeys=['service_report_id','report_id','network_report_id','set_report_id','url_id'];
 const formIds=['url-filter','report-filter','network-filter','set-filter','service-filter'];
 const fields=['q','sort','state','service'];
 const project=()=>new URL(location.href).searchParams.get('project_id');
 function view(){
  const params=new URL(location.href).searchParams;
  const id=reportKeys.find(k=>/^[1-9]\d{0,17}$/.test(params.get(k)));
  const filters={};
  for(const formId of formIds){
   const form=by(formId);
   if(!form)continue;
   for(const name of fields){
    const el=form.elements.namedItem(name);
    if(!el||el.disabled)continue;
    if(el.value===(el.tagName==='SELECT'?el.options[0]?.value:''))continue;
    (filters[formId]??={})[name]=el.value;
   }
  }
  return {project:project(),id,value:id?params.get(id):null,filters,expires:Date.now()+600000};
 }
 function applyFilters(filters){
  for(const formId of formIds){
   const form=by(formId);
   if(!form||!filters[formId])continue;
   let changed=false;
   for(const name of fields){
    const el=form.elements.namedItem(name),value=filters[formId][name];
    if(!el||el.disabled||typeof value!=='string'||el.value===value)continue;
    if(el.tagName==='SELECT'&&!Array.from(el.options).some(o=>o.value===value))continue;
    el.value=value;changed=true;
   }
   // Trigger only the list's own read handler. Never perform a native submit.
   if(changed)form.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}));
  }
 }
 let leaving=false;
 window.addEventListener('pageshow',()=>{leaving=false;});
 link.addEventListener('click',async event=>{
  if(event.defaultPrevented||event.button||event.ctrlKey||event.shiftKey||event.altKey||event.metaKey)return;
  if(leaving){event.preventDefault();return;}
  try{sessionStorage.removeItem(slot);sessionStorage.removeItem(viewSlot);}catch(_){return;}
  const state=view();
  if(!state.project||(!state.id&&!Object.keys(state.filters).length))return;
  event.preventDefault();
  leaving=true;
  try{sessionStorage.setItem(viewSlot,await seal(state,viewSlot));}catch(_){/* Plain scoped sign-in still works. */}
  location.assign(link.href);
 });
 // Hold background requests while the return destination is being checked.
 const resuming=Boolean(signIn&&viewPacket&&restore&&!saved);
 if(resuming)document.documentElement.dataset.resumingReport='1';
 window.addEventListener('load',async()=>{
  let navigating=false;
  try{
   const packet=viewPacket;
   if(!packet||!project()||(signIn&&!restore)||saved)return;
   const state=await unseal(packet,signIn?restore:key,signIn?viewSlot:filterSlot);
   if(state.project!==project()||!(Date.now()<state.expires))return;
   if(signIn&&state.id){
    if(!reportKeys.includes(state.id)||!/^[1-9]\d{0,17}$/.test(state.value))return;
    const target=new URL('/aivisiory/analysis-workspace',location.origin);
    target.searchParams.set('project_id',state.project);
    target.searchParams.set('lang',lang);
    target.searchParams.set(state.id,state.value);
    if(Object.keys(state.filters).length)sessionStorage.setItem(filterSlot,await seal(state,filterSlot));
    location.replace(target.href);
    navigating=true;
    return;
   }
   if(state.id&&new URL(location.href).searchParams.get(state.id)!==state.value)return;
   applyFilters(state.filters);
  }catch(_){/* A stale key or a disabled storage area cannot authorize a return. */}
  finally{
   if(resuming&&!navigating){
    delete document.documentElement.dataset.resumingReport;
    document.dispatchEvent(new Event('aiv:report-resume-ready'));
   }
  }
 },{once:true});
 button.addEventListener('click',async()=>{
  if(!eligible()||button.disabled)return;
  button.disabled=true;
  try{
   const draft={service:by('service-select').value,branch:by('service-input-branch')?.value,
    text:field.value,expires:Date.now()+600000};
   const encrypted=await seal(draft);
   if(!eligible()||draft.text!==field.value||draft.service!==by('service-select').value)throw Error();
   sessionStorage.setItem(slot,encrypted);
   location.assign(link.href);
  }catch(_){button.disabled=false;announce(again,true);}
 });
 if(saved&&restore)window.addEventListener('load',async()=>{
  try{
   const draft=await unseal(saved,restore);
   const select=by('service-select');
   if(Date.now()>draft.expires||field.value.trim()||!Array.from(select.options).some(o=>o.value===draft.service))throw Error();
   select.value=draft.service;select.dispatchEvent(new Event('change',{bubbles:true}));
   const branch=by('service-input-branch');
   if(branch&&draft.branch!==undefined){branch.value=draft.branch;branch.dispatchEvent(new Event('change',{bubbles:true}));}
   field.value=draft.text;field.dispatchEvent(new Event('input',{bubbles:true}));
   for(let el=field.parentElement;el;el=el.parentElement)if(el.tagName==='DETAILS')el.open=true;
   announce(restored,false);field.focus();
  }catch(_){announce(failure,true);}
 },{once:true});
 // The browser never authorizes access. Ask the server again on foregrounding.
 let pending=false;
 async function verify(){
  if(document.hidden||pending||!token)return;
  pending=true;
  try{
   const response=await fetch('/aivisiory/analysis-workspace',{headers:{'X-Workspace-Return':token},cache:'no-store',redirect:'error'});
   if(response.status===403){
    document.documentElement.hidden=true;
    location.replace('/aivisiory/dashboard?lang='+encodeURIComponent(lang));
   }else if(response.status===401){link.hidden=false;update();}
  }catch(_){/* Keep unsaved inputs available offline. Server validates every action. */}
  finally{pending=false;}
 }
 document.addEventListener('visibilitychange',verify);
 window.addEventListener('focus',verify);
})();
