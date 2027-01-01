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
