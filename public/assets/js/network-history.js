'use strict';
(()=>{
 const cfg=document.getElementById('workspace-config'),nav=document.getElementById('network-pages'),list=document.getElementById('network-report-list');if(!cfg||!nav||!list)return;
 const filter=document.getElementById('network-filter');
 const c=JSON.parse(cfg.textContent),t=c.text,nt=c.network_text;let active=null,suspended=false;
 nav.setAttribute('aria-label',nt.history);
 const historyMessage=document.createElement('p');
 historyMessage.id='network-history-message';historyMessage.setAttribute('role','status');filter.after(historyMessage);
 const formData=()=>new URLSearchParams([...new FormData(filter)].filter(([name])=>['q','sort','state'].includes(name)));
 let appliedFilters=formData(),queued=null,failed=null;
 const copy={
  en:['Loading reports…','Retry','You are offline. Check your connection.','Sign in again to see reports.','Access to these reports is unavailable.','Request timed out.'],
  ru:['Загрузка отчётов…','Повторить','Нет связи. Проверьте подключение.','Войдите снова, чтобы увидеть отчёты.','Нет доступа к этим отчётам.','Время ожидания истекло.'],
  uk:['Завантаження звітів…','Повторити','Немає зв’язку. Перевірте підключення.','Увійдіть знову, щоб побачити звіти.','Немає доступу до цих звітів.','Час очікування минув.']
 }[document.documentElement.lang] || null;
 const [loading,retryText,offline,signIn,denied,timeout]=copy||['Loading…','Retry','Offline','Sign in again','Access denied','Request timed out'];
 const retry=document.createElement('button');
 retry.type='button';
 retry.id='network-history-retry';
 retry.textContent=retryText;
 retry.hidden=true;
 historyMessage.after(retry);
 const add=(parent,tag,text)=>{const node=document.createElement(tag);node.textContent=String(text);parent.append(node);return node;};
 function valid(data,requested){
  if(!data||!Array.isArray(data.items)||!Number.isSafeInteger(data.total)||data.total<0||
    data.pages!==Math.max(1,Math.ceil(data.total/20))||data.page!==Math.min(requested,data.pages)||
    data.items.length!==Math.min(20,data.total-20*(data.page-1)))return false;
  const seen=new Set();
  for(const row of data.items){
   if(!row||!Number.isSafeInteger(row.id)||row.id<1||seen.has(row.id)||
      typeof row.url!=='string'||!row.url||typeof row.source!=='string'||
      typeof row.created_at!=='string'||!Number.isSafeInteger(row.issues)||row.issues<0)return false;
   seen.add(row.id);
  }
  return true;
 }
 async function load(button,filters=appliedFilters){
  if(!button||active||suspended)return;
  const request=new AbortController();
  active=request;
  const timer=setTimeout(()=>request.abort(),20000);
  const page=Number(button.dataset.page);
  list.setAttribute('aria-busy','true');
  historyMessage.setAttribute('role','status');
  historyMessage.textContent=loading;
  retry.setAttribute('aria-disabled','true');
  let failure=t.error;
  try{
   const query=new URLSearchParams({...Object.fromEntries(filters),project_id:c.project,report_kind:'network',page});
   const response=await fetch('/aivisiory/api/local-reports?'+query,{credentials:'same-origin',cache:'no-store',signal:request.signal});
   if(active!==request)return;
   if(response.status===401||response.status===403){
    queued=null;
    if(nav.contains(document.activeElement)){
     retry.hidden=false;
     retry.removeAttribute('aria-disabled');
     retry.focus();
    }
    list.replaceChildren();
    nav.replaceChildren();
    failure=response.status===401?signIn:denied;
    throw Error('ACCESS');
   }
   if(!response.ok)throw Error('REQUEST_FAILED');
   const data=await response.json();
   if(active!==request||queued||filters.toString()!==formData().toString())return;
   if(!valid(data,page))throw Error('INVALID_HISTORY');
   const restoreFocus=nav.contains(document.activeElement)||document.activeElement===retry;
   retry.hidden=true;
   failed=null;
   appliedFilters=filters;historyMessage.setAttribute('role','status');
   historyMessage.textContent=data.total?t.total+': '+data.total+' · '+data.page+' / '+data.pages:t.empty;
   if(!button.dataset.append||page!==data.page)list.replaceChildren();for(const empty of list.querySelectorAll('.empty'))empty.remove();const existing=new Set([...list.querySelectorAll('[data-row]')].map(n=>n.dataset.row));
   let firstNew;
   for(const row of data.items){if(existing.has(String(row.id)))continue;const item=add(list,'li','');item.dataset.row=String(row.id);add(item,'strong',row.url);add(item,'small',row.created_at+' · '+row.source+' · '+t.issues+': '+row.issues);const link=add(item,'a',nt.open);firstNew ||= link;link.href='/aivisiory/analysis-workspace?'+new URLSearchParams({project_id:c.project,lang:c.lang,network_report_id:row.id});}
   if(!list.children.length)add(list,'li',t.empty).className='empty';nav.replaceChildren();add(nav,'span',t.total+': '+data.total);
   for(const p of [...new Set([1,data.page-1,data.page,data.page+1,data.pages].filter(p=>p>0&&p<=data.pages))].sort((a,b)=>a-b)){const b=add(nav,'button',p);b.type='button';b.className='secondary';b.dataset.page=String(p);if(p===data.page)b.setAttribute('aria-current','page');}
   if(data.page<data.pages){const b=add(nav,'button',t.more);b.type='button';b.className='secondary';b.dataset.page=String(data.page+1);b.dataset.append='1';}
   if(restoreFocus){
    const current=nav.querySelector('[aria-current=page]');
    (button.dataset.append && firstNew ? firstNew : current)?.focus();
   }
  }catch(error){
   if(active===request&&!queued){
    // A revoked session has no previously loaded pages left to append to.
    failed={button:failure===signIn||failure===denied?{dataset:{page:'1'}}:button,filters};
    historyMessage.setAttribute('role','alert');
    historyMessage.textContent=request.signal.aborted?timeout:
      failure===t.error&&(!navigator.onLine||error.name==='TypeError')?offline:failure;
    retry.hidden=false;
   }
  }finally{
   clearTimeout(timer);
   if(active!==request)return;
   active=null;
   retry.removeAttribute('aria-disabled');
   list.removeAttribute('aria-busy');
   if(queued){
    const latest=queued;
    queued=null;
    load({dataset:{page:'1'}},latest);
   }
  }
 }
 // Retire outstanding responses even if their body was already being decoded.
 function suspend(){
  suspended=true;
  active?.abort();
  active=null;
  failed=queued=null;
  if(nav.contains(document.activeElement)||list.contains(document.activeElement)||document.activeElement===retry)
   filter.querySelector('input[name=q]')?.focus({preventScroll:true});
  list.replaceChildren();
  nav.replaceChildren();
  list.removeAttribute('aria-busy');
  historyMessage.textContent='';
  retry.hidden=true;
 }
 document.addEventListener('visibilitychange',()=>{
  if(document.hidden)suspend();
  else if(suspended){
   suspended=false;
   load({dataset:{page:'1'}},formData());
  }
 });
 window.addEventListener('pagehide',suspend);
 retry.addEventListener('click',()=>{
  if(!failed)return;
  if(formData().toString()!==failed.filters.toString())filter.requestSubmit();
  else load(failed.button,failed.filters);
 });
 nav.addEventListener('click',event=>{
  const button=event.target.closest('button[data-page]');
  if(!button)return;
  if(formData().toString()!==appliedFilters.toString())filter.requestSubmit();
  else load(button);
 });
 filter.addEventListener('submit',event=>{
  event.preventDefault();
  if(active)queued=formData();
  else load({dataset:{page:'1'}},formData());
 });
})();
