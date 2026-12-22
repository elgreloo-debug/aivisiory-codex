'use strict';
document.getElementById('export-visible')?.addEventListener('click',()=>{
 const rows=Array.from(document.querySelectorAll('#report-results tr'),tr=>Array.from(tr.cells,c=>c.textContent));
 if(rows.length)window.downloadReportCsv('AIVisiory-project',rows,rows[0].length);
});
document.getElementById('template')?.addEventListener('click',()=>{
 const fields=document.getElementById('fields').textContent.split(',');
 window.downloadReportCsv('AIVisiory-input',[fields],fields.length);
});

const layoutSwitch=document.querySelector('.layout-toggle');
if(layoutSwitch){
 const table=document.getElementById('site-table');
 const setCards=cards=>{
  table.classList.toggle('cards',cards);
  layoutSwitch.textContent=cards?layoutSwitch.dataset.table:layoutSwitch.dataset.cards;
 };
 const compact=window.matchMedia('(max-width: 720px)');
 const adapt=()=>setCards(compact.matches);
 adapt();
 compact.addEventListener('change',adapt);
 layoutSwitch.hidden=false;
 layoutSwitch.addEventListener('click',()=>{
   compact.removeEventListener('change',adapt);
   setCards(!table.classList.contains('cards'));
 });
}
