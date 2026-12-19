'use strict';
(()=>{
 const tab=document.currentScript.dataset.tab;
 const revision=document.currentScript.dataset.scope;
 const lang=encodeURIComponent(document.documentElement.lang||'ru');
 let checking=false,retired=false,repeat=false;
 function retire(){
  retired=true;
  document.documentElement.hidden=true;
  location.replace('/aivisiory/admin/login?lang='+lang);
 }
 async function check(){
  if(document.hidden||retired)return;
  if(checking){repeat=true;return;}
  checking=true;
  const controller=new AbortController(),timer=setTimeout(()=>controller.abort(),8000);
  try{
   const response=await fetch('/aivisiory/admin',{headers:{'X-Platform-Tab':tab,...(revision?{'X-Project-Revision':revision}:{})},
    cache:'no-store',redirect:'error',signal:controller.signal});
   if(response.status===409&&revision){retired=true;cover();location.reload();return;}
   if(response.status!==204)return retire();
   if(!document.hidden&&!repeat)document.documentElement.hidden=false;
  }catch(_){retire();}
  finally{
   clearTimeout(timer);checking=false;
   if(repeat){repeat=false;check();}
  }
 }
 // Do not show an old snapshot on return from the back/forward cache.
 function cover(){document.documentElement.hidden=true;}
 window.addEventListener('pagehide',cover);
 window.addEventListener('pageshow',e=>{if(e.persisted)check();});
 document.addEventListener('visibilitychange',()=>document.hidden?cover():check());
 window.addEventListener('focus',check);
 setInterval(check,30000);
})();
