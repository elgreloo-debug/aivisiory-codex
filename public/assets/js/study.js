'use strict';
if(location.hash==='#import'){
  const entry=document.getElementById('import');
  entry.open=true;
  entry.querySelector('summary').focus();
}
const filter=document.querySelector('#filter');
const savedStudy=document.querySelector('#study-grid[data-saved-study]');
let grid=document.querySelector('#study-grid table');
const branch=document.querySelector('#location');
const entries=Array.from(filter&&grid?grid.querySelectorAll('tbody tr'):[],tr=>[tr,Array.from(tr.cells,c=>c.textContent.toLowerCase())]);
function applyStudyFilter(){
  const term=filter.value.toLowerCase().trim();
  let visible=0;
  for(const [index,[tr,text]] of entries.entries()){
    tr.hidden=!text.some((value,i)=>!tr.cells[i].hidden&&value.includes(term))||Boolean(branch&&Number(branch.value)!==index);
    if(!tr.hidden)visible++;
  }
  document.querySelector('#count').textContent=visible+' / '+entries.length;
}
filter?.addEventListener('input',applyStudyFilter);
document.querySelector('#save').addEventListener('submit',async event=>{
  const form=event.currentTarget;
  const progress=form.querySelector('progress');
  progress.hidden=false;
  const url=new URL(location.href);
  const file=form.elements.data.files[0];
  if(url.searchParams.get('study')!=='10'||file&&!file.name.toLowerCase().endsWith('.json'))return;
  event.preventDefault();
  if(form.dataset.busy)return;
  const state=document.querySelector('#batch-status');
  const error=document.querySelector('#upload-error');
  const submit=form.querySelector('button:not([type])');
  form.dataset.busy='yes';
  submit.disabled=true;
  error.hidden=true;
  const data=new FormData(form);
  try{
    if(file&&file.size>1048576)throw new Error();
    const text=file?await file.text():raw.value;
    if(new Blob([text]).size>1048576)throw new Error();
    let rows;
    try{rows=JSON.parse(text);}catch{rows=null;}
    if(!Array.isArray(rows)||rows.length<=500){
      HTMLFormElement.prototype.submit.call(form);
      return;
    }
    if(rows.length>5000)throw new Error();
    data.delete('data');
    data.set('chunk','1');
    progress.max=rows.length;
    progress.value=0;
    for(let i=0;i<rows.length;i+=500){
      data.set('rows',JSON.stringify(rows.slice(i,i+500)));
      if(i)data.set('append','1');
      const response=await fetch(url,{method:'POST',body:data,mode:'same-origin',redirect:'error'});
      if(!response.ok)throw new Error();
      const {version}=await response.json();
      if(!Number.isSafeInteger(version)||version<1)throw new Error();
      url.searchParams.set('version',version);
      url.hash='results';
      progress.value=Math.min(i+500,rows.length);
      state.textContent=progress.value+' / '+rows.length;
      error.querySelector('a').href=url.href;
    }
    location.assign(url.href);
  }catch{
    error.hidden=false;
    progress.hidden=true;
    submit.disabled=false;
    delete form.dataset.busy;
  }
});
branch?.addEventListener('change',applyStudyFilter);
const csvButton=document.querySelector('#csv');
if(csvButton)csvButton.onclick=()=>{
  if(!grid||savedStudy?.querySelector('[aria-busy="true"]'))return;
  const lines=Array.from(grid.rows).filter(row=>!row.hidden)
    .map(row=>Array.from(row.cells).filter(c=>!c.hidden).map(c=>c.dataset.label??c.textContent));
  window.downloadReportCsv('AIVisiory-'+document.querySelector('[name=study]').value,lines,lines[0].length);
};
const editor=document.querySelector('#row-editor');
const raw=document.querySelector('[name=rows]');
const sourceLink=document.querySelector('[data-study-source]');
if(sourceLink){
  // A full editor navigation must not discard a new file or a typed draft.
  const form=raw.form;
  const updateSourceLink=()=>{
    sourceLink.hidden=!!(raw.value||form.elements.data.files.length||
      form.elements.label.value!==form.elements.label.defaultValue||
      form.elements.append.checked||form.elements.owner?.checked);
  };
  form.addEventListener('input',updateSourceLink);
  window.addEventListener('pageshow',updateSourceLink);
}
const line=document.querySelector('#line');
const fields=document.querySelector('#fields');
let dataset=[];
function draw(){
  const row=dataset[line.valueAsNumber-1];
  fields.replaceChildren();
  line.max=dataset.length;
  document.querySelector('#remove').disabled=dataset.length<=1;
  if(!row)return;
  for(const [key,value] of Object.entries(row)){
    const label=document.createElement('label');
    const heading=grid?.querySelector('th[data-key="'+CSS.escape(key)+'"]');
    label.textContent=heading?.dataset.label||heading?.textContent||key;
    const input=document.createElement(typeof value==='boolean'?'select':'input');
    if(typeof value==='boolean'){
      input.add(new Option('true','true'));
      input.add(new Option('false','false'));
    }else if(key==='date'||key==='dnsDate')input.type='date';
    input.value=value??'';
    input.addEventListener('input',()=>{
      row[key]=typeof value==='boolean'?input.value==='true':input.value;
      raw.value=JSON.stringify(dataset,null,2);
    });
    label.append(input);
    fields.append(label);
  }
}
function read(){
  editor.hidden=true;
  try{
    dataset=JSON.parse(raw.value);
    if(!Array.isArray(dataset)||!dataset.length||dataset.some(r=>!r||typeof r!=='object'||Array.isArray(r)||Object.keys(r).length>50))return;
    line.value='1';
    draw();
    editor.hidden=false;
  }catch{ /* Non-JSON input stays in the server-validated text editor. */ }
}
// Update before a click can blur the editor and move the append checkbox under the pointer.
raw.addEventListener('input',read);
line.addEventListener('change',draw);
document.querySelector('#add').onclick=()=>{
  if(!line.checkValidity()||!line.value)return;
  dataset.push({...dataset[line.valueAsNumber-1]});
  line.value=dataset.length;
  raw.value=JSON.stringify(dataset,null,2);
  draw();
};
document.querySelector('#remove').onclick=()=>{
  if(!line.checkValidity()||!line.value||dataset.length<=1)return;
  dataset.splice(line.valueAsNumber-1,1);
  line.value=Math.min(line.valueAsNumber,dataset.length);
  raw.value=JSON.stringify(dataset,null,2);
  draw();
};
read();
document.querySelector('#disavow')?.addEventListener('submit',async event=>{
  event.preventDefault();
  const form=event.currentTarget;
  const error=form.querySelector('[role=alert]');
  error.hidden=true;
  try{
    const response=await fetch(location.href,{method:'POST',body:new FormData(form),redirect:'error',mode:'same-origin'});
    if(!response.ok||!response.headers.get('Content-Type')?.startsWith('text/plain'))throw new Error();
    const link=document.createElement('a');
    const url=URL.createObjectURL(await response.blob());
    link.download='disavow-review.txt';
    link.href=url;
    link.hidden=true;
    document.body.append(link);
    link.click();
    link.remove();
    setTimeout(()=>URL.revokeObjectURL(url),1000);
  }catch{error.hidden=false;}
});
// Keep the identifying column visible. CSV follows the user's active column set.
const columns=document.querySelector('.study-columns');
const studyChoices=[];
function refreshStudyColumns(){
  if(csvButton)csvButton.disabled=!grid;
  if(!columns)return;
  columns.hidden=!grid;
  if(!grid)return;
  // An authorized saved version has a stable schema. Reapply choices to every returned page.
  if(studyChoices.length){
    for(const choice of studyChoices)choice.apply();
    return;
  }
  Array.from(grid.rows[0].cells).forEach((header,index)=>{
    if(index===0||header.dataset.key==='quality')return;
    const label=document.createElement('label');
    const box=document.createElement('input');
    box.type='checkbox';
    const study=document.querySelector('[name=study]')?.value;
    const key=/^\d{1,3}$/.test(study)?'av.ui.study.grid.'+study+'.'+grid.rows[0].cells.length+'.'+index:null;
    box.checked=true;
    try{if(key)box.checked=localStorage.getItem(key)!=='0';}catch{}
    const apply=()=>{for(const row of grid.rows)row.cells[index].hidden=!box.checked;};
    apply();
    box.addEventListener('change',()=>{
      try{if(key)localStorage.setItem(key,box.checked?'1':'0');}catch{}
      apply();
      if(filter?.value)filter.dispatchEvent(new Event("input"));
    });
    label.append(box,header.dataset.label||header.textContent);
    studyChoices.push({box,apply});
    columns.querySelector('div').append(label);
  });
  document.querySelector('#all-columns').onclick=()=>{
    for(const {box} of studyChoices)if(!box.checked)box.click();
  };
}
refreshStudyColumns();
savedStudy?.addEventListener('aiv-grid-updated',event=>{
  grid=event.detail.result.querySelector('table');
  refreshStudyColumns();
  const focus=document.querySelector('.study-focus a');
  if(focus){
    const url=new URL(focus.href);
    const form=savedStudy.querySelector('.aiv-grid-search');
    for(const field of ['grid_q','grid_sort','grid_dir'])url.searchParams.set(field,form.elements.namedItem(field).value);
    focus.href=url.href;
  }
});

;(() => {
    const brief = document.getElementById('growth-brief');
    if (!brief) return;
    const button = brief.querySelector('[data-copy-brief]');
    const text = brief.querySelector('textarea');
    const status = brief.querySelector('[role=status]');
    button.hidden = false;
    button.addEventListener('click', async () => {
        button.disabled = true;
        try {
            await navigator.clipboard.writeText(text.value);
            status.textContent = status.dataset.success;
        } catch {
            text.focus();
            text.select();
            status.textContent = status.dataset.manual;
        } finally {
            button.disabled = false;
        }
    });
})();

;(() => {
    const panel = document.getElementById('page-profit');
    if (!panel || typeof BigInt !== 'function') return;
    const select = panel.querySelector('select');
    const inputs = [...panel.querySelectorAll('input')];
    const output = panel.querySelector('output');
    function recalculate() {
        const {digits, amount, unit} = select.selectedOptions[0].dataset;
        const precision = Number(digits);
        const minor = value => {
            const [whole, fraction = ''] = value.split('.');
            return BigInt(whole + fraction.padEnd(precision, '0'));
        };
        let profit = minor(amount);
        let invalid = false;
        let missing = false;
        for (const input of inputs) {
            const raw = input.value.trim().replace(',', '.');
            const bad = raw !== '' && (!/^\d+(\.\d+)?$/.test(raw) || (raw.split('.')[1] || '').length > precision);
            input.setAttribute('aria-invalid', String(bad));
            if (bad) invalid = true;
            else if (!raw) missing = true;
            else profit -= minor(raw);
        }
        const unsigned = String(profit < 0 ? -profit : profit).padStart(precision + 1, '0');
        const formatted = precision ? unsigned.slice(0,-precision) + '.' + unsigned.slice(-precision) : unsigned;
        output.value = invalid ? output.dataset.error + ' — ' + digits
            : missing ? output.dataset.empty : (profit < 0 ? '−' : '') + formatted + ' ' + unit;
    }
    select.addEventListener('change', () => {
        for (const input of inputs) input.value = '';
        recalculate();
    });
    inputs.forEach(input => input.addEventListener('input', recalculate));
    recalculate();
    panel.hidden = false;
})();

// Reapply text entered before deferred scripts ran or restored by browser history.
if(filter&&grid){
  applyStudyFilter();
  window.addEventListener('pageshow',applyStudyFilter);
}
