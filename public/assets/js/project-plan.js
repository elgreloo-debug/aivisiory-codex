'use strict';
(()=>{
const filters=document.querySelector('#plan-filters');
if(matchMedia('(max-width:560px)').matches&&!filters.querySelector('input[type=search]').value)filters.open=false;
const feedback=document.querySelector('#feedback');
const dirty=new Set();
const impactText=(ru,uk,en)=>({ru,uk}[document.documentElement.lang]||en);
const form=filters.querySelector('form');
const status=document.querySelector('#plan-status');
let result=document.getElementById('plan-results');
if(location.hash==='#saved'){
 feedback.textContent=feedback.dataset.ok;
 history.replaceState(null,'',location.pathname+location.search);
}
function initCards(root){
for(const title of root.querySelectorAll('[data-finding]')){
 const card=title.closest('article');
 const proof=card.querySelector('[data-proof]');
 const verify=card.querySelector('[data-verify]');
 const step=window.AIVisioryCheckText.localStep({
  finding_id:title.dataset.finding,action:title.textContent,
  evidence:proof.textContent,verification:verify.textContent
 });
 title.textContent=step.action;
 proof.textContent=step.evidence;
 verify.textContent=step.verification;
}
for(const form of root.querySelectorAll('article form')){
 form.addEventListener('input',()=>{
  const deadline=form.elements.due_on,choice=form.elements.status.selectedOptions[0];
  if(deadline.validity.badInput||deadline.value!==deadline.defaultValue||!choice?.defaultSelected)dirty.add(form);
  else dirty.delete(form);
 });
 form.addEventListener('submit',async event=>{
  event.preventDefault();
  const button=form.querySelector('button'),error=form.querySelector('[role=alert]');
  if(button.disabled)return;
  const body=new URLSearchParams(new FormData(form));
  error.textContent='';
  dirty.add(form);
  for(const control of form.elements)control.disabled=true;
  try{
   const response=await fetch(form.action,{method:'POST',body,credentials:'same-origin',mode:'same-origin',redirect:'error'});
   if(!response.ok|| (await response.json()).status!=='OK'){
    error.textContent=response.status===409?feedback.dataset.conflict:feedback.dataset.error;
    return;
   }
   dirty.delete(form);
   if(dirty.size){
    error.textContent=feedback.dataset.ok;
    return;
   }
   const url=new URL(location.href);
   // A regular GET can restore up to five blocks. For longer sessions reopen the edited page.
   if(result.querySelectorAll('article').length>5*Number(result.dataset.size)){
    url.searchParams.set('page',form.closest('article').dataset.page);
    url.searchParams.delete('blocks');
   }
   url.hash='saved';
   history.replaceState(null,'',url);
   location.reload();
  }catch{
   error.textContent=feedback.dataset.error;
  }finally{
   if(dirty.has(form))for(const control of form.elements)control.disabled=false;
  }
 });
}
for(const node of root.querySelectorAll('[data-impact]')){
 node.textContent=window.AIVisioryCheckText.describe(node.dataset.impact).impact;
 node.hidden=!node.textContent;
}
for(const node of root.querySelectorAll('[data-check-name]')){
 const id=node.dataset.checkName;
 const name=window.AIVisioryCheckText.describe(id).name;
 if(name!==id)node.textContent=name+' ('+id+')';
}
for(const node of root.querySelectorAll('[data-observation]')){
 node.textContent=window.AIVisioryCheckText.localCheck({id:node.dataset.observation,evidence:node.textContent},{}).evidence;
}

// The edit itself may have happened anywhere between the two observations.
// Exclude both boundary dates and the entire uncertain interval.
for(const panel of root.querySelectorAll('details.impact')){
 panel.addEventListener('toggle',()=>{
  if(!panel.open||panel.querySelector('fieldset'))return;
  const tr=impactText;
  function node(parent,tag,text=''){
   const el=document.createElement(tag);el.textContent=text;parent.append(el);return el;
  }
  const day=86400000;
  const shift=(date,n)=>new Date(Date.parse(date.slice(0,10)+'T00:00:00Z')+day*n).toISOString().slice(0,10);
  const start=panel.dataset.before,end=panel.dataset.after;
  const complete=shift(end,7)<new Date().toISOString().slice(0,10);
  const ranges=[shift(start,-7)+' — '+shift(start,-1),shift(end,1)+' — '+shift(end,7)];
  node(panel,'p',tr('По 7 дней до обнаружения и после подтверждения, UTC. Время самого исправления неизвестно.','По 7 днів до виявлення й після підтвердження, UTC. Час зміни невідомий.','Seven days before detection and after verification, UTC. The edit time is unknown.'));
  const grid=node(panel,'fieldset');
  node(grid,'legend',tr('Ручное сравнение','Ручне порівняння','Manual comparison'));
  if(!complete){
   node(grid,'p',tr('Дождитесь окончания периода по ','Дочекайтеся кінця періоду до ','Wait for the period ending ')+ranges[1]);
   return;
  }
  const metrics=[
   [tr('Переходы из поиска','Кліки з пошуку','Search clicks')+' · GSC',0,1],
   [tr('Средняя позиция','Середня позиція','Average position')+' · GSC',1,'any'],
   [tr('Сеансы','Сеанси','Sessions')+' · GA4',0,1],
   [tr('Конверсии','Конверсії','Conversions')+' · GA4',0,'any'],
   [tr('Доля ответов со ссылкой, %','Частка відповідей із посиланням, %','Share of answers citing this URL, %')+' · GEO',0,'any',100]
  ];
  const fields=metrics.map(([name,min,step,max])=>{
   const row=node(grid,'div');row.className='impact-row';
   node(row,'b',name);
   const inputs=ranges.map(range=>{
    const label=node(row,'label',range);
    const input=node(label,'input');input.type='number';input.min=min;input.step=step;
    input.setAttribute('aria-label',name+' '+range);
    if(max!==undefined)input.max=max;
    return input;
   });
   return {inputs,out:node(row,'span')};
  });
  const calculate=node(grid,'button',tr('Сравнить показатели','Порівняти показники','Compare metrics'));
  calculate.type='button';
  const status=node(grid,'p');status.setAttribute('role','status');
  const clear=()=>{status.textContent='';for(const f of fields)f.out.textContent='';};
  grid.addEventListener('input',clear);
  calculate.addEventListener('click',()=>{
   clear();
   const invalid=grid.querySelector('input:invalid');
   if(invalid){invalid.reportValidity();return;}
   let count=0;
   fields.forEach(({inputs,out},i)=>{
    if(inputs.some(x=>x.value==='')){
     out.textContent=tr('Нет пары значений','Немає пари значень','Missing pair');return;
    }
    const [a,b]=inputs.map(x=>x.valueAsNumber);
    if(Math.max(a,b)>Number.MAX_SAFE_INTEGER){out.textContent=tr('Слишком большое число','Завелике число','Value too large');return;}
    const change=i===1?a-b:b-a;
    const unit=i===4?tr(' п. п.',' в. п.',' pp'):'';
    const direction=change===0?tr('Без изменений','Без змін','Unchanged'):
     change>0?tr('Рост','Зростання','Increase'):tr('Снижение','Зниження','Decrease');
    out.textContent=a+' → '+b+' · '+direction+(change?' '+Number(Math.abs(change).toPrecision(12))+unit:'');
    count++;
   });
   status.textContent=tr('Сравнено','Порівняно','Compared')+' '+count+' / '+fields.length+
    tr('. Причинная связь с исправлением не установлена.','. Причинний зв’язок із виправленням не встановлено.','. This does not establish causality.');
  });
 });
}
}

initCards(result);
if(!window.fetch||!window.AbortController||!window.DOMParser)return;
const fields=['search','sort','filter'];
const control=name=>form.elements.namedItem(name);
const guide=document.querySelector('.plan-guide');
const tips=JSON.parse(guide.dataset.guide);
const keysMatch=()=>fields.every(key=>control(key).value===result.dataset[key]);
const size=Number(result.dataset.size);
let generation=0,request,timer;

function activateMore(){
 const link=result.querySelector('footer .grid-more');
 const next=result.querySelector('footer a[rel=next]');
 if(!next)return;
 const button=document.createElement('button');
 button.type='button';
 button.className='grid-more';
 button.setAttribute('aria-controls',result.id);
 if(link){
  button.append(...link.childNodes);
  link.replaceWith(button);
 }else{
  const icon=document.createElement('span');
  icon.setAttribute('aria-hidden','true');
  icon.textContent='↓';
  button.append(icon,' '+impactText('Показать ещё','Показати ще','Show more'));
  next.after(button);
 }
}
activateMore();
form.dataset.live='1';

function updateContext(){
 const state=result.dataset;
 const url=new URL(form.action);
 url.search=new URLSearchParams(new FormData(form));
 const blocks=Math.ceil(result.querySelectorAll('article').length/size);
 const page=Number(state.page);
 const start=page+Math.max(0,blocks-5);
 if(start>1)url.searchParams.set('page',start);
 if(blocks>1)url.searchParams.set('blocks',Math.min(5,blocks));
 history.replaceState(history.state,'',url);
 for(const link of document.querySelectorAll('.locale-switch a[lang]')){
  url.searchParams.set('lang',link.lang);
  link.href=url.href;
 }
 for(const tab of document.querySelectorAll('a[data-tab]')){
  if(tab.dataset.tab===state.filter)tab.setAttribute('aria-current','page');
  else tab.removeAttribute('aria-current');
 }
 const focus=['pending','retry','fixed'].includes(state.filter)&&+state.total?state.filter:guide.dataset.next;
 guide.querySelector('p').textContent=tips[focus];
 guide.querySelector('[data-audit]').hidden=focus!=='audit';
 for(const link of guide.querySelectorAll('[data-focus]')){
  link.hidden=link.dataset.focus!==focus||(!state.search&&state.filter===focus);
 }
 for(const link of document.querySelectorAll('a[data-tab],.plan-guide [data-focus],.retry a')){
  const target=new URL(link.href);
  target.searchParams.set('sort',state.sort);
  link.href=target.href;
 }
}
function busy(value){
 result.setAttribute('aria-busy',String(value));
 const more=result.querySelector('button.grid-more');
 if(more)more.disabled=value;
}
function guardEdits(){
 if(!dirty.size)return false;
 for(const key of fields)control(key).value=result.dataset[key];
 status.textContent=impactText('Сохраните изменения в задачах перед обновлением списка.',
  'Збережіть зміни в завданнях перед оновленням списку.','Save your task changes before updating the list.');
 return true;
}
async function load(id,append){
 const url=new URL(form.action);
 url.search=new URLSearchParams(new FormData(form));
 url.searchParams.set('plan_fragment','1');
 const page=append?Number(result.dataset.page)+Math.ceil(result.querySelectorAll('article').length/size):1;
 url.searchParams.set('page',page);
 const controller=request=new AbortController();
 const timeout=setTimeout(()=>controller.abort(),20000);
 busy(true);
 status.textContent=impactText('Загрузка…','Завантаження…','Loading…');
 try{
  const response=await fetch(url,{credentials:'same-origin',mode:'same-origin',cache:'no-store',redirect:'error',signal:controller.signal});
  if(!response.ok||!/^text\/html\b/i.test(response.headers.get('content-type')||''))throw Error();
  const doc=new DOMParser().parseFromString(await response.text(),'text/html');
  if(id!==generation)return;
  const next=doc.body.firstElementChild;
  if(doc.body.childElementCount!==1||next?.id!==result.id||doc.querySelector('script,iframe,object,embed,base')||
     next.dataset.project!==result.dataset.project||next.dataset.lang!==result.dataset.lang||
     !fields.every(key=>next.dataset[key]===control(key).value)||!next.querySelector('footer')||!next.querySelector('h2'))throw Error();
  if(!append&&guardEdits())return;
  const cards=Array.from(next.querySelectorAll('article'));
  if(cards.length>size)throw Error();
  initCards(next);
  if(append){
   if(!keysMatch()||+next.dataset.page!==page||next.dataset.total!==result.dataset.total||
      !cards.length||cards.some(card=>document.getElementById(card.id))){
    if(!guardEdits())refresh();
    return;
   }
   const footer=result.querySelector('footer');
   const nav=next.querySelector('footer');
   const prev=footer.querySelector('[rel=prev]');
   const back=nav.querySelector('[rel=prev]');
   if(prev)back?.replaceWith(prev);
   else back?.remove();
   footer.replaceWith(...cards,nav);
   cards[0].tabIndex=-1;
   cards[0].focus({preventScroll:true});
  }else{
   result.replaceWith(next);
   result=next;
  }
  activateMore();
  updateContext();
  feedback.textContent='';
  const shown=result.querySelectorAll('article').length;
  status.textContent=impactText('Показано задач','Показано завдань','Tasks shown')+' · '+shown+' / '+result.dataset.total;
 }catch{
  if(id===generation)status.textContent=impactText('Не удалось обновить план. Повторите попытку.',
   'Не вдалося оновити план. Спробуйте ще раз.','Could not update the plan. Please try again.');
 }finally{
  clearTimeout(timeout);
  if(id===generation){busy(false);request=null;}
 }
}
function refresh(delay=0,append=false){
 const id=++generation;
 clearTimeout(timer);
 request?.abort();
 busy(false);
 if(!append&&guardEdits())return;
 if(delay)timer=setTimeout(()=>load(id,append),delay);
 else load(id,append);
}
control('search').addEventListener('input',event=>{
 if(!event.isComposing)refresh(300);
});
control('search').addEventListener('compositionend',()=>refresh(300));
form.addEventListener('change',event=>{if(event.target.matches('select'))refresh();});
form.addEventListener('submit',event=>{event.preventDefault();refresh();});
document.addEventListener('click',event=>{
 const button=event.target.closest('#plan-results button.grid-more');
 if(button&&!button.disabled)refresh(0,keysMatch());
});
})();
