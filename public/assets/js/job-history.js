'use strict';
(()=>{const node=document.getElementById('workspace-config'),host=document.getElementById('offline-job-lookup');if(!node||!host)return;const c=JSON.parse(node.textContent);if(!c.project)return;const lang=c.lang==='ua'?'uk':c.lang,labels={en:['Your jobs','State','All','Refresh','Previous','Next','Open job','Unable to load jobs','No jobs yet.','Waiting','In progress','Completed','Failed','Cancelled','Needs review'],ru:['Ваши задания','Состояние','Все','Обновить','Назад','Далее','Открыть задание','Не удалось загрузить задания','Заданий пока нет.','Ожидает','Выполняется','Завершено','Ошибка','Отменено','Нужен разбор'],uk:['Ваші завдання','Стан','Усі','Оновити','Назад','Далі','Відкрити завдання','Не вдалося завантажити завдання','Завдань поки немає.','Очікує','Виконується','Завершено','Помилка','Скасовано','Потрібен розгляд']}[lang]||[];
const add=(p,tag,text)=>{const n=document.createElement(tag);n.textContent=text;p.append(n);return n;},section=add(host,'section',''),heading=add(section,'h3',labels[0]),label=add(section,'label',labels[1]),select=add(label,'select',''),button=add(section,'button',labels[3]),list=add(section,'ul',''),message=add(section,'p',''),nav=add(section,'nav',''),previous=add(nav,'button',labels[4]),next=add(nav,'button',labels[5]);section.id='job-history';list.id='job-history-list';message.setAttribute('role','status');button.type=previous.type=next.type='button';
const states={all:labels[2],CREATED:labels[9],VALIDATED:labels[9],RUNNING:labels[10],SUCCEEDED:labels[11],FAILED:labels[12],REJECTED:labels[13],REVIEW_REQUIRED:labels[14],REFUNDED:lang==='ru'?'Возврат':lang==='uk'?'Повернення':'Refunded'};for(const [v,t] of Object.entries(states)){const o=add(select,'option',t);o.value=v;}
let page=1,pages=0,activeRequest=null,refreshTimer=null;const storageKey=`aivisiory:job:${c.identity_user}:${c.project}`;
function updateControls(){
 button.disabled=activeRequest!==null;
 previous.disabled=button.disabled||page<=1;
 next.disabled=button.disabled||page>=pages;
}
async function load(targetPage=page){
 if(activeRequest)return;
 const request=new AbortController();
 activeRequest=request;updateControls();
 try{
  const query=new URLSearchParams({action:'list',project_id:c.project,page:targetPage,status:select.value});
  const response=await fetch('/aivisiory/api/offline-jobs?'+query,{credentials:'same-origin',signal:request.signal});
  if(!response.ok)throw Error();
  const data=await response.json();
  if(activeRequest!==request)return;
  list.replaceChildren();for(const job of data.items){const li=add(list,'li',''),a=add(li,'a',job.job_id+' · '+(states[job.refunded_cents>0?'REFUNDED':job.billing_status==='REVIEW_REQUIRED'?'REVIEW_REQUIRED':job.status]||job.status));a.href='/aivisiory/analysis-workspace?'+new URLSearchParams({project_id:c.project,lang:c.lang,job_id:job.job_id})+'#offline-job-lookup';a.addEventListener('click',e=>{e.preventDefault();document.dispatchEvent(new CustomEvent('workbench-job-watch',{detail:{job_id:job.job_id}}));document.getElementById('offline-job-id').focus();});}
  page=data.page;pages=data.pages;
  message.textContent=data.total?`${page} / ${pages} · ${data.total}`:labels[8];
 }catch{
  if(activeRequest===request)message.textContent=labels[7];
 }finally{
  if(activeRequest===request){activeRequest=null;updateControls();}
 }
}
select.addEventListener('change',()=>{
 activeRequest?.abort();
 activeRequest=null;
 page=1;pages=0;list.replaceChildren();message.textContent='';
 load();
});
button.addEventListener('click',()=>load());
previous.addEventListener('click',()=>load(page-1));
next.addEventListener('click',()=>load(page+1));
document.addEventListener('workbench-job-watch',e=>{const id=e.detail?.job_id;if(!/^[A-Za-z0-9_-]{1,64}$/.test(id||''))return;const url=new URL(location.href);url.searchParams.set('job_id',id);url.hash='offline-job-lookup';history.replaceState(null,'',url);try{sessionStorage.setItem(storageKey,id);}catch{}load();});
const scheduleRefresh=()=>{clearTimeout(refreshTimer);refreshTimer=setTimeout(load,500);};
document.addEventListener('workbench-job-update',scheduleRefresh);
document.addEventListener('workbench-job-background-change',scheduleRefresh);
let initial=new URL(location.href).searchParams.get('job_id');if(!initial)try{initial=sessionStorage.getItem(storageKey);}catch{}load();if(/^[A-Za-z0-9_-]{1,64}$/.test(initial||''))document.dispatchEvent(new CustomEvent('workbench-job-watch',{detail:{job_id:initial}}));
window.addEventListener('pagehide',()=>clearTimeout(refreshTimer));
})();
