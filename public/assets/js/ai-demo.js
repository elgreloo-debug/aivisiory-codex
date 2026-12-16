'use strict';
(()=>{
 const form=document.getElementById('ai-demo-form');if(!form)return;
 const $=id=>document.getElementById(id);
 const messages={
  ru:{heading:'Подготовка AI-анализа',description:'Проверьте подготовку запроса без вызова внешнего AI и без списания средств. Не вводите конфиденциальные данные.',language:'Язык ответа',service:'Сервис',observation:'Наблюдение (до 1500 байт)',objective:'Цель (до 250 байт)',submit:'Подготовить без оплаты',result:'Результат подготовки',details:'Технический результат',disclaimer:'DEMO: не является AI-анализом, не подтверждает внешние SEO-метрики и не создаёт финансовые операции.',idle:'Данные не отправлены AI-провайдеру.',pending:'Проверка и подготовка...',failed:'Подготовка не удалась. Проверьте поля и повторите.',status:'Статус',service_id:'Сервис',source:'Источник данных',called:'Вызов AI',charged:'Списание',no:'Нет',yes:'Да',sourceValue:'Ввод пользователя',objectiveValue:'Улучшить качество страницы'},
  en:{heading:'AI analysis preparation',description:'Preview request preparation without calling external AI or charging your wallet. Do not enter confidential data.',language:'Response language',service:'Service',observation:'Observation (up to 1500 bytes)',objective:'Objective (up to 250 bytes)',submit:'Prepare for free',result:'Preparation result',details:'Technical result',disclaimer:'DEMO: not an AI analysis, does not verify external SEO metrics and does not create financial transactions.',idle:'No data sent to an AI provider.',pending:'Validating and preparing...',failed:'Could not prepare the request. Check the fields and try again.',status:'Status',service_id:'Service',source:'Data source',called:'AI called',charged:'Charged',no:'No',yes:'Yes',sourceValue:'User input',objectiveValue:'Improve page quality'},
  uk:{heading:'Підготовка AI-аналізу',description:'Перевірте підготовку запиту без виклику зовнішнього AI та без списання коштів. Не вводьте конфіденційні дані.',language:'Мова відповіді',service:'Сервіс',observation:'Спостереження (до 1500 байтів)',objective:'Мета (до 250 байтів)',submit:'Підготувати без оплати',result:'Результат підготовки',details:'Технічний результат',disclaimer:'DEMO: не є AI-аналізом, не підтверджує зовнішні SEO-метрики та не створює фінансових операцій.',idle:'Дані не надіслано AI-провайдеру.',pending:'Перевірка та підготовка...',failed:'Не вдалося підготувати запит. Перевірте поля та спробуйте ще раз.',status:'Статус',service_id:'Сервіс',source:'Джерело даних',called:'Виклик AI',charged:'Списання',no:'Ні',yes:'Так',sourceValue:'Введення користувача',objectiveValue:'Покращити якість сторінки'}
 };
 const labels={
  en:['Dashboard','AI Demo','Offline demo','Example: The page does not describe the service clearly.','Prepared offline','Enter text within the byte limit.','AI Page Analysis','Content','Keyword Recommendations','Content Gap','Search Intent','GEO Readiness','AI Mentions','CTR Opportunities','Action Plan'],
  ru:['Личный кабинет','Демо ИИ','Локальная демонстрация','Например, на странице нет понятного описания услуги.','Подготовлено локально','Введите текст в пределах указанного числа байтов.','ИИ-анализ страницы','Контент','Рекомендации ключевых слов','Пробелы в контенте','Цель поиска','Готовность к GEO','Упоминания в ИИ','Возможности роста CTR','План действий'],
  uk:['Особистий кабінет','Демо ШІ','Локальна демонстрація','Наприклад, на сторінці немає зрозумілого опису послуги.','Підготовлено локально','Введіть текст у межах зазначеної кількості байтів.','ШІ-аналіз сторінки','Контент','Рекомендації ключових слів','Прогалини в контенті','Мета пошуку','Готовність до GEO','Згадки в ШІ','Можливості зростання CTR','План дій']
 };
 const language=$('language'), objective=$('objective'), observation=$('observation');
 const requested=new URLSearchParams(location.search).get('lang');
 if(['en','ru','uk','ua'].includes(requested))language.value=requested==='ua'?'uk':requested;
 let last=null, dirty=false, state='idle';
 objective.addEventListener('input',()=>{dirty=true;});
 function validate(field){
  const value=field.value.replace(/\r?\n/g,'\r\n');
  const valid=value.trim()!=='' && new TextEncoder().encode(value).length<=field.maxLength;
  field.setCustomValidity(valid?'':labels[language.value][5]);
 }
 for(const field of [objective,observation])field.addEventListener('input',()=>field.setCustomValidity(''));
 function locale(){return messages[$('language').value]||messages.ru;}
 function translate(){const t=locale();const lang=language.value;
  document.documentElement.lang=lang;
  const [dashboard,demo,mode,example,,, ...services]=labels[lang];
  document.title='AIVisiory — '+demo;
  $('demo-dashboard').textContent=dashboard;
  $('demo-nav').textContent=demo;
  $('demo-nav').href='/aivisiory/ai-demo?lang='+lang;
  for(const a of document.querySelectorAll('header a[href^="/aivisiory/dashboard"]'))a.href='/aivisiory/dashboard?lang='+lang;
  $('demo-mode').textContent=mode;
  observation.placeholder=example;
  if(!dirty)objective.value=t.objectiveValue;
  Array.from($('service_id').options).forEach((option,i)=>{option.textContent=services[i];});
  for(const [id,key] of Object.entries({'heading':'heading','description':'description','language-label':'language','service-label':'service','observation-label':'observation','objective-label':'objective','submit-demo':'submit','result-heading':'result','details-label':'details','disclaimer':'disclaimer'}))$(id).textContent=t[key];if(!last)$('result-notice').textContent=t[state];}
 function render(result){last=result;const t=locale();$('demo-output').textContent=JSON.stringify(result,null,2);$('result-notice').textContent=t.idle;const summary=$('demo-summary');summary.replaceChildren();const rows=[[t.status,labels[language.value][4]],[t.service_id,Array.from($('service_id').options).find(o=>o.value===result.service_id)?.textContent],[t.source,t.sourceValue],[t.called,result.provider_called?t.yes:t.no],[t.charged,result.wallet_mutated?t.yes:t.no]];for(const [key,value] of rows){const dt=document.createElement('dt');dt.textContent=key;const dd=document.createElement('dd');dd.textContent=String(value??'—');summary.append(dt,dd);}}
 $('language').addEventListener('change',()=>{translate();if(last)render(last);});translate();
 form.addEventListener('submit',async event=>{
  event.preventDefault();
  const button=$('submit-demo');
  if(button.disabled)return;
  last=null;
  $('demo-summary').replaceChildren();
  $('demo-output').textContent='';
  state='idle';
  $('result-notice').textContent=locale().idle;
  validate(observation);
  validate(objective);
  if(!form.reportValidity())return;
  button.disabled=true;
  state='pending';
  $('result-notice').textContent=locale().pending;
  try{
   const response=await fetch(form.action,{method:'POST',body:new FormData(form),credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json'}});
   const result=await response.json();
   if(!response.ok||result.status!=='OFFLINE_DEMO'||result.provider_called!==false||result.wallet_mutated!==false)throw Error('INVALID_DEMO_RESPONSE');
   state='idle';
   render(result);
  }catch(_){
   state='failed';
   $('result-notice').textContent=locale().failed;
  }finally{button.disabled=false;}
 });
})();
