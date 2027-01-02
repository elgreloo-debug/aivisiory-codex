'use strict';
(()=>{
 document.getElementById('template')?.addEventListener('click',()=>{
  const fields=document.getElementById('fields').textContent.split(',');
  window.downloadReportCsv('AIVisiory-input',[fields],fields.length);
 });

 const form=document.getElementById('site-filters');
 const status=document.getElementById('site-status');
 let result=document.getElementById('site-results');
 if(!form||!result)return;
 const tr=(ru,uk,en)=>({ru,uk}[result.dataset.language]||en);
 const field=name=>form.elements.namedItem(name);
 const compact=window.matchMedia('(max-width: 720px)');
 let cards=compact.matches;
 function setCards(value){
  cards=value;
  const table=result.querySelector('#site-table');
  const toggle=result.querySelector('.layout-toggle');
  if(!table||!toggle)return;
  table.classList.toggle('cards',cards);
  for(const link of table.querySelectorAll('th a'))link.tabIndex=cards?-1:0;
  toggle.textContent=cards?toggle.dataset.table:toggle.dataset.cards;
  toggle.hidden=false;
 }
 const adapt=()=>setCards(compact.matches);
 compact.addEventListener('change',adapt);
 adapt();
 const region=document.getElementById('report-results');
 region.addEventListener('click',event=>{
  if(event.target.closest('.layout-toggle')){
   compact.removeEventListener('change',adapt);
   setCards(!cards);
  }
  if(event.target.closest('#export-visible')&&result.getAttribute('aria-busy')!=='true'){
   const rows=Array.from(result.querySelectorAll('#site-table tr'),tr=>Array.from(tr.cells)
    .filter(cell=>!cell.hidden).map(cell=>cell.dataset.label??cell.textContent));
   if(rows.length)window.downloadReportCsv('AIVisiory-project',rows,rows[0].length);
  }
 });
 if(!window.fetch||!window.AbortController||!window.DOMParser)return;
 const params=()=>new URLSearchParams(new FormData(form));
 let active=params().toString(),generation=0,timer,request;
 const size=Number(result.dataset.size);
 function pager(){
  const tools=result.querySelector('.grid-tools');
  if(!tools)return;
  const controls=document.createElement('div');
  controls.className='site-pager';
  controls.append(tools.querySelector('b'));
  const next=tools.querySelector('a[rel=next]');
  tools.querySelector('a.grid-more')?.remove();
  if(next){
   const more=document.createElement('button');
   more.type='button';
   more.className='grid-more';
   more.setAttribute('aria-controls','site-table');
   const icon=document.createElement('span');
   icon.setAttribute('aria-hidden','true');
   icon.textContent='↓';
   more.append(icon,' '+tr('Показать ещё','Показати ще','Show more'));
   controls.append(more);
  }
  controls.append(...tools.querySelectorAll('a[rel]'));
  result.querySelector('.scroll').after(controls);
 }
 pager();
 form.dataset.live='1';

 function busy(value){
  result.setAttribute('aria-busy',String(value));
  for(const button of result.querySelectorAll('button.grid-more,#export-visible'))button.disabled=value;
 }
 function updateLocation(){
  const url=new URL(location.pathname,location.origin);
  url.search=params();
  const count=result.querySelectorAll('tbody tr').length;
  const blocks=Math.ceil(count/size);
  const page=1+Number(result.dataset.offset)/size+Math.max(0,blocks-5);
  if(page>1)url.searchParams.set('site_page',page);
  if(blocks>1)url.searchParams.set('site_blocks',Math.min(5,blocks));
  history.replaceState(history.state,'',url);
  for(const link of document.querySelectorAll('.locale-switch a[lang]')){
   url.searchParams.set('lang',link.lang);
   link.href=url.href;
  }
 }
 async function load(id,append,focus){
  const url=new URL(location.pathname,location.origin);
  const query=params();
  const after=Number(result.dataset.offset)+result.querySelectorAll('tbody tr').length;
  url.search=query;
  url.searchParams.set('site_fragment','1');
  url.searchParams.set('site_snapshot',result.dataset.snapshot);
  url.searchParams.set('site_page',append?after/size+1:1);
  const controller=request=new AbortController();
  const timeout=setTimeout(()=>controller.abort(),20000);
  busy(true);
  status.textContent=tr('Загрузка…','Завантаження…','Loading…');
  try{
   const response=await fetch(url,{credentials:'same-origin',mode:'same-origin',cache:'no-store',redirect:'error',signal:controller.signal});
   if(id!==generation)return;
   if(response.status===401||response.status===403){
    const destination=response.status===401?'login':'dashboard';
    const lang=encodeURIComponent(result.dataset.language);
    document.title='AIVisiory';
    document.body.replaceChildren();
    location.replace('/aivisiory/'+destination+'?lang='+lang);
    return;
   }
   if(response.status===409){
    status.textContent=tr('Измерения изменились. Обновите страницу.','Вимірювання змінилися. Оновіть сторінку.','Measurements changed. Reload the page.');
    return;
   }
   if(!response.ok||!/^text\/html\b/i.test(response.headers.get('content-type')||''))throw Error();
   const doc=new DOMParser().parseFromString(await response.text(),'text/html');
   if(id!==generation)return;
   const next=doc.body.firstElementChild;
   if(!next||doc.body.childElementCount!==1||next.id!==result.id||doc.querySelector('script,iframe,object,embed,base,form')||
      ['project','tool','language','snapshot','size'].some(key=>next.dataset[key]!==result.dataset[key])||
      +next.dataset.offset!==(append?after:0)||next.querySelectorAll('tbody tr').length>size)throw Error();
   const measurements=next.querySelector('.signal-stats');
   if(!!measurements!==!!field('site_sort'))throw Error();
   const oldScroll=result.querySelector('.scroll')?.scrollLeft||0;
   const first=next.querySelector('tbody tr');
   if(append){
    if(!first||next.dataset.total!==result.dataset.total||active!==query.toString())throw Error();
    next.querySelector('tbody').prepend(...result.querySelectorAll('tbody tr'));
    next.dataset.offset=result.dataset.offset;
    const tools=next.querySelector('.grid-tools');
    const prev=result.querySelector('.site-pager [rel=prev]');
    const back=tools.querySelector('[rel=prev]');
    if(prev)back?.replaceWith(prev);
    else back?.remove();
    tools.querySelector('b').textContent=(+next.dataset.offset+1)+'–'+Math.min(+next.dataset.total,after+size)+' / '+next.dataset.total;
   }
   if(measurements)document.querySelector('.signal-stats').replaceWith(measurements);
   result.replaceWith(next);
   result=next;
   active=query.toString();
   pager();
   setCards(cards);
   updateLocation();
   if(measurements)document.dispatchEvent(new Event('aiv-site-updated'));
   const scroll=result.querySelector('.scroll');
   if(scroll)scroll.scrollLeft=oldScroll;
   if(append){
    first.tabIndex=-1;
    first.focus({preventScroll:true});
   }else if(focus){
    const key=field('site_sort').value;
    const link=focus==='header'?result.querySelector('[data-site-sort="'+key+'"]'):result.querySelector('.grid-tools [aria-current]');
    link?.focus({preventScroll:true});
   }
   status.textContent=tr('Найдено','Знайдено','Matches')+' · '+result.dataset.total;
  }catch{
   if(id!==generation)return;
   status.textContent=tr('Не удалось обновить отчёт.','Не вдалося оновити звіт.','Could not update the report.');
   const retry=document.createElement('button');
   retry.type='button';
   retry.textContent=tr('Повторить','Повторити','Retry');
   retry.setAttribute('aria-controls',result.id);
   retry.addEventListener('click',()=>{
    field('find').focus({preventScroll:true});
    refresh(0,append,focus);
   },{once:true});
   status.append(' ',retry);
  }finally{
   clearTimeout(timeout);
   if(id===generation){busy(false);request=null;}
  }
 }
 function refresh(delay=0,append=false,focus=''){
  const id=++generation;
  request?.abort();
  clearTimeout(timer);
  busy(false);
  status.textContent='';
  if(delay)timer=setTimeout(()=>load(id,false,''),delay);
  else load(id,append&&active===params().toString(),focus);
 }
 field('find').addEventListener('input',event=>{if(!event.isComposing)refresh(280);});
 field('find').addEventListener('compositionend',()=>refresh(280));
 form.addEventListener('change',e=>{if(e.target.matches('select,input[type=checkbox]'))refresh();});
 form.addEventListener('submit',e=>{e.preventDefault();refresh();});
 region.addEventListener('click',event=>{
  const more=event.target.closest('button.grid-more');
  if(more&&!more.disabled){refresh(0,true);return;}
  const link=event.target.closest('a[data-site-sort],.grid-tools a:not([rel])');
  if(!link||event.ctrlKey||event.shiftKey||event.metaKey||event.altKey||event.button!==0)return;
  event.preventDefault();
  const sorting=new URL(link.href).searchParams;
  for(const key of ['site_sort','site_dir'])field(key).value=sorting.get(key);
  refresh(0,false,link.dataset.siteSort?'header':'toolbar');
 });
})();
