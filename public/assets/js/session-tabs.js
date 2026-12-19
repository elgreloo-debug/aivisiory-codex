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

// Recovery is opt-in. Only a manual JSON draft can be carried across sign-in.
// The key remains in the authorized PHP session, never in Web Storage or the URL.
(()=>{
 const script=document.currentScript,slot='aivisiory:manual-draft:v1';
 const signIn=script.dataset.signin==='1',key=script.dataset.draftKey,restore=script.dataset.restoreKey;
 script.removeAttribute('data-draft-key');script.removeAttribute('data-restore-key');
 let saved;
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
 link.addEventListener('click',()=>{try{sessionStorage.removeItem(slot);}catch(_){}});
 button.addEventListener('click',async()=>{
  if(!eligible()||button.disabled)return;
  button.disabled=true;
  try{
   const draft={service:by('service-select').value,branch:by('service-input-branch')?.value,
    text:field.value,expires:Date.now()+600000};
   const iv=crypto.getRandomValues(new Uint8Array(12));
   const cipher=new Uint8Array(await crypto.subtle.encrypt({name:'AES-GCM',iv},await importKey(key,'encrypt'),
    new TextEncoder().encode(JSON.stringify(draft))));
   let binary='';
   for(let i=0;i<cipher.length;i+=8192)binary+=String.fromCharCode(...cipher.subarray(i,i+8192));
   if(!eligible()||draft.text!==field.value||draft.service!==by('service-select').value)throw Error();
   sessionStorage.setItem(slot,JSON.stringify({iv:Array.from(iv),cipher:btoa(binary)}));
   location.assign(link.href);
  }catch(_){button.disabled=false;announce(again,true);}
 });
 if(saved&&restore)window.addEventListener('load',async()=>{
  try{
   const packet=JSON.parse(saved);
   const plain=await crypto.subtle.decrypt({name:'AES-GCM',iv:new Uint8Array(packet.iv)},
    await importKey(restore,'decrypt'),decode(packet.cipher));
   const draft=JSON.parse(new TextDecoder().decode(plain));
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
