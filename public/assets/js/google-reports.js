'use strict';
(() => {
 const el = id => document.getElementById(id);
 const cfg = JSON.parse(el('report-config').textContent);
 const tr = (en,ru,uk) => ({en,ru,uk})[cfg.lang];
 const projectLabel = () => tr('Project','Проект','Проєкт')+' · '+cfg.host;
 const loading = tr('Loading…','Загрузка…','Завантаження…');
 const retry = tr('Check access and reconnect.','Проверьте доступ и подключитесь заново.','Перевірте доступ і підключіться знову.');
 const mismatch = tr('This resource does not cover this site or page.','Ресурс не охватывает этот сайт или страницу.','Ресурс не охоплює цей сайт або сторінку.');
 const denied = tr('Google access was not granted.','Google не предоставил доступ.','Google не надав доступу.');
 const homepage = () => 'https://'+cfg.host+'/';
 const page = el('target');
 const metricFormat = new Intl.NumberFormat(cfg.lang,{maximumFractionDigits:2});
 // The source defines a civil day. Never parse an ISO day as local midnight on a customer's device.
 const dateLabel=new Intl.DateTimeFormat(cfg.lang,{day:'numeric',month:'long',year:'numeric',timeZone:'UTC'});
 const displayDay=iso=>dateLabel.format(new Date(iso+'T00:00:00Z'));
 const dateSpan=span=>displayDay(span.startDate)+' — '+displayDay(span.endDate);
 const sourceDay=(at,zone)=>new Intl.DateTimeFormat('sv-SE',{timeZone:zone}).format(at);
 const shiftDay=(iso,offset)=>new Date(Date.parse(iso+'T00:00:00Z')+offset*86400000).toISOString().slice(0,10);
 const pacific='America/Los_Angeles';
 function analyticsSpan(at,zone,days,previous=false){
  if(!zone)return null;
  const day=sourceDay(at,zone);
  if(day!==sourceDay(new Date(),zone))return null;
  const offset=previous?days:0;
  return {startDate:days?shiftDay(day,-offset-days):'2015-08-14',endDate:shiftDay(day,-offset-1)};
 }
 const sources = [];
 let endpoint = '/aivisiory/analysis-workspace?'+new URLSearchParams({google:1,lang:cfg.lang})+(cfg.project?'&project_id='+cfg.project:'');
 let targetId = String(cfg.page), url = cfg.url, current = 1, listVersion = 0;
 el('intro').textContent=tr(
  'Select a Google account and review permissions for each service. Resource choices are saved. Save summaries manually. Reloading ends access in this tab.',
  'Выберите аккаунт Google и проверьте разрешения для каждого источника. Выбор ресурсов сохраняется. Сводки можно сохранить вручную. При перезагрузке вкладки доступ завершится.',
  'Оберіть акаунт Google і перевірте дозволи для кожного джерела. Вибір ресурсів зберігається. Зведення можна зберегти вручну. Перезавантаження вкладки завершить доступ.');
 const add = (parent,tag,text='',cls='') => {
  const node=document.createElement(tag);
  node.textContent=text;
  node.className=cls;
  parent.append(node);
  return node;
 };
 function button(parent,text,fn,cls='secondary') {
  const b=add(parent,'button',text,cls);
  b.type='button';
  b.onclick=fn;
  return b;
 }
 function tableRegion(parent,label) {
  const region=add(parent,'div','','page-scroll');
  region.tabIndex=0;
  region.setAttribute('role','region');
  region.setAttribute('aria-label',label);
  return region;
 }
 function pageButton(parent,forward,move) {
  const control=button(parent,forward?'→':'←',move);
  control.setAttribute('aria-label',forward?
   tr('Next page','Следующая страница','Наступна сторінка'):
   tr('Previous page','Предыдущая страница','Попередня сторінка'));
 }
 async function request(path,opts={}) {
  const response=await fetch(path,{signal:AbortSignal.timeout(25000),...opts});
  if(!response.ok) {
   const reason=(await response.json().catch(()=>null))?.error?.status;
   const advice=response.status===429||reason==='RESOURCE_EXHAUSTED'
    ? tr('Google quota reached. Try later without reconnecting.','Достигнут лимит Google. Повторите позже, переподключаться не нужно.','Досягнуто ліміту Google. Повторіть пізніше без перепідключення.')
    : retry;
   const err=new Error('HTTP '+response.status+' '+(reason||'')+' · '+advice);
   err.status=response.status;
   throw err;
  }
  if(response.status!==204) return response.json();
 }
 class DiscoveryError extends Error {}
 function failure(err) {
  if(err instanceof DiscoveryError) return tr('Invalid Google response. Reload the resource list.',
   'Некорректный ответ Google. Загрузите список ресурсов заново.',
   'Некоректна відповідь Google. Завантажте список ресурсів знову.');
  return err.status || err.message===mismatch ? err.message : tr('Request failed. Check your connection.','Ошибка запроса. Проверьте соединение.','Помилка запиту. Перевірте з’єднання.');
 }
 async function check(id,impact=false,edit='') {
  const guards=sources.map(source=>source.guard());
  let data;
  try {
   const headers={'X-Report-Session':cfg.csrf};
   if(impact&&edit)headers['X-Report-Edit-Date']=edit;
   data=await request(endpoint+(impact?'&impact=1':'')+'&check=1&url_id='+encodeURIComponent(id==='live'?'0':id),{headers});
  } catch(err) {
   // Loss of cabinet access invalidates both reports, even with valid Google tokens.
   if(err.status===401||err.status===403) {
    endSession();
    el('scope').textContent=failure(err);
   }
   throw err;
  }
  if(data.host!==cfg.host || (id!=='0' && id!=='live' && data.url!==url)) throw Error(mismatch);
  for(const guard of guards) guard(data.choices);
  return data.window;
 }
 // Keep the other Google connections alive while changing a personal PageSpeed key.
 const speedRoot=el('google-speed'),speedStatus=el('google-speed-status');
 let speedBusy=false;
 function syncSpeedPanel(){
  if(!speedRoot)return;
  const saved=Number(targetId)>0;
  speedRoot.querySelectorAll('.psi-page').forEach(field=>field.value=saved?targetId:'0');
  speedRoot.querySelectorAll('.psi-result').forEach(result=>result.hidden=!saved||result.dataset.page!==String(targetId));
  if(el('psi-target'))el('psi-target').textContent=saved?url:'';
  if(el('psi-select'))el('psi-select').hidden=saved;
  if(el('psi-run'))el('psi-run').disabled=!saved||speedBusy;
 }
 async function updateSpeedPanel(body){
  if(!speedRoot||speedBusy||!cfg.project)return;
  const selected=targetId,project=cfg.project;
  speedBusy=true;
  speedRoot.querySelectorAll('button').forEach(button=>button.disabled=true);
  speedStatus.textContent=loading;
  try{
   const response=await fetch(endpoint+'&psi=1&url_id='+(Number(selected)>0?selected:'0'),{
    method:body?'POST':'GET',body,headers:{'X-PageSpeed-Panel':'1'},redirect:'error',
    signal:AbortSignal.timeout(70000)
   });
   if(!response.ok||project!==cfg.project)throw Error();
   const fragment=new DOMParser().parseFromString(await response.text(),'text/html').getElementById('pagespeed-connect');
   if(!fragment)throw Error();
   if(selected!==targetId)fragment.querySelector('.psi-result')?.remove();
   speedRoot.replaceChildren(fragment);
   speedStatus.textContent='';
  }catch{
   speedStatus.textContent=tr('Unable to refresh PageSpeed. Check your session.','Не удалось обновить PageSpeed. Проверьте сеанс.','Не вдалося оновити PageSpeed. Перевірте сеанс.');
  }finally{
   speedBusy=false;
   speedRoot.querySelectorAll('button').forEach(button=>button.disabled=false);
   syncSpeedPanel();
  }
 }
 speedRoot?.addEventListener('submit',event=>{
  event.preventDefault();
  if(speedBusy)return;
  const form=event.target,body=new FormData(form);
  body.set('action',form.querySelector('button[name="action"]').value);
  if(form.elements.key)form.elements.key.value='';
  updateSpeedPanel(body);
 });
 const unsaved=add(el('saved-pages'),'div');
 unsaved.hidden=true;
 add(unsaved,'p',tr('Unsaved URL. Reloading will reset the selection.',
  'URL не сохранён. При обновлении выбор сбросится.',
  'URL не збережено. Після оновлення вибір скинеться.'));
 const saveDirect=button(unsaved,tr('Save page','Сохранить страницу','Зберегти сторінку'),()=>savePage(url,saveDirect));
 function rememberTarget(){
  syncSpeedPanel();
  speedRoot?.querySelector('.psi-result')?.remove();
  unsaved.hidden=targetId!=='live';
  history.replaceState(null,'',endpoint+(targetId==='live'?'':'&url_id='+targetId));
 }
 // The local URL picker is independent of the active Google report and unsaved direct URL.
 const find=el('find'),savedOrder=el('saved-order'),listCount=el('count');
 const collapse=el('prev'),moreSaved=el('next'),savedWindow=el('saved-pages').querySelector('.saved-window');
 let listTimer,listController,listRows=[],listTotal=0,listSnapshot=0,listingKey='',listDenied=false;
 function options(rows) {
  const choices=document.createDocumentFragment();
  choices.append(new Option(projectLabel(),'0'));
  // A filter or collapse must never silently select a different report.
  if(url&&!rows.some(row=>String(row.id)===targetId))choices.append(new Option(url,targetId));
  for(const row of rows){
   if(targetId==='live'&&row.url===url)continue;
   choices.append(new Option(row.url,String(row.id)));
  }
  page.replaceChildren(choices);
  page.value=targetId;
 }
 function listKey(){
  return JSON.stringify([cfg.project,find.elements.q.value.trim(),savedOrder.value]);
 }
 function showSavedList(){
  options(listRows);
  collapse.hidden=current<=1;
  moreSaved.hidden=listRows.length>=listTotal;
  listCount.textContent=listTotal
   ? tr('Saved URLs','Сохранено URL','Збережено URL')+' · '+listRows.length+' / '+listTotal
   : find.elements.q.value.trim()?tr('No matches','Совпадений нет','Збігів немає')
   : tr('No saved URLs yet. Google pages appear below.','Сохранённых URL пока нет. Страницы из Google появятся ниже.','Збережених URL поки немає. Сторінки з Google з’являться нижче.');
 }
 function cancelListing(){
  ++listVersion;
  clearTimeout(listTimer);
  listController?.abort();
  savedWindow.removeAttribute('aria-busy');
  collapse.disabled=moreSaved.disabled=listDenied||listingKey!==listKey();
 }
 function listPending(){
  cancelListing();
  collapse.disabled=moreSaved.disabled=true;
  savedWindow.setAttribute('aria-busy','true');
  listCount.textContent=loading;
 }
 function denyListing(status){
  listDenied=true;
  cancelListing();
  endSession();
  listRows=[];
  page.replaceChildren();
  page.disabled=true;
  collapse.hidden=moreSaved.hidden=true;
  savedPages.clear();
  find.reset();
  unsaved.hidden=true;
  el('direct-url').value='';
  el('scope').textContent='';
  for(const field of [...find.elements,...el('direct').elements])field.disabled=true;
  listCount.textContent='HTTP '+status+' · '+tr('Access lost. Reload to sign in again.',
   'Доступ закрыт. Обновите страницу и войдите снова.','Доступ закрито. Оновіть сторінку та увійдіть знову.');
 }
 async function list(n){
  if(!cfg.project||listDenied)return;
  const key=listKey(),append=n>1&&key===listingKey;
  if(!append)n=1;
  listPending();
  const version=listVersion;
  const [sort,dir]=savedOrder.value.split('_');
  const query=new URLSearchParams({list:'1',page:n,q:find.elements.q.value.trim(),sort,dir});
  if(append)query.set('snapshot',String(listSnapshot));
  listController=new AbortController();
  try{
   const data=await request(endpoint+'&'+query,{
    signal:AbortSignal.any([listController.signal,AbortSignal.timeout(15000)]),
    cache:'no-store',mode:'same-origin',credentials:'same-origin',redirect:'error',referrerPolicy:'no-referrer'
   });
   if(version!==listVersion||key!==listKey())return;
   if(!data||data.sort!==sort||data.dir!==dir||!Number.isSafeInteger(data.total)||data.total<0||
      !Number.isSafeInteger(data.snapshot)||data.snapshot<0||!Array.isArray(data.items))throw Error();
   if(append&&(data.snapshot!==listSnapshot||data.total!==listTotal||data.page!==n))return list(1);
   if(data.page!==n||data.items.length!==Math.min(20,data.total-(n-1)*20))throw Error();
   const ids=new Set(append?listRows.map(row=>String(row.id)):[]);
   for(const row of data.items){
    if(!row||!Number.isSafeInteger(Number(row.id))||Number(row.id)<1||Number(row.id)>data.snapshot||
       ids.has(String(row.id))||!validPage(row.url))throw Error();
    ids.add(String(row.id));
   }
   listRows=append?listRows.concat(data.items):data.items;
   listingKey=key;
   current=n;
   listSnapshot=data.snapshot;
   listTotal=data.total;
   showSavedList();
  }catch(e){
   if(version!==listVersion)return;
   if(e.status===401||e.status===403){denyListing(e.status);return;}
   listCount.textContent=tr('Unable to load URLs. Try again.','Не удалось загрузить URL. Повторите поиск.','Не вдалося завантажити URL. Повторіть пошук.');
  }finally{
   if(version===listVersion){
    savedWindow.removeAttribute('aria-busy');
    collapse.disabled=moreSaved.disabled=listingKey!==listKey();
   }
  }
 }
 collapse.onclick=()=>{
  if(current<=1||listingKey!==listKey()||listDenied)return;
  cancelListing();
  listRows=listRows.slice(0,(--current)*20);
  showSavedList();
  if(collapse.hidden)moreSaved.focus();
 };
 moreSaved.onclick=()=>list(current+1);
 find.onsubmit=e=>{e.preventDefault();list(1);};
 find.elements.q.oninput=()=>{
  if(listDenied)return;
  listPending();
  listTimer=setTimeout(()=>list(1),250);
 };
 savedOrder.onchange=()=>list(1);
 window.addEventListener('pagehide',cancelListing);
 page.onchange=()=>{
  targetId=page.value;
  url=targetId==='0'?'':page.selectedOptions[0].textContent;
  options(listRows);
  el('scope').textContent=url||'';
  el('direct-url').value=url||homepage();
  rememberTarget();
  showEvidence();
  showInsights();
  for(const s of sources) s.refresh();
 };
 const within=(host,base)=>host===base||host.endsWith('.'+base);
 function covers(site,selected=url) {
  const host=cfg.host;
  if(site.startsWith('sc-domain:')) return within(host,site.slice(10));
  if(!site.startsWith('https://')) return false;
  try {
   return new URL(site).hostname===cfg.host && (!selected||selected.startsWith(site));
  } catch { return false; }
 }
 const exact=(fieldName,value)=>({filter:{fieldName,stringFilter:{matchType:'EXACT',value,caseSensitive:true}}});
 const periodsAvailable=[0,28,90,365];
 const duration=(ga,n)=>n?n+tr(' days',' дней',' днів'):ga?
  tr('All history','Вся история','Уся історія'):tr('16 months','16 месяцев','16 місяців');
 const gaNames=['sessions','activeUsers','newUsers','totalUsers','screenPageViews','engagedSessions','averageSessionDuration','eventCount','keyEvents','totalRevenue'];
 const gaLabels=[
  tr('Sessions','Сеансы','Сеанси'),tr('Active users','Активные пользователи','Активні користувачі'),
  tr('New users','Новые пользователи','Нові користувачі'),tr('Total users','Все пользователи','Усі користувачі'),
  tr('Views','Просмотры','Перегляди'),tr('Engaged sessions','Сеансы с взаимодействием','Сеанси із взаємодією'),
  tr('Avg. session (s)','Средний сеанс, с','Середній сеанс, с'),tr('Events','События','Події'),
  tr('Key events','Ключевые события','Ключові події'),tr('Revenue','Доход','Дохід')
 ];
 const gscLabels=[tr('Clicks','Клики','Кліки'),tr('Impressions','Показы','Покази'),'CTR (%)',tr('Average position','Средняя позиция','Середня позиція')];
 const qualityLabels={
  PROVISIONAL:tr('GSC data is preliminary and may change.','Данные GSC предварительные и могут измениться.','Дані GSC попередні й можуть змінитися.'),
  THRESHOLDED:tr('GA4 may hide low-volume data.','GA4 может скрывать данные при малом числе наблюдений.','GA4 може приховувати дані за малої кількості спостережень.'),
  SAMPLED:tr('GA4 used a sample.','GA4 использовал выборку.','GA4 використав вибірку.'),
  GROUPED:tr('GA4 grouped some rows as (other).','GA4 объединил часть строк в (other).','GA4 об’єднав частину рядків у (other).')
 };
 function qualityNote(signals) {
  return signals.map(code=>qualityLabels[code]).join(' ');
 }
 function showQuality(parent,signals) {
  if(!signals.length) return;
  const note=add(parent,'p',qualityNote(signals));
  note.dataset.quality=signals.join(' ');
  note.setAttribute('role','status');
 }
 // Each Google query can have different limits, including pages of one breakdown.
 function readReport(result,ga,offset=0,limit=1) {
  const record=v=>v!==null&&typeof v==='object'&&!Array.isArray(v);
  if(!record(result)||'error' in result||('rows' in result&&!Array.isArray(result.rows))
    ||('metadata' in result&&!record(result.metadata))) throw Error();
  const rows=result.rows??[],meta=result.metadata??{},signals=[];
  if(rows.length>limit||!rows.every(record)) throw Error();
  let more=rows.length===limit;
  if(ga){
   for(const [key,code] of [['subjectToThresholding','THRESHOLDED'],['dataLossFromOtherRow','GROUPED']]) {
    if(key in meta&&typeof meta[key]!=='boolean') throw Error();
    if(meta[key]) signals.push(code);
   }
   if('samplingMetadatas' in meta&&!Array.isArray(meta.samplingMetadatas)) throw Error();
   if(meta.samplingMetadatas?.length) signals.push('SAMPLED');
   if('rowCount' in result){
    const total=result.rowCount;
    if(!Number.isSafeInteger(total)||total<offset+rows.length||(!rows.length&&total>offset)) throw Error();
    more=offset+rows.length<total;
   }
  }else{
   for(const key of ['first_incomplete_date','firstIncompleteDate','first_incomplete_hour','firstIncompleteHour']){
    if(!(key in meta)) continue;
    if(typeof meta[key]!=='string'||!meta[key].trim()) throw Error();
    if(!signals.length) signals.push('PROVISIONAL');
   }
  }
  return {rows,signals,more};
 }
 // A report is positional. A valid number in the wrong column is still a wrong result.
 function reportShape(data,ga,body) {
  const dimensions=body.dimensions??[];
  if(ga){
   for(const [key,requested] of [['metricHeaders',body.metrics],['dimensionHeaders',dimensions]]){
    if(!Object.hasOwn(data,key)) continue;
    const headers=data[key];
    if(!Array.isArray(headers)||headers.length!==requested.length||
       headers.some((header,i)=>header?.name!==requested[i].name)) throw Error();
   }
   const meta=data.metadata??{};
   if('currencyCode' in meta&&(typeof meta.currencyCode!=='string'||!/^[A-Z]{3}$/.test(meta.currencyCode))) throw Error();
   if('timeZone' in meta&&(typeof meta.timeZone!=='string'||!meta.timeZone.trim())) throw Error();
  }
  for(const row of data.rows??[]){
   const key=ga?'dimensionValues':'keys';
   const values=Object.hasOwn(row,key)?row[key]:[];
   if(!Array.isArray(values)||values.length!==dimensions.length||
      values.some(v=>typeof (ga?v?.value:v)!=='string')) throw Error();
  }
 }
 // Validate the entire response before committing any rows to a visible group or export.
 function groupPage(data,ga,body,state,summary) {
  reportShape(data,ga,body);
  const labels=new Set();
  for(const row of data.rows??[]){
   const value=ga?row.dimensionValues[0].value:row.keys[0];
   if(labels.has(value)||state.seen?.has(value)) throw Error();
   labels.add(value);
  }
  let snapshot;
  if(ga){
   const {timeZone,currencyCode}=data.metadata??{};
   for(const key of ['currencyCode','timeZone']){
    if(summary?.[key]!==undefined&&summary[key]!==data.metadata?.[key]) throw Error();
   }
   const localDay=new Intl.DateTimeFormat('sv-SE',{timeZone:timeZone||'UTC'});
   const day=localDay.format(new Date());
   if(state.started&&day!==localDay.format(state.started)) throw Error();
   snapshot=JSON.stringify([day,timeZone,currencyCode,data.rowCount,body.metrics.map(m=>m.name)]);
   if(state.snapshot!==undefined&&state.snapshot!==snapshot) throw Error();
  }
  return {labels,snapshot};
 }
 const combine=(prior,next)=>[...new Set([...prior,...next])];
 // Revalidate even if the tab stayed in the foreground since the last report.
 function protectedExport(parent,label,id,download) {
  const control=button(parent,label,async()=>{
   control.disabled=true;
   try {
    await check(id);
    // Changing a filter or source replaces the button and invalidates its snapshot.
    if(control.isConnected) await download();
   } catch(err) {
    if(control.isConnected) el('scope').textContent=failure(err);
   } finally {control.disabled=false;}
  });
 }
 function exportJson(filename,data) {
  const a=document.createElement('a');
  a.href=URL.createObjectURL(new Blob([JSON.stringify(data)],{type:'application/json'}));
  a.download=cfg.host+'-'+filename+'.json';a.click();
  setTimeout(()=>URL.revokeObjectURL(a.href),10000);
 }
 // A transparent projection of GA4 sessionSourceMedium, independent of Google's own channel rules.
 const percent=new Intl.NumberFormat(cfg.lang,{style:'percent',maximumFractionDigits:2});
 function share(value,total){
  if(!Number.isSafeInteger(total)||total<=0)return '—';
  if(value>0&&value/total<0.0001)return '<'+percent.format(.0001);
  return percent.format(value/total);
 }
 function trafficChannels(parent,rows,denominator) {
  const labels={
   search:tr('Organic search','Органический поиск','Органічний пошук'),
   ai:tr('AI assistants','ИИ-ассистенты','ШІ-асистенти'),
   paid:tr('Paid traffic','Реклама','Реклама'),
   social:tr('Social networks','Социальные сети','Соціальні мережі'),
   referral:tr('Referring sites','Переходы с сайтов','Переходи із сайтів'),
   email:tr('Email','Почтовые рассылки','Поштові розсилки'),
   direct:tr('Direct','Прямые заходы','Прямі заходи'),
   other:tr('Other channels','Другие каналы','Інші канали'),
   unknown:tr('Unassigned','Не определено','Не визначено')
  };
  function channel(label) {
   const parts=label.toLowerCase().split(' / ');
   if(parts.length!==2)return 'unknown';
   const [source,medium]=parts.map(v=>v.trim());
   if(/^(cpc|ppc|cpm|cpv|cpa|paid([_ -]?(social|search|video|shopping|media))?|display|retargeting|banner)$/.test(medium))return 'paid';
   if(/^(email|e-mail|newsletter)$/.test(medium))return 'email';
   if(source==='(direct)'&&['(none)','(not set)'].includes(medium))return 'direct';
   const domain=source.replace(/^https?:\/\//,'').split('/')[0].replace(/\.$/,'');
   if(['chatgpt.com','chat.openai.com','perplexity.ai','claude.ai','gemini.google.com','copilot.microsoft.com','grok.com','chat.deepseek.com'].some(s=>within(domain,s))||
      ['chatgpt','perplexity','claude','gemini','copilot'].includes(source))return 'ai';
   if(/^(social|social-network|social-media|sm|organic_social)$/.test(medium)||
      ['facebook.com','instagram.com','linkedin.com','x.com','twitter.com','t.co','tiktok.com','youtube.com','reddit.com','pinterest.com','vk.com'].some(s=>within(domain,s)))return 'social';
   if(medium==='organic')return 'search';
   if(!source||['(other)','(not set)','(data not available)'].includes(source))return 'unknown';
   if(medium==='referral')return 'referral';
   return !medium||medium.startsWith('(')?'unknown':'other';
  }
  const buckets=new Map();
  for(const [name,value] of rows){
   const id=channel(name);
   if(!buckets.has(id))buckets.set(id,{id,total:0,items:[]});
   const bucket=buckets.get(id);
   bucket.total+=Number(value);
   bucket.items.push([name,Number(value)]);
  }
  add(parent,'h4',tr('Sessions by channel','Сеансы по каналам','Сеанси за каналами'));
  add(parent,'small',tr(
   'Grouped by source and medium in loaded rows. AI counts only identifiable referrals. Open a channel for details. Google’s rules may differ.',
   'Группировка по источнику и каналу среди загруженных строк. ИИ виден только при известном источнике. Раскройте канал для просмотра сайтов. Правила GA4 могут отличаться.',
   'Групування за джерелом і каналом серед завантажених рядків. ШІ видно лише за відомим джерелом. Розкрийте канал для перегляду сайтів. Правила GA4 можуть відрізнятися.'));
  const list=add(parent,'div','','traffic-channels');
  for(const {id,total,items} of [...buckets.values()].sort((a,b)=>b.total-a.total)){
   const group=add(list,'details');
   group.dataset.channel=id;
   const summary=add(group,'summary',labels[id]);
   add(summary,'b',metricFormat.format(total)+' · '+share(total,denominator));
   items.sort((a,b)=>b[1]-a[1]);
   const sources=add(group,'ol');
   let shown=0;
   function more(){
    for(const [label,count] of items.slice(shown,shown+20)){
     const item=add(sources,'li');
     add(item,'strong',label||tr('Unknown','Не определено','Не визначено'));
     add(item,'span',metricFormat.format(count)+' · '+share(count,denominator)+tr(' of loaded sessions',' загруженных сеансов',' завантажених сеансів'));
     add(item,'small',share(count,total)+tr(' within channel',' внутри канала',' у каналі'));
    }
    shown+=20;
    next.hidden=shown>=items.length;
   }
   const next=button(group,tr('More sources','Ещё источники','Ще джерела'),more);
   more();
  }
 }
 function details(parent,ga,path,base,api,valid,summary,metadata,quality,started) {
  const groups=ga?{
   sessionSourceMedium:tr('Sources','Источники','Джерела'),
   sessionDefaultChannelGroup:tr('GA4 channels','Каналы GA4','Канали GA4'),
   sessionCampaignName:tr('Campaigns','Кампании','Кампанії'),
   eventName:tr('Events','События','Події'),city:tr('Cities','Города','Міста'),
   browser:tr('Browsers','Браузеры','Браузери'),operatingSystem:'OS'
  }:{query:tr('Search queries','Поисковые запросы','Пошукові запити')};
  if(ga&&url) groups.entrances=tr('Landing sessions','Входы на страницу','Входи на сторінку');
  groups.date=tr('Days','По дням','За днями');
  groups.country=tr('Countries','Страны','Країни');
  groups[ga?'deviceCategory':'device']=tr('Devices','Устройства','Пристрої');
  parent=add(parent,'section','','traffic');
  const title=add(parent,'h3',ga?tr('Traffic sources','Источники трафика','Джерела трафіку'):tr('Google search traffic','Переходы из поиска Google','Переходи з пошуку Google'));
  title.id=ga?'traffic-ga4':'traffic-gsc';
  parent.setAttribute('aria-labelledby',title.id);
  add(parent,'strong',url||cfg.host);
  add(parent,'p',ga?(url?tr('Session sources for visits that included this page. Choose landing sessions to see where visits started.',
    'Показаны источники сеансов с этой страницей. Чтобы увидеть, откуда пришли сразу на неё, выберите «Входы на страницу».',
    'Джерела сеансів із цією сторінкою. Виберіть «Входи на сторінку», щоб побачити, звідки прийшли одразу на неї.'):
    tr('Session sources across this domain. Direct means GA4 could not identify a source.',
    'Источники сеансов на домене. Direct означает, что GA4 не определил источник.',
    'Джерела сеансів на домені. Direct означає, що GA4 не визначив джерело.')):
    tr('Google hides some queries. Do not add clicks to GA4 sessions.',
    'Google скрывает часть запросов. Клики и сеансы GA4 нельзя складывать.',
    'Google приховує частину запитів. Кліки й сеанси GA4 не можна додавати.'));
  const tabs=add(parent,'div','','traffic-tabs');
  const select=add(parent,'select');
  const shortcuts=new Map();
  for(const key of ga?['sessionSourceMedium','sessionDefaultChannelGroup','entrances','sessionCampaignName']:['query']){
   if(groups[key]) shortcuts.set(key,button(tabs,groups[key],()=>{select.value=key;display();}));
  }
  select.setAttribute('aria-label',tr('Breakdown','Детализация','Деталізація'));
  select.add(new Option(tr('Breakdown','Детализация','Деталізація'),''));
  for(const [id,title] of Object.entries(groups)) select.add(new Option(title,id));
  const box=add(parent,'div');
  const data={site:cfg.host,url,range:ga?base.dateRanges[0]:[base.startDate,base.endDate],
   metrics:ga?base.metrics.map(m=>m.name):['clicks','impressions','ctrPercent','position'],summary,metadata,quality,groups:{}};
  const cache=new Map();
  function download(){
   if(!valid()) return;
   const groupQuality=Object.fromEntries([...cache].map(([key,state])=>[key,{
    signals:state.signals,loading:state.busy,more:state.more,failed:!!state.error
   }]));
   exportJson(ga?'GA4':'GSC',{...data,groupQuality});
  }
  protectedExport(parent,tr('Export loaded data','Скачать загруженные данные','Завантажити отримані дані')+' · JSON',targetId,download);
  data.groupMetrics={};
  function display() {
   box.replaceChildren();
   const dimension=select.value;
   for(const [key,b] of shortcuts)b.setAttribute('aria-pressed',String(dimension===key));
   if(!dimension||!valid()) return;
   if(!cache.has(dimension)) {
    const rows=data.groups[dimension]=[];
    cache.set(dimension,{rows,seen:new Set(),started,signals:[],more:true,start:0,error:'',busy:false});
    load(dimension);return;
   }
   const state=cache.get(dimension);
   const rows=state.rows;
   const text=state.error||(state.busy?loading:
    rows.length?tr('Rows','Строк','Рядків')+' · '+rows.length:tr('No data','Нет данных','Немає даних'));
   add(box,'p',text).setAttribute('role','status');
   showQuality(box,state.signals);
   if(rows.length) {
    const denominator=rows.reduce((sum,row)=>sum+Number(row[1]),0);
    if(shortcuts.has(dimension)){
     const unit=ga?gaLabels[0]:gscLabels[0];
     const scope=add(box,'p',tr('Share of loaded rows','Доли по загруженным строкам','Частки за завантаженими рядками')+' · '+unit+' · '+metricFormat.format(denominator),'traffic-base');
     if(state.more||state.error||state.signals.length||quality.length)
      add(scope,'small',tr('Partial data. Shares may change.','Данные неполные. Доли могут измениться.','Дані неповні. Частки можуть змінитися.'));
    }
    if(ga&&['sessionSourceMedium','entrances'].includes(dimension))trafficChannels(box,rows,denominator);
    else if(shortcuts.has(dimension)){
     const top=rows.slice().sort((a,b)=>Number(b[1])-Number(a[1])).slice(0,5);
     add(box,'b',tr('Top results in loaded rows','Лидеры среди загруженных строк','Лідери серед завантажених рядків')+' · '+(ga?gaLabels:gscLabels)[0]);
     const list=add(box,'ol','','traffic-ranking');
     for(const [name,count] of top){
      const item=add(list,'li');
      add(item,'span',name+' · '+metricFormat.format(count)+' · '+share(Number(count),denominator));
      const bar=add(item,'progress');
      bar.max=Math.max(1,denominator);
      bar.value=Number(count);
      bar.setAttribute('aria-hidden','true');
     }
    }
    const label=(ga?'GA4':'GSC')+' · '+groups[dimension]+' · '+(state.start+1)+'–'+Math.min(state.start+20,rows.length)+' / '+rows.length;
    const table=add(tableRegion(box,label),'table');
    const head=add(add(table,'thead'),'tr');
    for(const title of [groups[dimension],...(ga?gaLabels:gscLabels).slice(0,rows[0].length-1)]) add(head,'th',title).scope='col';
    if(shortcuts.has(dimension))add(head,'th',tr('Share','Доля','Частка')).scope='col';
    const body=add(table,'tbody');
    for(const row of rows.slice(state.start,state.start+20)){
     const line=add(body,'tr');
     row.forEach((value,i)=>add(line,'td',i?metricFormat.format(value):value));
     if(shortcuts.has(dimension))add(line,'td',share(Number(row[1]),denominator));
    }
   }
   const controls=add(box,'div','','line');
   function move(step) {
    state.start+=step;
    display();
    box.querySelector('.page-scroll')?.focus();
   }
   if(state.start) pageButton(controls,false,()=>move(-20));
   if(state.start+20<rows.length) pageButton(controls,true,()=>move(20));
   if(!state.busy&&state.more) button(controls,tr('Load more','Загрузить ещё','Завантажити ще'),()=>load(dimension));
  }
  async function load(dimension) {
   const state=cache.get(dimension);
   const size=ga?10000:25000;
   state.busy=true;state.error='';display();
   try {
    const field=dimension==='entrances'?'sessionSourceMedium':dimension;
    const body={...base,...(ga?{dimensions:[{name:field}],limit:String(size),offset:String(state.rows.length),
     orderBys:dimension==='date'?[{dimension:{dimensionName:dimension}}]:[{metric:{metricName:'sessions'},desc:true},{dimension:{dimensionName:field}}]}:
     {dimensions:[dimension],rowLimit:size,startRow:state.rows.length})};
    if(dimension==='entrances'){
     const landing=new URL(data.url);
     body.dimensionFilter={andGroup:{expressions:[
      exact('hostName',landing.hostname),exact('landingPagePlusQueryString',landing.pathname+landing.search)
     ]}};
     body.metrics=base.metrics.slice(0,2);
    }
    await check(targetId);if(!valid()) return;
    const result=await api(path,body);
    if(!valid()) return;
    await check(targetId);if(!valid()) return;
    const {rows,signals,more}=readReport(result,ga,state.rows.length,size);
    const page=groupPage(result,ga,body,state,metadata);
    const fields=ga?body.metrics.map(m=>m.name):data.metrics;
    if(state.rows.length&&data.groupMetrics[dimension].length!==fields.length) throw Error();
    const values=rows.map(r=>{
     const label=ga?r.dimensionValues?.[0]?.value:r.keys?.[0];
     const metrics=pageMetrics(ga,r);
     if(typeof label!=='string'||!metrics||metrics.length!==fields.length) throw Error();
     return [label,...metrics];
    });
    for(const label of page.labels) state.seen.add(label);
    state.snapshot=page.snapshot;
    for(const row of values) state.rows.push(row);
    data.groupMetrics[dimension]=fields;
    state.signals=combine(state.signals,signals);
    state.more=more;
   } catch(err) {state.error=failure(err);}
   state.busy=false;
   if(valid()) display();
  }
  select.onchange=display;
  if(url||location.hash==='#traffic'){select.selectedIndex=1;display();}
 }
 function periodQuery(ga,key,page,startDate,endDate){
  const date=s=>/^\d{4}-\d\d-\d\d$/.test(s)&&Number.isFinite(Date.parse(s))&&new Date(s).toISOString().startsWith(s);
  if(!date(startDate)||!date(endDate)||startDate>endDate||!page) throw Error();
  const [path,body]=query(ga,key,28,page);
  if(!ga){
   const {type,dimensionFilterGroups}=body;
   return [path,{startDate,endDate,type,dimensionFilterGroups}];
  }
  const u=new URL(page);
  return [path,{dateRanges:[{startDate,endDate}],metrics:[0,3,8,9].map(i=>({name:gaNames[i]})),
   dimensionFilter:{andGroup:{expressions:[exact('hostName',u.hostname),
    exact('landingPagePlusQueryString',u.pathname+u.search),exact('sessionDefaultChannelGroup','Organic Search')]}}}];
 }
 function periodValues(ga,data,body){
  const {rows,signals}=readReport(data,ga);
  reportShape(data,ga,body);
  if(!rows.length)return {signals};
  if(ga&&(!data.metricHeaders||data.rowCount>1))throw Error();
  const values=pageMetrics(ga,rows[0],true);
  if(!values)throw Error();
  return {signals,values};
 }
 function query(ga,key,days,selected=url) {
  if(selected&&!validPage(selected)) throw Error(mismatch);
  if(ga) {
   if(!/^properties\/[1-9]\d*$/.test(key)) throw Error(mismatch);
   const path=selected?new URL(selected):null;
   const filters=path?[exact('hostName',path.hostname),exact('pagePathPlusQueryString',path.pathname+path.search)]:
    [exact('hostName',cfg.host)];
   return ['https://analyticsdata.googleapis.com/v1beta/'+key+':runReport',{
    dateRanges:[{startDate:days?days+'daysAgo':'2015-08-14',endDate:'yesterday'}],
    metrics:gaNames.map(name=>({name})),
    dimensionFilter:path?{andGroup:{expressions:filters}}:filters[0]
   }];
  }
  if(!covers(key,selected)) throw Error(mismatch);
  const today=sourceDay(new Date(),pacific);
  const day=n=>new Date(Date.parse(today+'T00:00:00Z')-86400000*n).toISOString().slice(0,10);
  const oldest=new Date(today+'T00:00:00Z');
  // Clamp to the last day of the target month instead of overflowing into March.
  const wanted=oldest.getUTCDate();
  oldest.setUTCMonth(oldest.getUTCMonth()-15,0);
  oldest.setUTCDate(Math.min(wanted,oldest.getUTCDate()));
  const filter=selected?{operator:'equals',expression:selected}:
   {operator:'includingRegex',expression:'^https://'+cfg.host.replaceAll('.','\\.')+'/'};
  return ['https://www.googleapis.com/webmasters/v3/sites/'+encodeURIComponent(key)+'/searchAnalytics/query',{
   startDate:days?day(days):oldest.toISOString().slice(0,10),endDate:day(1),type:'web',dataState:'all',
   dimensionFilterGroups:[{filters:[{dimension:'page',...filter}]}]
  }];
 }
 // Generative AI contract: intentionally separate from the standard GSC report.
 function generativeRequest(body) {
  const first='2026-05-18';
  const startDate=body.startDate<first?first:body.startDate;
  if(startDate>body.endDate) return null;
  return {startDate,endDate:body.endDate,type:'web',scope:'generativeAi',
   dimensionFilterGroups:body.dimensionFilterGroups};
 }
 function generativeMetrics(data) {
  if(!data||typeof data!=='object'||Array.isArray(data)||'error' in data) throw Error('Invalid AI report');
  const rows=data.rows===undefined?[]:data.rows;
  if(!Array.isArray(rows)||rows.length>1) throw Error('Invalid AI report rows');
  if(!rows.length) return null;
  const row=rows[0];
  if(!row||!Number.isSafeInteger(row.clicks)||row.clicks<0||!Number.isSafeInteger(row.impressions)||row.impressions<0||
     typeof row.ctr!=='number'||!Number.isFinite(row.ctr)||row.ctr<0||row.ctr>1||
     row.clicks>row.impressions||Math.abs(row.ctr-(row.impressions?row.clicks/row.impressions:0))>0.00005||
     (row.keys!==undefined&&(!Array.isArray(row.keys)||row.keys.length))) throw Error('Invalid AI metrics');
  return [row.clicks,row.impressions,row.ctr*100];
 }
 // End generative AI contract.
 const panel=el('google-pages');
 const pagesTitle=add(panel,'h2',tr('Pages for analysis','Страницы для анализа','Сторінки для аналізу')+' · '+cfg.host);
 const info=add(panel,'p');
 info.setAttribute('role','status');
 const rowsBySource={};
 // Evaluate each source separately. Their date ranges and coverage can differ.
 const insights=document.createElement('section');
 insights.id='page-insights';
 insights.className='panel';
 el('saved-pages').after(insights);
 const back=button(el('saved-pages'),tr('Back to project report','К отчёту проекта','До звіту проєкту'),()=>{
  page.value='0';
  page.onchange();
  if(activeTrend) focusTrend(activeTrend.name);
  else (insights.hidden?page:insights.querySelector('h2')).focus();
 });
 const rules=[
  {id:'no-clicks',source:'gsc',metric:1,
   match:v=>v[1]>=100&&v[0]===0,
   title:tr('Impressions without clicks','Показы без кликов','Покази без кліків'),
   hint:tr('At least 100 impressions and no clicks. Compare the top queries with the page title.',
    'От 100 показов и ни одного клика. Сравните заголовок страницы с частыми запросами.',
    'Від 100 показів і жодного кліку. Порівняйте заголовок сторінки з частими запитами.')},
  {id:'near-top',source:'gsc',metric:1,
   match:v=>v[1]>=100&&v[3]>10&&v[3]<=20,
   title:tr('Close to the top 10','Рядом с топ-10','Поруч із топ-10'),
   hint:tr('At least 100 impressions, average position above 10 and up to 20. Check for relevant internal links.',
    'От 100 показов, средняя позиция за пределами первой десятки, до 20 включительно. Проверьте ссылки с близких по теме страниц.',
    'Від 100 показів, середня позиція понад 10 і до 20. Перевірте посилання з тематичних сторінок.')},
  {id:'events',source:'ga4',metric:0,
   match:v=>Number(v[0])>=100&&v.length===10&&Number(v[8])===0,
   title:tr('No key events','Нет ключевых событий','Немає ключових подій'),
   hint:tr('At least 100 sessions and no key events on the page. If an action is expected here, check GA4 tracking.',
    'От 100 сеансов без ключевых событий на странице. Если здесь ожидается действие, проверьте его отслеживание в GA4.',
    'Від 100 сеансів без ключових подій на сторінці. Якщо тут очікується дія, перевірте її відстеження в GA4.')}
 ];
 // Compare the current filtered URLs with the same source's previous window.
 // Hold only the first response in this tab. Missing URLs are not measured zeros.
 const trends=add(panel,'section','','page-trends');
 add(trends,'h3',tr('Page trends','Динамика страниц','Динаміка сторінок'));
 const trendActions=add(trends,'div','','trend-actions');
 const trendResult=add(trends,'div');
 trendResult.setAttribute('aria-live','polite');
 let activeTrend=null;
 function focusTrend(name){
  const action=trendActions.querySelector('[data-source="'+name+'"]');
  if(!action){page.focus();return;}
  action.focus({preventScroll:true});
  panel.scrollIntoView({block:'start'});
 }
 function renderTrends(){
  for(const jump of document.querySelectorAll('.jump-trends')) jump.hidden=true;
  trends.hidden=!indexed.length;
  trendActions.replaceChildren();
  for(const [name,state] of Object.entries(rowsBySource)){
   if(!state.rows.size||state.failed||state.loading) continue;
   const shortcut=el(name).querySelector('.jump-trends');
   if(shortcut) shortcut.hidden=!state.compare;
   const label=name==='gsc'?'GSC · '+gscLabels[0]:'GA4 · '+gaLabels[0];
   const choose=()=>el(name).querySelector('.periods button:nth-child(2)').focus();
   const action=button(trendActions,label+' · '+(state.compare?duration(name==='ga4',state.days):
    tr('Choose 28 or 90 days','Выбрать 28 или 90 дней','Вибрати 28 або 90 днів')),state.compare?async()=>{
     activeTrend=activeTrend===state?null:state;
     showTrend();
     if(activeTrend===state&&!state.previous&&!state.pending) await state.compare();
    }:choose);
   action.dataset.source=name;
   if(state.compare) action.setAttribute('aria-pressed',String(activeTrend===state));
  }
  trends.hidden=trends.hidden||!trendActions.childElementCount;
 }
 function actionPlan(items,state){
  if(!items.length) return;
  const plan=add(trendResult,'details','','traffic-history traffic-plan');
  add(plan,'summary',tr('What to check first','Что проверить в первую очередь','Що перевірити насамперед'));
  const list=add(plan,'ol');
  for(const item of items){
   const values=state.rows.get(item.raw);
   const li=add(list,'li');
   button(li,item.raw.slice(homepage().length-1),()=>drill(item.raw),'secondary trend-url');
   let advice;
   if(state.name==='gsc'){
    if(!values[1]) advice=tr('No impressions. Check indexing and the canonical URL.',
     'Нет показов. Проверьте индексацию и канонический URL.','Немає показів. Перевірте індексацію та канонічний URL.');
    else if(values[3]>10) advice=tr('Average position beyond 10. Review intent and internal links.',
     'Средняя позиция за пределами топ-10. Сверьте содержание с запросами и проверьте внутренние ссылки.',
     'Середня позиція за межами топ-10. Зіставте зміст із запитами й перевірте внутрішні посилання.');
    else advice=tr('Review the title and snippet for the most visible queries.',
     'Проверьте заголовок и описание в выдаче по запросам с наибольшим числом показов.',
     'Перевірте заголовок і опис у видачі за запитами з найбільшою кількістю показів.');
   }else if(!item.now) advice=tr('No sessions. Check the tag and consent settings.',
    'Нет сеансов. Проверьте тег GA4 и настройки согласия.','Немає сеансів. Перевірте тег GA4 і налаштування згоди.');
   else if(values.length===10&&Number(values[8])===0) advice=tr('No key events. Test the expected action and event tracking.',
    'Нет ключевых событий. Проверьте целевое действие и его отслеживание.',
    'Немає ключових подій. Перевірте цільову дію та її відстеження.');
   else advice=tr('Compare the largest traffic sources and check campaign tags.',
    'Сравните основные источники переходов и проверьте метки кампаний.',
    'Порівняйте основні джерела переходів і перевірте мітки кампаній.');
   add(li,'span',advice);
  }
 }
 function trafficSummary(state,stats){
  const {before,now,matched,limited}=stats;
  const ga=state.name==='ga4';
  if(!matched||!Number.isSafeInteger(before)||!Number.isSafeInteger(now)) return;
  const delta=now-before;
  const change=before?new Intl.NumberFormat(cfg.lang,{style:'percent',maximumFractionDigits:1,signDisplay:'exceptZero'}).format(delta/before):'';
  const box=add(trendResult,'div','','traffic-total');
  add(box,'span',ga?tr('Sessions on matched pages','Сеансы на совпавших страницах','Сеанси на спільних сторінках'):
    tr('Clicks on matched pages','Клики на совпавших страницах','Кліки на спільних сторінках'));
  add(box,'strong',metricFormat.format(before)+' → '+metricFormat.format(now));
  add(box,'b',(delta>0?'+':'')+metricFormat.format(delta)+(change?' · '+change:''),delta<0?'loss':delta?'gain':'steady');
  if(ga) add(trendResult,'p',tr('A session visiting several pages can count more than once.','Один сеанс может учитываться на нескольких страницах.','Один сеанс може враховуватися на кількох сторінках.'));
  if(before>=20&&delta<=-before/5){
   const alert=add(trendResult,'aside','','traffic-alert');
   add(alert,'strong',limited?tr('Possible drop · partial data','Возможное снижение · неполные данные','Можливе зниження · неповні дані'):
    tr('Matched pages down at least 20%','Снижение на выбранных страницах от 20%','Зниження на вибраних сторінках від 20%'));
   add(alert,'span',ga?tr('Start with the largest loss. Check traffic sources and tracking.','Начните с самой большой потери. Проверьте каналы трафика и работу счётчика.','Почніть із найбільшої втрати. Перевірте канали трафіку й роботу лічильника.'):
    tr('Start with the largest loss. Compare impressions, position and CTR.','Начните с самой большой потери. Сравните показы, позицию и CTR.','Почніть із найбільшої втрати. Порівняйте покази, позицію та CTR.'));
  }
  if(filter.value||state.loading||!stats.period_end) return;
  const area=add(trendResult,'details','','traffic-history');
  add(area,'summary',tr('Save and view history','Сохранить и открыть историю','Зберегти й переглянути історію'));
  const group=segment.value;
  const scope=segment.selectedOptions[0].textContent;
  add(area,'p',scope+' · '+tr('Private totals only. Saving replaces today’s entry (UTC).','Только личная сводка. Повторное сохранение обновит запись за сегодня (UTC).','Лише особисте зведення. Повторне збереження оновить сьогоднішній запис (UTC).'));
  const controls=add(area,'div','','trend-actions');
  const save=button(controls,tr('Save summary','Сохранить сводку','Зберегти зведення'),()=>load('save'));
  const list=button(controls,tr('Last 12 entries','Последние 12 записей','Останні 12 записів'),()=>load('list'));
  const msg=add(area,'p');
  const results=add(area,'ol');
  async function load(trend){
   save.disabled=list.disabled=true;
   msg.textContent=loading;
   results.replaceChildren();
   const valid=()=>area.isConnected&&activeTrend===state&&rowsBySource[state.name]===state;
   try{
    await check('0');
    if(!valid()) return;
    const body=new URLSearchParams({csrf:cfg.csrf,source:state.name,key:state.key,days:state.days,group,trend});
    if(trend==='save') for(const [name,value] of Object.entries(stats)) body.set(name,value);
    const data=await request(endpoint,{method:'POST',body});
    if(!valid()) return;
    msg.textContent=trend==='save'?tr('Saved','Сводка сохранена','Зведення збережено'):
     data.history.length?tr('Saved on · period ending','Сохранено · конец периода','Збережено · кінець періоду'):tr('No entries yet','Записей пока нет','Записів поки немає');
    for(const item of data.history){
     const row=add(results,'li');
     add(row,'span',displayDay(item.saved_day)+' · '+displayDay(item.period_end));
     add(row,'strong',metricFormat.format(item.previous_value)+' → '+metricFormat.format(item.current_value));
     add(row,'span',item.matched_pages+' / '+item.total_pages+' URL'+(Number(item.limited)?tr(' · partial',' · неполные',' · неповні'):''));
    }
   }catch(e){
    if(valid()) msg.textContent=tr('Could not update history. Reload and check access.','Не удалось обновить историю. Обновите страницу и проверьте доступ.','Не вдалося оновити історію. Оновіть сторінку й перевірте доступ.');
   }finally{save.disabled=list.disabled=false;}
  }
 }
 function showTrend(){
  trendResult.replaceChildren();
  const state=activeTrend;
  if(state&&(rowsBySource[state.name]!==state||state.failed)) activeTrend=null;
  for(const b of trendActions.querySelectorAll('[aria-pressed]')){
   b.setAttribute('aria-pressed',String(activeTrend?.name===b.dataset.source));
  }
  if(!activeTrend) return;
  if(state.error){
   add(trendResult,'p',state.error);
   if(state.compare) button(trendResult,tr('Retry','Повторить','Повторити'),state.compare);
   return;
  }
  if(!state.previous){add(trendResult,'p',loading);return;}
  const prev=state.previous,ga=state.name==='ga4';
  let total=0,same=0,matched=0,priorSum=0,currentSum=0;
  const losses={count:0,top:[]},gains={count:0,top:[]};
  for(const [raw,metrics] of entries){
   if(!metrics[state.name]) continue;
   total++;
   if(!prev.rows.has(raw)) continue;
   matched++;
   const before=prev.rows.get(raw),now=Number(metrics[state.name][0]);
   priorSum+=before;currentSum+=now;
   const delta=now-before;
   if(!delta){same++;continue;}
   const group=delta<0?losses:gains;
   group.count++;
   // Only six rows can be displayed. Do not sort the whole list on every keystroke.
   const top=group.top;
   if(top.length===3&&Math.abs(delta)<=Math.abs(top[2].delta)) continue;
   top.push({raw,before,now,delta});
   top.sort((a,b)=>Math.abs(b.delta)-Math.abs(a.delta));
   if(top.length>3) top.pop();
  }
  const caption=ga?tr('Sessions','Сеансы','Сеанси'):gscLabels[0];
  add(trendResult,'p',caption+' · '+prev.range,'trend-range');
  const summary=add(trendResult,'div','','trend-summary');
  for(const [label,value,cls] of [
   [tr('Compared URLs','Сравнили URL','Порівняно URL'),matched+' / '+total,'coverage'],
   [tr('Down','Снижение','Зниження'),losses.count,'loss'],
   [tr('Up','Рост','Зростання'),gains.count,'gain'],
   [tr('Unchanged','Без изменений','Без змін'),same,'steady']
  ]){
   const box=add(summary,'div','',cls);
   add(box,'span',label);
   add(box,'strong',matched||cls==='coverage'?String(value):'—');
  }
  showQuality(trendResult,combine(state.signals,prev.signals));
  if(prev.more||state.more||state.loading||matched<total||!matched){
   add(trendResult,'p',tr('Only URLs loaded in both periods are compared. Missing rows are excluded.',
    'Сравниваются только URL, загруженные за оба периода. Страницы без пары исключены.',
    'Порівнюються лише URL, завантажені за обидва періоди. Сторінки без пари виключено.'));
  }
  trafficSummary(state,{total,matched,before:priorSum,now:currentSum,falling:losses.count,rising:gains.count,
   period_end:prev.end,limited:Number(!!(prev.more||state.more||matched<total||state.signals.length||prev.signals.length))});
  const scale=Math.max(1,Math.abs(losses.top[0]?.delta||0),gains.top[0]?.delta||0);
  for(const group of [losses,gains]){
   if(!group.count) continue;
   const loss=group===losses;
   add(trendResult,'h4',loss?tr('Largest drops','Самые заметные потери','Найбільші втрати'):
    tr('Largest gains','Самый заметный рост','Найбільше зростання'));
   for(const item of group.top){
    const row=add(trendResult,'div','','trend-row');
    const link=button(row,item.raw.slice(homepage().length-1),()=>drill(item.raw),'secondary trend-url');
    link.title=item.raw;
    const bar=add(row,'progress','',loss?'down':'up');
    bar.setAttribute('aria-hidden','true');
    bar.max=scale;
    bar.value=Math.abs(item.delta);
    add(row,'span',metricFormat.format(item.before)+' → '+metricFormat.format(item.now));
    add(row,'b',(loss?'':'+')+metricFormat.format(item.delta),loss?'loss':'gain');
   }
  }
  actionPlan(losses.top,state);
 }
 const controls=add(panel,'div','','page-controls');
 const segment=add(controls,'select');
 const all=tr('All loaded pages','Все загруженные страницы','Усі завантажені сторінки');
 segment.setAttribute('aria-label',tr('Page group','Группа страниц','Група сторінок'));
 segment.add(new Option(all,''));
 segment.onchange=()=>{offset=0;applyFilter();};
 const filter=add(controls,'input');
 function showInsights(){
  back.hidden=targetId==='0';
  insights.replaceChildren();
  insights.hidden=true;
  for(const jump of document.querySelectorAll('.sources .jump-insights')) jump.hidden=true;
  if(targetId!=='0') return;
  for(const rule of rules){
   const state=rowsBySource[rule.source];
   if(!rule.rows.length) continue;
   const label=rule.title+' · '+rule.rows.length;
   if(insights.hidden){
    insights.hidden=false;
    add(insights,'h2',tr('Where to start','С чего начать','З чого почати')).tabIndex=-1;
    add(insights,'p',tr('Based on loaded pages. A page can appear in several groups.',
     'По загруженным страницам. Один URL может попасть в несколько групп.',
     'За завантаженими сторінками. Одна URL-адреса може бути в кількох групах.'));
    add(insights,'div','','insight-grid');
   }
   el(rule.source).querySelector('.jump-insights').hidden=false;
   const card=add(insights.lastChild,'article','',rule.id);
   add(card,'small',[state.label,(state.more||state.failed||state.loading)?tr('Partial','Часть страниц','Частина сторінок'):'',qualityNote(state.signals)].filter(Boolean).join(' · '));
   add(card,'h3',label);
   add(card,'p',rule.hint);
   const [raw,m]=rule.best.pair;
   const value=rule.source==='ga4'?tr('Sessions','Сеансы','Сеанси')+' · '+metricFormat.format(m.ga4[0]):
    tr('Impressions','Показы','Покази')+' · '+metricFormat.format(m.gsc[1])+'  /  '+tr('Position ','Позиция ','Позиція ')+metricFormat.format(m.gsc[3]);
   add(card,'strong',value);
   button(card,raw.slice(homepage().length-1),()=>drill(raw),'secondary insight-url').title=raw;
   button(card,tr('View group','Показать группу','Показати групу')+' →',()=>{
    segment.value=rule.id;
    filter.value='';
    segment.onchange();
    segment.focus();
    panel.scrollIntoView({block:'start'});
   }).setAttribute('aria-label',tr('View group','Показать группу','Показати групу')+' · '+rule.title);
  }
 }
 // Rebuild only when source data changes. Opening a URL reuses these groups.
 function indexGroups(){
  const previous=segment.value;
  segment.options.length=1;
  for(const rule of rules){
   const state=rowsBySource[rule.source];
   rule.rows=[];
   rule.best=null;
   rule.sorted=false;
   if(state&&!state.failed&&!state.loading){
    let highest=-Infinity;
    for(const row of indexed){
     const values=row.pair[1][rule.source];
     if(!values||!rule.match(values)) continue;
     rule.rows.push(row);
     const score=Number(values[rule.metric]);
     if(score>highest){highest=score;rule.best=row;}
    }
   }
   // An empty or pending group must never fall back to exporting all URLs.
   if(rule.rows.length||previous===rule.id){
    const count=state?.loading?loading:(!state||state.failed?'—':rule.rows.length);
    segment.add(new Option(rule.title+' · '+count,rule.id));
   }
  }
  segment.value=previous;
  segment.hidden=segment.options.length===1;
 }

 filter.type='search';
 filter.placeholder=tr('Filter loaded pages','Поиск по загруженным страницам','Пошук серед завантажених сторінок');
 filter.setAttribute('aria-label',filter.placeholder);
 let wrap=tableRegion(panel,pagesTitle.textContent);
 const table=add(wrap,'table');
 const footer=add(panel,'div','','line');
 let offset=0;
 const chunk=25;
 const savedPages=new Set();
 // Keep one index per loaded set. Paging and filtering never rebuild the join.
 let indexed=[],entries=[];
 filter.oninput=()=>{offset=0;applyFilter();};
 function validPage(raw) {
  if(typeof raw!=='string'||raw.length>2048||/[\s\\#\u0000-\u001f]/.test(raw)) return false;
  if(!raw.startsWith('https://'+cfg.host+'/')) return false;
  try {return new URL(raw).hostname===cfg.host;} catch {return false;}
 }
 el('direct').onsubmit=e=>{
  e.preventDefault();
  const raw=el('direct-url').value.trim()||homepage();
  if(!validPage(raw)){
   el('scope').textContent=tr('Expected URL on ','Нужен URL на домене ','Потрібен URL на домені ')+cfg.host;
   return;
  }
  drill(raw);
 };
 function drill(raw) {
  if(!validPage(raw)) return;
  const old=page.querySelector('[value="live"]');
  if(old) old.remove();
  const existing=[...page.options].find(opt=>opt.textContent===raw);
  if(!existing) page.add(new Option(raw,'live'));
  page.value=existing?.value||'live';
  page.onchange();
  el('scope').tabIndex=-1;
  el('scope').focus({preventScroll:true});
  el('scope').scrollIntoView({block:'start'});
 }
 async function savePage(raw,b) {
  if(!validPage(raw)) return;
  b.disabled=true;
  try {
   const saved=await request(endpoint,{method:'POST',body:new URLSearchParams({csrf:cfg.csrf,page_url:raw})});
   if(raw===url&&targetId==='live'&&saved.id){
    targetId=String(saved.id);
    page.selectedOptions[0].value=targetId;
    rememberTarget();
   }
   savedPages.add(raw);
   await list(1);
   renderTable();
  } catch(e) {el('scope').textContent=failure(e);}
  finally {b.disabled=false;}
 }
 function paint() {
  const merged=new Map();
  for(const [name,state] of Object.entries(rowsBySource)) {
   for(const [raw,values] of state.rows) {
    if(!merged.has(raw)) merged.set(raw,{});
    merged.get(raw)[name]=values;
   }
  }
  indexed=Array.from(merged,([raw,metrics])=>({search:raw.toLowerCase(),pair:[raw,metrics]}));
  indexGroups();
  renderTrends();
  showInsights();
  applyFilter();
 }
 function applyFilter() {
  const needle=filter.value.toLowerCase();
  entries=[];
  const rule=rules.find(r=>r.id===segment.value);
  if(rule&&!rule.sorted){
   rule.rows.sort((a,b)=>Number(b.pair[1][rule.source][rule.metric])-Number(a.pair[1][rule.source][rule.metric]));
   rule.sorted=true;
  }
  for(const row of rule?rule.rows:indexed) if(!needle||row.search.includes(needle)) entries.push(row.pair);
  showTrend();
  renderTable();
 }
 function renderTable() {
  table.replaceChildren(); footer.replaceChildren();
  const states=Object.values(rowsBySource);
  info.textContent=states.length?states.map(s=>[s.label,s.message,qualityNote(s.signals)].filter(Boolean).join(' · ')).join('   |   '):
    tr('Connect a source and select a property above.','Подключите источник и выберите ресурс выше.','Підключіть джерело та виберіть ресурс вище.');
  controls.hidden=!indexed.length;
  filter.hidden=!indexed.length;
  wrap.hidden=!entries.length;
  if(entries.length) {
   const head=add(add(table,'thead'),'tr');
   for(const title of ['URL',tr('Clicks','Клики','Кліки'),tr('Impressions','Показы','Покази'),'CTR %',tr('Position','Позиция','Позиція'),tr('Sessions','Сеансы','Сеанси'),tr('Active users','Активные пользователи','Активні користувачі'),tr('Project','Проект','Проєкт')]) add(head,'th',title).scope='col';
   const body=add(table,'tbody');
   offset=Math.min(offset,Math.floor((entries.length-1)/chunk)*chunk);
   for(const [raw,m] of entries.slice(offset,offset+chunk)) {
    const row=add(body,'tr');
    button(add(row,'td'),raw,()=>drill(raw),'secondary page-link');
    for(const v of [...(m.gsc||Array(4)),...(m.ga4?.slice(0,2)||Array(2))]) add(row,'td',v==null?'—':metricFormat.format(v));
    const cell=add(row,'td');
    if(savedPages.has(raw)) cell.textContent=tr('Saved','Сохранено','Збережено');
    else button(cell,tr('Save URL','Сохранить URL','Зберегти URL'),e=>savePage(raw,e.currentTarget));
   }
   wrap.setAttribute('aria-label',pagesTitle.textContent+' · '+(offset+1)+'–'+Math.min(entries.length,offset+chunk)+' / '+entries.length);
   function move(step) {
    offset+=step;
    // A pending keyboard scroll belongs to the previous page only.
    const next=wrap.cloneNode(false);
    wrap.replaceWith(next);
    wrap=next;
    wrap.append(table);
    renderTable();
    wrap.focus();
   }
   if(offset) pageButton(footer,false,()=>move(-chunk));
   add(footer,'span',(offset+1)+'–'+Math.min(entries.length,offset+chunk)+' / '+entries.length);
   if(offset+chunk<entries.length) pageButton(footer,true,()=>move(chunk));
  } else if(indexed.length) add(footer,'span',tr('No matches','Совпадений нет','Збігів немає'));
  if(entries.length) protectedExport(footer,tr('Export pages','Скачать страницы','Завантажити сторінки')+' · JSON','0',()=>exportJson('pages',{
   domain:cfg.host,filtered:!!(filter.value||segment.value),group:segment.value,sources:states.map(s=>({period:s.label,metrics:s.metrics,
    quality:s.signals,more:!!s.more,loading:s.loading,failed:s.failed})),pages:Object.fromEntries(entries)
  }));
  for(const s of states) if(s.more) button(footer,tr('Load more ','Загрузить ещё ','Завантажити ще ')+s.label,s.more);
 }
 function pageMetrics(ga,row,organic=false) {
  if(ga){
   if(!Array.isArray(row.metricValues)||!(organic?[4]:[2,10]).includes(row.metricValues.length)) return null;
   const vals=row.metricValues.map(m=>m?.value);
   if(vals.some(v=>typeof v!=='string'||!/^-?\d+(?:\.\d+)?(?:e[+-]?\d+)?$/i.test(v)||!Number.isFinite(Number(v)))) return null;
   // Only revenue may be negative. Duration and attributed key events may be fractional.
   const indexes=organic?[0,3,8,9]:vals.map((_,i)=>i);
   if(vals.some((v,j)=>{const i=indexes[j];return i!==9&&(Number(v)<0||(![6,8].includes(i)&&!Number.isSafeInteger(Number(v))));})) return null;
   return vals;
  }
  const {clicks,impressions,ctr,position}=row;
  if(![clicks,impressions,ctr,position].every(Number.isFinite)
    ||!Number.isSafeInteger(clicks)||!Number.isSafeInteger(impressions)
    ||clicks<0||clicks>impressions||impressions<0||ctr<0||ctr>1||position<0
    ||(impressions>0&&position<1)
    ||(!impressions&&clicks!==0)||Math.abs(ctr-(impressions?clicks/impressions:0))>0.00005) return null;
  return [clicks,impressions,ctr*100,position];
 }
 function loadPages(name,key,days,api) {
  const ga=name==='ga4';
  const state=rowsBySource[name]={signals:[],loading:false,failed:false,metrics:ga?gaNames:['clicks','impressions','ctrPercent','position'],label:name.toUpperCase()+' · '+duration(ga,days),rows:new Map()};
  let path,baseBody,snapshot;
  const size=ga?10000:25000;
  state.name=name;
  state.key=key;
  state.days=days;
  const current=()=>rowsBySource[name]===state;
  async function batch(start,previous=false){
   if(!baseBody) [path,baseBody]=query(ga,key,days,'');
   const body={...baseBody};
   Object.assign(body,ga?{dimensions:[{name:'hostName'},{name:'pagePathPlusQueryString'}],
    limit:String(size),offset:String(start),orderBys:[{metric:{metricName:'sessions'},desc:true},{dimension:{dimensionName:'pagePathPlusQueryString'}}]}:
    {dimensions:['page'],rowLimit:size,startRow:start});
   if(previous){
    if(ga){
     body.dateRanges=[{startDate:(2*days)+'daysAgo',endDate:(days+1)+'daysAgo'}];
     body.metrics=body.metrics.slice(0,2);
    }else{
     const shift=date=>new Date(Date.parse(date)-days*86400000).toISOString().slice(0,10);
     body.startDate=shift(body.startDate);
     body.endDate=shift(body.endDate);
    }
   }
   await check('0');
   if(!current()) return;
   const data=await api(path,body);
   await check('0');
   if(!current()) return;
   const {rows,signals,more}=readReport(data,ga,start,size);
   reportShape(data,ga,body);
   if(ga){
    if(!previous){
     const zone=data.metadata?.timeZone,currency=data.metadata?.currencyCode;
     const day=localDay(started,zone);
     if(day!==localDay(new Date(),zone)) throw Error();
     const identity=JSON.stringify([day,zone,currency,data.rowCount,body.metrics.map(m=>m.name)]);
     if(start&&identity!==snapshot) throw Error();
     if(!start) snapshot=identity;
    }
   }
   const accepted=new Map();
   for(const row of rows){
    const dims=row.dimensionValues;
    if(ga&&(dims?.[0]?.value!==cfg.host||!dims[1]?.value?.startsWith('/'))) continue;
    const raw=ga?'https://'+cfg.host+dims[1].value:row.keys?.[0];
    if(!validPage(raw)) continue;
    const values=pageMetrics(ga,row);
    if(!values||(ga&&values.length!==body.metrics.length)) throw Error();
    // Only page dimensions were requested. Repeated keys indicate a
    // conflicting result or an unstable offset. Do not overwrite valid data.
    if(accepted.has(raw)||(!previous&&state.rows.has(raw)))throw Error();
    accepted.set(raw,previous?Number(values[0]):values);
   }
   return {accepted,signals,more,body,count:rows.length,zone:data.metadata?.timeZone};
  }
  const started=new Date();
  const localDay=(date,zone)=>new Intl.DateTimeFormat('sv-SE',{timeZone:zone||'UTC'}).format(date);
  if(days===28||days===90) state.compare=async()=>{
   if(state.pending||!current()) return;
   state.pending=true;
   state.error='';
   showTrend();
   try{
    const result=await batch(0,true);
    if(!current()) return;
    const {accepted,signals,more,body,zone}=result;
    // GA4 relative dates roll over at property midnight.
    if(ga&&(zone!==state.zone||localDay(started,zone)!==localDay(new Date(),zone))){
     state.error=tr('Select the period again to refresh dates.','Выберите период заново, чтобы обновить даты.','Виберіть період знову, щоб оновити дати.');
     state.compare=null;
     renderTrends();
     return;
    }
    const past=ga?analyticsSpan(started,zone,days,true):body;
    const recent=ga?analyticsSpan(started,zone,days):baseBody;
    const range=recent&&past?dateSpan(past)+' → '+dateSpan(recent)+' · '+(ga?zone:pacific):
     tr('GA4 did not return a time zone.','GA4 не передал часовой пояс.','GA4 не надав часовий пояс.');
    const end=recent?.endDate;
    state.previous={rows:accepted,signals,more,range,end};
   }catch(err){
    if(!current()) return;
    state.error=failure(err);
   }finally{
    state.pending=false;
    if(current()&&activeTrend===state) showTrend();
   }
  };
  let start=0;
  async function next() {
   state.loading=true;state.failed=false;state.more=null;state.message=loading;paint();
   try {
    const result=await batch(start);
    if(!current()) return;
    const {body,accepted,signals,more,count,zone}=result;
    if(ga) {state.metrics=body.metrics.map(m=>m.name);state.zone=zone;}
    state.signals=combine(state.signals,signals);
    for(const [raw,values] of accepted) state.rows.set(raw,values);
    start+=count;
    if(more){
     const offset=start;
     state.more=()=>{if(current()&&!state.loading&&state.more&&start===offset) return next();};
    }
    state.message=state.rows.size?state.rows.size+' URL':tr('No pages for this host','Нет страниц этого домена','Немає сторінок цього домену');
   } catch(e) {
    if(rowsBySource[name]!==state) return;
    state.failed=true;state.message=failure(e);
    if(e.status===401||e.status===403) state.rows.clear();
   }
   state.loading=false;paint();
  }
  next();
 }
 paint();
 const setup=el('setup');
 const domain=el('domain');

 const confirm=el('open-project');
 const setupMessage=el('setup-status');
 const pending=new Map();
 function showProject() {
  el('google-connect').hidden=!cfg.project;
  setup.hidden=!!cfg.project;
  el('saved-pages').hidden=panel.hidden=!cfg.project;
  if(!cfg.project) return;
  el('direct-url').value=url||homepage();
  el('heading').textContent=cfg.host;
  document.title=cfg.host+' · Google · AIVisiory';
  el('workspace').href='/aivisiory/analysis-workspace?project_id='+cfg.project+'&lang='+cfg.lang;
  panel.querySelector('h2').textContent=tr('Pages for analysis','Страницы для анализа','Сторінки для аналізу')+' · '+cfg.host;
  syncSpeedPanel();
  el('scope').textContent=url||'';
  options([]);list(1);
 }
 function propose(host,origin,apply) {
  pending.set(origin,apply);
  domain.value=host;
  setupMessage.textContent=tr('Confirm the domain above to load reports.','Подтвердите домен для загрузки отчётов.','Підтвердьте домен для завантаження звітів.');
  setup.scrollIntoView({block:'nearest'});
 }
 setup.onsubmit=async e=>{
  e.preventDefault();
  const host=domain.value.trim().toLowerCase();
  if(!/^[a-z0-9.-]+\.[a-z]+$/.test(host)){setupMessage.textContent=mismatch;return;}
  confirm.disabled=true;
  try {
   const result=await request(endpoint,{method:'POST',body:new URLSearchParams({csrf:cfg.csrf,domain:host})});
   Object.assign(cfg,result);
   endpoint+='&project_id='+cfg.project;
   updateSpeedPanel();
   history.replaceState(null,'',endpoint);
   document.dispatchEvent(new CustomEvent('aivisiory:google-project',{detail:cfg.project}));
   showProject();
   showEvidence();
   for(const s of sources) s.bind();
   for(const apply of pending.values()) apply();
   pending.clear();
  } catch(err) {
   setupMessage.textContent=failure(err);
  } finally {confirm.disabled=false;}
 };
 function source(name) {
  const ga=name==='ga4', root=el(name);
  let quick=false, cancelAuth=null;
  let token='', saved=cfg.choices[name]||'', key='', days=0, sequence=0, timer, generation=0;
  const selection=add(root,'p');
  const actions=add(root,'div','','line');
  const connect=button(actions,tr('Connect via Google','Подключить через Google','Підключити через Google'),authorize,'');
  const switchUser=button(actions,tr('Switch account','Сменить аккаунт','Змінити акаунт'),()=>{if(!quickButton.disabled){clear();authorize();}});
  const forget=button(actions,tr('Disconnect','Отключить','Відключити'),()=>save(''));
  const permissions=add(root,'a',tr('Manage or revoke access in Google','Управление доступом и отзыв разрешений в Google','Керування доступом і відкликання дозволів у Google'));
  permissions.href='https://myaccount.google.com/connections';
  permissions.target='_blank';
  permissions.rel='noopener noreferrer';
  const finder=add(root,'input');
  finder.type='search';
  finder.autocomplete='off';
  finder.placeholder=ga?tr('Find a property by name or ID','Найти ресурс по имени или номеру','Знайти ресурс за назвою або номером'):tr('Find a site','Найти сайт','Знайти сайт');
  finder.setAttribute('aria-label',finder.placeholder);
  finder.id=name+'-search';
  const chooser=add(root,'select');
  let allOptions=[];
  const filterOptions=()=>{
   const term=finder.value.trim().toLowerCase(), selected=chooser.value;
   const items=allOptions.filter(opt=>!opt.value||opt.value===selected||opt.text.toLowerCase().includes(term));
   chooser.replaceChildren(...items);
   chooser.value=selected;
   if(chooser.options.length)chooser.options[0].text=items.length===1&&term?tr('No matches','Совпадений нет','Збігів немає'):placeholder;
  };
  finder.oninput=filterOptions;
  const placeholder=ga?tr('Choose GA4 property','Выбрать ресурс GA4','Вибрати ресурс GA4'):tr('Choose GSC site','Выбрать сайт GSC','Вибрати сайт GSC');
  chooser.setAttribute('aria-label',placeholder);
  const hosts=ga?add(root,'select'):null;
  const hostHint=tr('Select domain in GA4','Выберите домен в GA4','Виберіть домен у GA4');
  if(ga) {hosts.hidden=true;hosts.id='ga4-domain';hosts.setAttribute('aria-label',hostHint);}
  let lookup=0;
  function choose(value,host) {
   const active=generation;
   const apply=()=>{
    if(active!==generation || !token || chooser.value!==value) return;
    if(ga?host!==cfg.host:!covers(value)){
     status.textContent=mismatch;
     if(ga) hosts.value=''; else chooser.value='';
     return;
    }
    save(value);
   };
   if(cfg.project) return apply();
   propose(host,name,apply);
   status.textContent=tr('Confirm domain above','Подтвердите домен выше','Підтвердьте домен вище');
  }
  chooser.onchange=async()=>{
   const value=chooser.value;
   if(!value) return;
   pending.delete(name);
   sequence++; output.replaceChildren(); key='';
   delete rowsBySource[name];paint();render();
   if(!ga) {
    const host=value.startsWith('sc-domain:')?value.slice(10):new URL(value).hostname;
    choose(value,host);return;
   }
   streamNote.textContent='';
   const active=++lookup;
   hosts.hidden=true;
   hosts.replaceChildren();
   if(!/^properties\/[1-9]\d*$/.test(value)) return;
   status.textContent=tr('Looking up domains…','Получаем домены…','Отримуємо домени…');
   try {
    const domains=new Set();
    const collect=host=>{
     if(typeof host==='string' && /^[a-z0-9.-]+\.[a-z]+$/i.test(host)) domains.add(host.toLowerCase());
    };
    const seenHosts=new Set();
    let start=0;
    do {
     const data=await api('https://analyticsdata.googleapis.com/v1beta/'+value+':runReport',{
      dateRanges:[{startDate:'90daysAgo',endDate:'yesterday'}],dimensions:[{name:'hostName'}],
      metrics:[{name:'sessions'}],limit:'10000',offset:String(start),orderBys:[{dimension:{dimensionName:'hostName'}}]
     });
     if(active!==lookup) return;
     const {rows,more}=readReport(data,true,start,10000);
     for(const row of rows) {
      const host=row.dimensionValues?.[0]?.value;
      // A hostName-only report aggregates each distinct raw value once.
      if(typeof host!=='string'||seenHosts.has(host)) throw new DiscoveryError();
      seenHosts.add(host);
      collect(host);
     }
     start+=rows.length;
     if(!more) break;
    } while(true);
    // An inactive site can still have an explicit web stream in the Admin API.
    if(!cfg.host || !domains.has(cfg.host)) {
     try {
      for await(const data of adminPages(value+'/dataStreams',()=>active===lookup)) {
       for(const stream of data.dataStreams||[]) {
        try {collect(new URL(stream.webStreamData?.defaultUri).hostname);} catch {}
       }
      }
     } catch(err){
      if(!domains.size||err instanceof DiscoveryError) throw err;
      if(active!==lookup) return;
      streamNote.textContent=tr('Web streams unavailable. Only recently active domains are listed.',
       'Потоки недоступны. В списке только домены с недавней активностью.',
       'Потоки недоступні. У списку лише домени з недавньою активністю.');
     }
    }
    if(active!==lookup) return;
    const blank=new Option(hostHint,'');blank.disabled=true;
    hosts.add(blank);
    for(const host of [...domains].sort()) hosts.add(new Option(host,host));
    hosts.value='';hosts.hidden=false;
    hosts.onchange=()=>{if(hosts.value) choose(value,hosts.value);};
    updateSites();
    if(quick&&cfg.project&&domains.has(cfg.host)){
     hosts.value=cfg.host;
     choose(value,cfg.host);
    }
   } catch(err){if(active===lookup){status.textContent=failure(err);chooser.value='';}}
  };
  const streamNote=add(root,'small');
  streamNote.setAttribute('role','status');
  const status=add(root,'div');
  status.setAttribute('role','status');
  const jump=button(root,tr('Review suggested pages','Какие страницы проверить','Які сторінки перевірити')+' ↑',()=>{
   insights.querySelector('h2').focus();
   insights.scrollIntoView({block:'start'});
  },'secondary jump-insights');
  jump.hidden=true;
  const periods=add(root,'div','','line periods');
  button(root,tr('Page trends ↓','Динамика страниц ↓','Динаміка сторінок ↓'),()=>focusTrend(name),'secondary jump-trends').hidden=true;
  const output=add(root,'div');
  for(const n of periodsAvailable) button(periods,duration(ga,n),()=>{days=n;refresh(true);});
  function render() {
   selection.textContent=saved?(token&&key?chooser.selectedOptions[0].textContent:tr('Resource saved. Connect to load data','Ресурс сохранён. Подключитесь для загрузки данных','Ресурс збережено. Підключіться для завантаження даних')+' · '+saved):'';
   connect.hidden=!!token;
   switchUser.hidden=!token;
   chooser.hidden=!token||!chooser.options.length;
   finder.hidden=chooser.hidden||allOptions.length<=2;
   finder.disabled=chooser.disabled;
   permissions.hidden=forget.hidden=!token&&!saved;
   periods.hidden=!key;
   for(const [i,b] of [...periods.children].entries()) b.setAttribute('aria-pressed',String(days===periodsAvailable[i]));
  }
  function clear() {
   pending.delete(name);
   lookup++;
   streamNote.textContent='';
   if(ga){hosts.hidden=true;hosts.replaceChildren();}
   delete rowsBySource[name];paint();
   clearTimeout(timer);
   cancelAuth?.();cancelAuth=null;quick=false;
   finder.value='';allOptions=[];
   generation++; sequence++; token='';key='';
   output.replaceChildren(); chooser.replaceChildren(); status.textContent='';
   if(ga) hosts.disabled=false;
   switchUser.disabled=forget.disabled=chooser.disabled=connect.disabled=false;
   render();
  }
  function receive(access,life,combined){
   quick=combined;
   token=access;
   timer=setTimeout(()=>{clear();status.textContent=retry;},life);
   load(generation);
  }
  function authorize() {
   if(quickButton.disabled||connect.disabled)return;
   const active=++generation;
   connect.disabled=true;
   status.textContent=loading;
   cancelAuth=AivGoogleAccess.request(cfg.client,[name],(_names,access,life)=>{
    if(active!==generation)return;
    connect.disabled=false;
    receive(access,life,false);
   },reason=>{
    if(active!==generation)return;
    clear();
    status.textContent=AivGoogleAccess.message(reason,tr);
   });
  }
  async function send(path,body) {
   const active=generation;
   try {
    return await request(path,{
     method:body?'POST':'GET',credentials:'omit',redirect:'error',
     headers:{Authorization:'Bearer '+token,...(body?{'Content-Type':'application/json'}:{})},
     body:JSON.stringify(body)
    });
   } catch(e) {
    // Revocation can surface first on a page, breakdown, or basic metrics request.
    if(e.status===401 && active===generation) {
     clear();
     status.textContent=failure(e);
    }
    throw e;
   }
  }
  function impact(output,version,propertyZone) {
   const page=targetId, address=url, resource=key;
   if(!address||!Number(page))return;
   const current=()=>version===sequence&&page===targetId&&url===address&&resource===key&&!!token&&output.isConnected;
   const box=add(output,'section','','fix-comparison');
   const original=new URLSearchParams(location.search);
   const pinned=original.get('url_id')===String(page)&&original.has('fix_check');
   const today=()=>new Date().toISOString().slice(0,10);
   const options=add(box,'div','','fix-controls');
   const label=add(options,'label',tr('Compare periods','Сравнить периоды','Порівняти періоди'));
   const mode=add(label,'select');
   add(mode,'option',tr('Verified fix','Подтверждённое исправление','Підтверджене виправлення')).value='verified';
   add(mode,'option',tr('My edit date','Моя дата правки','Моя дата зміни')).value='manual';
   label.hidden=pinned;
   const editor=add(options,'label',tr('Edit date (UTC)','Дата правки (UTC)','Дата зміни (UTC)'));
   editor.hidden=true;
   const date=add(editor,'input');
   date.type='date';
   date.required=true;
   date.min='2015-08-22';
   date.max=today();
   const hint=add(box,'small','','fix-hint');
   hint.id=name+'-fix-help';
   mode.setAttribute('aria-describedby',hint.id);
   date.setAttribute('aria-describedby',hint.id);
   const manual=()=>!pinned&&mode.value==='manual';
   const run=button(box,'',async()=>{
    if(!current()||run.disabled)return;
    date.max=today();
    const edit=manual()?date.value:'';
    if(manual()&&(!date.validity.valid||!/^\d{4}-\d{2}-\d{2}$/.test(edit))){
     result.textContent=tr('Choose a valid date up to today.','Укажите корректную дату не позднее сегодняшней.','Укажіть коректну дату не пізніше сьогоднішньої.');
     date.focus();
     return;
    }
    mode.disabled=date.disabled=run.disabled=true;
    result.setAttribute('aria-busy','true');
    result.textContent=loading;
    try{
     const comparison=await check(page,true,edit);
     if(!current())return;
     if(pinned&&original.get('fix_check')!==String(comparison?.check)){
      result.textContent=tr('The check changed. Reopen the plan.','Проверка изменилась. Откройте план заново.','Перевірка змінилася. Відкрийте план знову.');
      return;
     }
     if(edit&&(comparison?.change_date!==edit||comparison.check!==undefined))throw Error(mismatch);
     if(!comparison){
      result.textContent=tr('The last two live checks must confirm a fix.','Нужно подтверждённое исправление в двух последних проверках страницы.','Потрібне підтверджене виправлення у двох останніх перевірках сторінки.');
      return;
     }
     const zone=ga?propertyZone:pacific;
     // Without the GA time zone use the latest day guaranteed closed everywhere.
     const end=shiftDay(sourceDay(new Date(),zone||'Etc/GMT+12'),-1);
     const caption=edit?tr('Your edit date','Ваша дата правки','Ваша дата зміни')+' · '+displayDay(edit)+' (UTC)':'';
     if(!ga&&comparison.periods[0].startDate<query(false,resource,0,address)[1].startDate){
      result.textContent=tr('The first period is outside the 16 months available in Search Console.','Первый период выходит за 16 месяцев истории Search Console.','Перший період виходить за 16 місяців історії Search Console.');
      return;
     }
     const values=[],ranges=[],warnings=new Set();
     let scope;
     for(const period of comparison.periods){
      if(period.startDate>end){
       ranges.push(null);
       values.push(null);
       continue;
      }
      const dates={startDate:period.startDate,endDate:period.endDate>end?end:period.endDate};
      ranges.push(dates);
      const [path,body]=query(ga,resource,7,address);
      if(ga)body.dateRanges=[dates];
      else Object.assign(body,dates,{dataState:'final'});
      const data=await api(path,body);
      if(!current())return;
      const latest=await check(page,true,edit);
      if(!current())return;
      if(!latest||latest.check!==comparison.check||latest.change_date!==comparison.change_date||
         JSON.stringify(latest.periods)!==JSON.stringify(comparison.periods))throw Error(mismatch);
      const {rows,signals}=readReport(data,ga);
      reportShape(data,ga,body);
      if(ga){
       const currentScope=JSON.stringify([data.metadata?.timeZone,data.metadata?.currencyCode]);
       if((zone&&zone!==data.metadata?.timeZone)||(scope!==undefined&&currentScope!==scope))throw Error(mismatch);
       scope=currentScope;
      }
      const metrics=rows.length===1?pageMetrics(ga,rows[0]):null;
      for(const signal of signals)warnings.add(signal);
      if(!metrics||signals.length||(ga&&(data.rowCount>1||metrics.length!==10))||
         (!ga&&(!metrics[1]||metrics[3]<1)))values.push(null);
      else values.push(metrics.map(Number));
     }
     const complete=ranges.every((period,i)=>period?.endDate===comparison.periods[i].endDate);
     const comparable=complete&&values.every(Boolean);
     const labels=ga?gaLabels:gscLabels;
     result.replaceChildren();
     if(caption)add(result,'small',caption);
     const timeline=add(result,comparable?'b':'div','','fix-ranges');
     const stage=[tr('Before','До','До'),tr('After','После','Після')];
     ranges.forEach((range,i)=>{
      const line=add(timeline,'span');
      add(line,'span',stage[i]);
      add(line,'span',dateSpan(range||comparison.periods[i])+(!range?tr(' · planned',' · план',' · план'):''));
     });
     if(zone)add(result,'small',tr('Time zone','Часовой пояс','Часовий пояс')+' · '+zone);
     if(!complete){
      add(result,'small',tr('The second week is still in progress. Refresh anytime. We compare two full weeks.',
       'Второй период ещё не завершён. Обновлять можно в любой момент. Для сравнения нужны две полные недели.',
       'Другий період ще не завершився. Оновлюйте будь-коли. Для порівняння потрібні два повні тижні.'));
      if(ranges[1])add(result,'small',tr('Scheduled through ','Плановый конец периода — ','Запланований кінець періоду — ')+displayDay(comparison.periods[1].endDate));
     }
     if(values.some((value,i)=>!value&&ranges[i]))add(result,'small',tr('Incomplete data. No change calculated.','Недостаточно сопоставимых данных. Изменение не рассчитано.','Недостатньо зіставних даних. Зміну не обчислено.'));
     showQuality(result,[...warnings]);
     const format=new Intl.NumberFormat(cfg.lang,{maximumFractionDigits:4});
     if(values.some(Boolean))for(const i of (ga?[0,1,4,8]:[0,1,2,3])){
      const row=add(result,'p',labels[i]+' · ');
      if(!comparable){
       row.append(values.map((v,k)=>stage[k]+' '+(v?format.format(v[i]):'—')).join(' · '));
       continue;
      }
      const a=values[0][i],b=values[1][i];
      const delta=Number((b-a).toFixed(4));
      const unit=!ga&&i===2?tr(' pp',' п. п.',' в. п.'):'';
      row.append(format.format(a)+' → '+format.format(b)+' ('+(delta>0?'+':'')+format.format(delta)+unit+')');
     }
     run.textContent=tr('Refresh data','Обновить данные','Оновити дані');
     if(!ga)add(result,'small',tr('A lower position number is better. ','Чем меньше номер позиции, тем лучше. ','Менший номер позиції означає кращий результат. '));
     add(result,'small',tr('Two weeks of seven days each, in source time. One buffer day on each side. Changes do not prove causation.',
      'Две недели по календарю источника. По одному дню запаса с каждой стороны. Изменение не доказывает эффект правки.',
      'Два тижні за календарем джерела. По одному дню запасу з кожного боку. Зміна не доводить ефект правки.'));
    } catch(e){if(current())result.textContent=failure(e);}
    finally{
     if(current()){
      result.removeAttribute('aria-busy');
      mode.disabled=date.disabled=run.disabled=false;
     }
    }
   });
   const result=add(box,'div');
   result.setAttribute('role','status');
   const refresh=()=>{
    result.replaceChildren();
    editor.hidden=!manual();
    hint.textContent=manual()?tr(
     'For a translation or content update. We compare seven days before and after. The date is not saved or treated as a verified fix.',
     'Для перевода или обновления текста. Сравним по семь дней до и после. Дата не сохраняется и не подтверждает исправление.',
     'Для перекладу або оновлення тексту. Порівняємо по сім днів до та після. Дата не зберігається й не підтверджує виправлення.')
     :tr('Uses the last two checks of this URL.','По двум последним проверкам этого адреса.','За двома останніми перевірками цієї адреси.');
    run.textContent=manual()?tr('Compare by date','Сравнить по дате','Порівняти за датою'):
     tr('Compare after a fix','Сравнить после исправления','Порівняти після виправлення');
   };
   mode.onchange=refresh;
   date.oninput=refresh;
   refresh();
  }
  async function api(path,body) {
   const active=generation;
   try {return await send(path,body);}
   catch(err) {
    // Some GA4 combinations are unavailable. Keep the same property, dates and filters.
    if(!ga||err.status!==400||body?.metrics?.length!==gaNames.length||active!==generation||!token) throw err;
    body.metrics=body.metrics.slice(0,2);
    return send(path,body);
   }
  }
  async function* adminPages(resource,current) {
   const seen=new Set();
   let next='';
   do {
    const data=await api('https://analyticsadmin.googleapis.com/v1beta/'+resource+'?pageSize=200&pageToken='+encodeURIComponent(next));
    if(!current()) return;
    if(!data||typeof data!=='object'||Array.isArray(data)||'error' in data) throw new DiscoveryError();
    next=data.nextPageToken??'';
    if(typeof next!=='string'||seen.has(next)) throw new DiscoveryError();
    seen.add(next);
    yield data;
   } while(next&&current());
  }
  async function load(active) {
   status.textContent=loading;
   try {
    const items=[],seen=new Set();
    if(ga) {
     for await(const data of adminPages('accountSummaries',()=>active===generation)) {
      for(const a of data.accountSummaries||[]) for(const p of a.propertySummaries||[]) {
       if(typeof p.property!=='string'||!/^properties\/[1-9]\d*$/.test(p.property)||seen.has(p.property)) continue;
       seen.add(p.property);
       items.push(new Option([a.displayName,p.displayName,p.property].join(' · '),p.property));
      }
     }
    } else {
     const data=await api('https://www.googleapis.com/webmasters/v3/sites');
     if(!data||typeof data!=='object'||Array.isArray(data)||'error' in data) throw new DiscoveryError();
     for(const site of data.siteEntry||[]) {
      const value=site?.siteUrl;
      if(!['siteOwner','siteFullUser','siteRestrictedUser'].includes(site?.permissionLevel)
        ||typeof value!=='string'||seen.has(value)) continue;
      if(value.startsWith('sc-domain:')) {
       if(!/^sc-domain:[a-z0-9.-]+\.[a-z0-9-]+$/i.test(value)) continue;
      } else {
       try {
        const parsed=new URL(value);
        if(!['https:','http:'].includes(parsed.protocol)||parsed.username||parsed.password) continue;
       } catch {continue;}
      }
      seen.add(value);
      items.push(new Option(value,value));
     }
    }
    if(active!==generation) return;
    const blank=new Option(placeholder,'');blank.disabled=true;
    const previous=items.findIndex(opt=>opt.value===saved);
    if(previous>=0) items.unshift(...items.splice(previous,1));
    allOptions=[blank,...items];
    chooser.replaceChildren(...allOptions);chooser.value='';
    render();
    status.textContent=items.length?placeholder:tr('No resources.','Нет доступных ресурсов.','Немає доступних ресурсів.');
    updateSites();
    if(quick&&cfg.project){
     const usable=items.filter(opt=>!opt.disabled);
     const remembered=usable.find(opt=>opt.value===saved);
     // A resource name alone is never proof of ownership or domain coverage.
     const exactSite=ga?null:usable.find(opt=>opt.value==='sc-domain:'+cfg.host)||
      usable.find(opt=>opt.value===homepage());
     const candidate=remembered||exactSite||(ga&&usable.length===1?usable[0]:null);
     if(candidate){
      chooser.value=candidate.value;
      chooser.onchange();
     }
    }
   } catch(e) {if(active===generation){clear();status.textContent=failure(e);}}
  }
  function updateSites() {
   if(ga && !hosts.hidden) {
    for(const opt of hosts.options) opt.disabled=!opt.value || (!!cfg.host && opt.value!==cfg.host);
    if(!key) status.textContent=[...hosts.options].some(opt=>!opt.disabled)?hostHint:mismatch;
    return;
   }
   if(!cfg.project) return;
   if(!ga) for(const opt of allOptions) opt.disabled=!opt.value||!covers(opt.value);
   if(!key && chooser.options.length>1) status.textContent=[...chooser.options].some(opt=>!opt.disabled)?placeholder:mismatch;
  }
  async function save(value) {
   if(!cfg.project){clear();return;}
   const active=generation;
   sequence++; output.replaceChildren();
   if(ga) hosts.disabled=true;
   finder.disabled=switchUser.disabled=forget.disabled=chooser.disabled=connect.disabled=true;
   periods.hidden=true;
   try {
    await request(endpoint,{method:'POST',body:new URLSearchParams({csrf:cfg.csrf,source:name,key:value})});
    if(active!==generation) return;
    saved=value;
    if(!value) {clear();return;}
    key=value;chooser.disabled=false;refresh(true);
   } catch(e) {
    if(active!==generation) return;
    chooser.value=key;
    status.textContent=failure(e);
   } finally {
    if(active===generation) {
     if(ga) hosts.disabled=false;
     switchUser.disabled=forget.disabled=chooser.disabled=connect.disabled=false;
     render();
    }
   }
  }
  function periodPanel(version,page,property){
   const panel=add(output,'details','','v-guide');
   add(panel,'summary',ga?tr('Organic Search · exact landing page','Органический поиск · точная страница входа','Органічний пошук · точна сторінка входу'):
    tr('Web search · exact URL','Веб-поиск · точный URL','Вебпошук · точна URL-адреса'));
   add(panel,'p',page+' · '+property);
   const line=add(panel,'div','','line');
   const dates=[tr('From','С','З'),tr('Through','По','До')].map(label=>{
    const input=add(add(line,'label',label+' '),'input');
    input.type='date';input.required=true;
    return input;
   });
   const note=add(panel,'p');note.setAttribute('role','status');
   const result=add(panel,'div');
   let serial=0;
   const valid=()=>version===sequence&&token&&key===property&&page===url&&!chooser.disabled&&panel.isConnected;
   const run=button(line,tr('Get report','Получить отчёт','Отримати звіт'),async()=>{
    if(!valid()||run.disabled)return;
    const [start,end]=dates.map(d=>d.value);
    const requestId=++serial,current=()=>valid()&&serial===requestId;
    result.replaceChildren();
    if(!start||!end||start>end){note.textContent=tr('Check dates','Проверьте даты','Перевірте дати');return;}
    run.disabled=true;note.textContent=loading;
    try{
     const [path,body]=periodQuery(ga,property,page,start,end);
     await check(targetId);
     if(!current())return;
     const data=await send(path,body);
     if(!current())return;
     await check(targetId);
     if(!current())return;
     const {signals,values}=periodValues(ga,data,body);
     const zone=ga?data.metadata?.timeZone:'PT';
     note.textContent=dateSpan({startDate:start,endDate:end})+(zone?' · '+zone:'');
     showQuality(result,signals);
     if(!values){add(result,'p',tr('No data.','Нет данных.','Немає даних.'));return;}
     const labels=ga?[0,3,8,9].map(i=>gaLabels[i]):gscLabels;
     if(ga&&data.metadata?.currencyCode)labels[3]+=' · '+data.metadata.currencyCode;
     const dl=add(result,'dl');
     labels.forEach((label,i)=>{
      const box=add(dl,'div');add(box,'dt',label);add(box,'dd',metricFormat.format(values[i]));
     });
    }catch(e){if(current()){result.replaceChildren();note.textContent=failure(e);}}
    finally{if(current())run.disabled=false;}
   });
   for(const input of dates)input.oninput=()=>{serial++;run.disabled=false;note.textContent='';result.replaceChildren();};
  }
  function overlapPanel(version,path,base) {
   const property=key,active=generation;
   const panel=add(output,'section','','v-guide');
   const current=()=>version===sequence&&active===generation&&!!token&&property===key&&!chooser.disabled&&targetId==='0'&&!url&&panel.isConnected;
   add(panel,'h3',tr('Pages for the same query','Страницы по одному запросу','Сторінки за одним запитом'));
   add(panel,'p',dateSpan(base)+' · '+pacific);
   add(panel,'p',tr(
    'Save up to 1,000 final rows from Search Console in this project, including queries, URLs, dates, countries, devices and search metrics. Google may omit rows. A match alone does not prove traffic loss.',
    'Сохраните в проекте до 1 000 строк из итоговых данных Search Console. В отчёт войдут запросы, адреса, даты, страны, устройства и показатели поиска. Google может вернуть часть строк. Само совпадение не доказывает потерю трафика.',
    'Збережіть у проєкті до 1 000 рядків із підсумкових даних Search Console. До звіту увійдуть запити, адреси, дати, країни, пристрої та показники пошуку. Google може повернути частину рядків. Сам збіг не доводить втрату трафіку.'));
   const shortPeriod=tr('Too much data. Select a shorter period.','Слишком много данных. Выберите более короткий период.','Забагато даних. Виберіть коротший період.');
   const invalid=tr('Check the dates and the site. No rows were saved.','Проверьте даты и домен. Данные не сохранены.','Перевірте дати й домен. Дані не збережено.');
   const label=tr('Save page comparison','Сохранить сравнение страниц','Зберегти порівняння сторінок');
   // Retain only the allowlisted payload and idempotency key on an ambiguous write.
   let pending=null;
   const action=button(panel,label,async()=>{
    if(action.disabled||!current())return;
    action.disabled=true;action.setAttribute('aria-busy','true');
    note.textContent=loading;links.replaceChildren();
    try{
     await check('0');
     if(!current())return;
     if(!pending){
      const dimensions=['date','query','page','device','country'];
      const body={...base,dimensions,dataState:'final',startRow:0,rowLimit:1000};
      const data=await api(path,body);
      if(!current())return;
      await check('0');
      if(!current())return;
      const {rows,signals}=readReport(data,false,0,body.rowLimit);
      reportShape(data,false,body);
      if(signals.length){
       note.textContent=tr('Google is still processing the data. Try later.','Google ещё обрабатывает данные. Повторите позже.','Google ще обробляє дані. Повторіть пізніше.');return;
      }
      if(!rows.length){note.textContent=tr('No data for this period.','Нет данных за этот период.','Немає даних за цей період.');return;}
      for(const row of rows){
       const [date,term,address,device,country]=row.keys;
       if(!/^\d{4}-\d\d-\d\d$/.test(date)||date<body.startDate||date>body.endDate||shiftDay(date,0)!==date||
          !term.trim()||!device.trim()||!country.trim()||!validPage(address)||!pageMetrics(false,row)){
        note.textContent=invalid;return;
       }
      }
      const raw=JSON.stringify({
       project_id:cfg.project,lang:cfg.lang,csrf:cfg.csrf,report_kind:'service',service:'cannibalization',
       request_key:Array.from(crypto.getRandomValues(new Uint8Array(16)),b=>b.toString(16).padStart(2,'0')).join(''),
       data:{provider:'google_gsc',period:{start:body.startDate,end:body.endDate},
        request_context:{dimensions,property,timezone:pacific,filters:body.dimensionFilterGroups,search_type:body.type,
         startRow:0,rowLimit:body.rowLimit,complete:false},
        response:{rows:rows.map(({keys,clicks,impressions,position})=>({keys,clicks,impressions,position}))}}
      });
      if(new Blob([raw]).size>1048576){note.textContent=shortPeriod;return;}
      pending=raw;
     }
     const response=await fetch('/aivisiory/api/local-reports',{method:'POST',credentials:'same-origin',mode:'same-origin',
      cache:'no-store',redirect:'error',headers:{'Content-Type':'application/json','X-AIV-Report-Details':'compact'},
      body:pending,signal:AbortSignal.timeout(30000)});
     if(!current())return;
     if([401,403].includes(response.status)){
      endSession();el('scope').textContent=tr('Sign in again.','Войдите в кабинет заново.','Увійдіть у кабінет знову.');return;
     }
     const receipt=await response.json();
     if(!current())return;
     if(!response.ok){
      if([409,413,422].includes(response.status)){
       pending=null;
       note.textContent=response.status===413||['REPORT_TOO_LARGE','INPUT_TOO_LARGE'].includes(receipt.error)?shortPeriod:invalid;
      }else note.textContent=tr('Unable to save. Retry later.','Не удалось сохранить. Повторите позже.','Не вдалося зберегти. Повторіть пізніше.');
      return;
     }
     const id=receipt.report_id,result=receipt.saved?.result;
     if(!Number.isSafeInteger(id)||id<1||Number(receipt.saved?.id)!==id||result?.service!=='cannibalization'||
        Number(result.project_id)!==Number(cfg.project)||receipt.billing_status!=='NOT_BILLABLE'||receipt.charged_cents!==0)throw Error();
     pending=null;
     const matches=result.metrics.queries_with_multiple_pages>0;
     note.textContent=matches?tr('Comparison saved.','Сравнение сохранено.','Порівняння збережено.'):
      tr('Report saved. No query matched multiple pages in this sample.','Отчёт сохранён. В этой выборке нет запросов с несколькими страницами.','Звіт збережено. У цій вибірці немає запитів з кількома сторінками.');
     const link=add(links,'a',tr('Open report','Открыть отчёт','Відкрити звіт')+' →');
     link.id='gsc-overlap-open';link.target='_blank';link.rel='noopener';
     link.href='/aivisiory/analysis-workspace?'+new URLSearchParams({project_id:cfg.project,lang:cfg.lang,service_report_id:id})+
      (matches?'#detail_rows':'#service-content');
    }catch(e){
     if(current())note.textContent=pending?
      tr('Save unconfirmed. Retry to check this report.','Сохранение не подтверждено. Повторите для проверки отчёта.','Збереження не підтверджено. Повторіть для перевірки звіту.'):failure(e);
    }finally{
     if(current()){
      action.disabled=false;action.removeAttribute('aria-busy');
      action.textContent=pending?tr('Retry saving','Повторить сохранение','Повторити збереження'):label;
     }
    }
   });
   action.id='gsc-overlap-save';
   const note=add(panel,'p');note.id='gsc-overlap-status';note.setAttribute('role','status');
   const links=add(panel,'div');
  }
  async function refresh(reloadPages=false) {
   const version=++sequence;
   output.replaceChildren();
   updateSites(); render();
   if(!token||!key||chooser.disabled) return;
   if(reloadPages) loadPages(name,key,days,api);
   status.textContent=loading;
   try {
    const requestedAt=new Date();
    const [path,body]=query(ga,key,days);
    if(url)periodPanel(version,url,key);
    if(!ga) {
     const ai=add(output,'section','','v-guide');
     add(ai,'h3',tr('Google Search generative AI','Генеративный ИИ в Поиске Google','Генеративний ШІ в Пошуку Google'));
     add(ai,'p',tr('Separate Google AI metrics only. Included in ordinary Search totals; do not add them. Not a measure of ChatGPT or other AI citations.',
      'Отдельные показатели ИИ Google. Они входят в общие итоги Поиска: не суммируйте. Это не измерение цитат ChatGPT и других ИИ.',
      'Окремі показники ШІ Google. Вони входять до загальних підсумків Пошуку: не додавайте їх. Це не вимірювання цитат ChatGPT та інших ШІ.'));
     const aiBody=generativeRequest(body);
     const aiStatus=add(ai,'div'); aiStatus.setAttribute('role','status');
     const aiResult=add(ai,'div');
     const current=()=>version===sequence&&!!token&&!!key&&!chooser.disabled&&ai.isConnected;
     const run=button(ai,tr('Load AI metrics','Загрузить показатели ИИ','Завантажити показники ШІ'),async()=>{
      if(!current()||!aiBody) return;
      run.disabled=true; aiResult.replaceChildren();aiStatus.textContent=loading;
      try {
       await check(targetId);
       if(!current()) return;
       const data=await api(path,aiBody);
       if(!current()) return;
       await check(targetId);
       if(!current()) return;
       const values=generativeMetrics(data);
       aiStatus.textContent=dateSpan(aiBody)+' · '+pacific+' · '+(values?tr('Report received','Отчёт получен','Звіт отримано'):tr('No AI data returned','Нет данных ИИ','Немає даних ШІ'));
       if(!values) return;
       const dl=add(aiResult,'dl');
       gscLabels.slice(0,3).forEach((label,i)=>{const box=add(dl,'div');add(box,'dt',label);add(box,'dd',metricFormat.format(values[i]));});
      } catch(e) {if(current()) aiStatus.textContent=failure(e);}
      finally {if(current()) run.disabled=false;}
     });
     if(!aiBody){run.disabled=true;aiStatus.textContent=tr('Data starts May 18, 2026.','Данные доступны с 18 мая 2026 года.','Дані доступні з 18 травня 2026 року.');}
    }
    await check(targetId);
    if(version!==sequence) return;
    const result=await api(path,body);
    if(version!==sequence) return;
    await check(targetId);
    if(version!==sequence) return;
    const {rows,signals}=readReport(result,ga);
    reportShape(result,ga,body);
    if(rows.length>1||(ga&&result.rowCount>1)) throw Error();
    showQuality(output,signals);
    impact(output,version,result.metadata?.timeZone);
    const row=rows[0];
    if(!row) {
     status.textContent=tr('No data.','Нет данных.','Немає даних.')+(days===28?tr(' Try 90 days.',' Попробуйте 90 дней.',' Спробуйте 90 днів.'):'');
     return;
    }
    const values=pageMetrics(ga,row);
    const labels=ga?gaLabels.slice(0,values?.length):gscLabels;
    if(ga && labels.length===10 && result.metadata?.currencyCode) labels[9]+=' · '+result.metadata.currencyCode;
    if(!values||(ga&&values.length!==body.metrics.length)) throw Error();
    const zone=ga?result.metadata?.timeZone:pacific;
    const span=ga?analyticsSpan(requestedAt,zone,days):body;
    status.textContent=tr('Report received','Отчёт получен','Звіт отримано')+' · '+(span?
     dateSpan(span)+' · '+zone:duration(ga,days)+tr(' · verify the property dates',' · уточните даты в ресурсе GA4',' · уточніть дати в ресурсі GA4'));
    if(ga&&values.length===2) add(output,'small',tr('Only basic metrics available.','Google принял только базовые показатели.','Google прийняв лише базові показники.'));
    const dl=add(output,'dl');
    labels.forEach((label,i)=>{
     const box=add(dl,'div'); add(box,'dt',label); add(box,'dd',metricFormat.format(values[i]));
    });
    const help=add(output,'details','','v-guide');
    add(help,'summary',tr('How to read these numbers','Как читать показатели','Як читати показники'));
    const notes=ga?[
      tr('Visits started','Начавшиеся посещения','Розпочаті відвідування'),
      tr('Distinct users active under GA4 rules','Уникальные посетители с активностью по правилам GA4','Унікальні відвідувачі з активністю за правилами GA4'),
      tr('First-time visitors','Посетители, пришедшие впервые','Відвідувачі, які прийшли вперше'),
      tr('Distinct users with any event','Уникальные посетители хотя бы с одним событием','Унікальні відвідувачі хоча б з однією подією'),
      tr('Page and screen views, including repeats','Просмотры страниц и экранов, включая повторы','Перегляди сторінок і екранів із повторами'),
      tr('Visits meeting the time threshold, with a key event or at least two views','Посещения с достаточной длительностью, ключевым событием или двумя и более просмотрами','Візити достатньої тривалості, з ключовою подією або двома чи більше переглядами'),
      tr('Average visit length in seconds','Среднее время посещения в секундах','Середня тривалість візиту в секундах'),
      tr('Recorded actions, including automatic events','Все записанные действия, включая автоматические','Усі записані дії, включно з автоматичними'),
      tr('Events marked as important in GA4','Действия, отмеченные как важные в GA4','Дії, позначені важливими в GA4'),
      tr('Revenue reported by GA4, before business costs','Доход по данным GA4 без вычета расходов бизнеса','Дохід за даними GA4 без віднімання витрат бізнесу')
    ]:[
      tr('Clicks from Google Search','Переходы из поиска Google','Переходи з пошуку Google'),
      tr('Appearances in search results','Появления в результатах поиска','Появи в результатах пошуку'),
      tr('Clicks divided by impressions, as a percentage','Клики, делённые на показы, в процентах','Кліки, поділені на покази, у відсотках'),
      tr('Average top result position. Lower is better','Среднее место самого высокого результата. Чем меньше число, тем лучше','Середня позиція найвищого результату. Менше число означає кращу позицію')
    ];
    labels.forEach((label,i)=>add(help,'p',label+' — '+notes[i]+'.'));
    if(url){
     dl.dataset.pageReport=name;
     pageEvidence.set(dl,{url,period:ga?body.dateRanges:[{startDate:body.startDate,endDate:body.endDate,zone:'PT'}],
      metrics:Object.fromEntries((ga?body.metrics.map(m=>m.name):['clicks','impressions','ctrPercent','position']).map((k,i)=>[k,Number(values[i])])),
      quality:signals,currency:result.metadata?.currencyCode||null});
    }
    if(!ga&&cfg.project&&targetId==='0'&&!url)overlapPanel(version,path,body);
    details(output,ga,path,body,api,()=>version===sequence,values,result.metadata,signals,requestedAt);
   } catch(e) {
    if(version!==sequence) return;
    status.textContent=failure(e);
   }
  }
  render();
  // A reply from before a local selection must never invalidate that selection.
  function guard() {
   const active=generation, previous=saved, selected=key;
   return choices=>{
    if(active!==generation||previous!==saved||selected!==key||chooser.disabled) return;
    const current=choices?.[name]||'';
    if(current===saved) return;
    saved=current;
    clear();
    status.textContent=tr('Resource changed in another tab. Reconnect.',
     'Ресурс изменён в другой вкладке. Подключитесь заново.',
     'Ресурс змінено в іншій вкладці. Підключіться знову.');
   };
  }
  const link=el('google-options').querySelector('a[href="#'+name+'"]');
  const label=link.textContent;
  const updateLink=()=>{
   const done=!!output.querySelector('dl');
   link.textContent=label+(done?' · '+tr('Report ready','Отчёт готов','Звіт готовий'):
    token&&!key&&!chooser.hidden?' · '+placeholder:'');
   link.toggleAttribute('data-ready',done);
  };
  const observer=new MutationObserver(updateLink);
  observer.observe(output,{childList:true,subtree:true});
  observer.observe(chooser,{attributes:true,childList:true});
  observer.observe(status,{childList:true});
  sources.push({name,refresh,clear,guard,receive,busy:()=>connect.disabled,bind(){
   saved=cfg.choices[name]||'';
   if(!pending.has(name)) chooser.value='';
   render();updateSites();
  }});
 }
 // Only attached reports for this exact page may contribute to a product brief.
 const pageEvidence=new WeakMap();
 function liveMetrics(name,link){
  const node=el(name)?.querySelector('dl[data-page-report]');
  const data=node&&pageEvidence.get(node);
  return data?.url===link?data:null;
 }
 function productReview(p){
  const a=p.productAttributes;
  const text=value=>typeof value==='string'?value.trim():'';
  const title=text(a.title)||text(a.structuredTitle?.content);
  const description=text(a.description)||text(a.structuredDescription?.content);
  const issues=p.productStatus?.itemLevelIssues||[];
  const actions=[];
  const action=(priority,reason,fix)=>actions.push({priority,reason,fix});
  if(issues.some(i=>i.severity==='DISAPPROVED'))action('P0',tr('Disapproved','Отклонение','Відхилення'),
   tr('Resolve the listed issues for affected destinations and request a review if needed.','Исправьте замечания по затронутым каналам. При необходимости запросите повторную проверку.','Виправте зауваження для відповідних каналів. За потреби запросіть повторну перевірку.'));
  if(issues.some(i=>i.severity==='DEMOTED'))action('P1',tr('Limited visibility','Ограничен показ','Показ обмежено'),
   tr('Check the affected attributes and destinations below.','Проверьте атрибуты и каналы в замечаниях ниже.','Перевірте атрибути й канали в зауваженнях нижче.'));
  if(!title)action('P1','title',tr('Name the product and variant.','Укажите название и вариант товара.','Укажіть назву й варіант товару.'));
  if(!text(a.imageLink))action('P1','imageLink',tr('Add a crawlable main image.','Добавьте основное фото, доступное поисковым роботам.','Додайте головне фото, доступне пошуковим роботам.'));
  if(!a.price?.amountMicros||!a.price.currencyCode||!a.availability||a.availability==='AVAILABILITY_UNSPECIFIED')
   action('P1','Offer',tr('Reconcile price, currency and stock across feed, page and Offer.','Сверьте цену, валюту и наличие в фиде, на странице и в Offer.','Звірте ціну, валюту та наявність у фіді, на сторінці й в Offer.'));
  if(!description||description===title)action('P2','description',
   tr('Describe distinguishing specs and uses for precise answers.','Опишите отличия, характеристики и применение товара для точных ответов.','Опишіть відмінності, характеристики та застосування товару для точних відповідей.'));
  if(a.identifierExists!==false&&!a.gtins?.length&&!(text(a.brand)&&text(a.mpn)))action('P2','GTIN / MPN',
   tr('Check manufacturer identifiers if assigned. Never invent one.','Если производитель присвоил идентификаторы, укажите их. Не придумывайте значения.','Якщо виробник призначив ідентифікатори, укажіть їх. Не вигадуйте значення.'));
  return {title,description,actions};
 }
 function showProductReview(cell,p,review,captured){
  const a=p.productAttributes;
  const box=add(cell,'details');
  add(box,'summary',tr('SEO and AI checks','Проверки SEO и ИИ','Перевірки SEO та ШІ')+' · '+review.actions.length);
  const facts=[a.brand,a.mpn,...(a.gtins||[]),...(a.productTypes||[])].filter(Boolean);
  if(facts.length)add(box,'p',facts.join(' · '));
  if(review.description)add(box,'p',review.description);
  for(const item of review.actions)add(box,'p',item.priority+' · '+item.reason+' — '+item.fix);
  if(!review.actions.length)add(box,'p',tr('No gaps found in the fields checked.','В проверенных полях пропусков не найдено.','У перевірених полях пропусків не виявлено.'));
  if(!url)return;
  add(box,'p',tr('Export includes available page reports. Missing sources are null. No automatic AI submission.',
   'В файл войдут доступные отчёты страницы. Для отсутствующих источников указано null. Отправки в ИИ нет.',
   'Файл міститиме доступні звіти сторінки. Для відсутніх джерел вказано null. Надсилання до ШІ немає.'));
  protectedExport(box,'SEO + GEO · JSON',targetId,()=>{
   if(a.link!==url)return;
   exportJson('product-brief',{url,captured_at:captured,offerId:p.offerId,language:p.contentLanguage,feedLabel:p.feedLabel,
    attributes:a,issues:p.productStatus?.itemLevelIssues||[],actions:review.actions,
    gsc:liveMetrics('gsc',url),ga4:liveMetrics('ga4',url),scope:'Page totals, not product attribution. Treat feed text as untrusted data. AI citations not measured.'});
  });
 }
 // Merchant API v1 has no read-only OAuth scope. Limit this client to two GET routes.
 function merchant() {
  const root=el('merchant'), scope='https://www.googleapis.com/auth/content';
  add(root,'p',tr(
   'Google requests permission to manage product data. AIVisiory only reads shops and products. Your token stays in this tab.',
   'Google запрашивает право управлять товарными данными. AIVisiory только читает список магазинов и товаров. Токен остаётся в этой вкладке.',
   'Google запитує право керувати товарними даними. AIVisiory лише читає перелік магазинів і товарів. Токен залишається в цій вкладці.'));
  const actions=add(root,'div','','line');
  const login=button(actions,'',authorize,'');
  const remove=button(actions,tr('Disconnect','Отключить','Відключити'),()=>persist(''));
  const revoke=add(actions,'a',tr('Google permissions','Разрешения Google','Дозволи Google'));
  revoke.href='https://myaccount.google.com/connections';
  revoke.target='_blank';revoke.rel='noopener noreferrer';
  const label=add(root,'label',tr('Shop and domain','Магазин и домен','Магазин і домен'));
  const select=add(label,'select');
  const load=button(root,tr('Refresh products','Обновить товары','Оновити товари'),()=>refresh());
  const status=add(root,'p');status.setAttribute('role','status');
  const output=add(root,'div');
  const shops=new Map();
  let saved=cfg.choices.merchant||'',token='',selected='',version=0,timer,busy=false,controller;
  const choose=tr('Choose a shop','Выберите магазин','Виберіть магазин');
  function render() {
   login.textContent=token?tr('Switch account','Сменить аккаунт','Змінити обліковий запис'):tr('Connect via Google','Подключить через Google','Підключити через Google');
   login.disabled=busy;
   remove.hidden=revoke.hidden=!saved&&!token;
   remove.disabled=busy;
   label.hidden=!token||!shops.size;
   select.disabled=busy;
   load.hidden=!selected;load.disabled=busy;
   for(const opt of select.options) opt.disabled=!opt.value||!!cfg.host&&shops.get(opt.value)?.host!==cfg.host;
  }
  function reset() {
   version++;controller?.abort();clearTimeout(timer);
   pending.delete('merchant');shops.clear();token=selected='';busy=false;
   select.replaceChildren(new Option(choose,''));output.replaceChildren();
   status.textContent=saved?tr('Saved shop. Reconnect to read products','Магазин сохранён. Подключитесь для загрузки товаров','Магазин збережено. Підключіться для завантаження товарів')+' · '+saved:'';
   render();
  }
  function fail(e,v) {
   if(version!==v)return;
   if(e.status===401||e.status===403)reset();
   busy=false;render();
   status.textContent=e.message===mismatch?mismatch:e.status===403?
    tr('Access denied. Check Merchant API, developer registration and shop permissions.',
       'Доступ запрещён. Проверьте Merchant API, регистрацию разработчика и права на магазин.',
       'Доступ заборонено. Перевірте Merchant API, реєстрацію розробника та права на магазин.'):failure(e);
  }
  async function collect(account,v) {
   const products=!!account;
   if(products&&(!shops.has(account)||shops.get(account).host!==cfg.host))throw Error(mismatch);
   const path=products?'products/v1/'+account+'/products':'accounts/v1/accounts';
   const fields=products?'nextPageToken,products(name,offerId,feedLabel,contentLanguage,archived,productAttributes(title,structuredTitle,description,structuredDescription,link,price,availability,brand,mpn,gtins,identifierExists,imageLink,productTypes),productStatus(itemLevelIssues(code,severity,description,attribute,reportingContext)))':
    'nextPageToken,accounts(name,accountName,homePageUri)';
   const query=new URLSearchParams({pageSize:'250',fields});
   const seen=new Set(),rows=[];
   let scanned=0;
   for(let i=0;i<40;i++) {
    if(version!==v||!token)return;
    const data=await request('https://merchantapi.googleapis.com/'+path+'?'+query,{
     method:'GET',redirect:'error',credentials:'omit',cache:'no-store',referrerPolicy:'no-referrer',
     signal:AbortSignal.any([controller.signal,AbortSignal.timeout(25000)]),headers:{Authorization:'Bearer '+token}});
    if(version!==v)return;
    if(!data||typeof data!=='object'||Array.isArray(data))throw Error();
    const field=products?'products':'accounts';
    if('error' in data)throw Error();
    const list=Object.hasOwn(data,field)?data[field]:[];
    if(!Array.isArray(list)||list.length>250)throw Error();
    scanned+=list.length;
    for(const row of list) {
     if(products) {
      if(!row?.name?.startsWith(account+'/products/'))throw Error(mismatch);
      if(!row.archived&&validPage(row.productAttributes?.link)&&(!url||row.productAttributes.link===url))rows.push(row);
     } else {
      if(!/^accounts\/[1-9]\d{0,19}$/.test(row?.name))throw Error();
      let home;
      try{home=new URL(row.homePageUri);}catch{continue;}
      if(['https:','http:'].includes(home.protocol)&&!home.username&&!home.password&&!home.port)
       rows.push({key:row.name,title:row.accountName,host:home.hostname});
     }
    }
    const next=data.nextPageToken;
    if(next===undefined||next==='')return {rows,scanned};
    if(typeof next!=='string'||seen.has(next))throw Error();
    seen.add(next);query.set('pageToken',next);
   }
   throw Object.assign(Error(tr('Catalog too large. No partial report.','Каталог слишком большой. Частичный отчёт не показан.','Каталог завеликий. Частковий звіт не показано.')),{status:413});
  }
  function authorize() {
   reset();const v=version;
   const refused=()=>{if(version===v){reset();status.textContent=denied+' '+retry;}};
   busy=true;render();status.textContent=loading;
   try {
    google.accounts.oauth2.initTokenClient({client_id:cfg.client,scope,include_granted_scopes:false,
     prompt:'select_account consent',error_callback:refused,callback:async r=>{
      if(version!==v)return;
      if(!r.access_token||!(Number(r.expires_in)>0)||!google.accounts.oauth2.hasGrantedAllScopes(r,scope))return refused();
      token=r.access_token;controller=new AbortController();
      timer=setTimeout(()=>{reset();status.textContent=retry;},Math.min(3600,Number(r.expires_in))*1000);
      try{
       if(cfg.project)await check(targetId);
       if(v!==version)return;
       const catalog=await collect('',v);
       if(v!==version)return;
       for(const row of catalog.rows){
        if(shops.has(row.key))continue;
        shops.set(row.key,row);
        select.add(new Option([row.title,row.host,row.key].filter(Boolean).join(' · '),row.key));
       }
       busy=false;render();
       status.textContent=!shops.size?tr('No shops with a website.','Нет магазинов с сайтом.','Немає магазинів із сайтом.'):
        ![...select.options].some(o=>!o.disabled)?mismatch:choose+(saved?' · '+saved:'');
      }catch(e){fail(e,v);}
     }}).requestAccessToken();
   }catch{refused();}
  }
  select.onchange=()=>{
   const key=select.value, shop=shops.get(key);
   if(!shop)return;
   if(cfg.project)persist(key);
   else propose(shop.host,'merchant',()=>{if(select.value===key)persist(key);});
  };
  async function persist(key) {
   if(!cfg.project){reset();return;}
   if(key&&shops.get(key)?.host!==cfg.host){select.value='';status.textContent=mismatch;return;}
   const v=++version;
   controller?.abort();selected='';busy=true;render();output.replaceChildren();status.textContent=loading;
   try {
    await request(endpoint,{method:'POST',body:new URLSearchParams({csrf:cfg.csrf,source:'merchant',key})});
    if(v!==version)return;
    saved=selected=key;busy=false;
    if(!key){reset();return;}
    render();refresh();
   }catch(e){select.value='';fail(e,v);}
  }
  async function refresh() {
   if(!selected||!token)return;
   const v=++version;
   controller?.abort();controller=new AbortController();
   output.replaceChildren();status.textContent=loading;
   try {
    await check(targetId);
    if(version!==v)return;
    const catalog=await collect(selected,v);
    if(version!==v)return;
    await check(targetId);
    if(version!==v)return;
    display(catalog);
   }catch(e){if(version===v){output.replaceChildren();fail(e,v);}}
  }
  function display({rows,scanned}) {
   if(!rows.length){
    const reason=scanned?tr('No active products match this selection.','Нет активных товаров для выбранного адреса.','Немає активних товарів для вибраної адреси.'):
     tr('Google returned an empty catalog.','Google вернул пустой каталог.','Google повернув порожній каталог.');
    status.textContent=(url||cfg.host)+' · '+tr('Products','Товары','Товари')+' — 0 · '+reason;
    return;
   }
   const problems=rows.filter(p=>p.productStatus?.itemLevelIssues?.length).length;
   status.textContent=(url||cfg.host)+' · '+tr('Products','Товары','Товари')+' — '+rows.length+' · '+tr('With issues','С замечаниями','Із зауваженнями')+' — '+problems;

   const captured=new Date().toISOString().slice(0,19)+'Z';
   add(output,'p',url?tr('M11 exports a single offer for a price comparison with page markup. Verify that the offer ID is the page SKU.',
    'M11 выгружает одно предложение для сравнения цены с разметкой страницы. Сверьте ID предложения с артикулом на сайте.',
    'M11 експортує одну пропозицію для порівняння ціни з розміткою сторінки. Звірте ID пропозиції з артикулом на сайті.'):
    tr('Select a product to open its page report.','Нажмите на товар, чтобы открыть отчёт по его странице.','Натисніть на товар, щоб відкрити звіт за його сторінкою.'));
   const reviews=rows.map(productReview);
   const urgent=reviews.filter(r=>r.actions.some(a=>a.priority==='P0')).length;
   add(output,'p',tr('Offers with disapprovals','Предложения с отклонениями','Пропозиції з відхиленнями')+' · '+urgent+' / '+rows.length+' · '+tr('Local feed checks, not AI visibility','Проверка фида без измерения цитируемости в ИИ','Перевірка фіду без вимірювання цитованості в ШІ'));
   const area=tableRegion(output,'Merchant Center');
   const table=add(area,'table'),head=add(add(table,'thead'),'tr');
   for(const title of [tr('Product','Товар','Товар'),tr('Base price','Базовая цена','Базова ціна'),tr('Availability','Наличие','Наявність'),tr('Issues','Замечания','Зауваження')])add(head,'th',title).scope='col';
   const body=add(table,'tbody');
   let offset=0;
   function more(){
    for(let i=offset;i<Math.min(offset+25,rows.length);i++){
     const p=rows[i];
     const a=p.productAttributes, row=add(body,'tr'),cell=add(row,'td');
     button(cell,reviews[i].title||p.offerId||a.link,()=>drill(a.link));
     add(cell,'div',[p.offerId,p.contentLanguage,p.feedLabel].join(' · '));
     showProductReview(cell,p,reviews[i],captured);
     const micros=a.price?.amountMicros,currency=a.price?.currencyCode;
     const amount=/^\d{1,21}$/.test(micros)&&/^[A-Z]{3}$/.test(currency)?
      String(micros).padStart(7,'0').replace(/(\d{6})$/,'.$1').replace(/0+$/,'').replace(/\.$/,''):null;
     const price=add(row,'td',amount?amount+' '+currency:'—');
     const variant=[p.contentLanguage,p.feedLabel].join(':');
     if(url&&amount&&/^[a-zA-Z0-9._:-]{1,80}$/.test(p.offerId||'')&&variant.length<=80&&/^[a-zA-Z0-9._-]+:[a-zA-Z0-9._-]+$/.test(variant)){
      protectedExport(price,'M11 · JSON',targetId,async()=>{
       if(a.link!==url||!cell.isConnected)return;
       const reference={factor:'M11',project:String(cfg.project),page_url:a.link,source:selected.replace('/',':'),captured_at:captured};
       const item={sku:p.offerId,variant,price:amount,currency};
       const json=JSON.stringify({...reference,rows:[item]});
       const sha=await crypto.subtle.digest('SHA-256',new TextEncoder().encode(json));
       if(!cell.isConnected||a.link!==url||reference.project!==String(cfg.project)||reference.source!==selected.replace('/',':'))return;
       const sha256=Array.from(new Uint8Array(sha),b=>b.toString(16).padStart(2,'0')).join('');
       const manifest={...reference,...item,row_count:1,max_age_seconds:86400,sha256};
       exportJson('M11',{store:true,feed_sku:p.offerId,feed_price:amount,feed_currency:currency,exports:{M11:{manifest,json}}});
      });
     }
     add(row,'td',a.availability||'—');
     add(row,'td',(p.productStatus?.itemLevelIssues||[]).map(i=>[i.severity,i.reportingContext,i.attribute,i.code,i.description].filter(Boolean).join(' · ')).join('\n')||'—');
    }
    offset+=25;next.hidden=offset>=rows.length;
   }
   const next=button(output,tr('Show more','Показать ещё','Показати ще'),more);more();
  }
  reset();
  sources.push({refresh,clear:reset,bind(){
   saved=cfg.choices.merchant||'';render();
  },guard(){
   const v=version;
   return choices=>{
    if(v!==version||busy||saved===(choices?.merchant||''))return;
    saved=choices?.merchant||'';reset();status.textContent=retry;
   };
  }});
 }
 let evidenceGeneration=0;
 function showEvidence(){
  const section=el('traffic-evidence');
  section.replaceChildren();
  const generation=++evidenceGeneration;
  section.hidden=!cfg.project;
  if(!cfg.project)return;
  add(section,'h2',tr('DataForSEO · Search and links','DataForSEO · Поиск и ссылки','DataForSEO · Пошук і посилання'));
  add(section,'strong',url||cfg.host);
  add(section,'p',tr('ETV estimates monthly search traffic. A backlink does not prove a visit.',
    'ETV — оценка поискового трафика за месяц. Наличие ссылки не подтверждает переход. Эти данные не входят в доли GA4.',
    'ETV — оцінка пошукового трафіку за місяць. Наявність посилання не підтверджує перехід. Ці дані не входять до часток GA4.'));
  const query=tr('Query','Запрос','Запит'),position=tr('Position','Позиция','Позиція');
  const overview=['URL',tr('Keywords','Ключевые слова','Ключові слова'),'ETV','1','2–3','4–10',tr('Paid equivalent','Стоимость аналогичной рекламы','Вартість аналогічної реклами')];
  const links=[tr('Source','Источник','Джерело'),tr('Links','Ссылки','Посилання'),tr('Domains','Домены','Домени'),'Rank','Spam %',tr('Broken','Битые','Биті')];
  const columns={
   keywords:[query,'URL',position,tr('Volume','Частотность','Частотність'),'ETV','CPC',tr('Difficulty','Сложность','Складність')],
   serp:[query,'URL',position,tr('Absolute position','Абсолютная позиция','Абсолютна позиція'),'ETV'],
   pages:overview,overview,domains:links,summary:links,
   links:[links[0],'URL',tr('Anchor','Анкор','Анкор'),'Rank','Spam %',tr('First seen','Впервые найдена','Вперше знайдено')]
  };
  function draw(parent,headers,rows){
   if(!rows.length){add(parent,'p',tr('No matching rows','Нет строк для выбранного адреса','Немає рядків для вибраної адреси'));return;}
   const table=add(tableRegion(parent,'DataForSEO · '+(url||cfg.host)),'table');
   const head=add(add(table,'thead'),'tr'),body=add(table,'tbody');
   let sort=-1,dir=1,visible=20;
   const more=button(parent,tr('Show more','Показать ещё','Показати ще'),()=>{visible+=20;render();});
   headers.forEach((name,i)=>{
    const th=add(head,'th');th.scope='col';
    button(th,name,()=>{
     dir=sort===i?-dir:1;sort=i;
     for(const cell of head.cells)cell.removeAttribute('aria-sort');
     th.setAttribute('aria-sort',dir===1?'ascending':'descending');
     rows.sort((a,b)=>dir*(typeof a[i]==='number'&&typeof b[i]==='number'
      ?a[i]-b[i]:String(a[i]).localeCompare(String(b[i]),cfg.lang,{numeric:true})));
     render();
    });
   });
   function render(){
    body.replaceChildren();
    for(const row of rows.slice(0,visible)){
     const line=add(body,'tr');
     for(const v of row)add(line,'td',typeof v==='number'?metricFormat.format(v):v);
    }
    more.hidden=visible>=rows.length;
   }
   render();
  }
  if(!url&&cfg.searchHistory?.length){
   add(section,'h3',tr('Saved Google Top 10 · US, desktop','Сохранённый топ-10 Google · США, компьютер','Збережений топ-10 Google · США, комп’ютер'));
   draw(section,[query,position,'UTC',tr('Related searches','Связанные запросы','Пов’язані запити')],
    cfg.searchHistory.map(r=>[r.keyword,r.position??'—',r.at,r.related.join(', ')]));
  }
  const label=add(section,'label',tr('Local DataForSEO JSON · up to 5 MB','Загрузить JSON DataForSEO · до 5 МБ','Завантажити JSON DataForSEO · до 5 МБ'));
  const file=add(label,'input');file.type='file';file.accept='.json,application/json';
  add(section,'small','Ranked Keywords · Relevant Pages · Domain Rank Overview · Google Organic Advanced · Backlinks · Referring Domains · Backlinks Summary');
  const output=add(section,'div');output.setAttribute('role','status');
  let revision=0;
  file.onchange=async()=>{
   const selected=file.files[0],version=++revision;
   output.replaceChildren();
   if(!selected)return;
   try{
    if(selected.size>5*1024*1024)throw Error();
    output.textContent=loading;
    const text=await selected.text();
    if(generation!==evidenceGeneration||version!==revision)return;
    const report=trafficEvidence(JSON.parse(text),cfg.host,url);
    await check(targetId);
    if(generation!==evidenceGeneration||version!==revision)return;
    output.replaceChildren();
    add(output,'h3',tr('Local import · unverified','Локальный импорт · источник не подтверждён','Локальний імпорт · джерело не підтверджено')+' · '+report.rows.length);
    add(output,'small',report.market);
    draw(output,columns[report.kind],report.rows);
   }catch{
    if(generation===evidenceGeneration&&version===revision)output.textContent=tr('Check access, target and JSON format. Use one successful task under 5 MB.',
    'Проверьте доступ, адрес и формат JSON. Нужен один успешный ответ API до 5 МБ. Для сводки по домену выберите весь проект.',
    'Перевірте доступ, адресу й формат JSON. Потрібна одна успішна відповідь API до 5 МБ. Для домену виберіть весь проєкт.');
   }
  };
 }
 const quickButton=el('connect-google'), quickStatus=el('google-status');
 let cancelQuick=null;
 const resetQuick=()=>{
  cancelQuick?.();cancelQuick=null;
  quickButton.disabled=false;
  quickButton.removeAttribute('aria-busy');
  quickStatus.removeAttribute('data-error');
  quickStatus.textContent='';
 };
 quickButton.onclick=()=>{
  const pair=sources.filter(s=>s.name==='gsc'||s.name==='ga4');
  if(!cfg.project||quickButton.disabled)return;
  if(pair.some(s=>s.busy())){
   quickStatus.textContent=tr('Finish the current request first.','Сначала завершите текущее подключение.','Спочатку завершіть поточне підключення.');return;
  }
  quickButton.disabled=true;
  quickButton.setAttribute('aria-busy','true');
  quickStatus.removeAttribute('data-error');
  quickStatus.textContent=tr('Continue in the Google window.','Подтвердите доступ в окне Google.','Підтвердьте доступ у вікні Google.');
  cancelQuick=AivGoogleAccess.request(cfg.client,['ga4','gsc'],(granted,access,life)=>{
   resetQuick();
   for(const item of pair){
    item.clear();
    if(granted.includes(item.name))item.receive(access,life,true);
   }
   quickStatus.textContent=granted.length===2?
    tr('Google sign-in complete. Check the selected resources below.', 'Вход выполнен. Проверьте выбранные ресурсы ниже.', 'Вхід виконано. Перевірте вибрані ресурси нижче.'):
    tr('Access granted for one service. Connect the other separately.', 'Доступ выдан к одному сервису. Второй можно подключить отдельно.', 'Доступ надано до одного сервісу. Другий можна підключити окремо.');
  },reason=>{
   resetQuick();
   quickStatus.setAttribute('data-error','');
   quickStatus.textContent=AivGoogleAccess.message(reason,tr);
  });
 };
 showEvidence();showProject();source('gsc');source('ga4');merchant();
 const endSession=()=>{
  resetQuick();
  sources.forEach(s=>s.clear());
  evidenceGeneration++;
  el('traffic-evidence').replaceChildren();
 };
 window.addEventListener('pagehide',endSession);
 document.addEventListener('visibilitychange',async()=>{
  if(document.hidden||!cfg.project) return;
  const id=targetId;
  try { await check(id); }
  catch(e) {
   if(id!==targetId) return;
   endSession();
   el('scope').textContent=failure(e);
  }
 });
})();
