'use strict';
(()=>{
 const root=document.getElementById('service-history');
 const form=root?.querySelector('#service-history-filter');
 let results=root?.querySelector('#service-history-results');
 const status=root?.querySelector('[data-service-status]');
 if(!form||!results||!status)return;
 const project=form.elements.namedItem('project_id').value;
 const lang=form.elements.namedItem('lang').value;
 const keys=['service_q','service_kind','service_state','service_number','service_from','service_to','service_order','service_page','service_blocks'];
 let generation=0,request=null,timer=null;
 const updateLocation=query=>{
  const update=url=>{
   for(const key of keys){
    url.searchParams.delete('keep_'+key);
    url.searchParams.delete(key);
    if(query[key])url.searchParams.set(key,query[key]);
   }
   return url;
  };
  history.replaceState(history.state,'',update(new URL(location.href)));
  const recent=document.querySelector('#recent-reports form');
  if(recent){
   for(const key of keys){
    const name='keep_'+key;
    let input=recent.querySelector('input[type=hidden][name="'+name+'"]');
    if(!query[key]){input?.remove();continue;}
    if(!input){
     input=document.createElement('input');
     input.type='hidden';input.name=name;
     recent.append(input);
    }
    input.value=query[key];
   }
  }
  for(const a of document.querySelectorAll('.locale-switch a[href]')){
   const url=new URL(a.href);
   if(url.origin===location.origin&&url.pathname===location.pathname)a.href=update(url).href;
  }
 };
 // The SEO panel replaces its results independently. Keep return links in
 // previously loaded rows current, including for a link opened in a new tab.
 function syncReportLinks(){
  const filters=[];
  for(const [key,value] of new FormData(form)){
   if(key.startsWith('keep_report_')&&value)filters.push([key.slice(5),value]);
  }
  for(const link of results.querySelectorAll('.service-reports div a,nav a,.service-reset')){
   const url=new URL(link.href);
   for(const key of [...url.searchParams.keys()])if(key.startsWith('report_'))url.searchParams.delete(key);
   for(const [key,value] of filters)url.searchParams.set(key,value);
   if(link.href!==url.href)link.href=url.href;
  }
 }
 const recent=document.getElementById('recent-reports');
 if(recent)new MutationObserver(changes=>{
  if(changes.some(c=>[...c.addedNodes].some(el=>el.matches?.('[data-recent-results]'))))syncReportLinks();
 }).observe(recent,{childList:true,subtree:true});

 function validatePage(next,query,params){
  const {first,last,total,pages}=next.dataset;
  if(![first,last,total,pages].every(x=>/^\d+$/.test(x)&&Number.isSafeInteger(Number(x)))||
     Number(pages)!==Math.max(1,Math.ceil(Number(total)/5))||
     Number(first)!==Math.min(Number(pages),Number(params.get('service_page')||1))||last!==first||
     (query.service_page||'1')!==first||(query.service_blocks||'1')!=='1')throw Error();
  for(const key of keys){
   if(key==='service_page'||key==='service_blocks')continue;
   const fallback=key==='service_order'?'newest':'';
   if((query[key]||fallback)!==((params.get(key)||'').trim()||fallback))throw Error();
  }
  if((Number(pages)>1)!==!!next.querySelector('nav [aria-current=page]')||
     (Number(last)<Number(pages))!==!!next.querySelector('[data-service-more]'))throw Error();
  const list=next.querySelector('.service-reports');
  const expected=Math.min(5,Number(total)-(Number(first)-1)*5);
  if((list?.children.length||0)!==expected)throw Error();
  const ids=new Set();
  function target(anchor,path){
   const url=new URL(anchor.getAttribute('href'),location.href);
   if(new Set(url.searchParams.keys()).size!==url.searchParams.size||
      url.origin!==location.origin||url.pathname!==path||
      url.searchParams.get('project_id')!==project||url.searchParams.get('lang')!==lang)throw Error();
   return url.searchParams;
  }
  for(const link of next.querySelectorAll('nav a,.service-reset')){
   target(link,'/aivisiory/dashboard');
  }
  for(const row of list?.children||[]){
   const id=row.dataset.serviceRow;
   if(!/^[1-9]\d*$/.test(id)||ids.has(id))throw Error();
   ids.add(id);
   const report=target(row.querySelector('div a[href]'),'/aivisiory/analysis-workspace');
   if(report.get('service_report_id')!==id)throw Error();
   const exports=row.querySelectorAll(':scope > a[href]');
   if(exports.length!==2)throw Error();
   for(const [index,link] of exports.entries()){
    const file=target(link,'/aivisiory/api/local-reports');
    if(file.get('report_kind')!=='service'||file.get('report_id')!==id||
       file.get('format')!==['pdf','csv'][index])throw Error();
   }
  }
 }
 function clearBusy(){
  const more=results.querySelector('[data-service-more]');
  more?.removeAttribute('aria-disabled');
  more?.removeAttribute('aria-busy');
  results.removeAttribute('aria-busy');
  root.querySelector('[data-service-recovery]')?.remove();
  status.textContent='';
 }
 // Fetch a single new page. The address and regular links keep a bounded
 // window of up to five pages so a new tab can reopen the latest results.
 function appendPage(next,query){
  const first=Number(results.dataset.first),last=Number(next.dataset.last);
  const list=results.querySelector('.service-reports');
  const incoming=next.querySelector('.service-reports');
  if(!list||!incoming||next.dataset.first!==next.dataset.last||
     last!==Number(results.dataset.last)+1||next.dataset.total!==results.dataset.total)return;
  const seen=new Set([...list.children].map(row=>row.dataset.serviceRow));
  if([...incoming.children].some(row=>seen.has(row.dataset.serviceRow)))return;
  const windowStart=Math.max(first,last-4);
  query.service_blocks=String(last-windowStart+1);
  if(windowStart===1)delete query.service_page;
  else query.service_page=String(windowStart);
  const setWindow=(anchor,end)=>{
   const start=Math.max(first,end-4);
   const url=new URL(anchor.getAttribute('href'),location.href);
   if(start===1)url.searchParams.delete('service_page');
   else url.searchParams.set('service_page',String(start));
   url.searchParams.set('service_blocks',String(end-start+1));
   anchor.href=url.href;
  };
  const more=next.querySelector('[data-service-more]');
  if(more)setWindow(more,last+1);
  const oldPrev=results.querySelector('[rel=prev]');
  const prev=next.querySelector('[rel=prev]');
  if(oldPrev)prev?.replaceWith(oldPrev);
  else prev?.remove();
  list.append(...incoming.children);
  incoming.replaceWith(list);
  for(const row of [...list.children].slice(5*(windowStart-first))){
   setWindow(row.querySelector('div a'),last);
  }
  next.dataset.first=String(first);
  next.querySelector('[aria-current=page]').textContent=first+'–'+last+' / '+next.dataset.pages;
  return true;
 }
 async function refresh(version,more,restart){
  // Read the current SEO filters even when the pagination link predates a live SEO change.
  const fields=new URLSearchParams(new FormData(form));
  const params=more?new URL(more.href).searchParams:fields;
  if(more){
   params.set('service_page',String(Number(results.dataset.last)+1));
   params.set('service_blocks','1');
   for(const key of [...params.keys()])if(key.startsWith('report_'))params.delete(key);
   for(const [key,value] of fields)if(key.startsWith('keep_report_'))params.set(key,value);
  }
  for(const key of [...params.keys()]){
   if(!key.startsWith('keep_report_'))continue;
   params.set(key.slice(5),params.get(key));
   params.delete(key);
  }
  params.set('service_fragment','1');
  const controller=request=new AbortController();
  const timeout=setTimeout(()=>controller.abort(),15000);
  const trigger=more||restart;
  const before=more?results.querySelectorAll('.service-reports li').length:0;
  root.querySelector('[data-service-recovery]')?.remove();
  status.textContent=status.dataset.loading;
  results.setAttribute('aria-busy','true');
  more?.setAttribute('aria-busy','true');
  more?.setAttribute('aria-disabled','true');
  try{
   const response=await fetch(form.action.split('#')[0]+'?'+params,{
    credentials:'same-origin',mode:'same-origin',cache:'no-store',redirect:'error',signal:controller.signal
   });
   if(version!==generation)return;
   if(response.status===401||response.status===403){
    const denied=new CustomEvent('av-project-denied',{cancelable:true,detail:response.status});
    if(document.dispatchEvent(denied)){
     // The service history can also appear without a project overview.
     document.title='AIVisiory';
     document.body.replaceChildren();
     location.replace('/aivisiory/'+(response.status===401?'login':'dashboard')+'?lang='+encodeURIComponent(lang));
    }
    return;
   }
   if(!response.ok)throw Error();
   const data=await response.json();
   if(version!==generation)return;
   if(data?.project!==project||data.lang!==lang||!data.query||typeof data.html!=='string')throw Error();
   const doc=new DOMParser().parseFromString(data.html,'text/html');
   const next=doc.body.firstElementChild;
   if(doc.body.childElementCount!==1||next?.id!==results.id||doc.querySelector('script,iframe,object,embed,base'))throw Error();
   validatePage(next,data.query,params);
   if(more&&!appendPage(next,data.query)){
    // A concurrent run shifted the offsets. Start again with the active filters.
    return refresh(++generation,null,more);
   }
   const focus=trigger===document.activeElement;
   updateLocation(data.query);
   results.replaceWith(next);
   results=next;
   syncReportLinks();
   if(focus){
    (results.querySelectorAll('.service-reports div a')[before]||results.querySelector('a'))?.focus();
   }
   clearBusy();
   if(!trigger){
    const count=results.querySelector('.service-count');
    if(count){
     const announcement=document.createElement('span');
     announcement.className='av-service-announcement';
     announcement.textContent=count.textContent;
     status.append(announcement);
    }
   }
   if(restart)status.textContent={
    ru:'История изменилась. Список обновлён с первой страницы.',
    uk:'Історія змінилася. Список оновлено з першої сторінки.',
    en:'History changed. The list has been refreshed from the first page.'
   }[lang];
  }catch{
   if(version!==generation)return;
   clearBusy();
   // Keep recovery beside the failed action, even after many pages.
   const message=document.createElement('span');
   message.id='service-load-error';
   message.textContent=status.dataset.failed;
   const recovery=document.createElement('div');
   recovery.dataset.serviceRecovery='';
   const returnFocus=trigger&&document.activeElement===trigger;
   if(trigger){
    trigger.after(recovery);
    if(!returnFocus)message.setAttribute('role','alert');
    recovery.append(message,' ');
   }else{
    status.append(message);
    status.after(recovery);
   }
   const retry=document.createElement('button');
   retry.type='button';
   retry.className='av-history-retry';
   retry.textContent={ru:'Повторить',uk:'Повторити',en:'Retry'}[lang];
   retry.setAttribute('aria-controls',results.id);
   retry.setAttribute('aria-describedby',message.id);
   retry.addEventListener('click',()=>{
    if(!form.reportValidity())return;
    (trigger||form.elements.namedItem('service_q')).focus({preventScroll:true});
    refresh(++generation,more,restart);
   });
   recovery.append(retry);
   if(returnFocus)retry.focus();
  }finally{
   clearTimeout(timeout);
   if(version===generation)request=null;
  }
 }
 function cancel(){
  generation++;
  request?.abort();request=null;
  clearTimeout(timer);timer=null;
  clearBusy();
 }
 form.addEventListener('submit',cancel);
 function search(delay){
  cancel();
  if(!form.checkValidity())return;
  if(delay)timer=setTimeout(()=>{timer=null;refresh(generation);},delay);
  else refresh(generation);
 }
 root.addEventListener('input',e=>{
  if(!e.isComposing&&e.target.matches('input[type=search]'))search(250);
 });
 root.addEventListener('compositionend',e=>{if(e.target.matches('input[type=search]'))search(250);});
 form.addEventListener('change',e=>{if(e.target.matches('select,input[type=date]'))search(0);});
 root.addEventListener('click',e=>{
  const more=e.target.closest('[data-service-more]');
  if(!more||e.ctrlKey||e.altKey||e.metaKey||e.shiftKey||e.button!==0)return;
  e.preventDefault();
  if(request||timer||!form.reportValidity())return;
  // If a filter failed to load, retry it instead of mixing in a stale page.
  const query=new URL(more.href).searchParams;
  for(const key of keys){
   const control=form.elements.namedItem(key);
   if(control&&control.value.trim()!==(query.get(key)??(key==='service_order'?'newest':''))){
    search(0);return;
   }
  }
  refresh(++generation,more);
 });
})();
