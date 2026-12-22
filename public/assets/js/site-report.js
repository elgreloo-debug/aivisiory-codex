'use strict';
document.getElementById('export-visible')?.addEventListener('click',()=>{
 const rows=Array.from(document.querySelectorAll('#report-results tr'),tr=>Array.from(tr.cells,c=>c.textContent));
 if(rows.length)window.downloadReportCsv('AIVisiory-project',rows,rows[0].length);
});
document.getElementById('template')?.addEventListener('click',()=>{
 const fields=document.getElementById('fields').textContent.split(',');
 window.downloadReportCsv('AIVisiory-input',[fields],fields.length);
});
