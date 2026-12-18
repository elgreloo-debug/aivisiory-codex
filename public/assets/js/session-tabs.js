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
})();
