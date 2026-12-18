(()=>{'use strict';const form=document.getElementById('growth-form'),out=document.getElementById('growth-results');if(!form||!out)return;const language=document.documentElement.lang.toLowerCase().split('-')[0],lang=language==='ua'?'uk':language;
const copy={
 en:{loading:'Loading GSC data…',request:'Could not retrieve data. Try again.',session:'Your session has ended. Sign in again.',denied:'Access to this project is denied.',source:'Source: GSC',checked:'Pages analyzed',limit:'of a maximum of',sample:'Sample, not a full audit.',empty:'No opportunities were found in this sample.',columns:['Page','Opportunity','Impressions','Clicks','CTR','Position','Recommendation'],plan:'Action plan · recommendations',unverified:'Status: recommendation; the result has not yet been verified.',save:'Save task',saved:'Saved',retry:'Retry saving',tracker:'The task tracker is unavailable.',saveError:'Could not save the task. Try again.',unknown:'Unknown opportunity',types:{CTR_REVIEW:'Search snippet review',NEAR_PAGE_ONE:'Near first-page opportunities'}},
 ru:{loading:'Получение данных GSC…',request:'Не удалось получить данные. Повторите попытку.',session:'Сеанс завершён. Войдите снова.',denied:'Доступ к этому проекту запрещён.',source:'Источник: GSC',checked:'Проверено страниц',limit:'из максимум',sample:'Выборка, не полный аудит.',empty:'По полученной выборке возможностей не найдено.',columns:['Страница','Возможность','Показы','Клики','CTR','Позиция','Рекомендация'],plan:'План действий · рекомендации',unverified:'Статус: рекомендация; результат ещё не проверен.',save:'Сохранить задачу',saved:'Сохранено',retry:'Повторить сохранение',tracker:'Трекер недоступен.',saveError:'Не удалось сохранить задачу. Повторите попытку.',unknown:'Неизвестная возможность',types:{CTR_REVIEW:'Проверка поискового сниппета',NEAR_PAGE_ONE:'Возможности выхода на первую страницу'}},
 uk:{loading:'Отримання даних GSC…',request:'Не вдалося отримати дані. Спробуйте ще раз.',session:'Сеанс завершено. Увійдіть знову.',denied:'Доступ до цього проєкту заборонено.',source:'Джерело: GSC',checked:'Перевірено сторінок',limit:'із максимум',sample:'Вибірка, а не повний аудит.',empty:'У отриманій вибірці можливостей не знайдено.',columns:['Сторінка','Можливість','Покази','Кліки','CTR','Позиція','Рекомендація'],plan:'План дій · рекомендації',unverified:'Статус: рекомендація; результат ще не перевірено.',save:'Зберегти завдання',saved:'Збережено',retry:'Повторити збереження',tracker:'Трекер недоступний.',saveError:'Не вдалося зберегти завдання. Спробуйте ще раз.',unknown:'Невідома можливість',types:{CTR_REVIEW:'Перевірка пошукового сніпета',NEAR_PAGE_ONE:'Можливості виходу на першу сторінку'}}
};
const t=Object.hasOwn(copy,lang)?copy[lang]:copy.en;
// Translate only known deterministic server copy, not user text or unknown evidence.
const serverCopy={
 'Review title, description and search intent; verify impact using later GSC data.':['Проверьте заголовок, описание и поисковое намерение; оцените эффект по последующим данным GSC.','Перевірте заголовок, опис і пошуковий намір; оцініть вплив за подальшими даними GSC.'],
 'Review page relevance, content gaps and internal links; verify ranking changes.':['Проверьте релевантность страницы, пробелы контента и внутренние ссылки; оцените изменение позиций.','Перевірте релевантність сторінки, прогалини контенту та внутрішні посилання; оцініть зміну позицій.'],
 'Review organic search snippet':['Проверить органический поисковый сниппет','Перевірити органічний пошуковий сніпет'],
 'Improve relevance for near-page-one queries':['Повысить релевантность по запросам около первой страницы','Підвищити релевантність за запитами поблизу першої сторінки'],
 'Review the queries and search intent in GSC':['Проверьте запросы и поисковое намерение в GSC','Перевірте запити й пошуковий намір у GSC'],
 'Inspect the page title and meta description against the actual content':['Сопоставьте заголовок страницы и метаописание с фактическим содержанием','Зіставте заголовок сторінки й метаопис із фактичним вмістом'],
 'Make justified edits and record the date':['Внесите обоснованные изменения и зафиксируйте дату','Внесіть обґрунтовані зміни та зафіксуйте дату'],
 'Compare GSC clicks, CTR and position after sufficient data accrues':['Сравните клики, CTR и позиции в GSC после накопления достаточных данных','Порівняйте кліки, CTR і позиції в GSC після накопичення достатніх даних'],
 'Inspect actual queries and competing search results':['Изучите фактические запросы и конкурирующие результаты поиска','Дослідіть фактичні запити й конкурентні результати пошуку'],
 'Identify missing useful content and relevant internal links':['Определите недостающий полезный контент и релевантные внутренние ссылки','Визначте відсутній корисний контент і релевантні внутрішні посилання'],
 'Implement justified on-page improvements and record the date':['Внесите обоснованные улучшения страницы и зафиксируйте дату','Внесіть обґрунтовані покращення сторінки та зафіксуйте дату'],
 'Compare GSC impressions, clicks and position after sufficient data accrues':['Сравните показы, клики и позиции в GSC после накопления достаточных данных','Порівняйте покази, кліки й позиції в GSC після накопичення достатніх даних']
};
const translate=value=>lang==='ru'&&Object.hasOwn(serverCopy,value)?serverCopy[value][0]:lang==='uk'&&Object.hasOwn(serverCopy,value)?serverCopy[value][1]:value;
const localizedError=message=>Object.assign(new Error(message),{displayMessage:message});
const responseError=response=>localizedError(response.status===401?t.session:response.status===403?t.denied:t.request);
const labels=({
 en:['Selection changed. Request opportunities again.','Connect Google Search Console for this project.'],
 ru:['Параметры изменились. Запросите возможности роста заново.','Подключите Google Search Console для этого проекта.'],
 uk:['Параметри змінилися. Запитайте можливості зростання знову.','Підключіть Google Search Console для цього проєкту.']
})[['ru','uk'].includes(lang)?lang:'en'];
const text=(tag,value)=>{const e=document.createElement(tag);e.textContent=String(value);return e;};
const project=form.querySelector('[name=project_id]'),days=form.querySelector('[name=days]');
const button=form.querySelector('button[type=submit]');
let revision=0,pending=false;
function busy(value){
 pending=value;
 out.setAttribute('aria-busy',String(value));
 button.setAttribute('aria-disabled',String(value||button.disabled));
}
form.addEventListener('change',()=>{
 ++revision;busy(false);out.replaceChildren(text('p',labels[0]));
});
form.addEventListener('submit',async ev=>{
 ev.preventDefault();
 if(pending||button.disabled)return;
 const token=++revision,projectId=project.value,range=days.value;
 const current=()=>token===revision&&project.value===projectId&&days.value===range;
 out.replaceChildren(text('p',t.loading));busy(true);
 try{
  const response=await fetch(form.action,{method:'POST',body:new FormData(form),credentials:'same-origin',headers:{Accept:'application/json'},redirect:'error'});
  if(!current())return;
  if(response.status===409)throw localizedError(labels[1]);
  if(!response.ok)throw responseError(response);
  const data=await response.json();
  if(!current())return;
  if(data.status!=='VERIFIED'||!Array.isArray(data.opportunities))throw responseError(response);
  out.replaceChildren(text('p',`${t.source} · ${data.start} — ${data.end} · ${t.checked}: ${data.sampled_pages} ${t.limit} ${data.sample_limit}. ${t.sample}`));
  if(!data.opportunities.length){out.append(text('p',t.empty));return;}
  const table=document.createElement('table'),thead=document.createElement('thead'),tr=document.createElement('tr');
  for(const h of t.columns){const heading=text('th',h);heading.setAttribute('scope','col');tr.append(heading);}
  thead.append(tr);table.append(text('caption',t.source+' · '+data.start+' — '+data.end),thead);
  const tbody=document.createElement('tbody');
  const num=v=>Number.isFinite(v)?v.toLocaleString(lang,{maximumFractionDigits:2}):'—';
  for(const item of data.opportunities){
   const r=document.createElement('tr'),e=item.evidence||{};
   const rate=Number.isFinite(e.ctr)&&e.impressions>0?num(e.ctr*100)+'%':'—';
   for(const v of [item.url,Object.hasOwn(t.types,item.type)?t.types[item.type]:t.unknown,num(e.impressions),num(e.clicks),rate,num(e.average_position),translate(item.recommended_action)])r.append(text('td',v));
   tbody.append(r);
  }
  table.append(tbody);
  const wrap=document.createElement('div');wrap.className='table-scroll';wrap.append(table);out.append(wrap);
  if(!Array.isArray(data.action_plan)||!data.action_plan.length)return;
  out.append(text('h3',t.plan));
  const list=document.createElement('ol');
  for(const plan of data.action_plan){
   const li=document.createElement('li');
   li.append(text('strong',translate(plan.title)+' — '+plan.url));
   const steps=document.createElement('ol');
   for(const step of plan.steps||[])steps.append(text('li',translate(step)));
   li.append(steps,text('small',t.unverified));
   const save=document.createElement('button'),message=text('small','');
   save.type='button';message.setAttribute('role','status');
   const label=value=>{save.textContent=value;save.setAttribute('aria-label',value+' · '+plan.url);};
   label(t.save);
   let locked=false;
   save.addEventListener('click',async()=>{
    if(!current()||locked)return;
    locked=true;save.setAttribute('aria-disabled','true');message.textContent='';
    try{
     if(typeof window.AIVisioryGrowthSave!=='function')throw localizedError(t.tracker);
     await window.AIVisioryGrowthSave(plan.id,range,projectId);
     if(current()){label(t.saved);message.textContent=t.saved;}
    }catch(e){
     if(!current())return;
     locked=false;save.setAttribute('aria-disabled','false');label(t.retry);
     message.textContent=e.displayMessage||t.saveError;
    }
   });
   li.append(save,message);list.append(li);
  }
  out.append(list);
 }catch(e){if(current())out.replaceChildren(text('p',e.displayMessage||t.request));}
 finally{if(token===revision)busy(false);}
});
})();
