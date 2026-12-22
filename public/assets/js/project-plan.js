'use strict';
const filters=document.querySelector('#plan-filters');
if(matchMedia('(max-width:560px)').matches&&!filters.querySelector('input[type=search]').value)filters.open=false;
const feedback=document.querySelector('#feedback');
for(const title of document.querySelectorAll('[data-finding]')){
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
if(location.hash==='#saved'){
 feedback.textContent=feedback.dataset.ok;
 history.replaceState(null,'',location.pathname+location.search);
}
const dirty=new Set();
for(const form of document.querySelectorAll('article form')){
 form.addEventListener('input',()=>dirty.add(form));
 form.addEventListener('submit',async event=>{
  event.preventDefault();
  const button=form.querySelector('button'),error=form.querySelector('[role=alert]');
  if(button.disabled)return;
  const body=new URLSearchParams(new FormData(form));
  error.textContent='';
  dirty.add(form);
  for(const control of form.elements)control.disabled=true;
  try{
   const response=await fetch(form.action,{method:'POST',body,credentials:'same-origin'});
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
for(const node of document.querySelectorAll('[data-impact]')){
 node.textContent=window.AIVisioryCheckText.describe(node.dataset.impact).impact;
 node.hidden=!node.textContent;
}
for(const node of document.querySelectorAll('[data-check-name]')){
 const id=node.dataset.checkName;
 const name=window.AIVisioryCheckText.describe(id).name;
 if(name!==id)node.textContent=name+' ('+id+')';
}
for(const node of document.querySelectorAll('[data-observation]')){
 node.textContent=window.AIVisioryCheckText.localCheck({id:node.dataset.observation,evidence:node.textContent},{}).evidence;
}

// The edit itself may have happened anywhere between the two observations.
// Exclude both boundary dates and the entire uncertain interval.
const impactText=(ru,uk,en)=>({ru,uk}[document.documentElement.lang]||en);
for(const panel of document.querySelectorAll('details.impact')){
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
