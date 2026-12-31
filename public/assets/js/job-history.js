'use strict';
(()=>{const node=document.getElementById('workspace-config'),host=document.getElementById('offline-job-lookup');if(!node||!host)return;const c=JSON.parse(node.textContent);if(!c.project)return;const lang=c.lang==='ua'?'uk':c.lang,labels={en:['Your jobs','State','All','Refresh','Previous','Next','Open job','Unable to load jobs','No jobs yet.','Waiting','In progress','Completed','Failed','Cancelled','Needs review'],ru:['Ваши задания','Состояние','Все','Обновить','Назад','Далее','Открыть задание','Не удалось загрузить задания','Заданий пока нет.','Ожидает','Выполняется','Завершено','Ошибка','Отменено','Нужен разбор'],uk:['Ваші завдання','Стан','Усі','Оновити','Назад','Далі','Відкрити завдання','Не вдалося завантажити завдання','Завдань поки немає.','Очікує','Виконується','Завершено','Помилка','Скасовано','Потрібен розгляд']}[lang]||[];
const add=(p,tag,text)=>{const n=document.createElement(tag);n.textContent=text;p.append(n);return n;},section=add(host,'section',''),heading=add(section,'h3',labels[0]),label=add(section,'label',labels[1]),select=add(label,'select',''),button=add(section,'button',labels[3]),list=add(section,'ul',''),message=add(section,'p',''),nav=add(section,'nav',''),previous=add(nav,'button',labels[4]),next=add(nav,'button',labels[5]);section.id='job-history';list.id='job-history-list';message.setAttribute('role','status');button.type=previous.type=next.type='button';
const [created,validated,loading,empty]={
 en:['Created','Validated','Loading jobs…','No jobs match this state.'],
 ru:['Создано','Проверено','Загрузка заданий…','Нет заданий с таким состоянием.'],
 uk:['Створено','Перевірено','Завантаження завдань…','Немає завдань із таким станом.']
}[lang];
const [signIn,noAccess,timedOut]={
 en:['Sign in again to see your jobs.','You no longer have access to these jobs.','Request timed out. Try refreshing the list.'],
 ru:['Войдите снова, чтобы увидеть задания.','Нет доступа к этим заданиям.','Время ожидания истекло. Обновите список.'],
 uk:['Увійдіть знову, щоб побачити завдання.','Немає доступу до цих завдань.','Час очікування минув. Оновіть список.']
}[lang];
nav.setAttribute('aria-label',labels[0]);
const states={all:labels[2],CREATED:created,VALIDATED:validated,RUNNING:labels[10],SUCCEEDED:labels[11],FAILED:labels[12],REJECTED:labels[13],REVIEW_REQUIRED:labels[14],REFUNDED:lang==='ru'?'Возврат':lang==='uk'?'Повернення':'Refunded'};for(const [v,t] of Object.entries(states)){const o=add(select,'option',t);o.value=v;}
let page=1,pages=1,active=null,refreshTimer=null,refreshPending=false,suspended=false;
const storageKey=`aivisiory:job:${c.identity_user}:${c.project}`;
const offline={
 ru:'Нет связи. Проверьте подключение и нажмите «Обновить».',
 uk:'Немає зв’язку. Перевірте підключення та натисніть «Оновити».',
 en:'You are offline. Check your connection and select Refresh.'
}[lang];
function validPage(data,target){
 if(!data||!Number.isSafeInteger(data.total)||data.total<0||
    data.pages!==Math.max(1,Math.ceil(data.total/20))||data.page!==Math.min(target,data.pages)||
    !Array.isArray(data.items)||data.items.length!==Math.min(20,data.total-20*(data.page-1)))return false;
 const ids=new Set();
 for(const job of data.items){
  if(!job||typeof job.job_id!=='string'||!/^[a-zA-Z0-9_-]{1,64}$/.test(job.job_id)||ids.has(job.job_id)||
     typeof job.status!=='string'||!Object.hasOwn(states,job.status)||job.status==='all')return false;
  ids.add(job.job_id);
 }
 return true;
}
function renderJob(job){
 const li=add(list,'li',''),state=states[job.status]||job.status;
 const billing=job.refunded_cents>0?states.REFUNDED:job.billing_status==='REVIEW_REQUIRED'?states.REVIEW_REQUIRED:'';
 const a=add(li,'a',[job.job_id,state,billing].filter(Boolean).join(' · '));
 a.href='/aivisiory/analysis-workspace?'+new URLSearchParams({project_id:c.project,lang:c.lang,job_id:job.job_id})+'#offline-job-lookup';
 if(job.status==='SUCCEEDED'&&job.billing_status==='CHARGED'&&Number(job.charged_cents)>0&&Number(job.refunded_cents)===0&&/^report-[1-9][0-9]*$/.test(job.job_id)){
  const pdf=add(li,'a',' · '+(c.mock_enabled?'DEMO ':'')+'PDF · '+job.service_id);
  pdf.href='/aivisiory/api/offline-jobs?'+new URLSearchParams({project_id:c.project,job_id:job.job_id,lang,format:'charged_pdf'});
 }
 a.addEventListener('click',e=>{
  e.preventDefault();
  document.dispatchEvent(new CustomEvent('workbench-job-watch',{detail:{job_id:job.job_id}}));
  document.getElementById('offline-job-id').focus();
 });
}
function controls(){
 previous.disabled=page<=1;
 next.disabled=page>=pages;
 for(const control of [button,previous,next]){
  if(active||control.disabled)control.setAttribute('aria-disabled','true');
  else control.removeAttribute('aria-disabled');
 }
}
async function load(target=page,background=false){
 if(suspended)return;
 if(active){
  if(background)refreshPending=true;
  return;
 }
 const request=new AbortController(),status=select.value;
 const timer=setTimeout(()=>request.abort(),20000);
 active=request;
 controls();
 list.setAttribute('aria-busy','true');
 if(!background){
  message.setAttribute('role','status');
  message.textContent=loading;
 }
 try{
  const query=new URLSearchParams({action:'list',project_id:c.project,page:target,status});
  const response=await fetch('/aivisiory/api/offline-jobs?'+query,{credentials:'same-origin',cache:'no-store',signal:request.signal});
  if(active!==request)return;
  if(response.status===401||response.status===403){
   const focused=document.activeElement;
   if(list.contains(focused)||nav.contains(focused))button.focus();
   list.replaceChildren();
   page=pages=1;
   refreshPending=false;
   clearTimeout(refreshTimer);
   message.setAttribute('role','alert');
   message.textContent=response.status===401?signIn:noAccess;
   return;
  }
  if(!response.ok)throw Error();
  const data=await response.json();
  if(active!==request)return;
  if(!validPage(data,target))throw Error('INVALID_HISTORY');
  const focused=document.activeElement;
  const focusedLink=list.contains(focused)?focused.href:null;
  page=data.page;
  pages=data.pages;
  list.replaceChildren();
  data.items.forEach(renderJob);
  message.setAttribute('role','status');
  message.textContent=data.total?`${page} / ${pages} · ${data.total}`:status==='all'?labels[8]:empty;
  if(focusedLink)([...list.querySelectorAll('a')].find(a=>a.href===focusedLink)||button).focus();
  if((focused===previous&&page===1)||(focused===next&&page===pages)){
   (list.querySelector('a')||button).focus();
  }
 }catch(error){
  if(active!==request)return;
  message.setAttribute('role','alert');
  message.textContent=request.signal.aborted?timedOut:(!navigator.onLine||error.name==='TypeError')?offline:labels[7];
 }finally{
  clearTimeout(timer);
  if(active===request){
   active=null;
   controls();
   list.removeAttribute('aria-busy');
   if(refreshPending){refreshPending=false;load(page,true);}
  }
 }
}
select.addEventListener('change',()=>{
 active?.abort();
 active=null;
 clearTimeout(refreshTimer);
 refreshPending=false;
 page=pages=1;
 list.replaceChildren();
 load();
});
button.addEventListener('click',()=>load());
previous.addEventListener('click',()=>{if(page>1)load(page-1);});
next.addEventListener('click',()=>{if(page<pages)load(page+1);});
document.addEventListener('workbench-job-watch',e=>{const id=e.detail?.job_id;if(!/^[A-Za-z0-9_-]{1,64}$/.test(id||''))return;const url=new URL(location.href);url.searchParams.set('job_id',id);url.hash='offline-job-lookup';history.replaceState(null,'',url);try{sessionStorage.setItem(storageKey,id);}catch{}load(page,true);});
const scheduleRefresh=()=>{clearTimeout(refreshTimer);refreshTimer=setTimeout(()=>load(page,true),500);};
document.addEventListener('workbench-job-update',scheduleRefresh);
document.addEventListener('workbench-job-background-change',scheduleRefresh);
let initial=new URL(location.href).searchParams.get('job_id');if(!initial)try{initial=sessionStorage.getItem(storageKey);}catch{}load();if(/^[A-Za-z0-9_-]{1,64}$/.test(initial||''))document.dispatchEvent(new CustomEvent('workbench-job-watch',{detail:{job_id:initial}}));
// A background tab can outlive its session. Drop old rows and invalidate even
// a late response that has already passed fetch() and is decoding the body.
function suspend(){
 suspended=true;
 clearTimeout(refreshTimer);
 refreshPending=false;
 active?.abort();
 active=null;
 if(list.contains(document.activeElement))button.focus({preventScroll:true});
 list.replaceChildren();
 list.removeAttribute('aria-busy');
 message.textContent='';
 controls();
}
document.addEventListener('visibilitychange',()=>{
 if(document.hidden)suspend();
 else if(suspended){
  suspended=false;
  load();
 }
});
// A persisted workspace is reloaded by pending-request.js on pageshow.
window.addEventListener('pagehide',suspend);
})();
