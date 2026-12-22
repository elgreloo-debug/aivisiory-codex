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
 setCards(window.matchMedia('(max-width: 720px)').matches);
 layoutSwitch.hidden=false;
 layoutSwitch.addEventListener('click',()=>setCards(!table.classList.contains('cards')));
}
