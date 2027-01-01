'use strict';
(()=>{
 const by=id=>document.getElementById(id),box=by('client-launch');
 if(!box)return;
 const c=JSON.parse(by('workspace-config').textContent),batch=globalThis.AIVClientBatch,insights=globalThis.AIVClientInsights;
 const html=by('analysis-html'),page=by('selected-url-id'),url=by('selected-url');
 if(!c.project||!html||!page||!batch||!insights)return;
 const lang=c.lang==='ua'?'uk':c.lang,t=(en,ru,uk)=>lang==='ru'?ru:lang==='uk'?uk:en;
 const add=(parent,tag,text='')=>{const n=document.createElement(tag);n.textContent=text;parent.append(n);return n;};
 const button=(p,label,fn)=>{const b=add(p,'button',label);b.type='button';b.onclick=fn;return b;};
 const link=(p,label,href)=>{const a=add(p,'a',label);a.href=href;return a;};
 const name=id=>c.service_catalog?.[id]?.['title_'+lang]||id;
 const panel=(parent,label)=>{const d=add(parent,'details');add(d,'summary',label);return d;};
 const status=p=>{const n=add(p,'p');n.setAttribute('role','status');return n;};
 const title=t('Run available checks','Запустить доступные проверки','Запустити доступні перевірки');
 add(box,'h3',title);
 add(box,'p',t('12 local modes · $0.00 · no external requests. Use the page copy above. Server and analytics data require separate checks.',
 '12 локальных режимов · $0,00 · без обращений к внешним API. Вставьте копию страницы. Данные сервера и аналитики проверяются отдельно.',
 '12 локальних режимів · $0,00 · без запитів до зовнішніх API. Вставте копію сторінки. Дані сервера й аналітики перевіряються окремо.'));
 const links=add(box,'p');
 link(links,t('Spending limit','Лимит расходов','Ліміт витрат'),'/aivisiory/dashboard/wallet?lang='+lang);
 links.append(' · ');link(links,t('Notifications','Уведомления','Сповіщення'),'/aivisiory/dashboard/notifications?lang='+lang);
 const extra=panel(box,t('Additional data for 35 services','Дополнительные данные для 35 сервисов','Додаткові дані для 35 сервісів'));
 add(extra,'p',t('Optional JSON, up to 4 MiB. Use the input format of each tool. Do not include credentials. A dataset is not a page measurement.',
 'JSON до 4 МиБ по форматам отдельных инструментов. Не вставляйте секреты. Отчёты по наборам данных отмечены отдельно.',
 'JSON до 4 МіБ у форматах окремих інструментів. Не вставляйте секрети. Звіти за наборами даних позначено окремо.'));
 add(extra,'p',t(
  'For up to seven extra reports add "derive_from_google":true beside inputs. Use daily GSC queries for this URL without segments and matching GA4 organic_search rows. For before/after add "fix_date":"YYYY-MM-DD" inside the period. Equal windows exclude the change day.',
  'Для расчёта до семи отчётов добавьте "derive_from_google":true рядом с inputs. Нужны запросы GSC по дням для этого URL без сегментов и строки GA4 organic_search за те же дни. Для сравнения добавьте "fix_date":"ГГГГ-ММ-ДД" внутри периода. Сравниваем равные интервалы без дня изменения.',
  'Для розрахунку до семи звітів додайте "derive_from_google":true поруч з inputs. Потрібні запити GSC за днями для цієї URL без сегментів і рядки GA4 organic_search за ті самі дні. Для порівняння додайте "fix_date":"РРРР-ММ-ДД" всередині періоду. Порівнюємо рівні проміжки без дня зміни.'));
 const example=add(extra,'pre');
 const bundle=add(add(extra,'label',t('Paste data','Вставьте данные','Вставте дані')),'textarea');
 bundle.id='client-bundle';bundle.maxLength=4194304;bundle.rows=6;bundle.spellcheck=false;
 // Native file captions use the browser locale, which may differ from the account language.
 function fileCaption(input){
  if(!input.parentElement)return;
  const holder=add(input.parentElement,'span');
  holder.className='client-file-picker';
  add(holder,'span',t('Choose file','Выбрать файл','Вибрати файл'));
  holder.append(input);
  input.setAttribute('aria-label',input.parentElement.parentElement.firstChild.textContent);
 }
 const lab=add(add(extra,'label',t('Import Lighthouse JSON for this page','Импорт Lighthouse JSON для этой страницы','Імпорт Lighthouse JSON для цієї сторінки')),'input');
 lab.type='file';lab.id='client-lighthouse';lab.accept='.json,application/json';lab.setAttribute('style','max-width:100%');
 fileCaption(lab);
 const labStatus=status(extra);
 let fileRevision=0;
 lab.addEventListener('change',async()=>{
  const file=lab.files?.[0],seq=++fileRevision,version=revision,prior=bundle.value;
  lab.value='';labStatus.textContent='';
  if(!file||busy)return;
  try{
   if(file.size>16777216)throw Error();
   const raw=await file.text();
   if(seq!==fileRevision||version!==revision||prior!==bundle.value||busy)return;
   const values=[];let scoped=false;
   bundle.value=batch.lighthouseBundle(raw,prior,{url:url.textContent,project:Number(c.project)},(score,metrics,complete)=>{
    scoped=complete;
    values.push('Lighthouse '+score+'/100');
    for(const [key,value] of Object.entries(metrics)){
     const cls=key==='CLS';
     const label=key==='response_ms'?t('Server response','Ответ сервера','Відповідь сервера'):key;
     values.push(label+' '+value.toLocaleString(lang,{maximumFractionDigits:cls?3:0})+(cls?'':t(' ms',' мс',' мс')));
    }
   });
   bundle.dispatchEvent(new Event('input'));
   labStatus.textContent=values.join(' · ')+' — '+(scoped?t('Lab metrics will be saved for this URL and device.','Лабораторные показатели сохранятся для этого адреса и устройства.','Лабораторні показники збережуться для цієї адреси й пристрою.'):t('Only the lab score will be saved. Review the estimate before starting.',
    'Сохранится только лабораторная оценка. Проверьте стоимость до запуска.',
    'Збережеться лише лабораторна оцінка. Перевірте вартість перед запуском.'));
  }catch{
   if(seq===fileRevision&&version===revision)labStatus.textContent=t(
    'Check the JSON, URL, date and 16 MiB limit. Existing PageSpeed data is protected.',
    'Проверьте JSON, адрес, дату и размер до 16 МиБ. Существующие данные PageSpeed не заменяются.',
    'Перевірте JSON, адресу, дату й розмір до 16 МіБ. Наявні дані PageSpeed не замінюються.');
  }
 });
 const backlinks=add(add(extra,'label',t('DataForSEO backlinks JSON · file date','Обратные ссылки DataForSEO JSON · дата файла','Зворотні посилання DataForSEO JSON · дата файлу')),'input');
 backlinks.type='file';backlinks.id='client-backlinks';backlinks.accept=lab.accept;backlinks.setAttribute('style','max-width:100%');
 const linkStatus=status(extra);
 fileCaption(backlinks);
 backlinks.addEventListener('change',async()=>{
  const file=backlinks.files?.[0],seq=++fileRevision,version=revision,prior=bundle.value;
  backlinks.value='';linkStatus.textContent='';
  if(!file||busy)return;
  try{
   if(file.size>16777216)throw Error();
   const raw=await file.text();
   if(seq!==fileRevision||version!==revision||prior!==bundle.value||busy)return;
   const next=batch.backlinkBundle(raw,prior,{url:url.textContent,project:Number(c.project)},file.lastModified);
   if(next===null){
    linkStatus.textContent=t('No rows in this index sample. No check added.','В выборке индекса нет строк. Проверка не добавлена.','У вибірці індексу немає рядків. Перевірку не додано.');
    return;
   }
   bundle.value=next;bundle.dispatchEvent(new Event('input'));
   linkStatus.textContent=t('Links added. Review the estimate.','Ссылки добавлены. Проверьте стоимость.','Посилання додано. Перевірте вартість.');
  }catch{
   if(seq===fileRevision&&version===revision)linkStatus.textContent=t('Check exact URL, JSON and duplicates.','Проверьте точный URL, JSON и дубли.','Перевірте точну URL, JSON і дублікати.');
  }
 });
 const responses=add(add(extra,'label',t('HTTP responses for links on this page (JSON)',
  'HTTP-ответы для ссылок на странице (JSON)','HTTP-відповіді для посилань на сторінці (JSON)')),'input');
 responses.type='file';responses.id='client-link-responses';responses.accept=lab.accept;
 fileCaption(responses);
 const responseStatus=status(extra);
 responses.addEventListener('change',async()=>{
  const file=responses.files?.[0],seq=++fileRevision,version=revision,prior=bundle.value;
  responses.value='';responseStatus.textContent='';
  if(!file||busy)return;
  try{
   if(file.size>1048576)throw Error();
   const raw=await file.text();
   if(seq!==fileRevision||version!==revision||prior!==bundle.value||busy)return;
   const next=batch.linkResponseBundle(raw,prior,{url:url.textContent,project:Number(c.project)});
   const count=JSON.parse(next).inputs.broken_links.link_responses.length;
   bundle.value=next;bundle.dispatchEvent(new Event('input'));
   responseStatus.textContent=t('HTTP responses to match with the HTML','HTTP-ответы для сверки с HTML','HTTP-відповіді для звірки з HTML')+' · '+count;
  }catch{
   if(seq===fileRevision&&version===revision)responseStatus.textContent=t('Check page URL, dates, duplicate links and the 200-row limit.',
    'Проверьте URL страницы, даты, дубли ссылок и лимит в 200 строк.','Перевірте URL сторінки, дати, дублікати посилань і ліміт у 200 рядків.');
  }
 });
 const estimate=status(box),availability=panel(extra,t('Missing inputs','Каких данных не хватает','Яких даних бракує'));
 const gaps=add(availability,'ul');
 const actions=add(box,'div'),start=button(actions,title,()=>launch(false));
 const retry=button(actions,t('Retry unfinished','Повторить незавершённые','Повторити незавершені'),()=>launch(true));retry.hidden=true;
 const stop=button(actions,t('Stop after current check','Остановить после текущей проверки','Зупинити після поточної перевірки'),()=>{paused=true;stop.disabled=true;});stop.hidden=true;
 const progress=add(box,'progress');progress.max=100;progress.value=0;progress.setAttribute('aria-label',title);
 const note=status(box),list=panel(box,t('Check results','Результаты проверок','Результати перевірок')),details=add(list,'ol'),output=add(box,'div');
 list.id='client-result-list';
 note.id='client-run-status';
 const labels={done:t('Report saved','Отчёт сохранён','Звіт збережено'),running:t('Running','Выполняется','Виконується'),waiting:t('Waiting','Ожидает','Очікує'),failed:t('Failed','Ошибка','Помилка')};
 let active=null,previous=[],busy=false,paused=false,revision=0;
 const payload=()=>({project:c.project,url_id:Number(page.value),url:url.textContent,html:html.value,
   bundle:bundle.value.trim(),catalog:c.service_catalog||{}});
 function estimatePlan(){
  const input=payload();
  example.textContent=JSON.stringify({project_id:c.project,url:input.url,inputs:{history:{}}},null,2);
  gaps.replaceChildren();
  try{
   const plan=batch.plan(input.bundle||JSON.stringify({project_id:c.project,url:input.url,inputs:{}}),input,input.catalog);
   const counts=plan.rows.reduce((a,r)=>{a.add(c.service_catalog?.[r.service]?.parent_id||r.service);return a;},new Set());
   estimate.textContent=t('Next batch · Services','Следующий запуск · Сервисы','Наступний запуск · Сервіси')+' '+counts.size+'/35 · '+t('Reports','Отчёты','Звіти')+' '+plan.rows.length+' · '+t('Free','Бесплатно','Безплатно');
   if(plan.derived?.length)estimate.textContent+=' · '+t('From Google data','Из данных Google','З даних Google')+' — '+plan.derived.map(name).join(', ');
   const total=batch.preview(plan.rows,c.batch_prices);
   estimate.textContent+=' · '+(total===null?t('Paid estimate unavailable','Платный тариф не подтверждён','Платний тариф не підтверджено'):
    t('Separate paid estimate','Отдельная оценка платного запуска','Окрема оцінка платного запуску')+' USD '+(total/100).toFixed(2));
   for(const id of plan.missing){
    const li=add(gaps,'li',name(id)+' · ');
    if(['gsc','gsc_queries','ga4'].includes(id)&&by('google-page')){
     link(li,t('Connect Google','Подключить Google','Підключити Google'),by('google-page').href);
     li.append(' · ');
    }
    if(id==='pagespeed'){
     link(li,t('Connect PageSpeed','Подключить PageSpeed','Підключити PageSpeed'),'#pagespeed-connect');
     li.append(' · ');
    }
    link(li,t('Input format','Формат данных','Формат даних'),'/aivisiory/analysis-workspace?'+new URLSearchParams({project_id:c.project,lang,focus_service:id,url_id:page.value})+'#service-workbench').target='_blank';
   }
   return true;
  }catch{
   estimate.textContent=t('Check the JSON, project, exact page URL and input size.','Проверьте JSON, проект, точный URL страницы и объём данных.','Перевірте JSON, проєкт, точну URL-адресу сторінки й обсяг даних.');
   return false;
  }
 }
 const refresh=()=>{
  start.disabled=!estimatePlan()||busy||needsEdit||!Number(page.value)||!html.value.trim();
  retry.disabled=busy;stop.hidden=!busy;
 };
 function resultMenu(){
  const rail=document.querySelector?.('nav.client-rail');
  if(!rail)return;
  const rows=Array.from(details.querySelectorAll('li[data-findings]'));
  const tasks=Array.from(output.querySelectorAll('#client-brief > details'));
  const host=add(rail,'div');host.id='current-results';
  const group=(label,count,expanded)=>{
   const section=panel(host,label+' · '+count);
   section.className='v-nav-group';section.open=expanded;return section;
  };
  if(tasks.length){
   const issues=group(t('Issues on this page','Ошибки страницы','Помилки сторінки'),tasks.length,true);
   for(const task of tasks){
    const label=task.querySelector('summary').textContent.split(' · ').slice(2).join(' · ');
    taskLink(issues,label||task.querySelector('summary').textContent,task);
   }
  }
  const reports=group(t('Saved reports','Отчёты проверки','Звіти перевірки'),rows.length,!tasks.length);
  for(const row of rows){
   const a=link(reports,name(row.dataset.service),row.querySelector('a').href);
   if(Number(row.dataset.findings)>=0)add(a,'span',row.dataset.findings);
  }
  const pivot=rail.querySelector('.cr-brand + a');
  if(pivot)pivot.after(host);
 }
 function reset(switched){
  if(!switched&&active?.rows.some(row=>row.state==='done'))previous=active.rows;
  labStatus.textContent='';linkStatus.textContent='';responseStatus.textContent='';
  by('current-results')?.remove();
  revision++;active=null;output.replaceChildren();details.replaceChildren();note.textContent='';progress.value=0;retry.hidden=true;
  if(switched){previous=[];bundle.value='';needsEdit=Boolean(html.value)&&page.dataset?.restoredDraft!=='1';if(needsEdit)note.textContent=t('Page changed. Update the HTML.','Страница изменилась. Обновите HTML.','Сторінка змінилась. Оновіть HTML.');}else needsEdit=false;
  refresh();
 }
 const pageKey=()=>JSON.stringify([page.value,url.textContent]);
 let last=pageKey(),needsEdit=false;
 page.addEventListener('change',()=>{if(last!==pageKey()){last=pageKey();reset(true);}});
 html.addEventListener('input',()=>{publicCopies.delete(pageKey());reset(false);});
 bundle.addEventListener('input',()=>{const stale=needsEdit;reset(false);needsEdit=stale;refresh();});
 function paint(rows){
  details.replaceChildren();
  let done=0,failed=0;
  // Sort the presentation only. Batch execution and retries keep their original order.
  function findings(row){
   if(row.state!=='done')return -2;
   const m=row.saved.result?.metrics||{};
   const count=m.issues??m.findings_count??m.alerts;
   return Number.isInteger(count)&&count>=0?count:-1;
  }
  for(const row of [...rows].sort((a,b)=>findings(b)-findings(a))){
   const li=add(details,'li',row.state==='done'?'':name(row.service)+' · ');
   if(row.state==='done'){
    done++;
    li.setAttribute('data-findings',String(findings(row)));
    li.setAttribute('data-service',row.service);
    if(findings(row)>=0)li.append(t('Findings','Замечания','Зауваження')+' '+findings(row)+' · ');
    if(row.page===false)li.append(t('Dataset','Набор данных','Набір даних')+' · ');
    link(li,name(row.service)+' · '+labels.done+' #'+row.saved.id,'/aivisiory/analysis-workspace?'+new URLSearchParams({project_id:c.project,lang,service_report_id:row.saved.id})+'#service-content');
   }else{
    if(row.state==='failed')failed++;
    li.append(labels[row.state]+(row.error?' · HTTP '+row.error:''));
   }
  }
  progress.value=Math.round(100*(done+failed)/rows.length);
  note.textContent=progress.value+'% · '+t('Saved','Сохранено','Збережено')+' '+done+'/'+rows.length+' · '+t('Errors','Ошибок','Помилок')+' '+failed;
 }
 // Keep ownership of untouched public copies only in this tab, scoped like the draft cache.
 const liveBatch=by('check-with-batch');
 const publicCopies=new Map();
 if(liveBatch){
  liveBatch.canRefresh=()=>!busy&&!bundle.value.trim()&&(!html.value.trim()||publicCopies.get(pageKey())===html.value);
  liveBatch.runCopy=async (markup,report)=>{
   if(!liveBatch.canRefresh()||typeof markup!=='string'||!markup.trim())return false;
   html.value=markup;
   html.dispatchEvent(new Event('input',{bubbles:true}));
   publicCopies.set(pageKey(),html.value);
   by('advanced-copy').open=true;
   box.scrollIntoView({block:'start'});
   await launch(false,batch.headingReading(report,url.textContent));
   return true;
  };
  liveBatch.disabled=!Number(page.value);
 }
 if(liveBatch){
  const file=add(add(box,'label',t('Or load a saved HTML file','Или загрузите сохранённую страницу HTML','Або завантажте збережену сторінку HTML')),'input');
  actions.before(file.parentElement);
  fileCaption(file);
  file.type='file';file.accept='.html,.htm,text/html';file.id='client-html-copy';
  file.addEventListener('change',async()=>{
   const copy=file.files[0],rev=revision;
   file.value='';
   if(!copy||busy)return;
   try{
    if(!Number(page.value)||copy.size>1048576||html.value.trim()||bundle.value.trim())throw Error();
    const text=new TextDecoder('utf-8',{fatal:true}).decode(await copy.arrayBuffer());
    if(revision!==rev||busy)return;
    if(!/<[a-z][^>]*>/i.test(text)||new TextEncoder().encode(JSON.stringify({html:text})).length>1048576)throw Error();
    html.value=text;html.dispatchEvent(new Event('input',{bubbles:true}));
    note.textContent=t('Confirm this file belongs to ','Проверьте, что файл относится к странице ','Перевірте, що файл належить сторінці ')+url.textContent;
   }catch{note.textContent=t('Choose a page and clear drafts. Use UTF-8 HTML up to 1 MiB.','Выберите страницу и очистите черновики. Нужен HTML в UTF-8 до 1 МиБ.','Виберіть сторінку й очистьте чернетки. Потрібен HTML у UTF-8 до 1 МіБ.');}
  });
 }
 const controllers=new Map();
 async function send(scope,service,row){
  const pending=globalThis.AIVPendingRequests;
  if(!controllers.has(service))controllers.set(service,pending.forWorkspace(c,'batch-'+service));
  const controller=controllers.get(service);
  const body={project_id:scope.project,url_id:scope.url_id,report_kind:'service',service,lang:c.lang,data:row.data??{html:scope.html}};
  const key=await controller.keyFor(JSON.stringify(body));
  if(active?.scope!==scope){controller.rejected(key,0);throw Error();}
  const res=await fetch('/aivisiory/api/local-reports',{method:'POST',credentials:'same-origin',redirect:'error',
   headers:{'Content-Type':'application/json'},body:JSON.stringify({...body,request_key:key,csrf:c.csrf}),signal:AbortSignal.timeout(65000)});
  if(!res.ok){
   controller.rejected(key,res.status);
   throw {status:res.status};
  }
  const result=await res.json();
  if(!pending.confirmed(res.status,result)||!batch.matches(scope,row,result.saved))throw Error();
  controller.complete(key);
  return result.saved;
 }
 async function launch(resume,heading=null){
  if(busy||needsEdit||!Number(page.value)||!html.value.trim())return;
  const rev=revision,trigger=resume&&!retry.hidden?retry:start;
  try{
   if(!resume){
    if(active?.rows.some(row=>row.state==='done'))previous=active.rows;
    active=batch.create({...payload(),heading});
   }
   const job=active;
   if(!job||job.scope.html!==html.value||job.scope.url!==url.textContent||job.scope.url_id!==Number(page.value))return;
   const current=()=>revision===rev&&job===active;
   by('current-results')?.remove();
   trigger.setAttribute('aria-busy','true');
   busy=true;paused=false;stop.disabled=false;refresh();output.replaceChildren();list.open=true;
   await job.run(send,paint,current,()=>paused);
   if(!current())return;
   for(const row of job.rows)if(row.state==='running')row.state='waiting';
   paint(job.rows);retry.hidden=job.rows.every(row=>row.state==='done');
   if(!retry.hidden)note.textContent+=t(' · Check your session, limits and input before retrying.',' · Проверьте сеанс, лимиты и данные перед повтором.',' · Перевірте сеанс, ліміти й дані перед повтором.');
   if(job.rows.some(row=>row.saved))render(job);
  }catch{if(rev===revision)note.textContent=t('Check the URL and HTML size.','Проверьте адрес и размер HTML.','Перевірте адресу й розмір HTML.');}
  finally{busy=false;trigger.setAttribute('aria-busy','false');refresh();}
 }
 // Local wallet rehearsal is opt-in. Never turn a free PARTIAL result into a live charge.
 function walletBatch(job){
  if(c.mock_enabled!==true||!Array.isArray(c.demo_batch_services))return;
  const selected=job.rows.filter(row=>c.demo_batch_services.includes(row.service));
  if(!selected.length||selected.some(row=>row.state!=='done'))return;
  const area=add(output,'section'),message=status(area),rev=revision;
  const current=()=>rev===revision&&active===job&&area.isConnected;
  const send=async(path,data)=>{
   const res=await fetch('/aivisiory/api/'+path,{method:'POST',credentials:'same-origin',redirect:'error',
    headers:{'Content-Type':'application/json'},signal:AbortSignal.timeout(65000),
    body:JSON.stringify({...data,csrf:c.csrf,project_id:job.scope.project})});
   if(!res.ok)throw Error();
   return res.json();
  };
  const money=n=>new Intl.NumberFormat(lang,{style:'currency',currency:'USD'}).format(n/100);
  const fail=()=>{message.textContent=t('Check jobs and test balance before retrying.','Проверьте задания и тестовый баланс перед повтором.','Перевірте завдання й тестовий баланс перед повтором.');};
  const quote=button(area,t('DEMO · Price batch','ДЕМО · Рассчитать пакет','ДЕМО · Розрахувати пакет'),async()=>{
   if(!current()||quote.disabled)return;
   quote.disabled=true;
   try{
    const ids=[];
    for(const row of selected){
     if(!current())return;
     const id='report-'+row.saved.id;
     const prepared=await send('offline-jobs',{action:'from_report',report_id:row.saved.id,data:row.data??{html:job.scope.html},lang:c.lang});
     if(prepared.job?.job_id!==id||prepared.job.service!==row.service||prepared.job.status!=='VALIDATED')throw Error();
     ids.push(id);
    }
    const group={job_ids:ids,url_id:job.scope.url_id};
    const offer=await send('job-billing',{action:'batch_quote',...group});
    if(!current())return;
    const amount=offer.quote?.client_price_cents;
    if(!offer.mock||!offer.requires_explicit_confirmation||offer.quote?.currency!=='USD'||!Number.isSafeInteger(amount)||amount<=0||
       !offer.confirmation_token||ids.reduce((sum,id,i)=>{
        const item=offer.items[id];
        if(item.service_id!==selected[i].service||item.currency!=='USD'||!Number.isSafeInteger(item.client_price_cents)||item.client_price_cents<1)throw Error();
        return sum+item.client_price_cents;
       },0)!==amount)throw Error();
    message.textContent='DEMO · '+selected.length+'/'+job.rows.length+' · '+job.scope.url+' · '+money(amount);
    const details=add(area,'ul');
    for(const id of ids)add(details,'li',name(offer.items[id].service_id)+' · '+money(offer.items[id].client_price_cents));
    const confirm=button(area,t('Confirm test reservation','Подтвердить тестовый резерв','Підтвердити тестовий резерв')+' · '+money(amount),async()=>{
     if(!current()||confirm.disabled)return;
     confirm.disabled=true;
     if(Date.now()>=offer.expires_at*1000){details.remove();confirm.remove();quote.disabled=false;fail();return;}
     try{
      const reserved=await send('job-billing',{action:'batch_confirm',...group,consent:true,confirmation_token:offer.confirmation_token});
      if(!reserved.mock||reserved.total_cents!==amount)throw Error();
      let charged=0,completed=0;
      for(const id of ids){
       try{
        const line=reserved.reservations[id];
        if(line.state==='RESERVED')await send('offline-jobs',{action:'run_mock',job_id:id});
        const response=await fetch('/aivisiory/api/offline-jobs?'+new URLSearchParams({project_id:job.scope.project,job_id:id}),
         {credentials:'same-origin',cache:'no-store',redirect:'error',signal:AbortSignal.timeout(15000)});
        if(!response.ok)throw Error();
        const receipt=await response.json();
        if(receipt.job?.job_id!==id||receipt.billing_status!=='CHARGED'||receipt.charged_cents!==offer.items[id].client_price_cents)throw Error();
        charged+=receipt.charged_cents;completed++;
        if(!receipt.refunded_cents){
         const pdf=link(area,'DEMO PDF · '+name(offer.items[id].service_id),'/aivisiory/api/offline-jobs?'+
          new URLSearchParams({project_id:job.scope.project,job_id:id,lang,format:'charged_pdf'}));
         pdf.dataset.receipt=id;pdf.style.display='block';
        }
       }catch{ /* An uncertain result requires reconciliation, never another automatic charge. */ }
       message.textContent='DEMO · '+completed+'/'+ids.length+' · '+money(charged);
      }
      if(completed!==ids.length)message.textContent+=t(' · Check job history',' · Проверьте историю заданий',' · Перевірте історію завдань');
      area.dataset.completed=String(completed);
     }catch{fail();confirm.disabled=false;}
    });
    confirm.id='batch-confirm';
   }catch{fail();quote.disabled=false;}
  });
  quote.id='batch-quote';
 }
 function followUp(job){
  const next=query=>batch.nextReports(job,query,previous);
  if(!liveBatch||job.rows.some(row=>row.state!=='done')||!next('query').length)return;
  const form=add(output,'section');
  if(next().some(row=>row.service==='keyword_recommendations')){
   add(form,'p',t('Group phrases from the title and H1–H3. Search volume is unavailable.','Сгруппируем фразы из названия страницы и заголовков H1–H3. Частотность запросов неизвестна.','Згрупуємо фрази з назви сторінки й заголовків H1–H3. Частотність запитів невідома.'));
  }
  const verification=next().find(row=>row.service==='fix_verification');
  if(verification){
   add(form,'p',t('Compare this HTML with saved page report','Сравнить текущий HTML с отчётом страницы','Порівняти поточний HTML зі звітом сторінки')+' #'+verification.data.report_id);
  }
  if(next().some(row=>row.service==='monitoring')){
   add(form,'p',t('One-time check for a missing H1. No schedule will be created.','Разовая проверка отсутствия H1. Регулярные проверки не включаются.','Разова перевірка відсутності H1. Регулярні перевірки не вмикаються.'));
  }
  const label=add(form,'label',t('Optional search query for a relevance check','Запрос для проверки релевантности (необязательно)','Запит для перевірки релевантності (необов’язково)'));
  const field=add(label,'input');field.type='text';field.maxLength=120;
  const go=button(form,'',async()=>{
   if(busy||active!==job)return;
   const rows=next(field.value);
   if(!rows.length)return;
   job.rows.push(...rows);
   await launch(true);
  });
  go.id='client-follow-up';
  const describe=()=>{
   const rows=next(field.value);
   go.disabled=!rows.length;
   go.textContent=t('Run','Запустить','Запустити')+' · '+rows.map(r=>name(r.service)).join(' · ');
  };
  field.addEventListener('input',describe);describe();
 }
 function taskLink(parent,label,task){
  const a=link(parent,label,'#'+task.id);
  a.onclick=event=>{
   if(event.ctrlKey||event.metaKey||event.altKey||event.shiftKey)return;
   event.preventDefault();
   history.replaceState(history.state,'','#'+task.id);
   for(let ancestor=task;ancestor;ancestor=ancestor.parentElement?.closest('details'))ancestor.open=true;
   task.querySelector('summary').focus({preventScroll:true});
   task.scrollIntoView({block:'start'});
  };
 }
 const ruleTitle=code=>c.diagnostic_rules?.[code]?.title||code;
 function verificationPanel(job){
  const verification=job.rows.find(row=>row.service==='fix_verification'&&row.state==='done');
  const delta=verification?.saved?.result?.detail?.comparison;
  if(!delta||!['COMPARABLE','NOT_COMPARABLE'].includes(delta.status))return;
  const groups=[
   ['new_issues',t('New','Новых','Нових')],
   ['persistent_issues',t('Still present','Осталось','Залишилося')],
   ['resolved_issues',t('Resolved','Исправлено','Виправлено')]
  ];
  const comparable=delta.status==='COMPARABLE';
  if(comparable&&!groups.every(([key])=>Array.isArray(delta[key])))return;
  const box=panel(output,t('Repeat HTML check','Повторная проверка HTML','Повторна перевірка HTML'));
  box.id='client-verification';
  if(!comparable){
   box.open=true;
   add(box,'p',t('These reports cannot be compared. Run a new page analysis to set a baseline.',
    'Отчёты нельзя сравнить. Запустите анализ страницы заново, чтобы сохранить исходные данные.',
    'Звіти неможливо порівняти. Запустіть аналіз сторінки знову, щоб зберегти початкові дані.'));
  }
  const reports=add(box,'div');reports.className='av-issue-links';
  for(const [id,title] of [[verification.data.report_id,t('Before','До','До')],[verification.saved.id,t('After','После','Після')]]){
   link(reports,title+' #'+id,'/aivisiory/analysis-workspace?'+new URLSearchParams({project_id:c.project,lang,service_report_id:id})+'#service-content');
  }
  if(!comparable)return;
  // A first observation has no passing baseline, so keep it separate from regressions.
  const current=new Set((verification.saved.result.detail.diagnostics?.checks||[])
   .filter(check=>check.status==='ISSUE').map(check=>check.code));
  const first=(delta.newly_measured||[]).filter(code=>current.has(code));
  if(first.length)groups.push(['first_issues',t('First measurement','Первый замер','Перший вимір')]);
  const codesFor=key=>key==='first_issues'?first:delta[key];
  groups.sort(([a],[b])=>codesFor(b).length-codesFor(a).length);
  const grid=add(box,'div');grid.className='verification-groups';
  const targets=new Map();
  for(const [key,label] of groups){
   const codes=codesFor(key);
   const group=add(grid,'section');
   group.setAttribute('data-delta',key);
   group.setAttribute('data-delta-count',String(codes.length));
   add(group,'h4',label+' · '+codes.length);
   if(key==='first_issues')add(group,'small',t('No previous measurement for these issues.','Для этих ошибок нет прошлого замера.','Для цих помилок немає попереднього виміру.'));
   if(!codes.length)continue;
   const list=add(group,'ul');
   for(const code of codes){
    const li=add(list,'li',ruleTitle(code));
    if(key!=='resolved_issues')targets.set(code,li);
   }
  }
  return targets;
 }
 function render(job){
  const targets=verificationPanel(job);
  const phrases=job.rows.find(row=>row.service==='keyword_recommendations'&&row.state==='done')?.saved?.presentation?.heading_phrases;
  if(phrases){
   const section=panel(output,phrases.title);
   section.id='client-keyword-groups';
   for(const line of phrases.lines)add(section,'p',line);
  }
  followUp(job);
  walletBatch(job);
  const items=batch.tasks(job.rows),changes=batch.compare(previous,job.rows);
  const title=t('Developer brief','Задание разработчику','Завдання розробнику');
  const brief=add(output,'section');brief.id='client-brief';add(brief,'h3',title+' · '+items.length);add(brief,'p',job.scope.url);
  if(changes.length){
   const diff=add(brief,'ul');
   for(const change of changes)add(diff,'li',name(change.service)+' · '+ruleTitle(change.code)+' · '+(change.fixed?t('Fixed in HTML','Исправлено в HTML','Виправлено в HTML'):t('New issue','Новая ошибка','Нова помилка')));
  }
  const cols=[t('URL or dataset','URL или набор данных','URL або набір даних'),t('Priority','Приоритет','Пріоритет'),t('Effort estimate','Оценка сложности','Оцінка складності'),t('Problem','Проблема','Проблема'),t('Fix','Исправление','Виправлення'),t('Steps','Шаги','Кроки'),t('Verify','Проверка','Перевірка'),'ID'];
  const levels=[t('Review','Уточнить','Уточнити'),t('Low','Низкая','Низька'),t('Medium','Средняя','Середня'),t('High','Высокая','Висока')];
  const rows=[cols];
  for(const [index,item] of items.entries()){
   const row=[item.dataset?name(item.dataset):job.scope.url,item.priority,levels[item.complexity],item.problem,item.fix,item.steps,item.test,item.report];
   rows.push(row);
   const task=panel(brief,(item.dataset?name(item.dataset)+' · ':'')+row.slice(1,4).join(' · '));
   task.id='batch-issue-'+(index+1);
   const target=!item.dataset&&targets?.get(item.rule);
   if(target){
    target.replaceChildren();
    taskLink(target,ruleTitle(item.rule),task);
    targets.delete(item.rule);
   }
   const related=add(task,'div');related.className='av-issue-links';
   link(related,t('Report','Отчёт','Звіт')+' #'+item.report,'/aivisiory/analysis-workspace?'+new URLSearchParams({project_id:c.project,lang,service_report_id:item.report})+'#service-content');
   if(!item.dataset)for(const id of c.issue_links?.[item.rule]||[]){
    link(related,name(id)+' →','/aivisiory/analysis-workspace?'+new URLSearchParams({project_id:c.project,lang,url_id:job.scope.url_id,focus_service:id})+'#service-workbench');
   }
   for(const i of [4,5,6])if(row[i])add(task,'p',cols[i]+' — '+row[i]);
  }
  resultMenu();
  if(items.length){
   for(const excel of [false,true])button(output,excel?'Excel XML':'CSV',()=>{
    const blob=new Blob([batch.exportTable(rows,excel)],{type:excel?'application/xml':'text/csv;charset=utf-8'});
    const a=link(output,'',URL.createObjectURL(blob));a.download='AIVisiory-'+job.scope.url_id+(excel?'.xml':'.csv');a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(a.href),30000);
   });
   button(output,t('Print / Save PDF','Печать / Сохранить PDF','Друк / Зберегти PDF'),()=>{
    const open=[...brief.querySelectorAll('details')].filter(d=>!d.open);
    open.forEach(d=>d.open=true);document.body.classList.add('printing-brief');
    try{window.print();}finally{document.body.classList.remove('printing-brief');open.forEach(d=>d.open=false);}
   });
  }
  const extracted=insights.extract(job.scope.html),draft=insights.draft(extracted,job.scope.url);
  const geo=job.rows.find(r=>r.service==='geo_readiness')?.saved;
  if(geo){
   const signals=insights.citation(extracted,job.scope.url,geo.result.checks);
   const labels={
    summary:t('Paragraph of at least 40 characters','Абзац от 40 символов','Абзац від 40 символів'),
    byline:t('Author markup','Разметка авторства','Розмітка авторства'),
    dated:t('Visible date marker or article metadata','Метка даты или метаданные статьи','Позначка дати або метадані статті'),
    links:t('Named external link','Внешняя ссылка с текстом','Зовнішнє посилання з текстом'),
    H1_COUNT:t('One H1','Один H1','Один H1'),
    HEADING_STRUCTURE:t('Heading hierarchy','Иерархия заголовков','Ієрархія заголовків'),
    NOINDEX_META:t('No meta noindex','Нет запрета meta noindex','Немає заборони meta noindex'),
    SCHEMA_SYNTAX:t('Schema syntax','Синтаксис разметки','Синтаксис розмітки')
   };
   const flags=Object.values(signals);
   const card=panel(output,t('AI citation signals','Признаки готовности к цитированию ИИ','Ознаки готовності до цитування ШІ')+
    ' · '+flags.filter(Boolean).length+'/'+flags.filter(v=>v!==null).length);
   add(card,'p',t('HTML observations only. Source quality and actual citations are unverified.',
    'Проверена только копия HTML. Качество источников и цитирование в ИИ требуют отдельной проверки.',
    'Перевірено лише копію HTML. Якість джерел і цитування в ШІ потребують окремої перевірки.'));
   for(const [key,ok] of Object.entries(signals))add(card,'p',labels[key]+' · '+(ok===null?t('Unknown','Нет оценки','Без оцінки'):ok?t('Yes','Да','Так'):t('No','Нет','Ні')));
  }
  if(draft){
   const d=panel(output,t('Drafts · verify before use','Черновики · проверьте перед публикацией','Чернетки · перевірте перед публікацією'));
   add(d,'p',t('Check the existing tags first. Replace duplicates and merge WebPage data into existing markup.',
    'Сначала проверьте существующие теги. Удалите дубли и объедините данные WebPage с текущей разметкой.',
    'Спочатку перевірте наявні теги. Видаліть дублікати й об’єднайте дані WebPage з поточною розміткою.'));
   const review=add(d,'details');
   add(review,'summary',t('Check AI draft','Проверить черновик ИИ','Перевірити чернетку ШІ'));
   add(review,'p',t('Format only. Verify claims before publishing.','Проверяется только формат. Сверьте обещания с фактами перед публикацией.','Перевіряється лише формат. Звірте обіцянки з фактами перед публікацією.'));
   const label=add(review,'label','JSON · title (1–65), description (90–160)');
   const field=add(label,'textarea'),preview=add(review,'output');
   field.maxLength=8192;
   preview.style.whiteSpace='pre-wrap';preview.style.overflowWrap='anywhere';
   preview.setAttribute('aria-live','polite');
   field.addEventListener('input',()=>{
    const item=insights.validateMetadata(field.value);
    preview.textContent=!field.value?'':item?item.title+'\n'+item.description:
     t('Check JSON, plain text and lengths.','Проверьте JSON, отсутствие разметки и длину текста.','Перевірте JSON, відсутність розмітки та довжину тексту.');
   });
   for(const [key,value] of [['<head>',draft.head],['<body>',draft.body]]){add(d,'strong',key);add(d,'pre',value);}
  }
  const snapshots=[...document.querySelectorAll('#serp-snapshots details[data-serp-query]')].map(d=>({
   query:d.dataset.serpQuery,market:d.dataset.serpMarket||'US/en',at:d.dataset.serpTime,corrected:d.dataset.serpCorrected==='1',
   rows:[...d.querySelectorAll('li[data-competitor]')].map(li=>({rank:li.value,host:li.dataset.competitor,title:li.querySelector('span')?.textContent}))
  }));
  for(const s of insights.compareTitles(extracted.title,snapshots)){
   const d=panel(output,t('Google top 10','Первая десятка Google','Перша десятка Google')+' · '+s.query+' · '+s.at+' UTC · '+s.market+' / '+t('Desktop','Компьютер','Комп’ютер'));
   add(d,'p',t('Query words in your title','Слова запроса в названии страницы','Слова запиту в назві сторінки')+' · '+s.own+'/'+s.total);
   for(const r of s.rows)add(d,'p','#'+r.rank+' · '+r.host+' · '+r.hits+'/'+s.total+' · '+r.title);
   if(s.gaps.length)add(d,'p',t('Repeated terms absent from your title','Частые слова, которых нет в названии страницы','Часті слова, яких немає в назві сторінки')+' · '+s.gaps.map(([term,n])=>term+' × '+n).join(', '));
  }
  tools(extracted,job.scope.url,insights.observed(job.rows,job.scope));
 }
 function tools(page,address,observed){
  function form(label,names,fn,area=false){
   const container=panel(output,label),fields=names.map(n=>{
    const f=add(add(container,'label',n),area?'textarea':'input');f.maxLength=area?50000:160;return f;
   });
   const result=status(container);
   button(container,t('Calculate','Рассчитать','Розрахувати'),()=>{
    try{const values=fields.map(f=>f.value.trim());if(values.includes(''))throw Error();
     const v=fn(...values);if(v==null)throw Error();result.textContent=v;
    }catch{result.textContent=t('Check the input','Проверьте данные','Перевірте дані');}
   });
   for(const f of fields)f.oninput=()=>result.textContent='';
  }
  if(observed.gsc){
   const {impressions,clicks,ctr,period}=observed.gsc;
   form('GSC · '+period.start+' – '+period.end+' · '+clicks+' / '+impressions+' · CTR '+ctr.toFixed(2)+'%',
    [t('Scenario target CTR %','Целевой CTR для сценария, %','Цільовий CTR для сценарію, %')],value=>{
     const n=insights.scenario(impressions,ctr,value,clicks);
     return n===null?null:t('Click change at the same impressions','Изменение кликов при тех же показах','Зміна кліків за тих самих показів')+' · '+n;
    });
  }
  if(observed.ga4){
   const {period,days,totals,change}=observed.ga4;
   const block=panel(output,'GA4 · '+t('Organic search','Органический поиск','Органічний пошук')+' · '+period.start+' – '+period.end+' · 2 × '+days+' '+t('days','дн.','дн.'));
   add(block,'p',t('Converted sessions / sessions','Визиты с конверсией / всего','Візити з конверсією / усього')+
    ' · '+totals[1]+'/'+totals[0]+' → '+totals[3]+'/'+totals[2]);
   add(block,'p','Δ '+change.total+' · '+t('Traffic','Трафик','Трафік')+' '+change.traffic.toFixed(2)+' · CR '+change.rate.toFixed(2));
   add(block,'p',t('Arithmetic breakdown only. It cannot establish causation.','Расчёт показывает вклад трафика и конверсии. Причину изменений нужно проверить отдельно.','Розрахунок показує внесок трафіку та конверсії. Причину змін потрібно перевірити окремо.'));
  }
  form(t('Click scenario · fixed impressions','Сценарий кликов при тех же показах','Сценарій кліків за тих самих показів'),
   [t('Impressions','Показы','Покази'),'CTR %',t('Target CTR %','Целевой CTR %','Цільовий CTR %')],(...v)=>{
    const n=insights.scenario(...v);return n===null?null:'Δ '+n;
   });
  form(t('Conversion change · equal periods','Изменение конверсий за равные периоды','Зміна конверсій за рівні періоди'),
   [t('Visits before','Визиты до','Візити до'),t('Converted visits before','Визиты с конверсией до','Візити з конверсією до'),t('Visits after','Визиты после','Візити після'),t('Converted visits after','Визиты с конверсией после','Візити з конверсією після')],(...v)=>{
    const d=insights.trend(...v);return d&&('Δ '+d.total+' · '+t('Traffic','Трафик','Трафік')+' '+d.traffic.toFixed(2)+' · CR '+d.rate.toFixed(2));
   });
  form(t('Query intent · word clues','Цель запроса по словам','Намір запиту за словами'),[t('Query','Запрос','Запит')],q=>{
   const r=insights.intent(q,page.body);if(!r)return null;const types={learn:t('Learn','Узнать','Дізнатися'),buy:t('Buy','Купить','Купити'),compare:t('Compare','Сравнить','Порівняти')};
   return r&&(r.types.map(k=>types[k]).join(', ')||'—')+' · '+t('Absent words','Нет слов','Немає слів')+' '+(r.missing.join(', ')||'—');
  });
  form(t('Missing named entities','Недостающие сущности','Відсутні сутності'),
   ['JSON [{"url":"https://example.org/product","entities":["Green Tea","Kyiv"]}]'],raw=>insights.entityGaps(page,JSON.parse(raw),address).map(([s,n])=>s+' × '+n).join(' · ')||'—',true);
  form(t('Missing terms · up to 10 supplied pages','Недостающие фразы · до 10 загруженных страниц','Відсутні фрази · до 10 завантажених сторінок'),
   ['JSON [{"url":"https://example.org/page","keywords":["tea"]}]'],raw=>insights.topics(page.body,JSON.parse(raw),address).map(([s,n])=>s+' × '+n).join(' · ')||'—',true);
 }
 refresh();
})();
