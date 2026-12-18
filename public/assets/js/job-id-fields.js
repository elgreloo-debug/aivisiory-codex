(()=>{
 'use strict';
 for(const id of ['offline-job-id','billing-job-id']){
  const input=document.getElementById(id),error=document.getElementById(id+'-error');
  if(!input||!error)continue;
  const clear=()=>{
   input.removeAttribute('aria-invalid');
   error.textContent='';
  };
  input.addEventListener('invalid',event=>{
   event.preventDefault();
   input.setAttribute('aria-invalid','true');
   error.textContent=input.validity.valueMissing?input.dataset.empty:input.dataset.invalid;
   input.focus();
  });
  input.addEventListener('input',clear);
  // History and report preparation also replace IDs without firing an input event.
  document.addEventListener('workbench-job-watch',event=>{
   if(/^[A-Za-z0-9_-]{1,64}$/.test(event.detail?.job_id||''))clear();
  });
  if(id==='billing-job-id')document.addEventListener('workbench-saved',clear);
 }
})();
