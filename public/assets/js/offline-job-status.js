(()=>{'use strict';
const form=document.getElementById('offline-job-form'),node=document.getElementById('workspace-config');if(!form||!node)return;
let c;try{c=JSON.parse(node.textContent);}catch{return;}
const lang=c.lang==='ua'?'uk':c.lang,strings={en:{created:'Job created',validated:'Job validated',queued:'Waiting to start',running:'Analysis in progress',done:'Analysis completed',failed:'Analysis failed',cancelled:'Job cancelled',error:'Unable to load the job. Check the ID and try again.',timeout:'The execution time limit was reached. Reserved funds are released after the analysis process has stopped.',crash:'Analysis stopped before a result was saved.',reserved:'Funds reserved; no charge yet',charged:'Charged',released:'Reservation released',refund:'Refunded to wallet',history:'Wallet refund history (latest 100)',result:'Analysis result',evidence:'Result details',empty:'No result is available yet.',pending:'Billing reconciliation is pending',stopped:'Automatic updates paused. Check status again to resume.',prepare:'Prepared',execute:'Execution',complete:'Result',manual:'The outcome needs review; funds remain reserved.'},ru:{created:'Задание создано',validated:'Задание проверено',queued:'Ожидает запуска',running:'Анализ выполняется',done:'Анализ завершён',failed:'Анализ не выполнен',cancelled:'Задание отменено',error:'Не удалось загрузить задание. Проверьте ID и повторите запрос.',timeout:'Превышено время выполнения. Резерв освобождается после остановки анализа.',crash:'Анализ остановился до сохранения результата.',reserved:'Средства зарезервированы; списания ещё нет',charged:'Списано',released:'Резерв освобождён',refund:'Возвращено в кошелёк',history:'История возвратов в кошелёк (последние 100)',result:'Результат анализа',evidence:'Подробности результата',empty:'Результат пока недоступен.',pending:'Ожидается согласование списания или освобождения',stopped:'Автообновление приостановлено. Повторите проверку статуса.',prepare:'Подготовка',execute:'Выполнение',complete:'Результат',manual:'Исход требует проверки; средства остаются в резерве.'},uk:{created:'Завдання створено',validated:'Завдання перевірено',queued:'Очікує запуску',running:'Аналіз виконується',done:'Аналіз завершено',failed:'Аналіз не виконано',cancelled:'Завдання скасовано',error:'Не вдалося завантажити завдання. Перевірте ID та повторіть запит.',timeout:'Перевищено час виконання. Резерв звільняється після зупинки аналізу.',crash:'Аналіз зупинився до збереження результату.',reserved:'Кошти зарезервовано; списання ще немає',charged:'Списано',released:'Резерв звільнено',refund:'Повернено до гаманця',history:'Історія повернень до гаманця (останні 100)',result:'Результат аналізу',evidence:'Подробиці результату',empty:'Результат поки недоступний.',pending:'Очікується узгодження списання або звільнення',stopped:'Автооновлення призупинено. Повторіть перевірку статусу.',prepare:'Підготовка',execute:'Виконання',complete:'Результат',manual:'Результат потребує перевірки; кошти залишаються в резерві.'}},t=strings[lang]||strings.en;
const old=document.getElementById('offline-job-result'),out=document.createElement('div');out.id=old.id;out.setAttribute('role','status');out.setAttribute('aria-live','polite');old.replaceWith(out);
const input=document.getElementById('offline-job-id'),button=form.querySelector('button');let timer=null,controller=null,generation=0,attempts=0,failures=0,last='';
const add=(parent,tag,text)=>{const n=document.createElement(tag);n.textContent=String(text);parent.append(n);return n;};
const money=n=>new Intl.NumberFormat(lang==='ru'?'ru-RU':lang==='uk'?'uk-UA':'en-US',{style:'currency',currency:'USD'}).format(n/100);
const stopText={
 en:['Request stop','Stop this analysis? Funds stay reserved until the worker confirms it has stopped.','Stop requested. Waiting for confirmation.','Analysis stopped','Unable to confirm the request. Refresh the status.'],
 ru:['Запросить остановку','Остановить анализ? Средства останутся в резерве до подтверждения остановки процесса.','Запрос принят. Ожидаем подтверждения остановки.','Анализ остановлен','Запрос не подтверждён. Обновите статус.'],
 uk:['Запросити зупинку','Зупинити аналіз? Кошти залишаться в резерві до підтвердження зупинки процесу.','Запит прийнято. Очікуємо підтвердження зупинки.','Аналіз зупинено','Запит не підтверджено. Оновіть статус.']
}[lang]||[];
function offerStop(job){
 const stop=add(out,'button',stopText[0]);
 stop.type='button';
 stop.addEventListener('click',async()=>{
  if(stop.disabled||!window.confirm(stopText[1]))return;
  const g=generation;
  stop.disabled=true;
  const request=new AbortController(),limit=setTimeout(()=>request.abort(),15000);
  try{
   const response=await fetch('/aivisiory/api/offline-jobs',{
    method:'POST',credentials:'same-origin',signal:request.signal,headers:{'Content-Type':'application/json'},
    body:JSON.stringify({action:'request_stop',confirm:true,csrf:c.csrf,project_id:c.project,job_id:job.job_id})
   });
   if(g!==generation)return;
   if(response.status!==202&&response.status!==409)throw Error('STOP_FAILED');
   watch(job.job_id);
  }catch{
   if(g===generation&&stop.isConnected){stop.disabled=false;add(out,'p',stopText[4]);}
  }finally{clearTimeout(limit);}
 });
}
function render(data){out.replaceChildren();const job=data.job,state=job.status;add(out,'h3',job.stop_state==='CONFIRMED'?stopText[3]:({CREATED:t.created,VALIDATED:t.validated,RUNNING:t.running,SUCCEEDED:t.done,FAILED:t.failed,REJECTED:t.cancelled})[state]||t.error);
 if(state==='RUNNING'&&job.stop_state==='AVAILABLE'&&c.csrf&&stopText.length)offerStop(job);
 if(state==='RUNNING'&&job.stop_state==='REQUESTED')add(out,'p',stopText[2]);
 if(state==='RUNNING'&&job.stop_state==='REVIEW')add(out,'p',t.manual);
 const stages=add(out,'ol','');for(const [i,label] of [t.prepare,t.execute,t.complete].entries()){const li=add(stages,'li',label);if(i===({CREATED:0,VALIDATED:0,RUNNING:1,SUCCEEDED:2,FAILED:1,REJECTED:0})[state])li.setAttribute('aria-current','step');}
 const error=job.events?.at(-1)?.error;if(error==='EXECUTION_TIMEOUT')add(out,'p',t.timeout);else if(error==='WORKER_EXITED_WITHOUT_RESULT')add(out,'p',t.crash);else if(data.billing_status==='REVIEW_REQUIRED')add(out,'p',t.manual);
 if(['RESERVED','RUNNING','REVIEW_REQUIRED'].includes(data.billing_status))add(out,'p',t.reserved);if(['FAILED','REJECTED','SUCCEEDED'].includes(state)&&['RESERVED','RUNNING','REVIEW_REQUIRED'].includes(data.billing_status))add(out,'p',t.pending);
 if(data.billing_status==='CANCELLED')add(out,'p',t.released);if(Number.isSafeInteger(data.charged_cents)&&data.charged_cents>0)add(out,'p',t.charged+': '+money(data.charged_cents));if(data.refunded_cents>0)add(out,'p',t.refund+': '+money(data.refunded_cents));
 if(data.refund_history?.length){add(out,'h4',t.history);const list=add(out,'ul','');for(const row of data.refund_history)add(list,'li',row.created_at+' UTC — '+money(row.amount_cents));}
 if(data.result){add(out,'h4',t.result);const dl=add(out,'dl','');let count=0;function metrics(value,path=''){for(const [key,v] of Object.entries(value||{})){if(++count>200)return;const name=path?path+'.'+key:key;if(v&&typeof v==='object'){metrics(v,name);continue;}add(dl,'dt',c.metric_text?.[name]||name);add(dl,'dd',v===null?'—':v);}}metrics(data.result.metrics);
 const details=add(out,'details','');add(details,'summary',t.evidence);add(details,'pre',JSON.stringify(data.result,null,2));}else add(out,'p',t.empty);
}
async function refresh(id,g){if(g!==generation)return;if(document.hidden){timer=setTimeout(()=>refresh(id,g),5000);return;}controller=new AbortController();const timeout=setTimeout(()=>controller.abort(),15000);button.disabled=true;out.setAttribute('aria-busy','true');
 try{const response=await fetch('/aivisiory/api/offline-jobs?'+new URLSearchParams({project_id:String(c.project),job_id:id,include_result:'1'}),{credentials:'same-origin',signal:controller.signal});const data=await response.json();if(g!==generation)return;if(!response.ok||!data.job)throw Error('REQUEST_FAILED');failures=0;const signature=JSON.stringify(data);if(signature!==last){render(data);last=signature;document.dispatchEvent(new CustomEvent('workbench-job-update',{detail:data}));}const terminal=['SUCCEEDED','FAILED','REJECTED'].includes(data.job.status),pending=['RESERVED','RUNNING','REVIEW_REQUIRED'].includes(data.billing_status);if((!terminal||pending)&&++attempts<120)timer=setTimeout(()=>refresh(id,g),attempts<10?2000:5000);else if(!terminal||pending)add(out,'p',t.stopped);
 }catch{if(g===generation){out.textContent=t.error;if(++failures<3)timer=setTimeout(()=>refresh(id,g),5000);}}finally{clearTimeout(timeout);if(g===generation){button.disabled=false;out.removeAttribute('aria-busy');}}}
function resetLookup(){
 generation++;
 clearTimeout(timer);
 controller?.abort();
 out.replaceChildren();
 out.removeAttribute('aria-busy');
 button.disabled=false;
}
input.addEventListener('input',resetLookup);
function watch(id){if(!/^[A-Za-z0-9_-]{1,64}$/.test(id)||!Number.isSafeInteger(c.project)||c.project<1)return;resetLookup();attempts=failures=0;last='';input.value=id;refresh(id,generation);}
form.addEventListener('submit',e=>{e.preventDefault();watch(input.value.trim());});document.addEventListener('workbench-job-watch',e=>watch(e.detail.job_id));window.addEventListener('pagehide',()=>{generation++;clearTimeout(timer);controller?.abort();});
})();
