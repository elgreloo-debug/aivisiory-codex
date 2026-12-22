'use strict';
const filters=document.querySelector('#plan-filters');
if(matchMedia('(max-width:560px)').matches&&!filters.querySelector('input[type=search]').value)filters.open=false;
const feedback=document.querySelector('#feedback');
for(const title of document.querySelectorAll('[data-finding]')){
 const card=title.closest('article');
 const proof=card.querySelector('[data-proof]');
 const verify=card.querySelector('[data-verify]');
 const step=window.AIVisioryCheckText.localStep({
  finding_id:title.dataset.finding,action:title.textContent,
  evidence:proof.textContent,verification:verify.textContent
 });
 title.textContent=step.action;
 proof.textContent=step.evidence;
 verify.textContent=step.verification;
}
if(location.hash==='#saved'){
 feedback.textContent=feedback.dataset.ok;
 history.replaceState(null,'',location.pathname+location.search);
}
const dirty=new Set();
for(const form of document.querySelectorAll('article form')){
 form.addEventListener('input',()=>dirty.add(form));
 form.addEventListener('submit',async event=>{
  event.preventDefault();
  const button=form.querySelector('button'),error=form.querySelector('[role=alert]');
  if(button.disabled)return;
  const body=new URLSearchParams(new FormData(form));
  error.textContent='';
  dirty.add(form);
  for(const control of form.elements)control.disabled=true;
  try{
   const response=await fetch(form.action,{method:'POST',body,credentials:'same-origin'});
   if(!response.ok|| (await response.json()).status!=='OK'){
    error.textContent=response.status===409?feedback.dataset.conflict:feedback.dataset.error;
    return;
   }
   dirty.delete(form);
   if(dirty.size){
    error.textContent=feedback.dataset.ok;
    return;
   }
   const url=new URL(location.href);
   url.hash='saved';
   history.replaceState(null,'',url);
   location.reload();
  }catch{
   error.textContent=feedback.dataset.error;
  }finally{
   if(dirty.has(form))for(const control of form.elements)control.disabled=false;
  }
 });
}
for(const node of document.querySelectorAll('[data-impact]')){
 node.textContent=window.AIVisioryCheckText.describe(node.dataset.impact).impact;
 node.hidden=!node.textContent;
}
for(const node of document.querySelectorAll('[data-check-name]')){
 const id=node.dataset.checkName;
 const name=window.AIVisioryCheckText.describe(id).name;
 if(name!==id)node.textContent=name+' ('+id+')';
}
for(const node of document.querySelectorAll('[data-observation]')){
 node.textContent=window.AIVisioryCheckText.localCheck({id:node.dataset.observation,evidence:node.textContent},{}).evidence;
}
