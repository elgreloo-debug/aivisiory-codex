(()=>{'use strict';const form=document.getElementById('growth-actions-form'),out=document.getElementById('growth-actions-results'),more=document.getElementById('growth-actions-more');if(!form||!out||!more)return;
const language=document.documentElement.lang.toLowerCase().split('-')[0],lang=language==='ua'?'uk':language;
const copy={
 en:{request:'Request failed. Try again.',session:'Your session has ended. Sign in again.',denied:'Access to this project is denied.',noTransitions:'No available transitions',change:'Change',conflict:'The task was changed already. Refresh the list.',review:'Review GSC results',datePrompt:'Start date of the period after the change (YYYY-MM-DD). Period: 14 complete days.',dateInvalid:'Enter a date in YYYY-MM-DD format.',reviewError:'Could not review the result. Try again.',insufficient:'There is insufficient GSC data for one of the periods.',comparison:'GSC comparison · observation, not proof of impact',loading:'Loading tasks…',columns:['Page','Type','Status','Updated','Action','Result review'],empty:'There are no saved recommendations yet.',invalid:'Invalid recommendation selection.',unknown:'Unknown type',types:{CTR_REVIEW:'Search snippet review',NEAR_PAGE_ONE:'Near first-page opportunities'},states:{SUGGESTED:'Suggested',PLANNED:'Planned',IN_PROGRESS:'In progress',IMPLEMENTED:'Implemented',DISMISSED:'Dismissed'}},
 ru:{request:'Не удалось выполнить запрос. Повторите попытку.',session:'Сеанс завершён. Войдите снова.',denied:'Доступ к этому проекту запрещён.',noTransitions:'Нет доступных переходов',change:'Изменить',conflict:'Задача уже изменена. Обновите список.',review:'Проверить результат GSC',datePrompt:'Дата начала периода после исправления (ГГГГ-ММ-ДД). Период: 14 полных дней.',dateInvalid:'Укажите дату в формате ГГГГ-ММ-ДД.',reviewError:'Не удалось проверить результат. Повторите попытку.',insufficient:'Недостаточно данных GSC за один из периодов.',comparison:'Сравнение GSC · наблюдение, не доказательство влияния',loading:'Загрузка задач…',columns:['Страница','Тип','Статус','Обновлено','Действие','Проверка результата'],empty:'Сохранённых рекомендаций пока нет.',invalid:'Некорректный выбор рекомендации.',unknown:'Неизвестный тип',types:{CTR_REVIEW:'Проверка поискового сниппета',NEAR_PAGE_ONE:'Возможности выхода на первую страницу'},states:{SUGGESTED:'Предложена',PLANNED:'Запланирована',IN_PROGRESS:'В работе',IMPLEMENTED:'Выполнена',DISMISSED:'Отклонена'}},
 uk:{request:'Не вдалося виконати запит. Спробуйте ще раз.',session:'Сеанс завершено. Увійдіть знову.',denied:'Доступ до цього проєкту заборонено.',noTransitions:'Немає доступних переходів',change:'Змінити',conflict:'Завдання вже змінено. Оновіть список.',review:'Перевірити результат GSC',datePrompt:'Дата початку періоду після виправлення (РРРР-ММ-ДД). Період: 14 повних днів.',dateInvalid:'Укажіть дату у форматі РРРР-ММ-ДД.',reviewError:'Не вдалося перевірити результат. Спробуйте ще раз.',insufficient:'Недостатньо даних GSC за один із періодів.',comparison:'Порівняння GSC · спостереження, а не доказ впливу',loading:'Завантаження завдань…',columns:['Сторінка','Тип','Статус','Оновлено','Дія','Перевірка результату'],empty:'Збережених рекомендацій поки немає.',invalid:'Некоректний вибір рекомендації.',unknown:'Невідомий тип',types:{CTR_REVIEW:'Перевірка пошукового сніпета',NEAR_PAGE_ONE:'Можливості виходу на першу сторінку'},states:{SUGGESTED:'Запропоновано',PLANNED:'Заплановано',IN_PROGRESS:'У роботі',IMPLEMENTED:'Виконано',DISMISSED:'Відхилено'}}
};
const t=Object.hasOwn(copy,lang)?copy[lang]:copy.en;
const localizedError=message=>Object.assign(new Error(message),{displayMessage:message});
const responseError=(response,fallback)=>localizedError(response.status===401?t.session:response.status===403?t.denied:fallback);
const displayError=(error,fallback)=>error?.displayMessage||fallback;
const statuses=['SUGGESTED','PLANNED','IN_PROGRESS','IMPLEMENTED','DISMISSED'];const transitions={SUGGESTED:['PLANNED','DISMISSED'],PLANNED:['IN_PROGRESS','DISMISSED'],IN_PROGRESS:['IMPLEMENTED','PLANNED','DISMISSED'],IMPLEMENTED:['IN_PROGRESS'],DISMISSED:['PLANNED']};
const labels=({
 en:['Saved tasks','Metric','Before','After','Clicks','Impressions','Average position','Project changed. Load tasks again.','Connect Google Search Console for this project.','Change','pp'],
 ru:['Сохранённые задачи','Показатель','До','После','Клики','Показы','Средняя позиция','Проект изменился. Загрузите задачи заново.','Подключите Google Search Console для этого проекта.','Изменение','п. п.'],
 uk:['Збережені завдання','Показник','До','Після','Кліки','Покази','Середня позиція','Проєкт змінився. Завантажте завдання знову.','Підключіть Google Search Console для цього проєкту.','Зміна','в. п.']
})[['ru','uk'].includes(lang)?lang:'en'];
const el=(tag,content)=>{const n=document.createElement(tag);if(content!==undefined)n.textContent=String(content);return n;};
const project=form.querySelector('[name=project_id]');
let cursor=null,busy=false,revision=0;
function reset(){
 ++revision;cursor=null;busy=false;more.hidden=true;more.disabled=false;
 out.setAttribute('aria-busy','false');
 out.replaceChildren(el('p',labels[7]));
}
form.addEventListener('change',reset);
async function request(fields,impact=false){
 const body=new FormData(form);
 for(const [key,value] of Object.entries(fields))body.set(key,String(value));
 const response=await fetch(impact?'/aivisiory/api/growth/impact':form.action,{
  method:'POST',credentials:'same-origin',body,headers:{Accept:'application/json'},redirect:'error'
 });
 const fallback=impact?t.reviewError:t.request;
 if(!response.ok&&response.status!==409)throw responseError(response,fallback);
 const json=await response.json();
 if(response.status===409)throw localizedError(json.error==='NEEDS_CONNECTION'?labels[8]:t.conflict);
 if(!response.ok||!(impact?['OBSERVED_COMPARISON','INSUFFICIENT_DATA']:['OK']).includes(json.status))throw responseError(response,fallback);
 return json;
}
function comparison(data){
 const table=el('table'),head=el('thead'),header=el('tr'),body=el('tbody');
 const periods=data.periods;
 const dates=key=>periods?' · '+periods[key+'_start']+' – '+periods[key+'_end']:'';
 for(const name of [labels[1],labels[2]+dates('before'),labels[3]+dates('after'),labels[9]]){
  const th=el('th',name);th.setAttribute('scope','col');header.append(th);
 }
 head.append(header);
 for(const [key,label] of [['clicks',labels[4]],['impressions',labels[5]],['ctr','CTR'],['average_position',labels[6]]]){
  const tr=el('tr'),th=el('th',label);th.setAttribute('scope','row');tr.append(th);
  for(const side of [data.before,data.after]){
   const v=side?.[key],rate=key==='ctr';
   tr.append(el('td',Number.isFinite(v)?(rate?v*100:v).toLocaleString(lang,{maximumFractionDigits:2})+(rate?'%':''):'—'));
  }
  const delta=data.delta?.[key==='ctr'?'ctr_percentage_points':key];
  tr.append(el('td',Number.isFinite(delta)?delta.toLocaleString(lang,{maximumFractionDigits:4,signDisplay:'exceptZero'})+(key==='ctr'?' '+labels[10]:''):'—'));
  body.append(tr);
 }
 table.append(el('caption',t.comparison),head,body);
 return table;
}
function row(item,token){
 const r=el('tr');
 for(const value of [item.url,(Object.hasOwn(t.types,item.kind)?t.types[item.kind]:t.unknown),t.states[item.status],item.updated_at])r.append(el('td',value));
 const cell=el('td'),select=el('select');
 for(const status of transitions[item.status]||[]){const opt=el('option',t.states[status]);opt.value=status;select.append(opt);}
 const btn=el('button',t.change);btn.type='button';
 select.setAttribute('aria-label',t.columns[2]+' · '+item.url);
 btn.setAttribute('aria-label',t.change+' · '+item.url);
 btn.addEventListener('click',async()=>{
  if(token!==revision||btn.disabled)return;
  const next=select.value,hadFocus=document.activeElement===btn||document.activeElement===select;
  btn.disabled=true;select.disabled=true;
  try{
   const data=await request({operation:'status',action_id:item.id,expected:item.status,next});
   if(token!==revision)return;
   if(!data.changed)throw localizedError(t.conflict);
   item.status=next;item.updated_at=data.updated_at||'—';
   const replacement=row(item,token);r.replaceWith(replacement);
   if(hadFocus&&[btn,select,document.body].includes(document.activeElement))replacement.querySelector('select').focus();
  }catch(e){
   if(token!==revision)return;
   const error=el('p',displayError(e,t.request));error.setAttribute('role','alert');out.prepend(error);
   btn.disabled=false;
   if(hadFocus&&document.activeElement===document.body)btn.focus();
  }finally{btn.disabled=false;select.disabled=false;}
 });
 cell.append(select,btn);r.append(cell);
 const impact=el('td');r.append(impact);
 if(item.status!=='IMPLEMENTED'){impact.textContent='—';return r;}
 const review=el('button',t.review);review.type='button';
 review.setAttribute('aria-label',t.review+' · '+item.url);
 review.addEventListener('click',async()=>{
  if(token!==revision||review.disabled)return;
  const date=prompt(t.datePrompt);
  if(date===null)return;
  const parsed=new Date(date+'T00:00:00Z');
  if(!/^\d{4}-\d{2}-\d{2}$/.test(date)||!Number.isFinite(parsed.getTime())||parsed.toISOString().slice(0,10)!==date){
   const error=el('p',t.dateInvalid);error.setAttribute('role','alert');impact.replaceChildren(review,error);review.focus();return;
  }
  const hadFocus=document.activeElement===review;review.disabled=true;
  try{
   const data=await request({action_id:item.id,after_start:date,days:14},true);
   if(token!==revision)return;
   impact.replaceChildren(review,data.status==='INSUFFICIENT_DATA'?el('p',t.insufficient):comparison(data));
  }catch(e){impact.replaceChildren(review,el('p',displayError(e,t.reviewError)));}
  finally{review.disabled=false;if(token===revision&&hadFocus&&document.activeElement===document.body)review.focus();}
 });
 impact.append(review);return r;
}
async function load(append){
 if(busy||append&&!cursor)return;
 const token=append?revision:++revision;
 busy=true;more.disabled=true;out.setAttribute('aria-busy','true');
 if(!append){cursor=null;more.hidden=true;out.replaceChildren(el('p',t.loading));}
 try{
  const data=await request({operation:'list',before_id:append?cursor:0});
  if(token!==revision)return;
  let tbody=out.querySelector('tbody');
  if(!append){
   const table=el('table'),head=el('thead'),hrow=el('tr');
   for(const name of t.columns){const heading=el('th',name);heading.setAttribute('scope','col');hrow.append(heading);}
   head.append(hrow);tbody=el('tbody');table.append(el('caption',labels[0]),head,tbody);
   const wrap=el('div');wrap.className='table-scroll';wrap.append(table);out.replaceChildren(wrap);
  }
  let first;
  for(const item of data.actions)if(statuses.includes(item.status)){
   const tr=row(item,token);first??=tr;tbody.append(tr);
  }
  if(!append&&!data.actions.length)out.replaceChildren(el('p',t.empty));
  cursor=data.next_before_id;more.hidden=!cursor;
  if(append&&first&&[document.body,more].includes(document.activeElement)){first.tabIndex=-1;first.focus();}
 }catch(e){
  if(token!==revision)return;
  const error=el('p',displayError(e,t.request));error.setAttribute('role','alert');
  if(append&&e.displayMessage!==t.session&&e.displayMessage!==t.denied)out.append(error);
  else{out.replaceChildren(error);more.hidden=true;cursor=null;}
 }finally{if(token===revision){busy=false;more.disabled=false;out.setAttribute('aria-busy','false');}}
}
form.addEventListener('submit',event=>{event.preventDefault();load(false);});
more.addEventListener('click',()=>load(true));
window.AIVisioryGrowthSave=async(actionKey,days,projectId)=>{
 if(!/^[a-f0-9]{20}$/.test(actionKey)||![7,28,90].includes(Number(days))||!/^\d+$/.test(projectId))throw localizedError(t.invalid);
 if(project.value!==projectId){project.value=projectId;reset();}
 if(project.value!==projectId)throw localizedError(t.invalid);
 const token=revision;
 const data=await request({operation:'save',action_key:actionKey,days,project_id:projectId});
 if(token===revision&&project.value===projectId){reset();await load(false);}
 return data.action;
};
})();
