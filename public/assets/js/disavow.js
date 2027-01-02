'use strict';
(()=>{
 const root=document.querySelector('#disavow-review');
 const form=root?.querySelector('#disavow');
 const grid=root?.querySelector('[data-grid="disavow_"]');
 if(!form||!grid)return;
 const boxes=()=>grid.querySelectorAll('input[name="disavow[]"]');
 const summary=form.querySelector('[data-selection]');
 const confirm=form.elements.namedItem('confirm');
 const selected=new Set([...boxes()].filter(box=>box.checked).map(box=>box.value));
 // A refusal anywhere in this saved study invalidates its export confirmation.
 const main=root.closest('main');
 main.addEventListener('aiv-grid-denied',event=>{
  selected.clear();
  confirm.checked=false;
  const lang=document.documentElement.lang;
  const [expired,revoked,back]={
   ru:['Сеанс завершён. Войдите снова.','Доступ к отчёту закрыт. Список доменов очищен.','Вернуться в кабинет'],
   uk:['Сеанс завершено. Увійдіть знову.','Доступ до звіту закрито. Список доменів очищено.','Повернутися до кабінету'],
   en:['Your session has expired. Sign in again.','Access to this report has ended. The domain selection has been cleared.','Back to dashboard']
  }[lang];
  const notice=document.createElement('p');
  notice.tabIndex=-1;
  notice.setAttribute('role','alert');
  notice.textContent=event.detail.status===401?expired:revoked;
  const link=document.createElement('a');
  link.href='/aivisiory/dashboard?lang='+lang;
  link.textContent=back;
  main.replaceChildren(notice,link);
  notice.focus();
 },{once:true});
 function render(){
  for(const box of boxes())box.checked=selected.has(box.value);
  summary.querySelector('output').textContent=String(selected.size);
  summary.hidden=false;
  summary.querySelector('button').disabled=!selected.size;
 }
 grid.addEventListener('change',event=>{
  const box=event.target;
  if(!box.matches('input[name="disavow[]"]'))return;
  if(box.checked)selected.add(box.value);else selected.delete(box.value);
  confirm.checked=false;
  render();
 });
 grid.addEventListener('aiv-grid-updated',render);
 form.querySelector('[data-clear]').addEventListener('click',()=>{
  selected.clear();confirm.checked=false;render();
 });
 // One field avoids PHP truncating 1,000 checkboxes plus CSRF/confirmation.
 form.addEventListener('formdata',event=>{
  event.formData.delete('disavow[]');
  event.formData.set('disavow_json',JSON.stringify([...selected]));
 });
 render();
})();
