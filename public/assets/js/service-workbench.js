'use strict';
(()=>{
 const node=document.getElementById('workspace-config');if(!node)return;const c=JSON.parse(node.textContent);if(!c.project)return;const t=c.service_text,by=id=>document.getElementById(id),api='/aivisiory/api/local-reports';let busy=false,historyBusy=false,historyRefreshPending=false,historyFilterGeneration=0,inputOrigin=null,fileGeneration=0,fileLoading=false,selectionGeneration=0;const branchSelections={};
 const retry=globalThis.AIVPendingRequests?.forWorkspace(c,'service');
 if(retry&&!retry.persistent){const note=document.createElement('p');note.id='service-pending-note';note.textContent=c.service_errors?.pending_memory_only||'Reload recovery requires HTTPS or localhost. Retry on this page remains available.';by('service-form').after(note);}
 const add=(p,tag,text,cls='')=>{const n=document.createElement(tag);n.textContent=String(text);if(cls)n.className=cls;p.append(n);return n;},state=s=>t[{PARTIAL:'partial',NEEDS_DATA:'needs_data',NEEDS_CONNECTION:'needs_connection'}[s]]||s;
 // The localized service brief and source requirements are shared with PHP rendering.
 function pageCopy(service){return c.service_page_copy?.[service];}
 function pageLabels(){return c.service_page_labels||{};}
 function codeLabel(value){return c.service_code_labels?.[value]??value;}
 function focusLink(service,urlId=0){
  const params=new URLSearchParams({project_id:c.project,lang:c.lang,focus_service:service});
  if(Number.isSafeInteger(Number(urlId))&&Number(urlId)>0)params.set('url_id',String(urlId));
  return '/aivisiory/analysis-workspace?'+params+'#service-workbench';
 }
 function renderServiceIntro(){
  const root=by('service-intro'),id=by('service-select')?.value,copy=pageCopy(id),l=pageLabels();
  if(!root||!copy)return;
  root.replaceChildren();
  add(root,'h3',serviceTitle(id));add(root,'p',copy.about,'av-help-subtitle');
  const hint=add(root,'details','','av-help-note');hint.open=true;
  add(hint,'summary',l.about);add(hint,'p',copy.purpose);
  const next=add(hint,'p','');add(next,'strong',l.next);next.append(document.createTextNode(' '+copy.next));
  add(root,'h4',l.input);add(root,'p',copy.input);add(root,'h4',l.sources);
  const list=add(root,'ul',''),names={gsc:'Google Search Console',ga4:'Google Analytics 4',dataforseo:'DataForSEO',ai:'AI / Groq',pagespeed:'PageSpeed Insights'};
  let google=false,external=false;
  for(const key of copy.sources){
   if(key==='local')add(list,'li',l.local);
   else if(key==='php_mail')add(list,'li',l.php_mail);
   else if(Object.hasOwn(names,key)){add(list,'li',l.external+': '+names[key]);if(['gsc','ga4'].includes(key))google=true;else external=true;}
  }
  if(google){const link=add(root,'a',l.google,'button secondary');link.href='/aivisiory/analysis-workspace?'+new URLSearchParams({project_id:c.project,lang:c.lang,google:1});add(root,'p',l.google_note,'muted');}
  if(copy.sources.includes('pagespeed')){
   const psi=add(root,'a','Google PageSpeed Insights','button secondary');
   psi.href='#pagespeed-connect';
  }
  if(external)add(root,'p',l.provider_note,'muted');
 }
 function localizedResult(saved){
  const r={...saved.result},patch=saved.presentation||{};
  if(patch.lab_summary&&r.detail?.pagespeed_lab)r.detail={...r.detail,pagespeed_lab:{...r.detail.pagespeed_lab,summary:patch.lab_summary}};
  r.recommendations=(r.recommendations||[]).map((rec,i)=>({...rec,...(patch.recommendations?.[i]||{})}));
  r.limits=(r.limits||[]).map((value,i)=>patch.limits?.[i]??value);
  return r;
 }
 function renderConclusion(root,r,total=r.recommendations?.length||0){
  const l=pageLabels();if(!l.conclusion)return;
  const box=add(root,'section','','service-conclusion');add(box,'h4',l.conclusion);
  const needs=['NEEDS_DATA','NEEDS_CONNECTION'].includes(r.status)||r.detail?.data_quality?.recommendations_suppressed;
  add(box,'p',needs?l.needs:l.partial.replace('%d',String(total)));
 }
 function renderRelated(root,r,saved){
  const l=pageLabels(),copy=pageCopy(r.service);if(!copy)return;
  const box=add(root,'section','','service-related');
  if(!saved.journey){add(box,'h4',l.next);add(box,'p',copy.next);}
  add(box,'h4',l.related);const list=add(box,'ul','');
  for(const id of copy.related){
   if(!pageCopy(id))continue;
   const row=add(list,'li',''),link=add(row,'a',serviceTitle(id));
   link.href=focusLink(id,saved.url_id||0);row.append(document.createTextNode(' — '+pageCopy(id).about));
  }
 }
 const analysisLimits={
  HISTORY_PRECISION_LOSS:{
   en:'A value would be rounded and could change the decline alert. Check the original number before submitting.',
   ru:'При округлении значения может измениться вывод о снижении. Проверьте исходное число перед отправкой.',
   uk:'Округлення значення може змінити висновок про зниження. Перевірте початкове число перед надсиланням.'
  },
  ANALYSIS_MEMORY_LIMIT:{
   en:'The analysis ran out of memory. Check report history before retrying. If this happens again, reduce the HTML size.',
   ru:'Для анализа не хватило памяти. Перед повтором проверьте историю отчётов. Если ошибка повторится, уменьшите объём HTML.',
   uk:'Для аналізу забракло пам’яті. Перед повтором перевірте історію звітів. Якщо помилка повториться, зменште обсяг HTML.'
  },
  CONTENT_LIMIT_EXCEEDED:{
   en:'Reduce the amount of text and check the number of headings. The limit is 2,000 headings (H1–H6) per page.',
   ru:'Сократите текст и проверьте количество заголовков. На странице допустимо до 2 000 заголовков H1–H6.',
   uk:'Скоротіть текст і перевірте кількість заголовків. На сторінці може бути до 2 000 заголовків H1–H6.'
  }
 };
 const errors=c.service_errors||{},errorMessage=code=>{const lang=c.lang==='ua'?'uk':c.lang;if(code==='STORE_FILE_CONTEXT')return ({ru:'Проверьте файл магазина. Выберите исходный проект, страницу и анализ разметки. Не смешивайте разные форматы JSON.',uk:'Перевірте файл магазину. Виберіть початковий проєкт, сторінку та аналіз розмітки. Не поєднуйте різні формати JSON.',en:'Check the store file. Choose its original project, page and the schema analysis tool. Use one JSON format at a time.'})[lang]||errors.generic;if(code==='FORM_EXPIRED')return globalThis.AIVPendingRequests.refusalText(c,code);if(Object.prototype.hasOwnProperty.call(analysisLimits,code))return analysisLimits[code][lang]||analysisLimits[code].en;
 const numericErrors={"ATTRIBUTION_PRECISION_LOSS": {"en": "Conversion events must retain numeric precision and use at most six decimal places.", "ru": "События конверсии должны сохранять точность и содержать не более шести знаков после запятой.", "uk": "Події конверсії мають зберігати точність і містити не більше шести знаків після коми."}, "INVALID_ATTRIBUTED_COUNT": {"en": "Conversion events must be nonnegative numbers.", "ru": "События конверсии должны быть неотрицательными числами.", "uk": "Події конверсії мають бути невід’ємними числами."}, "ATTRIBUTION_TOTAL_TOO_LARGE": {"en": "The conversion event total exceeds the supported numeric limit.", "ru": "Сумма событий конверсии превышает поддерживаемый числовой предел.", "uk": "Сума подій конверсії перевищує підтримувану числову межу."}, "IMPORT_TOTAL_TOO_LARGE": {"en": "An aggregate exceeds the supported numeric limit.", "ru": "Итоговое значение превышает поддерживаемый числовой предел.", "uk": "Підсумкове значення перевищує підтримувану числову межу."}};if(code==='PENDING_STATE_UNAVAILABLE')return errors.pending_storage||errors.unavailable;if(code==='PENDING_STATE_INVALID')return errors.pending_invalid||errors.unavailable;if(code==='SYNCHRONOUS_ANALYSIS_BUSY')return errors.analysis_busy||errors.rate_limit||errors.generic;if(code==='INVALID_SOURCE_TIMEZONE')return errors.invalid_source_timezone;if(code==='INVALID_CONTENT_CONTEXT')return errors.invalid_content_context;if(code==='INVALID_HISTORY')return errors.invalid_history;if(['INVALID_SOURCE_CONTEXT','INVALID_SOURCE_TIMEZONE','INVALID_SOURCE_FILTERS'].includes(code))return errors.invalid_source_context;if(code==='NATIVE_EVENT_METRIC_CONFLICT')return errors.native_event_conflict;if(numericErrors[code])return numericErrors[code][lang]||numericErrors[code].en;if(code==='INPUT_BRANCH_MISMATCH')return errors.input_branch_mismatch||errors.invalid_content_context||errors.generic;if(code==='FILE_ENCODING')return errors.file_encoding||errors.invalid_json||errors.generic;if(code==='HTML_COMPLEXITY_LIMIT')return errors.html_complexity;if(code==='INVALID_HTML_INPUT')return errors.invalid_html_input;if(code==='INVALID_HTML')return errors.invalid_html;if(['REQUEST_TOO_LARGE','INPUT_TOO_LARGE'].includes(code))return errors.request_size;if(code==='UNAUTHENTICATED')return errors.unauthenticated;if(code==='FORBIDDEN')return errors.forbidden;if(['RATE_LIMIT','LOCAL_ANALYSIS_RATE_LIMIT'].includes(code))return errors.rate_limit;if(code==='IDEMPOTENCY_CONFLICT')return errors.idempotency;if(['SERVICE_UNAVAILABLE','REQUEST_FAILED','INTERNAL_ERROR'].includes(code))return errors.unavailable;if(code==='OFFLINE')return errors.offline||errors.network;if(code==='NETWORK')return errors.network;if(code==='FILE_SIZE')return errors.file_size;if(code==='FILE_EMPTY')return errors.file_empty;if(code==='CSV_EMPTY')return errors.csv_empty;if(code==='CSV_SIZE')return errors.csv_rows.replace('%s',String(csvRowLimit(by('service-select').value)));if(code==='CSV_HEADER')return errors.csv_header;if(code==='CSV_REQUIRED')return errors.csv_required;if(code==='CSV_NUMBER')return errors.csv_number;if(code==='CSV_DATE')return errors.csv_date;if(code==='CSV_PERIOD')return errors.csv_period;if(code==='JSON_PROVIDER_CONTEXT')return errors.json_provider_context;if(code==='CSV_DUPLICATE')return errors.csv_duplicate;if(code==='CSV_SERVICE'||code==='CSV_COLUMNS_UNKNOWN')return errors.csv_service;if(['CSV_QUOTE','CSV_COLUMNS','CSV_FORMAT'].includes(code))return errors.csv_format;if(['CSV_BOOLEAN','CSV_CURRENCY','CSV_VALUE'].includes(code))return errors.csv_value;if(String(code).startsWith('INVALID_JSON'))return errors.invalid_json;if(String(code).startsWith('INVALID_NUMBER'))return errors.invalid_number;if(String(code).startsWith('REQUIRED'))return errors.required;return errors.generic;};
 const syncQueryField=()=>{const active=by('service-select').value==='search_intent'&&Number(branchSelections[by('service-select').value]||0)===0,field=by('service-query-field'),input=by('service-query');field.hidden=!active;input.required=active;if(active&&!input.value.trim()){try{const data=by('service-data').value.trim()?JSON.parse(by('service-data').value):{};if(typeof data.query==='string')input.value=data.query;}catch(_){}}};
 function profileSchema(){const schema=(c.service_form_schemas||{})[by('service-select').value]||{branches:[{properties:{},required:[]}]};const branches=schema.branches||[{properties:schema.properties||{},required:schema.required||[]}];const service=by('service-select').value,index=Math.max(0,Math.min(Number(branchSelections[service]||0),branches.length-1));return {...schema,...branches[index],branches,branchIndex:index};}
 function preflightDeclineBranch(service,data){
  if(service==='technical_seo'&&['url_inventory','site_graph'].some(key=>Object.hasOwn(data,key)&&!profileSchema().properties?.[key]))
   throw Error('INPUT_BRANCH_MISMATCH');
  if(service==='keyword_recommendations'){
   const incompatible=profileSchema().properties?.rows?['url','topic']:['rows','start','end'];
   if(incompatible.some(key=>Object.hasOwn(data,key)))throw Error('INPUT_BRANCH_MISMATCH');
  }
  if(service==='decline_detection'&&Object.hasOwn(data,'content_context')&&!Object.hasOwn(profileSchema().properties||{},'content_context'))throw Error('INPUT_BRANCH_MISMATCH');}
 // Compare decimal digits and scale without expanding exponents or rounding to a fixed precision.
 function historyDecimal(text){
  const [mantissa,exponent='0']=text.toLowerCase().split('e');
  const point=mantissa.indexOf('.'),fraction=point<0?0:mantissa.length-point-1;
  const digits=mantissa.replace('.','').replace(/^-?0*/,'');
  if(!digits)return '0';
  let end=digits.length;
  while(digits[end-1]==='0')end--;
  return (text.startsWith('-')?'-':'')+digits.slice(0,end)+'e'+(Number(exponent)-fraction+digits.length-end);
 }
 function checkHistoryNumber(text){
  const value=Number(text);
  if(!Number.isFinite(value)||historyDecimal(text)!==historyDecimal(String(value)))throw Error('HISTORY_PRECISION_LOSS');
 }
 // Scan only valid JSON. Do not treat dates, URLs or escaped strings as numeric input.
 function checkHistoryJson(service,text){
  if(service!=='decline_detection')return;
  for(let i=0;i<text.length;){
   if(text[i]==='"'){
    i++;
    while(i<text.length&&text[i]!=='"')i+=text[i]==='\\'?2:1;
    i++;
   }else if(text[i]==='-'||(text[i]>='0'&&text[i]<='9')){
    const start=i++;
    while(i<text.length&&/[-+0-9.eE]/.test(text[i]))i++;
    checkHistoryNumber(text.slice(start,i));
   }else i++;
  }
 }
 function preflightHistory(service,data){
  if(service!=='decline_detection'||!Array.isArray(data.history))return;
  const {minItems,maxItems,items}=profileSchema().properties?.history||{};
  if(!Number.isSafeInteger(minItems)||minItems<1||!Number.isSafeInteger(maxItems)||maxItems<minItems)throw Error('SERVICE_UNAVAILABLE');
  if(data.history.length<minItems||data.history.length>maxItems)throw Error('INVALID_HISTORY');
  const counts=items?.properties?.value?.type==='integer';
  for(const point of data.history){
   if(!point||typeof point!=='object'||Array.isArray(point)||Object.keys(point).length!==2||!Object.hasOwn(point,'date')||!Object.hasOwn(point,'value'))throw Error('INVALID_HISTORY');
   const value=point.value;
   if(!Number.isFinite(value)||value<0||(Number.isInteger(value)&&!Number.isSafeInteger(value))||(counts&&!Number.isInteger(value)))throw Error('INVALID_HISTORY');
  }
 }
 const calendarDateOk=s=>typeof s==='string'&&/^\d{4}-\d{2}-\d{2}$/.test(s)&&!Number.isNaN(Date.parse(s+'T00:00:00Z'))&&new Date(s+'T00:00:00Z').toISOString().slice(0,10)===s;
 function preflightDeclineImportDates(service,data){
  if(service!=='decline_detection')return;
  if(!Array.isArray(data.history))throw Error('INVALID_HISTORY');
  const daily=Object.hasOwn(profileSchema().properties||{},'content_context');
  let previous=null;
  for(const point of data.history){
   const date=point?.date;
   if(!calendarDateOk(date))throw Error('INVALID_HISTORY');
   const day=Date.parse(date+'T00:00:00Z');
   if(previous!==null&&(day<=previous||(daily&&day-previous!==86400000)))throw Error('INVALID_HISTORY');
   previous=day;
  }
 }
 function preflightDeclineSource(service,data){
  if(service!=='decline_detection'||!Object.hasOwn(data,'_source_context'))return;
  const context=data._source_context;
  if(context===null||typeof context!=='object'||(Array.isArray(context)&&context.length))throw Error('INVALID_SOURCE_CONTEXT');
  for(const key of ['complete','sampled']){
   if(Object.hasOwn(context,key)&&typeof context[key]!=='boolean')throw Error('INVALID_SOURCE_CONTEXT');
  }
  const daily=data.content_context;
  if(!daily||typeof daily!=='object'||Array.isArray(daily))return;
  if(context.complete===false)throw Error('INVALID_SOURCE_CONTEXT');
  if(Object.hasOwn(context,'timezone')&&context.timezone!==daily.timezone)throw Error('INVALID_SOURCE_TIMEZONE');
 }
 function preflightDeclineContent(service,data){
  if(service!=='decline_detection'||!Object.hasOwn(data,'content_context'))return;
  const context=data.content_context,keys=['page_url','metric','unit','timezone','period','complete','source'];
  if(!context||typeof context!=='object'||Array.isArray(context)||Object.keys(context).length!==keys.length||!keys.every(key=>Object.hasOwn(context,key)))throw Error('INVALID_CONTENT_CONTEXT');
  const {page_url,metric,unit,timezone,period,complete,source}=context;
  if(typeof page_url!=='string'||!page_url.trim()||!['clicks','impressions','sessions','page_views'].includes(metric)||unit!=='count'||period!=='day'||complete!==true||source!=='USER_DECLARED')throw Error('INVALID_CONTENT_CONTEXT');
  // Keep the submitted identifier exact. URL parsing alone normalizes invalid input.
  if(page_url.length>2048||!/^https?:\/\/[^/?#]+/i.test(page_url)||/[^\x21-\x7e]|[\\<>"{}|^`#]|%(?![a-f0-9]{2})/i.test(page_url)||page_url.split(/[/?#]/)[2].includes('@'))throw Error('INVALID_CONTENT_CONTEXT');
  try{new URL(page_url);}catch{throw Error('INVALID_CONTENT_CONTEXT');}
  if(typeof timezone!=='string'||!timezone.trim()||timezone.trim()!==timezone)throw Error('INVALID_SOURCE_TIMEZONE');
 }
 function profileValue(value){return value===null||value===undefined?'':(typeof value==='object'?JSON.stringify(value,null,2):String(value));}
 function syncProfileFields(){let data={};try{const raw=by('service-data').value;data=raw.trim()?JSON.parse(raw):{};checkHistoryJson(by('service-select').value,raw);}catch(_){return;}if(!data||Array.isArray(data)||typeof data!=='object')return;const html=by('service-html');if(typeof data.html==='string'){html.value=data.html;html.dataset.profileFromJson='1';clearFieldError(html);}else if(html.dataset.profileFromJson==='1'){html.value='';delete html.dataset.profileFromJson;clearFieldError(html);}const nativeGoogle=['google_gsc','google_ga4'].includes(data.provider);if(nativeGoogle){try{data=normalizeProviderJson(by('service-select').value,data);}catch(_){
   // Keep the editable source, but never display a previous valid report as its preview.
   data={};
  }}for(const field of by('service-profile-fields').querySelectorAll('[data-profile-field]')){field.disabled=nativeGoogle;if(Object.hasOwn(data,field.dataset.profileField)){field.value=profileValue(data[field.dataset.profileField]);clearFieldError(field);field.dataset.profileFromJson='1';}else if(field.dataset.profileFromJson==='1'){field.value='';delete field.dataset.profileFromJson;clearFieldError(field);}}syncContentFields();syncSourceBuilder();if(by('service-message').getAttribute('role')==='alert'&&!by('service-form').querySelector('[aria-invalid="true"]'))show('');}
 function sourceScopeBuilder(host,carrier,lang){
  const w=lang==='ru'?['Составить метаданные источника','Ресурс источника','Часовой пояс IANA','Фильтры: по одному имя=значение в строке; пусто — без фильтров','Подтверждаю полноту выгрузки','Данные семплированы?','Да','Нет','Применить метаданные','Заполните поля и явно примените их. Это заменит поле JSON, но не подтвердит источник независимо.','Нужны уникальные непустые имя=значение.']:lang==='uk'?['Скласти метадані джерела','Ресурс джерела','Часовий пояс IANA','Фільтри: по одному назва=значення в рядку; порожньо — без фільтрів','Підтверджую повноту вивантаження','Дані семпльовані?','Так','Ні','Застосувати метадані','Заповніть поля та явно застосуйте їх. Це замінить поле JSON, але не підтвердить джерело незалежно.','Потрібні унікальні непорожні назва=значення.']:['Build source metadata','Source resource','IANA timezone','Filters: one name=value per line; empty means no filters','I confirm the export is complete','Is the data sampled?','Yes','No','Apply metadata','Fill the fields and explicitly apply them. This replaces the JSON field but does not independently authenticate the source.','Use unique nonempty name=value pairs.'];
  const group=document.createElement('fieldset'),legend=document.createElement('legend');group.id='service-source-builder';legend.textContent=w[0];group.append(legend);const controls={};
  for(const [i,key] of ['property','timezone','filters','complete','sampled'].entries()){const label=document.createElement('label'),input=document.createElement(key==='filters'?'textarea':key==='sampled'?'select':'input');label.append(document.createTextNode(w[i+1]));input.id='service-source-'+key;if(key==='sampled'){for(const [value,text] of [['','—'],['true',w[6]],['false',w[7]]]){const option=document.createElement('option');option.value=value;option.textContent=text;input.append(option);}}else if(key!=='filters')input.type=key==='complete'?'checkbox':'text';if(key==='filters')input.rows=3;label.append(input);group.append(label);controls[key]=input;}
  const hint=document.createElement('p');hint.id='service-source-builder-hint';hint.textContent=w[9];group.append(hint);for(const input of Object.values(controls))input.setAttribute('aria-describedby',hint.id);
  // Keep errors in the form. A native validation popup can intercept subsequent pointer events.
  const error=document.createElement('p');
  error.id='service-source-error';
  error.setAttribute('role','alert');
  group.append(error);
  let invalid=null;
  function clearError(){
   if(!invalid)return;
   invalid.setCustomValidity('');
   invalid.removeAttribute('aria-invalid');
   invalid.setAttribute('aria-describedby',hint.id);
   error.textContent='';
   invalid=null;
  }
  function reject(input,message){
   invalid=input;
   input.setCustomValidity(message);
   input.setAttribute('aria-invalid','true');
   input.setAttribute('aria-describedby',hint.id+' '+error.id);
   error.textContent=message;
   input.focus();
  }
  group.addEventListener('input',event=>{if(event.target===invalid)clearError();});
  const button=document.createElement('button');
  button.type='button';button.textContent=w[8];button.id='service-source-apply';
  button.addEventListener('click',()=>{
   clearError();
   const filters=Object.create(null);
   for(const line of controls.filters.value.split(/\r?\n/)){
    if(!line.trim())continue;
    const i=line.indexOf('='),key=line.slice(0,i).trim(),value=line.slice(i+1).trim();
    if(i<1||!key||!value||Object.hasOwn(filters,key))return reject(controls.filters,w[10]);
    filters[key]=value;
   }
   for(const key of ['property','timezone','complete','sampled']){
    const input=controls[key];
    if(key==='complete'?!input.checked:!input.value.trim())return reject(input,w[9]);
   }
   carrier.value=JSON.stringify({property:controls.property.value.trim(),timezone:controls.timezone.value.trim(),filters,complete:controls.complete.checked,sampled:controls.sampled.value==='true'});delete carrier.dataset.profileFromJson;carrier.dispatchEvent(new Event('input',{bubbles:true}));carrier.focus();});group.append(button);host.append(group);
 }
 function syncSourceBuilder(){const group=by('service-source-builder'),carrier=by('service-field-_source_context');if(group&&carrier)group.disabled=carrier.disabled;}
 function contentFields(host,carrier,lang){
  const words=lang==='ru'?['Страница','Метрика','Часовой пояс IANA','Подтверждаю полноту дневных данных','Количество; полный день; источник заявлен пользователем и не проверен независимо.']:lang==='uk'?['Сторінка','Метрика','Часовий пояс IANA','Підтверджую повноту денних даних','Кількість; повний день; джерело заявлене користувачем і не перевірене незалежно.']:['Page','Metric','IANA timezone','I confirm complete daily data','Count; complete day; user-declared source, not independently verified.'];
  const group=document.createElement('fieldset'),legend=document.createElement('legend');legend.textContent=lang==='ru'?'Контекст контента':lang==='uk'?'Контекст контенту':'Content context';group.append(legend);
  const controls={};for(const [i,key] of ['page_url','metric','timezone','complete'].entries()){const label=document.createElement('label'),input=document.createElement(key==='metric'?'select':'input');label.append(document.createTextNode(words[i]));input.id='service-content-'+key;input.dataset.contentKey=key;input.required=true;if(key==='metric'){for(const [v,text] of [['','—'],['clicks',lang==='ru'?'Клики':lang==='uk'?'Кліки':'Clicks'],['impressions',lang==='ru'?'Показы':lang==='uk'?'Покази':'Impressions'],['sessions',lang==='ru'?'Сеансы':lang==='uk'?'Сеанси':'Sessions'],['page_views',lang==='ru'?'Просмотры страниц':lang==='uk'?'Перегляди сторінок':'Page views']]){const option=document.createElement('option');option.value=v;option.textContent=text;input.append(option);}}else input.type=key==='complete'?'checkbox':key==='page_url'?'url':'text';if(key==='page_url')input.pattern='[hH][tT][tT][pP][sS]?://.+';if(key==='timezone')input.placeholder='Europe/Kyiv';label.append(input);group.append(label);controls[key]=input;}
  const hint=document.createElement('p');hint.id='service-content-hint';hint.textContent=words[4];group.append(hint);for(const input of Object.values(controls))input.setAttribute('aria-describedby',hint.id);
  const update=()=>{carrier.value=JSON.stringify({page_url:controls.page_url.value.trim(),metric:controls.metric.value,unit:'count',timezone:controls.timezone.value.trim(),period:'day',complete:controls.complete.checked,source:'USER_DECLARED'});delete carrier.dataset.profileFromJson;};for(const input of Object.values(controls)){input.addEventListener('input',update);input.addEventListener('change',update);}
  carrier.hidden=true;carrier.required=false;host.append(group);
 }
 function syncContentFields(){const carrier=by('service-field-content_context');if(!carrier)return;let value={};try{const parsed=JSON.parse(carrier.value);if(parsed&&typeof parsed==='object'&&!Array.isArray(parsed))value=parsed;}catch(_){}for(const input of by('service-profile-fields').querySelectorAll('[data-content-key]')){const v=value[input.dataset.contentKey];if(input.type==='checkbox')input.checked=v===true;else input.value=typeof v==='string'?v:'';input.disabled=carrier.disabled;}}
 function renderServiceProfile(){renderServiceIntro();const host=by('service-profile-fields'),htmlField=by('service-html-field'),html=by('service-html'),schema=profileSchema(),properties=schema.properties||{},required=new Set(schema.required||[]),selected=Number(by('selected-url-id').value);host.replaceChildren();if(properties.site_graph&&c.factor_presentation?.overlap)add(host,"p",c.factor_presentation.overlap.hint,"muted");if(schema.branches.length>1){const label=document.createElement('label'),language=c.lang==='ua'?'uk':c.lang;label.append(document.createTextNode(language==='ru'?'Тип входных данных':language==='uk'?'Тип вхідних даних':'Input type'));const select=document.createElement('select');select.id='service-input-branch';schema.branches.forEach((_,index)=>{const option=document.createElement('option');option.value=String(index);option.textContent=schema.branches[index].label?.[language==='uk'?'uk':language]||(language==='ru'?'Вариант ':language==='uk'?'Варіант ':'Option ')+(index+1);select.append(option);});select.value=String(schema.branchIndex);select.addEventListener('change',()=>{invalidateFileRead();branchSelections[by('service-select').value]=Number(select.value);renderServiceProfile();syncCsvTemplate();});label.append(select);host.append(label);}const supportsHtml=Object.hasOwn(properties,'html');htmlField.hidden=!supportsHtml;html.required=supportsHtml&&required.has('html');for(const [key,definition] of Object.entries(properties)){if(key==='html'||(key==='query'&&by('service-select').value==='search_intent'))continue;if(key==='url'&&selected>0)continue;const label=document.createElement('label');const fieldLanguage=c.lang==='ua'?'uk':c.lang;const fieldName=document.createElement('span');fieldName.id='service-label-'+key;fieldName.textContent=definition.title?.[fieldLanguage]||(c.service_form_labels||{})[key]||key.replaceAll('_',' ');label.append(fieldName);let input;const types=Array.isArray(definition.type)?definition.type:[definition.type];if(by('service-select').value==='backlinks'&&['complete','sampled'].includes(key)){
   input=document.createElement('select');
   input.dataset.snapshotFlag='1';
   const labels=({ru:['—','Да','Нет'],uk:['—','Так','Ні']})[fieldLanguage]||['—','Yes','No'];
   for(const [i,value] of ['','true','false'].entries())input.add(new Option(labels[i],value));
  }else if(Array.isArray(definition.enum)){input=document.createElement('select');for(const value of definition.enum){const option=document.createElement('option');option.value=String(value);option.textContent=definition.enum_labels?.[value]?.[fieldLanguage]||String(value);input.append(option);}}else if(types.includes('array')||types.includes('object')){input=document.createElement('textarea');input.rows=4;input.spellcheck=false;input.placeholder=types.includes('array')?'[]':'{}';input.dataset.profileJson='1';}else{input=document.createElement('input');input.type=definition.format==='date'?'date':(types.includes('number')||types.includes('integer')?'number':'text');if(input.type==='number')input.step=types.includes('integer')?'1':'any';if(definition.maximum!==undefined)input.max=String(definition.maximum);if(definition.minimum!==undefined)input.min=String(definition.minimum);if(definition.maxLength)input.maxLength=definition.maxLength;}input.id='service-field-'+key;input.setAttribute('aria-labelledby',fieldName.id);input.dataset.profileField=key;const markManual=()=>{delete input.dataset.profileFromJson;};input.addEventListener('input',markManual);input.addEventListener('change',markManual);if(definition.example)input.placeholder=JSON.stringify(definition.example,null,2);if(definition.description?.[fieldLanguage]){const hint=document.createElement('small');hint.id=input.id+'-hint';hint.textContent=definition.description[fieldLanguage];input.setAttribute('aria-describedby',hint.id);label.append(hint);}input.required=required.has(key)||(key==='url'&&supportsHtml&&selected<1);label.append(input);host.append(label);if(key==='content_context')contentFields(host,input,fieldLanguage);if(key==='_source_context'&&Object.hasOwn(properties,'content_context'))sourceScopeBuilder(host,input,fieldLanguage);}syncQueryField();syncProfileFields();syncContentFields();syncSourceBuilder();}
 function attributedCountValue(value){const s=String(value),m=/^(0|[1-9]\d{0,12})(?:\.(\d{1,20}))?$/.exec(s);if(!m)throw Error('ATTRIBUTION_PRECISION_LOSS');const fraction=(m[2]||'').replace(/0+$/,'');if(fraction.length>6)throw Error('ATTRIBUTION_PRECISION_LOSS');const whole=Number(m[1]);if(whole>1000000000000||(whole===1000000000000&&fraction))throw Error('ATTRIBUTION_PRECISION_LOSS');const fixed=m[1]+'.'+fraction.padEnd(6,'0'),n=Number(fixed);if(n.toFixed(6)!==fixed)throw Error('ATTRIBUTION_PRECISION_LOSS');return n;}
 function parseCsv(source,limit=1000){source=source.replace(/^\uFEFF/,'');const first=source.trimStart().split(/[\r\n]/,1)[0]||'',delimiter=[',',';','\t'].sort((a,b)=>first.split(b).length-first.split(a).length)[0];const rows=[];let row=[],cell='',quoted=false,quoteClosed=false;for(let i=0;i<source.length;i++){const ch=source[i];if(quoted){if(ch==='"'&&source[i+1]==='"'){cell+='"';i++;}else if(ch==='"'){quoted=false;quoteClosed=true;}else cell+=ch;continue;}if(quoteClosed&&![' ',delimiter,'\n','\r'].includes(ch))throw Error('CSV_QUOTE');if(ch==='"'){if(cell.trim()!==''||quoteClosed)throw Error('CSV_QUOTE');quoted=true;continue;}if(ch===delimiter){row.push(cell.trim());cell='';quoteClosed=false;continue;}if(ch==='\n'||ch==='\r'){if(ch==='\r'&&source[i+1]==='\n')i++;row.push(cell.trim());if(row.some(v=>v!=='')){if(rows.length>limit)throw Error('CSV_SIZE');rows.push(row);}row=[];cell='';quoteClosed=false;continue;}cell+=ch;}if(quoted)throw Error('CSV_QUOTE');row.push(cell.trim());if(row.some(v=>v!=='')){if(rows.length>limit)throw Error('CSV_SIZE');rows.push(row);}if(rows.length<2)throw Error('CSV_EMPTY');const headers=rows.shift().map(v=>v.trim());if(!headers.length||headers.some(v=>!v)||new Set(headers).size!==headers.length)throw Error('CSV_HEADER');return rows.map(values=>{if(values.length!==headers.length)throw Error('CSV_COLUMNS');return Object.fromEntries(headers.map((h,i)=>[h,values[i].trim()]));});}
 function currencyMinorDigits(code){
  const units={USD:2,EUR:2,UAH:2,GBP:2,CAD:2,AUD:2,CHF:2,CNY:2,JPY:0,KRW:0,KWD:3,BHD:3};
  return Object.hasOwn(units,code)?units[code]:undefined;
 }
 function csvRowLimit(service){return service==='technical_seo'?5000:service==='ai_mentions'?100:['keyword_research','keyword_recommendations'].includes(service)?300:1000;}
 const googleCsvServices=new Set(['ga4','gsc','gsc_queries','cannibalization']);
 const googleCsvHeaders={
  __proto__:null,
  'дата':'date',
  'запит':'query','запрос':'query','пошуковий запит':'query','поисковый запрос':'query',
  'сторінка':'url','страница':'url','адрес страницы':'url','адреса сторінки':'url','url страницы':'url','url сторінки':'url',
  'кліки':'clicks','клики':'clicks',
  'покази':'impressions','показы':'impressions',
  'позиція':'position','позиция':'position','середня позиція':'position','средняя позиция':'position',
  'країна':'country','страна':'country',
  'пристрій':'device','устройство':'device',
  'канал':'channel','група каналів сеансу за умовчанням':'channel','група каналів сеансу за замовчуванням':'channel','группа каналов сеанса по умолчанию':'channel',
  'сеанси':'sessions','сеансы':'sessions',
  'сеанси з конверсіями':'converted_sessions','сеансы с конверсиями':'converted_sessions',
  'ключові події':'conversions','ключевые события':'conversions','конверсії':'conversions','конверсии':'conversions',
  'загальний дохід':'revenue','общий доход':'revenue',
  'валюта':'currency','код валюти':'currency','код валюты':'currency',
 };
 function inventoryCsv(rows){
  // Preserve original addresses and duplicate rows. The PHP audit handles normalization.
  const records=[];
  let root='',stamp='',complete='';
  for(const row of rows){
   const item=Object.create(null);
   for(const [header,value] of Object.entries(row)){
    const key=header.toLowerCase();
    if(!['url','observed_at','inventory_complete'].includes(key)||Object.hasOwn(item,key))throw Error('CSV_HEADER');
    item[key]=value;
   }
   if(!item.url||!/^https?:\/\/[^/?#]+/i.test(item.url)||item.url.length>2048||
       /[\\\u0000-\u0020\u007f]/.test(item.url))throw Error('INVENTORY_CSV_URL');
   let parsed;
   try{parsed=new URL(item.url);}catch{throw Error('INVENTORY_CSV_URL');}
   if(parsed.username||parsed.password)throw Error('INVENTORY_CSV_URL');
   const origin=parsed.origin.replace(/\.(?=:\d+$|$)/,'')+'/';
   if(root&&root!==origin)throw Error('INVENTORY_CSV_URL');
   root=origin;
   if(item.observed_at){
    const at=item.observed_at;
    if((stamp&&stamp!==at)||!/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/.test(at)||
        !Number.isFinite(Date.parse(at))||new Date(at).toISOString().replace('.000Z','Z')!==at)
     throw Error('INVENTORY_CSV_TIME');
    stamp=at;
   }
   if(item.inventory_complete){
    const flag=item.inventory_complete.toLowerCase();
    if(!['true','false'].includes(flag)||(complete&&flag!==complete))throw Error('INVENTORY_CSV_COMPLETE');
    complete=flag;
   }
   records.push({url:item.url});
  }
  if(!stamp)throw Error('INVENTORY_CSV_TIME');
  return {url_inventory:{root,observed_at:stamp,inventory_complete:complete==='true',records}};
 }
 function normalizeCsv(service,rows){
  if(service==='technical_seo')return inventoryCsv(rows);
  const google=googleCsvServices.has(service);
  const aliases={__proto__:null,'page':'url','page location':'url','session default channel group':'channel','key events':'conversions','total revenue':'revenue','converted sessions':'converted_sessions'};rows=rows.map(row=>{const out=Object.create(null);for(const [key,value] of Object.entries(row)){const lower=key.toLowerCase().replace(/\s+/gu,' '),name=aliases[lower]||(google&&googleCsvHeaders[lower])||lower;if(Object.hasOwn(out,name))throw Error('CSV_HEADER');out[name]=value;}delete out.ctr;
  // Match CsvDataset. Three digits after a comma are ambiguous.
  if(google)for(const key of ['position','revenue','conversions']){
   if(/^-?[0-9]+,[0-9]{1,2}$/.test(out[key]))out[key]=out[key].replace(',','.');
  }
  if(out.revenue!==undefined){if(out.revenue_cents!==undefined)throw Error('CSV_NUMBER');const digits=currencyMinorDigits(out.currency),m=/^(-?)(0|[1-9]\d*)(?:\.(\d+))?$/.exec(out.revenue);if(digits===undefined)throw Error('CSV_CURRENCY');if(!m)throw Error('CSV_NUMBER');const f=m[3]||'';if(f.length>digits&&/[1-9]/.test(f.slice(digits)))throw Error('CSV_NUMBER');const minor=(m[1]==='-'?-1n:1n)*(BigInt(m[2])*(10n**BigInt(digits))+BigInt(f.slice(0,digits).padEnd(digits,'0')||'0'));if(minor>BigInt(Number.MAX_SAFE_INTEGER)||minor< -BigInt(Number.MAX_SAFE_INTEGER))throw Error('CSV_NUMBER');out.revenue_cents=String(minor);delete out.revenue;}if(/^\d{8}$/.test(out.date||''))out.date=out.date.slice(0,4)+'-'+out.date.slice(4,6)+'-'+out.date.slice(6,8);return out;});const columns={gsc:['date','query','url','clicks','impressions','position','device','country'],gsc_queries:['date','query','url','clicks','impressions','position','device','country'],cannibalization:['date','query','url','clicks','impressions','position','device','country'],ga4:['date','url','channel','sessions','converted_sessions','conversions','revenue_cents','currency'],rank_tracking:['observed_at','keyword','location','source_label','url','position','title','snippet','features'],backlinks:['source_url','target_url','anchor','nofollow'],ctr_opportunities:['query','clicks','impressions','position'],ranking_opportunities:['query','clicks','impressions','position'],pagespeed:['observed_at','kind','lcp_ms','inp_ms','cls','ttfb_ms','fcp_ms','lighthouse_performance'],ai_mentions:['provider','model','observed_at','prompt','answer','citations'],competitor_analysis:['start','end','url','keyword'],content_gaps:['start','end','url','keyword'],decline_detection:['date','value'],growth_opportunities:['date','value'],action_plan:['code','severity'],keyword_research:['keyword','volume','difficulty','intent','target_url'],keyword_recommendations:['start','end','keyword','volume','difficulty','intent','target_url'],post_fix_impact:['baseline_gsc_clicks','baseline_gsc_impressions','baseline_ga4_sessions','baseline_ga4_conversions','current_gsc_clicks','current_gsc_impressions','current_ga4_sessions','current_ga4_conversions']}[service];if(!columns)throw Error('CSV_SERVICE');if(rows.length>csvRowLimit(service))throw Error('CSV_SIZE');if(rows.some(r=>Object.keys(r).some(k=>!columns.includes(k))))throw Error('CSV_COLUMNS_UNKNOWN');const required={gsc:['date','query','url','clicks','impressions'],gsc_queries:['date','query','url','clicks','impressions'],cannibalization:['date','query','url','clicks','impressions'],ga4:['date','url','channel','sessions','conversions','revenue_cents','currency'],rank_tracking:['observed_at','keyword','location','source_label','url','position','title','snippet','features'],backlinks:['source_url','target_url'],ctr_opportunities:['query','clicks','impressions','position'],ranking_opportunities:['query','clicks','impressions','position'],pagespeed:['observed_at','kind'],ai_mentions:['provider','model','observed_at','prompt','answer'],competitor_analysis:['start','end','url','keyword'],content_gaps:['start','end','url','keyword'],decline_detection:['date','value'],growth_opportunities:['date','value'],action_plan:['code','severity'],keyword_research:['keyword','volume','difficulty','intent','target_url'],keyword_recommendations:['start','end','keyword'],post_fix_impact:['baseline_gsc_clicks','baseline_gsc_impressions','baseline_ga4_sessions','baseline_ga4_conversions','current_gsc_clicks','current_gsc_impressions','current_ga4_sessions','current_ga4_conversions']}[service];if(required.some(k=>!Object.hasOwn(rows[0]||{},k)))throw Error('CSV_REQUIRED');for(const row of rows)if(required.some(k=>!row[k]))throw Error('CSV_REQUIRED');for(const row of rows)for(const [key,value] of Object.entries(row))if(value==='')delete row[key];const dateOk=s=>/^\d{4}-\d{2}-\d{2}$/.test(s)&&!Number.isNaN(Date.parse(s+'T00:00:00Z'))&&new Date(s+'T00:00:00Z').toISOString().slice(0,10)===s,timeOk=s=>/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(s)&&!Number.isNaN(Date.parse(s))&&new Date(s).toISOString().replace('.000Z','Z')===s;for(const row of rows){if(row.date&&!dateOk(row.date))throw Error('CSV_DATE');if(row.start&&!dateOk(row.start))throw Error('CSV_DATE');if(row.end&&!dateOk(row.end))throw Error('CSV_DATE');if(row.observed_at&&!timeOk(row.observed_at))throw Error('CSV_DATE');}const integer=new Set(['clicks','impressions','sessions','converted_sessions','conversions','revenue_cents','volume','baseline_gsc_clicks','baseline_gsc_impressions','baseline_ga4_sessions','baseline_ga4_conversions','current_gsc_clicks','current_gsc_impressions','current_ga4_sessions','current_ga4_conversions']),numeric=new Set([...integer,'position','lighthouse_performance','value','difficulty']);for(const row of rows)for(const key of numeric)if(Object.hasOwn(row,key)&&row[key]!==''){if(service==='ga4'&&key==='conversions'){row[key]=attributedCountValue(row[key]);continue;}if(service==='ga4'&&key==='revenue_cents'){if(!/^-?(?:0|[1-9]\d*)$/.test(row[key])||!Number.isSafeInteger(Number(row[key])))throw Error('CSV_NUMBER');row[key]=Number(row[key]);continue;}if(!/^(?:0|[1-9]\d*)(?:\.\d+)?$/.test(row[key])||(integer.has(key)&&!/^\d+$/.test(row[key]))||(service==='rank_tracking'&&key==='position'&&!/^\d+$/.test(row[key])))throw Error('CSV_NUMBER');if(service==='decline_detection'&&key==='value')checkHistoryNumber(row[key]);row[key]=Number(row[key]);if(!Number.isFinite(row[key])||(integer.has(key)&&!Number.isSafeInteger(row[key])))throw Error('CSV_NUMBER');}if(service==='backlinks')for(const row of rows)if(Object.hasOwn(row,'nofollow')){if(['true','1','yes'].includes(row.nofollow.toLowerCase()))row.nofollow=true;else if(['false','0','no'].includes(row.nofollow.toLowerCase()))row.nofollow=false;else throw Error('CSV_BOOLEAN');}if(service==='action_plan')for(const row of rows)if(!['critical','high','medium','low'].includes(row.severity.toLowerCase()))throw Error('CSV_VALUE');if(service==='keyword_research')for(const row of rows)if(row.intent&&!['unknown','informational','commercial','transactional','navigational','local'].includes(row.intent.toLowerCase()))throw Error('CSV_VALUE');if((service==='gsc'||service==='gsc_queries'||service==='cannibalization')&&rows.some(row=>Number(row.impressions)>0&&!Object.hasOwn(row,'position')))throw Error('CSV_REQUIRED');if(service==='post_fix_impact'&&rows.length!==1)throw Error('CSV_FORMAT');
  for(const row of rows){
   if([...integer].some(key=>Object.hasOwn(row,key)&&Math.abs(row[key])>1e12))throw Error('CSV_NUMBER');
   if(row.clicks>row.impressions||row.converted_sessions>row.sessions||
      row.baseline_gsc_clicks>row.baseline_gsc_impressions||row.current_gsc_clicks>row.current_gsc_impressions)throw Error('CSV_VALUE');
   if(row.position!==undefined&&(row.position<1||row.position>1000))throw Error('CSV_VALUE');
   if(['gsc','gsc_queries','cannibalization'].includes(service)&&row.impressions===0&&row.position!==undefined)throw Error('CSV_VALUE');
   if(service==='keyword_research'||service==='keyword_recommendations'){
    if(row.difficulty>100)throw Error('CSV_VALUE');
    if(row.intent)row.intent=row.intent.toLowerCase();
   }
  }
  const termKey=value=>value.replace(/\s+/gu,' ').toLowerCase();
  // Tuple boundaries matter when submitted text itself contains a pipe.
  const signature=r=>{
   if(service==='rank_tracking')return JSON.stringify([r.url]);
   if(service==='cannibalization'||service.startsWith('gsc'))return JSON.stringify([r.date,termKey(r.query),r.url,termKey(r.device||'all'),termKey(r.country||'all')]);
   if(service==='ga4')return JSON.stringify([r.date,r.url,r.channel]);
   if(service==='keyword_research'||service==='keyword_recommendations')return termKey(r.keyword);
   if(service==='backlinks')return JSON.stringify([r.source_url,r.target_url]);
   return JSON.stringify(r);
  };
  if(service==='keyword_recommendations'){
   const {start,end}=rows[0];
   if(start>end||rows.some(row=>row.start!==start||row.end!==end))throw Error('CSV_PERIOD');
  }
  const seen=new Map(),segments=new Map();
  for(const [index,row] of rows.entries()){
   const key=signature(row);
   if(seen.has(key)){
    const positions=google?'_'+seen.get(key)+'_'+(index+1):'';
    throw Error('CSV_DUPLICATE'+positions);
   }
   if(google&&service!=='ga4'){
    const base=JSON.stringify([row.date,termKey(row.query),row.url]);
    const device=termKey(row.device||'all'),country=termKey(row.country||'all');
    const group=segments.get(base)||[];
    const overlap=group.find(part=>
     (part.device==='all'||device==='all'||part.device===device)&&
     (part.country==='all'||country==='all'||part.country===country));
    if(overlap)throw Error('OVERLAPPING_GSC_ROWS_'+overlap.number+'_'+(index+1));
    group.push({device,country,number:index+1});
    segments.set(base,group);
   }
   seen.set(key,index+1);
  }
  if(service==='rank_tracking'){const contexts=new Set(rows.map(r=>JSON.stringify([r.observed_at,r.keyword.trim(),r.location.trim(),(r.source_label||'').trim()])));if(contexts.size!==1)throw Error('CSV_PERIOD');const [observed_at,keyword,location,source_label]=[rows[0].observed_at,rows[0].keyword.trim(),rows[0].location.trim(),(rows[0].source_label||'').trim()];if(!keyword||!location)throw Error('CSV_REQUIRED');const normalized=rows.map(r=>{const item={url:r.url,position:r.position};if(r.title!==undefined){if(r.title.length>1000)throw Error('CSV_VALUE');item.title=r.title;}if(r.snippet!==undefined){if(r.snippet.length>3000)throw Error('CSV_VALUE');item.snippet=r.snippet;}if(r.features!==undefined){try{item.features=JSON.parse(r.features);}catch(_){throw Error('INVALID_JSON_features');}if(!Array.isArray(item.features)||item.features.length>50||item.features.some(v=>typeof v!=='string'||v.length>100))throw Error('CSV_VALUE');}return item;});return {observed_at,keyword,location,source_label,rows:normalized};}if(service==='competitor_analysis'||service==='content_gaps'){const periods=new Set(rows.map(r=>[r.start,r.end].join('|')));if(periods.size!==1)throw Error('CSV_PERIOD');const [start,end]=[rows[0].start,rows[0].end];if(start>end)throw Error('CSV_PERIOD');const pages=new Map();for(const row of rows){if(!pages.has(row.url))pages.set(row.url,{url:row.url,keywords:[]});const page=pages.get(row.url);const term=row.keyword.toLocaleLowerCase();if(page.keywords.some(v=>v.toLocaleLowerCase()===term))throw Error('CSV_DUPLICATE');page.keywords.push(row.keyword);}return {start,end,pages:[...pages.values()]};}if(service==='decline_detection'||service==='growth_opportunities'){rows.sort((a,b)=>a.date.localeCompare(b.date));for(let i=1;i<rows.length;i++)if(rows[i-1].date===rows[i].date)throw Error('CSV_DUPLICATE');return {history:rows};}if(service==='action_plan'){for(const row of rows)row.severity=row.severity.toLowerCase();return {findings:rows};}if(service==='post_fix_impact'){const r=rows[0],n=k=>Number(r[k]);return {baseline:{gsc:{clicks:n('baseline_gsc_clicks'),impressions:n('baseline_gsc_impressions')},ga4:{sessions:n('baseline_ga4_sessions'),conversions:n('baseline_ga4_conversions')}},gsc:{clicks:n('current_gsc_clicks'),impressions:n('current_gsc_impressions')},ga4:{sessions:n('current_ga4_sessions'),conversions:n('current_ga4_conversions')}};}if(service==='keyword_recommendations'){
   const {start,end}=rows[0];
   return {start,end,rows:rows.map(({start,end,...observation})=>observation)};
  }
  if(service==='keyword_research')return {rows};if(service==='gsc'||service==='gsc_queries'||service==='cannibalization'||service==='ga4'){const dates=rows.map(r=>r.date).sort();const period={start:dates[0],end:dates[dates.length-1]};if(service==='ga4'){const currencies=[...new Set(rows.map(r=>r.currency))];if(currencies.length!==1||! /^[A-Z]{3}$/.test(currencies[0]))throw Error('CSV_CURRENCY');return {...period,currency:currencies[0],rows};}return {...period,rows};}if(service==='ctr_opportunities'||service==='ranking_opportunities')return {gsc_metrics:rows};if(service==='pagespeed'){
   if(rows.length!==1)throw Error('CSV_FORMAT');
   const row=rows[0],out={observed_at:row.observed_at,kind:row.kind};
   const samples=['lcp_ms','inp_ms','cls','ttfb_ms','fcp_ms'].filter(key=>Object.hasOwn(row,key));
   const hasScore=Object.hasOwn(row,'lighthouse_performance');
   if(row.kind==='lab'){
    if(!hasScore)throw Error('CSV_REQUIRED');
    if(samples.length||row.lighthouse_performance>1)throw Error('CSV_VALUE');
    out.lighthouse_performance=row.lighthouse_performance;
   }else if(row.kind==='field_samples'){
    if(hasScore)throw Error('CSV_VALUE');
    if(!samples.length)throw Error('CSV_REQUIRED');
    for(const key of samples){
     try{out[key]=JSON.parse(row[key]);}catch(_){throw Error('CSV_VALUE');}
     const max=key==='cls'?100:3600000;
     if(!Array.isArray(out[key])||!out[key].length||out[key].length>1000||out[key].some(v=>!Number.isFinite(v)||v<0||v>max))throw Error('CSV_VALUE');
    }
   }else throw Error('CSV_VALUE');
   return out;
  }if(service==='ai_mentions'){return {responses:rows.map(r=>{let citations=[];if(r.citations){try{citations=JSON.parse(r.citations);}catch(_){throw Error('INVALID_JSON_citations');}if(!Array.isArray(citations)||citations.length>50||citations.some(v=>typeof v!=='string'))throw Error('CSV_VALUE');}return {...r,citations};})};}return {rows};}
 function collectProfileData(data){for(const field of by('service-profile-fields').querySelectorAll('[data-profile-field]')){const key=field.dataset.profileField,value=field.value.trim();
  if(field.dataset.snapshotFlag==='1'){
   // Preserve the original JSON type, including invalid strings, until explicitly edited.
   if(field.dataset.profileFromJson==='1')continue;
   if(value==='')delete data[key];
   else data[key]=value==='true';
   continue;
  }
  if(!value){if(field.required)throw Error('REQUIRED_'+key);continue;}if(field.dataset.profileJson==='1'){try{data[key]=JSON.parse(value);}catch(_){field.focus();throw Error('INVALID_JSON_'+key);}if(key==='history'){try{checkHistoryJson(by('service-select').value,value);}catch(error){error.field=field;throw error;}}}else if(field.type==='number'){const n=Number(value);if(!Number.isFinite(n))throw Error('INVALID_NUMBER_'+key);data[key]=field.step==='1'?Math.trunc(n):n;}else data[key]=value;}return data;}
 function renderQueryEvidence(root,alignment){if(!alignment||!alignment.fields)return;add(root,'h4',t.query_evidence);add(root,'p',t.query_terms_label+': '+(Array.isArray(alignment.terms)?alignment.terms.filter(x=>typeof x==='string').join(', '):''));add(root,'p',t.exact_token_limit,'muted');const dl=add(root,'dl','','metrics'),fields=[['title','title_field'],['description','description_field'],['h1','h1_field'],['body','body_field']];for(const [key,label] of fields){const row=alignment.fields[key];if(!row)continue;const item=add(dl,'div','');const percent=typeof row.coverage_percent==='number'&&Number.isFinite(row.coverage_percent)?Math.max(0,Math.min(100,row.coverage_percent)):null;add(item,'dt',t[label]);const dd=add(item,'dd',t.coverage+': '+(percent===null?'—':percent+'%'));const matched=Array.isArray(row.matched_terms)?row.matched_terms.filter(x=>typeof x==='string').join(', '):'';const missing=Array.isArray(row.missing_terms)?row.missing_terms.filter(x=>typeof x==='string').join(', '):'';add(dd,'small',t.matched_terms+': '+(matched||'—'));add(dd,'small',t.missing_terms+': '+(missing||'—'));}}
 const url=id=>'/aivisiory/analysis-workspace?'+new URLSearchParams({project_id:c.project,lang:c.lang,service_report_id:id});
 function clearFieldError(field){field.removeAttribute('aria-invalid');const ids=(field.getAttribute('aria-describedby')||'').split(/\s+/).filter(id=>id&&id!=='service-message');if(ids.length)field.setAttribute('aria-describedby',ids.join(' '));else field.removeAttribute('aria-describedby');}
 function clearFieldErrors(){for(const field of by('service-form').querySelectorAll('[aria-invalid="true"]'))clearFieldError(field);}
 const show=(s,problem=false)=>{const message=by('service-message');message.setAttribute('role',problem?'alert':'status');message.setAttribute('aria-live',problem?'assertive':'polite');message.textContent=s;if(!problem)clearFieldErrors();};
 const backgroundStatus=document.createElement('p');backgroundStatus.id='service-background-status';backgroundStatus.setAttribute('role','status');by('service-message').after(backgroundStatus);
 const backgroundText={en:['An earlier analysis was saved. Open it from history. Your current input is unchanged.','Check the earlier analysis request in history before retrying. Your current input is unchanged.'],ru:['Предыдущий анализ сохранён. Откройте его из истории. Текущий ввод сохранён.','Перед повтором проверьте предыдущий запрос анализа в истории. Текущий ввод сохранён.'],uk:['Попередній аналіз збережено. Відкрийте його з історії. Поточне введення збережено.','Перед повтором перевірте попередній запит аналізу в історії. Поточне введення збережено.']}[c.lang==='ua'?'uk':c.lang]||['An earlier analysis was saved. Open it from history. Your current input is unchanged.','Check the earlier analysis request in history before retrying. Your current input is unchanged.'];
 const edited=()=>{selectionGeneration++;if(busy)show('');};for(const event of ['input','change']){by('service-form').addEventListener(event,edited);by('selected-url-id').addEventListener(event,edited);}
 window.addEventListener('pagehide',()=>{selectionGeneration++;});window.addEventListener('pageshow',e=>{if(e.persisted)selectionGeneration++;});
 function fieldErrorText(code){
  if(code==='INVENTORY_CSV_URL')return pageLabel('Use full URLs with the same scheme, domain and port.','Укажите полные URL с одинаковыми протоколом, доменом и портом.','Укажіть повні URL з однаковими протоколом, доменом і портом.');
  if(code==='INVENTORY_CSV_TIME')return pageLabel('Set one UTC time for the list in observed_at, for example 2026-12-01T10:00:00Z.','Укажите одно время сбора списка в observed_at по UTC, например 2026-12-01T10:00:00Z.','Укажіть один час збору списку в observed_at за UTC, наприклад 2026-12-01T10:00:00Z.');
  if(code==='INVENTORY_CSV_COMPLETE')return pageLabel('Use true or false consistently for inventory_complete.','Укажите одно значение inventory_complete для всего списка, true или false.','Укажіть одне значення inventory_complete для всього списку, true або false.');
  const language=c.lang==='ua'?'uk':c.lang;
  const overlap=/^OVERLAPPING_GSC_ROWS(?:_(\d+)_(\d+))?$/.exec(code);
  if(overlap){
   const [,first,second]=overlap;
   return pageLabel(
    (first?`CSV records ${first} and ${second} overlap. `:'The data overlaps. ')+'Keep either totals or the country and device breakdown for the same date, page and query.',
    (first?`Записи CSV ${first} и ${second} пересекаются. `:'Данные пересекаются. ')+'Для одной даты, страницы и запроса оставьте либо итог, либо разбивку по странам и устройствам.',
    (first?`Записи CSV ${first} і ${second} перетинаються. `:'Дані перетинаються. ')+'Для однієї дати, сторінки й запиту залиште або підсумок, або розподіл за країнами та пристроями.'
   );
  }
  const duplicate=/^CSV_DUPLICATE_(\d+)_(\d+)$/.exec(code);
  if(duplicate){
   const [,first,second]=duplicate;
   return pageLabel(
    `CSV records ${first} and ${second} have the same dimensions. Count from the first record after the header. Keep one record or correct the values and upload again.`,
    `В записях ${first} и ${second} совпадают параметры. Нумерация начинается после заголовка CSV. Оставьте одну запись или исправьте параметры и загрузите файл снова.`,
    `У записах ${first} і ${second} збігаються параметри. Нумерація починається після заголовка CSV. Залиште один запис або виправте параметри й завантажте файл знову.`
   );
  }
  if(code==='STALE_PAGE_HTML')return pageLabel(
   'The HTML belongs to another page. Paste this page’s HTML or select the original URL.',
   'HTML относится к другой странице. Вставьте HTML выбранной страницы или вернитесь к исходному URL.',
   'HTML належить іншій сторінці. Вставте HTML вибраної сторінки або поверніться до початкової URL-адреси.'
  );
  if(code==='SELECTED_PAGE_MISMATCH')return pageLabel(
   'Choose a saved report for the selected page. Check the path and query parameters.',
   'Выберите отчёт для этой страницы. Сверьте путь и параметры URL.',
   'Виберіть звіт для цієї сторінки. Звірте шлях і параметри URL.'
  );
  if(code==='INVALID_HISTORY'&&by('service-select').value==='decline_detection'&&profileSchema().properties?.content_context){
   return ({
    en:'Enter 2 to 365 consecutive days in YYYY-MM-DD order. Use a nonnegative whole number for each day. Check missing or duplicate dates.',
    ru:'Укажите от 2 до 365 дней подряд в формате ГГГГ-ММ-ДД. Для каждого дня нужно целое неотрицательное число. Проверьте пропуски и повторы дат.',
    uk:'Укажіть від 2 до 365 днів поспіль у форматі РРРР-ММ-ДД. Для кожного дня потрібне ціле невід’ємне число. Перевірте пропуски та повтори дат.'
   })[language]||errorMessage(code);
  }
  const match=/^(?:INVALID_JSON_|INVALID_NUMBER_|REQUIRED_)(.+)$/.exec(code);
  const label=match&&by('service-label-'+match[1])?.textContent;
  return (label?label+'. ':'')+errorMessage(code);
 }
 const fail=(code,field=null)=>{clearFieldErrors();show(fieldErrorText(code),true);if(!field){if(code==='INVALID_CONTENT_CONTEXT')field=by('service-content-page_url')||by('service-data');else if(code==='INVALID_SOURCE_TIMEZONE'&&by('service-content-timezone'))field=by('service-content-timezone');else if(code==='HISTORY_PRECISION_LOSS')field=by('service-data');else if(code==='INVALID_HISTORY')field=by('service-field-history')||by('service-data');else if(['INVALID_SOURCE_CONTEXT','INVALID_SOURCE_TIMEZONE','INVALID_SOURCE_FILTERS'].includes(code))field=by('service-data');else if(['INVALID_JSON','INVALID_HTML_INPUT','NATIVE_EVENT_METRIC_CONFLICT'].includes(code))field=by('service-data');else if(['REQUIRED_HTML','INVALID_HTML','HTML_COMPLEXITY_LIMIT','CONTENT_LIMIT_EXCEEDED'].includes(code))field=by('service-html');else if(code.startsWith('INVALID_JSON_'))field=by('service-field-'+code.slice(13));else if(code.startsWith('INVALID_NUMBER_'))field=by('service-field-'+code.slice(15));else if(code.startsWith('REQUIRED_'))field=by('service-field-'+code.slice(9));else if(code.startsWith('CSV_')||['CSV_SIZE','FILE_SIZE'].includes(code))field=by('service-data-file');}if(field&&!field.disabled){field.setAttribute('aria-invalid','true');const ids=new Set((field.getAttribute('aria-describedby')||'').split(/\s+/).filter(Boolean));ids.add('service-message');field.setAttribute('aria-describedby',[...ids].join(' '));for(let panel=field.closest('details');panel;panel=panel.parentElement?.closest('details'))panel.open=true;field.focus();}else{const message=by('service-message');message.tabIndex=-1;message.focus();}};
 // Native required controls fire before submit. Report malformed advanced input
 // first, once per validation pass, without bypassing the required controls.
 let reportingJson=false;
 by('service-form').addEventListener('invalid',event=>{
  if(!event.target.closest('#service-profile-fields'))return;
  const input=by('service-data');
  if(!input.value.trim())return;
  if(reportingJson){event.preventDefault();return;}
  try{JSON.parse(input.value);}catch{
   event.preventDefault();
   reportingJson=true;
   queueMicrotask(()=>{reportingJson=false;});
   fail('INVALID_JSON',input);
  }
 },true);

 function renderEvidence(root,r,urlId,total){const checks=Array.isArray(r.checks)?r.checks:[],section=add(root,'section','','service-evidence');add(section,'h4',total?t.evidence+' · '+total:t.evidence);if(!checks.length&&!total)add(section,'p',t.no_findings,'muted');const flagged=item=>['ISSUE','NEEDS_REVIEW'].includes(item?.status);
 for(const rawCheck of [...checks].sort((a,b)=>Number(flagged(b))-Number(flagged(a)))){if(!rawCheck||typeof rawCheck!=='object')continue;const check={...rawCheck},fp=c.factor_presentation;if(check.source==='HTML_ONLY'&&fp?.html_metadata?.limitations?.[check.code]&&fp.states?.[check.status]){const texts=fp.html_metadata;check.limitation=texts.limitations[check.code];check.recommendation=texts.recommendations[check.presentation_key]||texts.recommendations.review;check.display_status=fp.states[check.status];}if(check.source==='HTML_ONLY'&&fp?.html_schema?.limitations?.[check.code]&&fp.states?.[check.status]){const texts=fp.html_schema;check.limitation=texts.limitations[check.code];let key=check.recommendation_type==='REVIEW_APPLICABILITY'?'REVIEW_APPLICABILITY':check.status;
 if(check.code==='M06'&&check.status==='NEEDS_REVIEW'&&check.recommendation_type==='EVIDENCE_BASED_REVIEW')key='M06_MISSING_IMAGE';
 check.recommendation=texts.recommendations[key];check.display_status=fp.states[check.status];}if(check.source==='HTML_ONLY'&&fp?.html_local?.limitations?.[check.code]&&fp.states?.[check.status]){const texts=fp.html_local;check.limitation=texts.limitations[check.code];check.recommendation=texts.recommendations[check.status];check.display_status=fp.states[check.status];}if(check.source==='USER_IMPORTED_DATA'&&check.evidence?.measurement_version==='site-graph-20261105'&&fp?.site_graph?.limitations?.[check.code]&&fp.states?.[check.status]){check.limitation=fp.site_graph.limitations[check.code];check.recommendation=fp.site_graph.advice?.[check.code]?.[check.status]??fp.recommendations[check.status];check.display_status=fp.states[check.status];}if(check.source==='USER_IMPORTED_DATA'&&check.evidence?.measurement_version!=='crawl-factor-evidence-20261218'&&fp?.limitations?.[check.code]&&fp.states?.[check.status]){check.limitation=fp.limitations[check.code];check.recommendation=fp.recommendations[check.status];check.display_status=fp.states[check.status];}if(check.code==='D18'&&check.source==='HTML_ONLY'&&check.evidence?.measurement_version==='modified-dates-20261110'&&fp?.html_modified_dates?.[check.status]&&fp.states?.[check.status]){check.limitation=fp.html_modified_dates.limitation;check.recommendation=fp.html_modified_dates[check.status];check.display_status=fp.states[check.status];}
 if(check.source==='USER_SUPPLIED_HTTP_CAPTURE'&&typeof check.evidence?.header_directives==='string'&&fp?.robotsCapture?.[check.code]?.title){
  const row=fp.robotsCapture[check.code];
  check.observed_at=check.evidence.observed_at;
  check.recommendation=row[check.status];
  check.limitation=fp.robotsCapture.limit;
  check.code=row.title;
 }
 if(check.source==='HTML_ONLY'&&fp?.address?.[check.code]&&fp.states?.[check.status]){
  const text=fp.address[check.code];
  const key=check.code==='A13'&&check.status==='OBSERVED'&&check.evidence?.has_query===true?'query':check.status;
  check.limitation=text.limitation;
  check.recommendation=text[key];
  check.display_status=fp.states[check.status];
 }
 if(check.source==='USER_IMPORTED_DATA'&&fp?.states?.[check.status]){
  const e=check.evidence, version=e?.measurement_version;
  if(fp.lab&&version===fp.lab.version&&fp.lab[check.code]&&check.status==='OBSERVED'&&Number.isFinite(e[e.metric])){
   const key=e.metric,value=Number(e[key].toFixed(key==='cls'?6:2));
   check.recommendation=(key==='response_ms'?fp.lab.response:key.split('_')[0].toUpperCase())+' · '+value+(key==='cls'?'':' '+fp.lab.ms)+'. '+fp.lab[check.code];
   check.limitation=fp.lab.limit;
   check.display_status=fp.states[check.status];
  }
  const labels=check.code==='A14'&&version==='url-inventory-20261106'?fp.inventory:
   ['A21','E08'].includes(check.code)&&version==='link-response-factors-20261109'?fp.httpLinks:null;
  if(labels?.[check.status]){
   check.limitation=labels.limitation;
   check.recommendation=labels[check.status];
   check.display_status=fp.states[check.status];
  }
  if(check.code==='A30'&&version==='site-graph-20261105'&&e.overlap_method==='Jaccard/3/v1'&&fp.overlap){
   const t=fp.overlap;
   const summary=e.pairs_compared===0?t.unknown:t.result.replace('{pairs}',e.pairs_compared).replace('{hits}',e.similar_pairs);
   check.recommendation=summary+' '+(check.status==='NEEDS_REVIEW'?t.review:t.clear);
   check.limitation+=' '+t.limit;
  }
 }
 if(check.evidence?.measurement_version==='page-elements-20261218'&&fp?.elements?.[check.code]){
  check.recommendation=fp.elements[check.code];
  check.limitation=check.evidence.capture_sha256?fp.elements.capture_limit:check.evidence.review_version&&check.code.startsWith('M')?fp.elements.store_limit:(check.code.startsWith('L')||check.code==='A24'?fp.elements.schema_limit:fp.elements.limit);
  check.display_status=fp.states[check.status];
 }
 const item=add(section,'article','','evidence-item');const caption=check.evidence?.capture_sha256?fp.elements['name_'+check.code]:null;add(item,'h5',caption?check.code+' · '+caption:check.code||check.id||t.finding);add(item,'p',t.status_label+': '+(check.display_status||codeLabel(check.status||'NOT_MEASURED'))+' · '+t.severity+': '+codeLabel(check.severity||'—'));if(check.source||check.observed_at)add(item,'p',t.source+': '+sourceName(check.source||r.source||'—')+' · '+(check.observed_at||r.observed_at||'—'),'muted');
 if(check.evidence?.measurement_version==='page-elements-20261218'){
  const parts=Object.entries(fp.elementLabels).filter(([key])=>check.evidence[key]!=null)
   .map(([key,label])=>label+': '+check.evidence[key]);
  add(item,'p',parts.join(' · '),'element-counts');
 }
 if(flagged(check)&&Number(urlId)>0){
  const related=(c.issue_links?.[check.code]||[]).filter(id=>id!==r.service);
  if(related.length){
   const links=add(item,'div','','av-issue-links');
   for(const id of related)add(links,'a',serviceTitle(id)+' →').href=focusLink(id,urlId);
  }
 }
 if(Object.hasOwn(check,'evidence')){const details=add(item,'details','');add(details,'summary',t.finding);add(details,'pre',JSON.stringify(check.evidence,null,2));}if(check.recommended_fix||check.recommendation)add(item,'p',t.recommendation_label+': '+(check.recommended_fix||check.recommendation));if(typeof check.limitation==='string'&&check.limitation)add(item,'p',t.limitation+': '+check.limitation,'factor-limitation');}}
 function renderRecommendationContract(root,rec){const labels=c.service_rec_labels||{},rows=[['impact',rec.business_impact||rec.expected_outcome],['effort',rec.estimated_effort],['confidence',rec.confidence],['dependencies',rec.priority_inputs?.dependencies],['cost',rec.priority_inputs?.estimated_cost||rec.cost_basis],['verification',rec.verification_method],['status',rec.current_status],['created',rec.created_at],['updated',rec.updated_at],['version',rec.analysis_version],['source',rec.data_source]],dl=add(root,'dl','','recommendation-contract');for(const [key,value] of rows)if(value!==null&&value!==undefined){const row=add(dl,'div','');add(row,'dt',labels[key]||key);add(row,'dd',typeof value==='object'?JSON.stringify(value):String(value));}}
 function renderRankEvidence(root,detail){if(!Array.isArray(detail?.observations))return;const lang=c.lang==='ua'?'uk':c.lang,labels=lang==='ru'?['Снимок SERP из импорта','Подпись источника','Позиция','Фрагмент','Особенности результата']:lang==='uk'?['Імпортований знімок SERP','Мітка джерела','Позиція','Фрагмент','Особливості результату']:['Imported SERP snapshot','Source label','Position','Snippet','Result features'],section=add(root,'section','','service-evidence');add(section,'h4',labels[0]);add(section,'p',labels[1]+': '+(detail.source_label||'USER_IMPORTED; unverified'));const list=add(section,'ol','');for(const row of detail.observations){if(!row||typeof row!=='object')continue;const li=add(list,'li',''),a=add(li,'a',String(row.position||'—')+'. '+(row.title||row.url||'—'));a.href=String(row.url||'#');a.rel='nofollow noopener noreferrer';if(row.snippet)add(li,'p',labels[3]+': '+row.snippet);if(Array.isArray(row.features)&&row.features.length)add(li,'small',labels[4]+': '+row.features.join(', '));}add(section,'small',detail.method||'USER_IMPORTED; not independently verified','muted');}
 function renderComparison(root,comparison,lines){if(!comparison||typeof comparison!=='object')return;const language=c.lang==='ua'?'uk':c.lang,labels=language==='ru'?['Сравнение с базовым отчётом','Статус','Изменение','Не измерено']:language==='uk'?['Порівняння з базовим звітом','Стан','Зміна','Не виміряно']:['Baseline comparison','Status','Change','Not measured'],section=add(root,'section','','service-evidence');add(section,'h4',labels[0]);add(section,'p',labels[1]+': '+(lines?.status||(({ru:{INCOMPARABLE:'Несопоставимы',COMPARABLE:'Сопоставимы',PARTIAL_COMPARISON:'Частично сопоставимы'},uk:{INCOMPARABLE:'Непорівнювані',COMPARABLE:'Порівнювані',PARTIAL_COMPARISON:'Частково порівнювані'}}[language]||{})[comparison.status]||comparison.status||'INCOMPARABLE')));if(typeof comparison.reason==='string'&&comparison.reason)add(section,'p',comparisonReasonText(comparison.reason),'comparison-reason');for(const [i,row] of (comparison.changes||[]).entries())if(row&&typeof row==='object'){
   const line=lines?.changes?.[i]??((row.metric||'—')+' · '+String(row.before)+' → '+String(row.after)+' '+(row.unit||'')+' · '+(row.source||'—')+' · '+(row.change||''));
   add(section,'p',labels[2]+': '+line);
  }
  for(const [i,row] of (comparison.not_measured||[]).entries())if(row&&typeof row==='object'){
   const line=lines?.missing?.[i]??((row.metric||'—')+' · '+comparisonReasonText(row.reason||'NOT_MEASURED'));
   add(section,'p',labels[3]+': '+line);
  }
  for(const [i,limit] of (comparison.limitations||[]).entries())add(section,'small',lines?.limits?.[i]??limit,'muted');
 }
 function renderAllocations(root,detail){if(!Array.isArray(detail?.allocations)||!detail.allocations.length)return;const mt=c.metric_text||{},section=add(root,'section','','allocation-evidence');add(section,'h4',mt.allocation_breakdown);const wrapper=add(section,'div','','table-responsive'),table=add(wrapper,'table','');add(table,'caption',mt.attribution_model+': '+(mt[detail.model]||detail.model));const head=add(add(table,'thead',''),'tr','');for(const key of ['url','channel','attributed_revenue'])add(head,'th',mt[key]).setAttribute('scope','col');const body=add(table,'tbody','');for(const row of detail.allocations){const tr=add(body,'tr','');add(tr,'td',row.url);add(tr,'td',row.channel);add(tr,'td',String(row.revenue_cents)+' '+mt.minor_currency_units+' '+(detail.currency||''));}}
 function renderSupplementalEvidence(root,r,liveDetail=false){const mt=c.metric_text||{},detail=r.detail||{},sections=[];
 const guide=c.service_import_checks;
 for(const factor of Object.values(detail.dataset_factor_observations||{})){
  const rules=guide?.rules?.[r.service]?.[factor.factor_id];
  if(!rules||factor.source!=='USER_IMPORTED_DATA')continue;
  const zero=r.service==='backlinks'&&factor.status==='OBSERVED'&&rules.ZERO&&factor.evidence?.[factor.factor_id==='F06'?'lost_links':'added_links']===0;
  const text=zero?rules.ZERO:factor.status==='NOT_MEASURED'?guide.missing:rules[factor.status];
  if(typeof text==="string"){
   const lines=[text];
   if(r.service==="backlinks"&&["F03","F04","F06","F07","F08","F09","F10","F11","F12","F13","F14","F15"].includes(factor.factor_id)){
    for(const key of ["topic_matches","topic_differences","topic_unknown","review_pairs","same_host_links","blank_anchor","missing_anchor","missing_relation","lost_links","added_links","previous_added","added_delta","interval_seconds","eligible_pairs","eligible_hosts","within_host_pairs","cross_host_pairs","publication_pages","brand_pages","linked_mentions","unknown_mentions","classified_mentions","editorial_mentions","competitor_checked","competitor_links","checked_mentions","unlinked_mentions","attributed_pages","attributed_hosts"]){
     if(mt[key]&&Number.isInteger(factor.evidence?.[key]))lines.push(mt[key]+": "+factor.evidence[key]);
    }
   }
   sections.push({title:guide.title+" · "+factor.factor_id,lines});
  }
 }
 if(['gsc','ga4'].includes(r.service)&&Array.isArray(detail.imported_metric_evidence)){
  const code=r.service==='gsc'?'IMPORTED_GSC_CTR':'IMPORTED_GA4_CONVERSION_RATE';
  for(const observation of detail.imported_metric_evidence){
   if(observation?.code!==code||observation.status!=='OBSERVATION_ONLY'||observation.certified_factor!==false||typeof observation.finding!=='string'||typeof observation.recommended_next_step!=='string')continue;
   sections.push({title:r.service==='gsc'?'CTR':mt.conversion_rate,lines:[observation.finding,observation.recommended_next_step]});
  }
 }
 if(!liveDetail&&r.service==='ai_mentions'&&Array.isArray(detail.observations)&&detail.observations.length){const lines=[mt.entity+': '+(detail.entity??mt.missing)];let omitted=detail.observations.length>5;for(const [i,row] of detail.observations.slice(0,5).entries()){lines.push('#'+(i+1)+' · '+mt.provider+': '+(row.provider||'')+' · '+mt.model+': '+(row.model||''));lines.push(mt.observed_at+': '+(row.observed_at||''));lines.push(mt.literal_match+': '+(row.entity_text_match===null||row.entity_text_match===undefined?mt.missing:mt[String(Boolean(row.entity_text_match))]));const urls=Array.isArray(row.citations)?row.citations:[];lines.push(mt.supplied_citations+': '+urls.length);for(const url of urls.slice(0,10))lines.push(String(url));if(urls.length>10)omitted=true;}if(omitted)lines.push(mt.partial_evidence);sections.push({title:mt.ai_observations,lines});}if(r.service==='growth_opportunities'&&detail.trend){const lines=[];for(const [key,label] of Object.entries({first:'first_observation_value',last:'last_observation_value',absolute_change:'absolute_change',percent_change:'percent_change'})){const value=detail.trend[key];lines.push(mt[label]+': '+(value===null||value===undefined?mt.missing:String(value))+(key==='percent_change'&&value!==null&&value!==undefined?' %':''));}sections.push({title:mt.trend_summary,lines});}for(const section of sections){const node=add(root,'section','','supplemental-evidence');add(node,'h4',section.title);for(const line of section.lines)add(node,'p',line);}}
 function renderDeclineObservations(root,r){if(r.service!=='decline_detection'||!Array.isArray(r.detail?.alerts)||!r.detail.alerts.length)return;const labels=c.service_decline_labels;if(!labels)return;const section=add(root,'section','','decline-observations'),wrap=add(section,'div','','table-responsive'),table=add(wrap,'table','');add(table,'caption',labels.caption);const head=add(add(table,'thead',''),'tr',''),keys=['previous_date','date','previous','current','change_percent','comparison_days'];for(const key of keys){const th=add(head,'th',labels[key]);th.scope='col';}const body=add(table,'tbody','');for(const alert of r.detail.alerts){const row=add(body,'tr','');for(const key of keys)add(row,'td',String(alert[key]??'—'));}}
 function serviceTitle(id){const definition=c.service_catalog?.[id]||{},locale=['uk','ua'].includes(c.lang)?'uk':(c.lang==='ru'?'ru':'en');for(const key of ['title_'+locale,'title_en','title_ru'])if(typeof definition[key]==='string'&&definition[key].trim())return definition[key];return id;}
 function showDailySequence(root,result){
  const detail=result.detail,series=detail?.daily_decrease;
  const trend=detail?.sustained_decline;
  if(result.service==='decline_detection'&&trend?.method==='p05-five-days-v1'&&c.service_sustained_decline){
   const [title,rule,next]=c.service_sustained_decline;
   const section=add(root,'section','','sustained-decline');
   add(section,'h4',title);
   add(section,'p',trend.start+' → '+trend.end);
   add(section,'p',trend.values.join(' → '));
   add(section,'p',rule);
   add(section,'p',next);
  }
  if(result.service!=='decline_detection'||!series||!detail.period)return;
  if(!c.service_daily_decrease)return;
  const [title,scope]=c.service_daily_decrease;
  const note=add(root,'section','','decline-series');
  add(note,'h4',title);
  add(note,'p',detail.period.start+' → '+detail.period.end+' · '+series.first+' → '+series.last);
  add(note,'p',scope);
 }
 function reportNavigation(generation=null){
  const root=by('service-content'),heading=root?.querySelector('h3');
  if(!heading||!by('service-permalink')||root.querySelector('#service-jump'))return;
  heading.id='service-heading';
  heading.tabIndex=-1;
  root.setAttribute('role','region');
  root.setAttribute('aria-labelledby',heading.id);
  const jump=document.createElement('button');
  jump.type='button';
  jump.id='service-jump';
  jump.textContent=({ru:'Перейти к ссылкам отчёта, PDF и CSV',ua:'Перейти до посилань звіту, PDF і CSV',uk:'Перейти до посилань звіту, PDF і CSV'})[c.lang]||'Jump to report, PDF and CSV links';
  jump.setAttribute('aria-controls','service-permalink service-pdf service-csv');
  jump.addEventListener('click',()=>by('service-permalink').focus());
  heading.after(jump);
  // Keep uploaded data in the current form only. An archived result is not input.
  const repeat=document.createElement('button');
  repeat.id='service-repeat';repeat.type='button';
  const labels={
   ru:['Повторить анализ','Запустить новый анализ','Проверьте страницу и укажите актуальные данные. Результат сохранится отдельно.'],
   uk:['Повторити аналіз','Запустити новий аналіз','Перевірте сторінку й укажіть актуальні дані. Результат збережеться окремо.'],
   en:['Repeat analysis','Start a new analysis','Check the page and supply current data. The result will be saved separately.']
  };
  const copy=labels[c.lang==='ua'?'uk':c.lang]||labels.en;
  const form=by('service-form'),select=by('service-select');
  const currentService=select.value,currentPage=by('selected-url-id').value;
  const sameInput=()=>generation!==null&&generation===selectionGeneration&&
    currentService===select.value&&currentPage===by('selected-url-id').value;
  repeat.textContent=generation===null?copy[1]:copy[0];
  const icon=document.createElementNS('http://www.w3.org/2000/svg','svg');
  icon.setAttribute('aria-hidden','true');
  icon.setAttribute('viewBox','0 0 24 24');
  icon.setAttribute('width','17');icon.setAttribute('height','17');
  const arrow=document.createElementNS(icon.namespaceURI,'path');
  arrow.setAttribute('d','M4 4v6h6M4 10a8 8 0 1 1 1 7');
  arrow.setAttribute('fill','none');arrow.setAttribute('stroke','currentColor');
  arrow.setAttribute('stroke-width','1.8');arrow.setAttribute('stroke-linecap','round');
  icon.append(arrow);repeat.prepend(icon);
  repeat.addEventListener('click',()=>{
   if(busy||fileLoading)return;
   if(!sameInput()){
    for(let panel=select.closest('details');panel;panel=panel.parentElement?.closest('details'))panel.open=true;
    show(copy[2]);select.focus();return;
   }
   repeat.focus({preventScroll:true});
   form.requestSubmit(by('service-run'));
  });
  jump.after(repeat);
 }
 reportNavigation();
 const sourceName=key=>Object.hasOwn(c.service_sources||{},key)?c.service_sources[key]:key;
 function renderReportSource(root,r,lines){
  add(root,'p',t.source+': '+sourceName(r.source)+' · '+(r.observed_at||'—'));
  const context=r.detail?.content_context,labels=c.decline_context_labels;
  if(r.service!=='decline_detection'||!context)return;
  if(Array.isArray(lines)&&lines.length===6&&lines.every(line=>typeof line==='string')){
   lines.forEach((line,i)=>add(root,'p',line,i===lines.length-1?'decline-source-warning':''));
  }else if(labels){
   // Older responses still need the user-declared source warning.
   add(root,'p',labels[0]+': '+context.page_url);
   add(root,'p',labels[5],'decline-source-warning');
  }
 }
 function journey(root,guide,report){
  if(!guide||!root)return;
  const [title,plan,previous,missing,measured]=guide.labels;
  const box=add(root,'section','','service-next');
  add(box,'h4',title);
  if(guide.problem)add(box,'strong',guide.problem).dataset.briefRole='problem';
  add(box,'p',guide.action).dataset.briefRole='action';
  add(box,'p',guide.tip).dataset.briefRole='verification';
  if(guide.previous){
   const a=add(box,'a',previous+' #'+guide.previous);
   a.href=url(guide.previous)+'#service-content';
   add(box,'p',guide.changes.length?measured:missing);
   if(guide.changes.length){
    const list=add(box,'ul','');
    for(const line of guide.changes)add(list,'li',line);
   }
  }
  const nav=add(box,'div','','line');
  const run=add(nav,'a',guide.export_upload||t.recheck);
  run.href=guide.export_upload
   ?'/aivisiory/analysis-workspace?'+new URLSearchParams({project_id:c.project,lang:c.lang})+(guide.export_gsc_table?'#gsc-table':guide.export_ga_table?'#ga4-table':guide.export_links?'#gsc-external-links':'#standard-google-export')
   :url(report)+'#service-workbench';
  if(!guide.needs_data&&guide.problem){const tasks=add(nav,'a',plan+' →');
  tasks.href='/aivisiory/seo-action-workspace?'+new URLSearchParams({project_id:c.project,lang:c.lang,plan:'1',from_report:report})+'#service-step';}
 }
 if(c.service_journey&&!by('service-content')?.querySelector('.service-next')){
  const root=by('service-content');
  const related=root?.querySelector('.service-related');
  journey(root,c.service_journey,c.journey_report);
  if(related)related.before(root.querySelector('.service-next'));
 }
 function openVerificationTask(){
  if(!/^#verification-task-\d+$/.test(location.hash))return;
  const task=by(location.hash.slice(1));
  if(!task||!task.closest('#service-content'))return;
  for(let item=task;item;item=item.parentElement?.closest('details'))item.open=true;
  task.querySelector('summary').focus({preventScroll:true});
  task.scrollIntoView({block:'start'});
 }
 by('service-content')?.addEventListener('click',event=>{
  const a=event.target.closest('#saved-verification a[href^="#verification-task-"]');
  if(!a||event.ctrlKey||event.metaKey||event.shiftKey||event.altKey)return;
  event.preventDefault();
  window.history.replaceState(window.history.state,'',a.hash);
  openVerificationTask();
 });
 if(location.hash?.startsWith('#verification-task-'))openVerificationTask();
 // Keep small, just-saved reports readable while the server prepares their controls.
 // Larger lists show only the requested page. A failed or interrupted read leaves a
 // permanent link, and a stale read cannot replace the next report.
 function linkPeriod(start,end){
  const stamp=/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/;
  if(!stamp.test(start)||!stamp.test(end))return start+' - '+end;
  const label=s=>s.slice(0,-1).replace('T',' ');
  return label(start)+(start===end?'':' – '+(start.slice(0,10)===end.slice(0,10)?end.slice(11,-1):label(end)))+' UTC';
 }
 const detailKeys={technical_seo:'duplicate_addresses',action_plan:'actions',broken_links:'link_responses',decline_detection:'alerts',revenue_attribution:'allocations',rank_tracking:'observations',ai_mentions:'observations',
  keyword_research:'keywords',keyword_recommendations:'keywords',backlinks:'links',
  content_gaps:'gap_evidence',competitor_analysis:'gap_evidence',cannibalization:'query_page_summaries',
  gsc:'rows',gsc_queries:'rows',ga4:'rows',ctr_opportunities:'opportunities',ranking_opportunities:'opportunities'};
 function importedList(service){
  return ['keywords','links','gap_evidence','query_page_summaries'].includes(detailKeys[service]);
 }
 function supportsImportedList(saved,r){
  // A GSC host summary is distinct from opt-in sources and observed link pairs.
  const d=r.detail;
  if(!d||r.status!=='PARTIAL'||(saved.state??'PARTIAL')!=='PARTIAL'||
     (saved.service_id??r.service)!==r.service||!['USER_IMPORTED','USER_SUPPLIED_DATA'].includes(r.source)||
     d.provider_execution!=null||d.groq_import_receipt!=null)return false;
  const compact=compactDetails(saved,r);
  if(r.service==='backlinks'&&d.method==='GSC_LINKING_PAGES')return compact&&saved.detail_grid.key==='source_inventory';
  if(r.service==='backlinks')return r.version!=='gsc-link-sources-v1'&&d.method!=='GSC_LINKING_PAGES'&&
   typeof d.target_url==='string'&&typeof d.observed_at==='string'&&(compact||typeof d.links?.[0]?.source_url==='string');
  if(typeof d.period?.start!=='string'||typeof d.period?.end!=='string')return false;
  if(r.service==='cannibalization'){
   if(compact)return Number.isSafeInteger(saved.detail_grid.overlap_count)&&saved.detail_grid.overlap_count>=0;
   const groups=d.query_page_summaries;
   return Array.isArray(groups)&&groups.length>0&&Array.isArray(d.overlaps)&&
    [...groups,...d.overlaps].every(group=>typeof group?.query==='string'&&
     Array.isArray(group.pages)&&group.pages.length>=2);
  }
  if(detailKeys[r.service]==='gap_evidence'){
   // Only the compact response omits the original page-to-phrases map.
   if(compact)return saved.detail_grid.count>20;
   if(!d.pages||typeof d.pages!=='object'||Array.isArray(d.pages)||typeof d.gap_evidence?.[0]?.keyword!=='string')return false;
   const lists=Object.values(d.pages);
   return lists.length>=2&&lists.every(terms=>Array.isArray(terms)&&terms.length&&
    terms.every(term=>typeof term==='string'&&term.trim()));
  }
  return compact||(Array.isArray(d.clusters)&&typeof d.keywords?.[0]?.keyword==='string');
 }
 function importedMentions(r){
  return r.service==='ai_mentions'&&r.source==='USER_IMPORTED_AI_OBSERVATIONS'&&r.detail?.groq_import_receipt==null;
 }
 function suppressedOpportunities(r){
  return detailKeys[r.service]==='opportunities'&&(r.detail?.data_quality?.recommendations_suppressed??false)!==false;
 }
 function compactDetails(saved,r){
  const meta=saved.detail_grid;
  if(meta?.key==='gsc_table')return r.service==='gsc'&&r.source==='USER_IMPORTED'&&r.status==='PARTIAL'&&
   r.version==='gsc-project-export-v2'&&r.detail?.method==='PROJECT_DAILY_TOTALS'&&!r.detail.gsc_table&&!r.detail.rows&&
   Number.isSafeInteger(meta.count)&&meta.count>0&&meta.count<=1000&&meta.count===r.detail.projections?.page?.rows;
  if(meta?.key==='ga_table')return r.service==='ga4'&&r.source==='USER_IMPORTED'&&r.status==='PARTIAL'&&
   !r.detail?.ga_table&&Number.isSafeInteger(meta.count)&&meta.count>0&&meta.count<=10000&&
   ((r.version==='ga4-title-totals-v1'&&r.detail?.method==='PROJECT_TITLE_TOTALS'&&meta.count===r.metrics?.title_count)||
    (r.version==='ga4-landing-totals-v1'&&r.detail?.method==='PROJECT_LANDING_TOTALS'));
  if(meta?.key==='source_inventory')return r.service==='backlinks'&&r.version==='gsc-link-sources-v1'&&
   r.detail?.method==='GSC_LINKING_PAGES'&&r.source==='USER_IMPORTED'&&!r.detail.source_inventory&&
   Number.isSafeInteger(meta.count)&&meta.count>0&&meta.count===r.metrics?.source_pages&&
   Number.isSafeInteger(meta.hosts_count)&&meta.hosts_count>0&&meta.hosts_count===r.metrics?.source_hosts;
  if(meta?.key==='graph_pages')return r.service==='technical_seo'&&r.version==='technical-graph-pages-v1'&&
   r.detail?.scope==='SUPPLIED_SITE_GRAPH'&&Number.isSafeInteger(meta.count)&&meta.count>0&&
   meta.count===r.metrics?.provided_pages&&!Array.isArray(r.detail.graph_pages);
  return !!meta&&Object.hasOwn(detailKeys,r.service)&&meta.key===detailKeys[r.service]&&
   Number.isSafeInteger(meta.count)&&(meta.count>20||(['link_responses','duplicate_addresses'].includes(meta.key)&&meta.count>0)||(importedList(r.service)&&meta.count>0)||
    (['actions','opportunities'].includes(meta.key)&&meta.count>0&&meta.recommendations_count===meta.count))&&
   !Array.isArray(r.detail?.[meta.key]);
 }
 // Only the compact response supplies original counts for grouped advice.
 function detailTotals(saved,r){
  if(!compactDetails(saved,r))return {};
  const overlap=r.service==='cannibalization'&&supportsImportedList(saved,r)&&saved.detail_grid.overlap_count>0;
  if(!overlap&&r.service!=='action_plan'&&r.service!=='decline_detection'&&r.service!=='broken_links'&&(saved.detail_grid.key!=='opportunities'||suppressedOpportunities(r)))return {};
  const {checks_count:checks,recommendations_count:recommendations}=saved.detail_grid;
  const totals={};
  if(Number.isSafeInteger(checks)&&checks>(r.checks?.length||0))totals.checks=checks;
  if(Number.isSafeInteger(recommendations)&&recommendations>0&&
     (recommendations>(r.recommendations?.length||0)||(overlap&&recommendations===r.recommendations?.length)))
   totals.recommendations=recommendations;
  return totals;
 }
 function renderAdviceHeading(root,saved,r,l,total){
  if(total){
   const heading=add(root,'h4','');
   const anchor=add(heading,'a',t.recommendations+' · '+total+' →','service-opportunity-link');
   // Until the inline table is available, link to the permanent saved version.
   anchor.href=url(saved.id)+(r.service==='cannibalization'?'#overlap_rows':'#detail_rows');
   return;
  }
  if(l.recommendations||r.recommendations?.length)add(root,'h4',l.recommendations?t.recommendations+' · '+l.recommendations:(c.help_labels?t.recommendations+' · '+c.help_labels[1]:t.recommendations));
  if(l.no_recs&&!r.recommendations?.length)add(root,'p',l.no_recs);
 }
 function renderReportInput(root,saved,r,liveDetail){
  const details=add(root,'details','');
  add(details,'summary',t.input);
  const inline=liveDetail&&importedList(r.service);
  const compact=(!importedList(r.service)||inline)&&compactDetails(saved,r);
  if(compact||inline||(c.live_report_details&&saved.id&&(importedMentions(r)||detailKeys[r.service]==='opportunities'))){
   const labels={ru:'Скачать полный отчёт (JSON)',uk:'Завантажити повний звіт (JSON)'};
   const link=add(details,'a',labels[c.lang==='ua'?'uk':c.lang]||'Download full report (JSON)');
   link.href=api+'?'+new URLSearchParams({project_id:c.project,report_kind:'service',report_id:saved.id,lang:c.lang});
   link.download='AIVisiory-report-'+saved.id+'.json';
   if(inline||r.service==='ai_mentions')link.dataset.fullReport='';
  }
  const displayed=inline?{...r.detail}:r.detail;
  if(inline){
   delete displayed[detailKeys[r.service]];
   if(r.service==='cannibalization')delete displayed.overlaps;
  }
  if(!compact||Object.keys(displayed||{}).length)add(details,'pre',JSON.stringify(displayed,null,2));
 }
 let detailRequest;
 function renderDetailGrid(root,saved,r){
  detailRequest?.abort();
  if(!c.live_report_details||!saved.id||!Object.hasOwn(detailKeys,r.service)||suppressedOpportunities(r))return false;
  if(r.service==='technical_seo'&&!compactDetails(saved,r)){
   const evidence=r.detail?.inventory;
   if(!Array.isArray(r.detail?.duplicate_addresses)&&(evidence?.examples_truncated||
       (Array.isArray(evidence?.examples)&&evidence.examples.some(item=>item?.record_numbers_truncated)))){
    const notice={ru:'В этом отчёте сохранены только примеры. Для поиска по всем повторам загрузите исходный список и повторите анализ.',
     uk:'У цьому звіті збережено лише приклади. Щоб шукати серед усіх повторів, завантажте початковий список і повторіть аналіз.'};
    add(root,'p',notice[c.lang==='ua'?'uk':c.lang]||'This report contains examples only. Upload the original list and rerun the analysis to search all repeated addresses.','av-help-note');
   }
   return false;
  }
  if(r.service==='action_plan'&&!compactDetails(saved,r))return false;
  if(r.service==='ai_mentions'&&!importedMentions(r))return false;
  if(importedList(r.service)&&!supportsImportedList(saved,r))return false;
  if(r.service==='broken_links'&&(r.source!=='USER_SUPPLIED_HTML'||r.status!=='PARTIAL'||
     r.detail?.provider_execution!=null||r.detail?.groq_import_receipt!=null))return false;
  const rows=r.service==='broken_links'?r.detail?.link_response_analysis?.observations:r.detail?.[detailKeys[r.service]];
  if(!compactDetails(saved,r)&&(!Array.isArray(rows)||!rows.length))return false;
  const slot=add(root,'div','','service-detail-slot');
  if(Array.isArray(rows)&&rows.length<=20){
   if(r.service==='rank_tracking')renderRankEvidence(slot,r.detail);
   if(r.service==='decline_detection')renderDeclineObservations(slot,r);
   if(r.service==='revenue_attribution')renderAllocations(slot,r.detail);
  }
  const target=url(saved.id);
  const fallback=add(slot,'a',({ru:'Открыть таблицу',uk:'Відкрити таблицю'})[c.lang==='ua'?'uk':c.lang]||'Open table');
  fallback.href=target+'#detail_rows';
  const control=detailRequest=new AbortController();
  const timer=setTimeout(()=>control.abort(),15000);
  slot.setAttribute('aria-busy','true');
  fetch(target+'&detail_only=1',{cache:'no-store',credentials:'same-origin',redirect:'error',signal:control.signal})
   .then(async response=>{
    if(control.signal.aborted||!slot.isConnected)return;
    if(response.status===401||response.status===403){slot.replaceChildren(fallback);return;}
    if(!response.ok)return;
    const html=await response.text();
    if(control.signal.aborted||!slot.isConnected)return;
    const doc=new DOMParser().parseFromString(html,'text/html');
    const section=doc.querySelector('section[data-report-detail]');
    if(!section||section.dataset.reportDetail!==String(saved.id)||!section.querySelector('[data-grid="detail_"]'))return;
    for(const item of section.querySelectorAll('script,link'))item.remove();
    if(!document.querySelector('link[href="/aivisiory/assets/css/live-grid.css"]')){
     const css=document.createElement('link');css.rel='stylesheet';css.href='/aivisiory/assets/css/live-grid.css';
     document.head.append(css);
    }
    slot.replaceWith(section);
    const advice=root.querySelector('a.service-opportunity-link');
    if(advice&&['#detail_rows','#overlap_rows'].includes(advice.hash)&&section.querySelector(advice.hash))
     advice.href=advice.hash;
    // The shared initializer skips grids already enhanced, including unrelated panels.
    const script=document.createElement('script');
    script.src='/aivisiory/assets/js/live-grid.js';
    script.addEventListener('load',()=>script.remove(),{once:true});
    document.head.append(script);
   }).catch(()=>{ /* Native saved-report link remains usable. */ })
   .finally(()=>{clearTimeout(timer);slot.removeAttribute('aria-busy');});
  return true;
 }
 function render(saved){const root=by('service-content'),r=localizedResult(saved),l=pageLabels();root.replaceChildren();add(root,'h3',t.report+' #'+saved.id+' · '+serviceTitle(r.service));add(root,'p',state(r.status));renderReportSource(root,r,saved.presentation?.decline_context_lines);
  const verification=saved.presentation?.verification;
  if(verification){
   const section=add(root,'section','');section.id='saved-verification';
   add(section,'h4',verification.title);
   if(verification.baseline)add(section,'a',verification.source,'verification-source').href=url(verification.baseline)+'#service-content';
   if(verification.scope)add(section,'p',verification.scope,'verification-scope');
   if(verification.notice)add(section,'p',verification.notice);
   globalThis.AIVClientBatch.verificationGroups(section,verification,add,true);
  }
  if(r.detail?.pagespeed_lab?.summary)add(root,'p',r.detail.pagespeed_lab.summary);
  const phrases=saved.presentation?.heading_phrases;
  if(phrases){add(root,'h4',phrases.title);for(const line of phrases.lines)add(root,'p',line);}
  if(c.service_help?.[r.service]){
   const explanation=add(root,'details','','service-about');
   add(explanation,'summary',c.help_labels[0]);
   add(explanation,'p',c.service_help[r.service]);
  }
  if(r.billing){const lang=c.lang==='ua'?'uk':c.lang,stateLabel=lang==='ru'?'Состояние оплаты: ':lang==='uk'?'Стан оплати: ':'Billing state: ',message=lang==='ru'?(r.billing.state==='QUOTE_REQUIRED'?'Нужны отдельные котировка и подтверждение; сохранение этого отчёта не резервирует и не списывает средства.':'Цена или настройки оплаты не подтверждены; платный запуск отключён, списаний нет.'):lang==='uk'?(r.billing.state==='QUOTE_REQUIRED'?'Потрібні окрема пропозиція та підтвердження; збереження звіту не резервує й не списує кошти.':'Ціну або налаштування оплати не підтверджено; платний запуск вимкнено, списань немає.'):(r.billing.state==='QUOTE_REQUIRED'?'A separate quote and confirmation are required; saving this report does not reserve or charge funds.':'Price or billing configuration is not verified: paid dispatch is disabled and no funds are charged.');add(root,'p',stateLabel+codeLabel(r.billing.state)+' · '+message,'billing-state').setAttribute('role','status');}if(l.original)add(root,'p',l.original,'muted report-original');if(l.results)add(root,'h4',l.results);add(root,l.results?'h5':'h4',t.metrics);if(l.no_metrics&&!Object.keys(r.metric_provenance||{}).length)add(root,'p',l.no_metrics);const dl=add(root,'dl','','metrics');const summaryValues=saved.presentation?.metric_values;if(summaryValues)dl.dataset.googleMetrics='';for(const [k,v] of Object.entries(r.metric_provenance||{})){const n=add(dl,'div','');const mt=c.metric_text||{},name=k.split('.').map(p=>mt[p]||p).join(' · ');add(n,'dt',name);const valueNode=add(n,'dd',summaryValues?.[k]??(v.value===null?(mt.missing||'Not measured'):(typeof v.value==='boolean'?(mt[String(v.value)]||String(v.value)):(typeof v.value==='object'?JSON.stringify(v.value):String(v.value))))+' '+(mt[v.unit]||v.unit)+(v.currency?' '+v.currency:''));add(valueNode,'small',(v.period.kind==='ANALYSIS_SNAPSHOT_NOT_SOURCE_PERIOD'?(mt.period_missing||'Source period not supplied'):r.service==='broken_links'?linkPeriod(v.period.start,v.period.end):v.period.start+' - '+v.period.end)+' · '+sourceName(v.source||r.source)+' · '+codeLabel(v.reliability||''));}renderQueryEvidence(root,r.detail?.query_alignment);const liveDetail=renderDetailGrid(root,saved,r);if(!liveDetail&&r.service==='rank_tracking')renderRankEvidence(root,r.detail);renderSupplementalEvidence(root,r,liveDetail);if(!liveDetail)renderAllocations(root,r.detail);renderComparison(root,r.detail?.metric_comparison,saved.presentation?.comparison_lines);const totals=detailTotals(saved,r);
  renderEvidence(root,r,saved.url_id,totals.checks);
  renderConclusion(root,r,totals.recommendations);
  const recheck=add(root,'p','');const link=add(recheck,'a',t.recheck);link.href=url(saved.id)+'#service-workbench';add(recheck,'small',t.recheck_scope);
  renderAdviceHeading(root,saved,r,l,totals.recommendations);
  for(const [index,rec] of (r.recommendations||[]).entries()){const item=add(root,'details','','recommendation');if(verification)item.id='verification-task-'+index;add(item,'summary',(rec.priority||'')+' · '+(rec.problem||''));add(item,'p',rec.recommended_fix||'');renderRecommendationContract(item,rec);add(item,'pre',JSON.stringify(rec.evidence||{},null,2));const ol=add(item,'ol','');for(const step of rec.implementation_steps||[])add(ol,'li',step);if(rec.suggested_code_or_content!=null)add(item,'pre',rec.suggested_code_or_content);if(l.recheck){const button=add(item,'a',l.recheck,'button secondary');button.href=url(saved.id)+'#service-workbench';}}showDailySequence(root,r);if(!liveDetail)renderDeclineObservations(root,r);renderReportInput(root,saved,r,liveDetail);for(const limit of r.limits||[])add(root,'p',limit,'muted');journey(root,saved.journey,saved.id);renderRelated(root,r,saved);}
 const historyForm=by('service-filter'),historyList=by('service-report-list'),historyNav=by('service-pages');
 const historyStatus=document.createElement('p');
 historyStatus.id='service-history-message';
 historyStatus.setAttribute('role','status');
 historyForm.after(historyStatus);
 const historyLabels={
  en:['Loading report history…','Could not load report history. Try again.','Your session has expired. Sign in again.'],
  ru:['Загружаем историю отчётов…','Не удалось загрузить историю отчётов. Повторите попытку.','Сеанс завершён. Войдите снова.'],
  uk:['Завантажуємо історію звітів…','Не вдалося завантажити історію звітів. Повторіть спробу.','Сеанс завершено. Увійдіть знову.']
 }[c.lang==='ua'?'uk':c.lang==='ru'?'ru':c.lang==='uk'?'uk':'en'];
 const readHistoryFilters=()=>new URLSearchParams(new FormData(historyForm));
 let submittedHistoryFilters=readHistoryFilters(),displayedHistoryFilters=submittedHistoryFilters,historyTimer=0;
 const markMore=button=>{
  if(!button)return;
  const icon=document.createElement('span');
  icon.setAttribute('aria-hidden','true');icon.textContent='↓';
  button.replaceChildren(icon,document.createTextNode(' '+t.more));
  button.setAttribute('aria-controls',historyList.id);
 };
 markMore(historyNav.querySelector('button[data-append]'));
 function showHistoryStatus(message,failed=false){
  historyStatus.setAttribute('role',failed?'alert':'status');
  historyStatus.textContent=message;
 }
 function validHistory(data,page){
  if(!Array.isArray(data?.items)||!Number.isSafeInteger(data.total)||data.total<0||
    data.pages!==Math.max(1,Math.ceil(data.total/20))||data.page!==Math.min(page,data.pages)||
    data.items.length!==Math.min(20,data.total-20*(data.page-1)))return false;
  const seen=new Set();
  for(const row of data.items){
   const id=Number(row?.id);
   if(!Number.isSafeInteger(id)||id<1||seen.has(id)||typeof row.service_id!=='string'||
      typeof row.created_at!=='string'||typeof row.state!=='string'||!Number.isSafeInteger(Number(row.issues))||Number(row.issues)<0)return false;
   seen.add(id);
  }
  return true;
 }
 async function history(page=1,append=false,quiet=false,filters=submittedHistoryFilters,trigger=null){
  if(historyTimer)return;
  if(historyBusy){
   if(!trigger&&(!quiet||!historyRefreshPending))historyRefreshPending=quiet?'quiet':'explicit';
   return;
  }
  historyBusy=true;
  const generation=historyFilterGeneration;
  const request=new AbortController(),timeout=setTimeout(()=>request.abort(),15000);
  const restoreFocus=trigger&&trigger===document.activeElement;
  trigger?.setAttribute('aria-busy','true');
  for(const button of historyNav.querySelectorAll('button'))button.disabled=true;
  historyList.setAttribute('aria-busy','true');
  if(!quiet)showHistoryStatus(historyLabels[0]);
  try{
   const p=new URLSearchParams(filters);
   p.set('project_id',c.project);p.set('report_kind','service');p.set('page',page);p.set('lang',c.lang);
   if(trigger&&Number(historyNav.dataset.snapshot)>0)p.set('snapshot',historyNav.dataset.snapshot);
   const response=await fetch(api+'?'+p,{credentials:'same-origin',cache:'no-store',signal:request.signal});
   if(!response.ok)throw Error(response.status===401?'SESSION_EXPIRED':'REQUEST');
   const data=await response.json();
   if(generation!==historyFilterGeneration)return;
   if(!validHistory(data,page))throw Error('INVALID_HISTORY');
   displayedHistoryFilters=filters;
   if(!append)historyList.replaceChildren();
   for(const node of historyList.querySelectorAll('.empty'))node.remove();
   const seen=new Set([...historyList.querySelectorAll('[data-row]')].map(node=>node.dataset.row));
   let firstLink;
   for(const row of data.items){
    if(seen.has(String(row.id)))continue;
    const node=add(historyList,'li','');node.dataset.row=String(row.id);node.dataset.service=String(row.service_id);
    add(node,'strong',serviceTitle(row.service_id)+' #'+row.id);
    add(node,'small',row.created_at+' · '+state(row.state)+' · '+t.recommendations+' '+row.issues);
    const link=add(node,'a',t.open);link.href=url(row.id);firstLink??=link;
   }
   if(!historyList.children.length){
    const filtered=filters.get('q')||filters.get('state')!=='all'||filters.get('service')!=='all';
    add(historyList,'li',filtered&&historyList.dataset.none||t.empty,'empty');
   }
   historyNav.replaceChildren();
   historyNav.dataset.snapshot=String(data.snapshot||0);
   add(historyNav,'span',c.text.total+': '+data.total);
   for(const number of [...new Set([1,data.page-1,data.page,data.page+1,data.pages].filter(p=>p>0&&p<=data.pages))].sort((a,b)=>a-b)){
    const button=add(historyNav,'button',number,'secondary');
    button.type='button';button.dataset.page=String(number);
    if(number===data.page)button.setAttribute('aria-current','page');
   }
   if(data.page<data.pages){
    const button=add(historyNav,'button','','secondary');
    button.type='button';button.dataset.page=String(data.page+1);button.dataset.append='1';
    markMore(button);
   }
   if(restoreFocus&&document.activeElement===document.body)firstLink?.focus();
   showHistoryStatus('');
  }catch(error){
   if(!quiet&&generation===historyFilterGeneration)showHistoryStatus(historyLabels[error.message==='SESSION_EXPIRED'?2:1],true);
  }finally{
   clearTimeout(timeout);
   historyBusy=false;
   trigger?.removeAttribute('aria-busy');
   for(const button of historyNav.querySelectorAll('button'))button.disabled=false;
   historyList.removeAttribute('aria-busy');
   if(historyRefreshPending){
    const mode=historyRefreshPending;historyRefreshPending=false;
    history(1,false,mode==='quiet');
   }
  }
 }

 function normalizeProviderJson(service,data){
  if(!data||Array.isArray(data)||typeof data!=='object')throw Error('INVALID_JSON');
  if(!Object.hasOwn(data,'provider'))return data;
  const dateOk=calendarDateOk;
  const period=data.period;if(!data.response||typeof data.response!=='object')throw Error('JSON_PROVIDER_CONTEXT');
  if(data.provider==='serp_snapshot'){
   if(service!=='rank_tracking'||!data.request_context||typeof data.request_context.keyword!=='string'||!data.request_context.keyword.trim()||typeof data.request_context.location!=='string'||!data.request_context.location.trim()||typeof data.source?.name!=='string'||!data.source.name.trim()||data.source.name.trim().length>120||!Array.isArray(data.response.results)||data.response.results.length>1000)throw Error('JSON_PROVIDER_CONTEXT');const observed_at=data.observed_at;if(typeof observed_at!=='string'||!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(observed_at)||Number.isNaN(Date.parse(observed_at))||new Date(observed_at).toISOString().replace('.000Z','Z')!==observed_at)throw Error('JSON_PROVIDER_CONTEXT');const seen=new Set(),rows=data.response.results.map(item=>{if(!item||typeof item!=='object'||Array.isArray(item)||!Number.isInteger(item.position)||item.position<1||item.position>1000||typeof item.url!=='string'||!/^https?:\/\//i.test(item.url))throw Error('JSON_PROVIDER_CONTEXT');if(Object.keys(item).some(k=>!['position','url','title','snippet','features'].includes(k)))throw Error('JSON_PROVIDER_CONTEXT');const key=item.position+'|'+item.url;if(seen.has(key))throw Error('JSON_PROVIDER_CONTEXT');seen.add(key);if(item.title!==undefined&&(typeof item.title!=='string'||item.title.length>1000))throw Error('JSON_PROVIDER_CONTEXT');if(item.snippet!==undefined&&(typeof item.snippet!=='string'||item.snippet.length>3000))throw Error('JSON_PROVIDER_CONTEXT');if(item.features!==undefined&&(!Array.isArray(item.features)||item.features.length>50||item.features.some(x=>typeof x!=='string'||x.length>100)))throw Error('JSON_PROVIDER_CONTEXT');return {url:item.url,position:item.position,...(item.title!==undefined?{title:item.title}:{}),...(item.snippet!==undefined?{snippet:item.snippet}:{}),...(item.features!==undefined?{features:item.features}:{})};});return {observed_at,keyword:data.request_context.keyword.trim(),location:data.request_context.location.trim(),source_label:data.source.name.trim(),rows};
  }
  if(data.provider==='user_keyword_set'){if(!['competitor_analysis','content_gaps'].includes(service)||!Array.isArray(data.response.pages)||data.response.pages.length>25)throw Error('JSON_PROVIDER_CONTEXT');if(!period||!dateOk(period.start)||!dateOk(period.end)||period.start>period.end)throw Error('JSON_PROVIDER_CONTEXT');const pages=data.response.pages.map(page=>{if(!page||Array.isArray(page)||typeof page!=='object'||Object.keys(page).some(k=>!['url','keywords'].includes(k))||typeof page.url!=='string'||!Array.isArray(page.keywords)||page.keywords.length>500||page.keywords.some(v=>typeof v!=='string'||!v.trim()||v.length>500))throw Error('JSON_PROVIDER_CONTEXT');return {url:page.url,keywords:page.keywords};});return {start:period.start,end:period.end,pages};}
  if(!period||!dateOk(period.start)||!dateOk(period.end)||period.start>period.end)throw Error('JSON_PROVIDER_CONTEXT');
  const invalid=()=>{throw Error('JSON_PROVIDER_CONTEXT');};
  const encoder=new TextEncoder(),seen=new Set();
  const field=(value,max)=>{
   if(typeof value!=='string'||value.includes('\0')||encoder.encode(value).length>max||!value.trim())invalid();
   return value.trim();
  };
  const page=value=>{
   const url=field(value,2048);
   if(!/^https?:\/\/[^/?#]+/i.test(url)||/[\x00-\x20\x7f\\]/.test(url))invalid();
   let parsed;
   try{parsed=new URL(url);}catch(_){invalid();}
   if(parsed.username||parsed.password)invalid();
   parsed.hash='';parsed.hostname=parsed.hostname.replace(/\.$/,'');
   return parsed.href;
  };
  const unique=dimensions=>{
   const key=JSON.stringify(dimensions);
   if(seen.has(key))invalid();
   seen.add(key);
  };
  // Preserve native Google metadata for the server. Reject malformed or conflicting
  // context before replacing the user's draft, even when rows look valid.
  const response=data.response,request=data.request_context??{},meta=response.metadata??{};
  if(Array.isArray(response)||Object.hasOwn(response,'error')||typeof request!=='object'||
     (Object.hasOwn(response,'metadata')&&(response.metadata===null||typeof meta!=='object'||(Array.isArray(meta)&&meta.length))))invalid();
  for(const flag of ['subjectToThresholding','dataLossFromOtherRow']){
   if(Object.hasOwn(meta,flag)&&typeof meta[flag]!=='boolean')invalid();
  }
  if(Object.hasOwn(meta,'samplingMetadatas')&&!Array.isArray(meta.samplingMetadatas))invalid();
  if(meta.timeZone!=null&&(typeof meta.timeZone!=='string'||(request.timezone!=null&&request.timezone!==meta.timeZone)))invalid();
  for(const flag of ['complete','sampled']){
   if(request[flag]!=null&&typeof request[flag]!=='boolean')invalid();
  }
  if(request.filters!=null&&typeof request.filters!=='object')invalid();
  const pageCount=(value,min)=>{
   if(!(Number.isSafeInteger(value)||(typeof value==='string'&&/^(0|[1-9]\d{0,11})$/.test(value)))||
      value>1e12||value<min)invalid();
  };
  const [offset,limit]=data.provider==='google_gsc'?['startRow','rowLimit']:['offset','limit'];
  if(Object.hasOwn(request,offset))pageCount(request[offset],0);
  if(Object.hasOwn(request,limit))pageCount(request[limit],1);
  if(Object.hasOwn(response,'rowCount'))pageCount(response.rowCount,response.rows?.length??0);
  // Empty Google reports may omit rows. An explicit null or non-list is malformed.
  const observations=Object.hasOwn(response,'rows')?response.rows:[];
  if(!Array.isArray(observations)||observations.length>1000)invalid();
  if(data.provider==='google_gsc'){
   if(!['gsc','gsc_queries','cannibalization'].includes(service)||!Array.isArray(data.request_context?.dimensions))throw Error('JSON_PROVIDER_CONTEXT');
   const dims=data.request_context.dimensions,allowedDims=new Set(['date','query','page','device','country']);if(dims.some(name=>typeof name!=='string'||!allowedDims.has(name))||new Set(dims).size!==dims.length)throw Error('JSON_PROVIDER_CONTEXT');const index=Object.fromEntries(dims.map((name,i)=>[name,i]));if(!['date','query','page'].every(k=>Number.isInteger(index[k])))throw Error('JSON_PROVIDER_CONTEXT');
   const rows=observations.map(row=>{
    if(!Array.isArray(row?.keys)||row.keys.length!==dims.length)invalid();
    const date=row.keys[index.date],query=field(row.keys[index.query],500),url=page(row.keys[index.page]);
    const device=index.device===undefined?'all':field(row.keys[index.device],20);
    const country=index.country===undefined?'all':field(row.keys[index.country],20);
    const {clicks,impressions}=row,position=impressions===0?null:row.position;
    if(!dateOk(date)||date<period.start||date>period.end||!Number.isSafeInteger(clicks)||clicks<0||
       !Number.isSafeInteger(impressions)||impressions>1e12||clicks>impressions||
       (impressions>0&&(!Number.isFinite(position)||position<1||position>1000)))invalid();
    unique([date,query.replace(/\s+/gu,' ').toLowerCase(),url,device,country]);
    return {date,query,url,clicks,impressions,position,device,country};
   });
   return {start:period.start,end:period.end,rows};
  }
  if(data.provider==='google_ga4'){
   if(service!=='ga4'||!Array.isArray(data.response.dimensionHeaders)||!Array.isArray(data.response.metricHeaders))throw Error('JSON_PROVIDER_CONTEXT');
   const dims=data.response.dimensionHeaders.map(x=>x?.name),metrics=data.response.metricHeaders.map(x=>x?.name),allowedDims=new Set(['date','pageLocation','sessionDefaultChannelGroup']),allowedMetrics=new Set(['sessions','totalRevenue','conversions','keyEvents','sessionsWithKeyEvents']);if(dims.some(name=>typeof name!=='string'||!allowedDims.has(name))||metrics.some(name=>typeof name!=='string'||!allowedMetrics.has(name))||new Set(dims).size!==dims.length||new Set(metrics).size!==metrics.length)throw Error('JSON_PROVIDER_CONTEXT');const di=Object.fromEntries(dims.map((x,i)=>[x,i])),mi=Object.fromEntries(metrics.map((x,i)=>[x,i]));if(!['date','pageLocation','sessionDefaultChannelGroup'].every(k=>Number.isInteger(di[k]))||!['sessions','totalRevenue'].every(k=>Number.isInteger(mi[k]))||(!Number.isInteger(mi.conversions)&&!Number.isInteger(mi.keyEvents)))throw Error('JSON_PROVIDER_CONTEXT');
   const currency=data.response.metadata?.currencyCode;
   if(typeof currency!=='string')invalid();
   const digits=currencyMinorDigits(currency);
   if(digits===undefined)invalid();
   const integerValue=value=>{
    if(!/^(0|[1-9]\d{0,11})$/.test(value))invalid();
    return Number(value);
   };
   const minorUnitsValue=value=>{
    const match=/^(-?)(0|[1-9]\d{0,11})(?:\.(\d+))?$/.exec(value);
    if(!match)invalid();
    const fraction=match[3]||'';
    if(/[1-9]/.test(fraction.slice(digits)))invalid();
    const amount=Number(match[1]+match[2]+fraction.slice(0,digits).padEnd(digits,'0'));
    if(Math.abs(amount)>1e12)invalid();
    return amount||0;
   };
   const rows=observations.map(row=>{
    if(!Array.isArray(row?.dimensionValues)||!Array.isArray(row.metricValues)||
       row.dimensionValues.length!==dims.length||row.metricValues.length!==metrics.length)invalid();
    const metric=name=>field(row.metricValues[mi[name]]?.value,100);
    const raw=field(row.dimensionValues[di.date]?.value,2048);
    const date=raw.replace(/^(\d{4})(\d{2})(\d{2})$/,'$1-$2-$3');
    const url=page(row.dimensionValues[di.pageLocation]?.value),channel=field(row.dimensionValues[di.sessionDefaultChannelGroup]?.value,80);
    const sessions=integerValue(metric('sessions')),revenue_cents=minorUnitsValue(metric('totalRevenue'));
    const conversions=attributedCountValue(metric(mi.keyEvents===undefined?'conversions':'keyEvents'));
    if(mi.keyEvents!==undefined&&mi.conversions!==undefined&&attributedCountValue(metric('conversions'))!==conversions)invalid();
    const converted_sessions=mi.sessionsWithKeyEvents===undefined?null:integerValue(metric('sessionsWithKeyEvents'));
    if(!dateOk(date)||date<period.start||date>period.end||converted_sessions>sessions)invalid();
    unique([date,url,channel]);
    return {date,url,channel,sessions,converted_sessions,conversions,revenue_cents,currency};
   });
   return {start:period.start,end:period.end,currency,rows};
  }
  throw Error('JSON_PROVIDER_CONTEXT');
 }
 // Merchant Center downloads a review fragment, while schema analysis consumes a
 // schema_review field alongside the HTML. Never silently drop the imported evidence.
 function storeFile(service,data,project){
  if(!Object.hasOwn(data,'exports')&&!Object.hasOwn(data.schema_review??{},'exports'))return data;
  const invalid=()=>{throw Error('STORE_FILE_CONTEXT');};
  if(service!=='schema'||Object.hasOwn(data,'provider'))invalid();
  const bare=Object.hasOwn(data,'exports');
  if(bare&&Object.hasOwn(data,'schema_review'))invalid();
  const review=bare?data:data.schema_review;
  const exports=review.exports;
  if(review.store!==true||!exports||typeof exports!=='object'||Array.isArray(exports)||!Object.keys(exports).length)invalid();
  for(const [factor,item] of Object.entries(exports)){
   if(!['M11','M18','M22'].includes(factor)||item?.manifest?.factor!==factor||
      item.manifest.project!==String(project)||typeof item.json!=='string')invalid();
   if(Object.hasOwn(item.manifest,'page_url')&&(!Number(by('selected-url-id').value)||
      item.manifest.page_url!==selectedPageUrl()))invalid();
  }
  if(!bare)return data;
  const {html,...schema_review}=data;
  return html===undefined?{schema_review}:{html,schema_review};
 }
 function invalidateFileRead(){
  const field=by('service-data-file');
  const fileError=field.getAttribute('aria-invalid')==='true';
  fileGeneration++;
  fileLoading=false;
  inputOrigin=null;
  by('service-run').disabled=busy;
  field.value='';
  field.setCustomValidity('');
  clearFieldError(field);
  if(fileError)show('');
 }
 // A manual edit supersedes any pending read. Never overwrite the new draft
 // or mark a manually replaced series as originating from the previous file.
 by('service-form').addEventListener('input',event=>{
  const field=event.target;
  if(field===by('service-data-file')||field===by('service-select')||field.id==='service-input-branch')return;
  // Page options do not replace the source rows or correct an invalid upload.
  if(pageOptions.contains(field))return;
  if(fileLoading||inputOrigin||by('service-data-file').validity.customError)invalidateFileRead();
 });
 // These measurements are scoped to the saved page, never to the first row of a project.
 const pageOptions=document.createElement('fieldset');
 pageOptions.id='page-factor-options';
 by('service-data-label').closest('details').before(pageOptions);
 function pageLabel(en,ru,uk){return c.lang==='ru'?ru:['ua','uk'].includes(c.lang)?uk:en;}
 function renderPageOptions(){
  const service=by('service-select').value;
  pageOptions.replaceChildren();
  pageOptions.hidden=!['ga4','gsc','gsc_queries','backlinks'].includes(service);
  if(pageOptions.hidden)return;
  add(pageOptions,'legend',pageLabel('Page analysis','Анализ страницы','Аналіз сторінки'));
  const field=(root,key,label,type)=>{
   const wrap=add(root,'label',label);
   const input=add(wrap,type==='select'||type==='textarea'?type:'input','');
   input.id='factor-'+key;
   if(input.tagName==='INPUT')input.type=type;
   if(type==='number'){input.min='0';input.max='1000000000000';}
   if(type==='textarea'){input.rows=4;input.maxLength=500000;}
   return input;
  };
  const enabled=field(pageOptions,'enabled',pageLabel('Check the selected page','Проверить выбранную страницу','Перевірити вибрану сторінку'),'checkbox');
  const panel=add(pageOptions,'div','');
  panel.hidden=true;
  enabled.addEventListener('change',()=>{panel.hidden=!enabled.checked;});
  add(panel,'p',pageLabel('Use rows for this URL only. Optional fields need independent export details.',
   'Используйте строки только для выбранного URL. Необязательные поля заполняйте по данным выгрузки.',
   'Використовуйте рядки лише для вибраного URL. Необов’язкові поля заповнюйте за даними експорту.'));
  if(service!=='backlinks')field(panel,'captured_at',pageLabel('Export time (UTC)','Время выгрузки (UTC)','Час експорту (UTC)'),'text').placeholder='2026-01-04T12:00:00Z';
  field(panel,'max_age_seconds',pageLabel('Maximum age, seconds','Допустимый возраст, секунд','Допустимий вік, секунд'),'number');
  field(panel,'expected_rows',pageLabel('Expected row count','Ожидаемое число строк','Очікувана кількість рядків'),'number');
  if(service==='ga4'){
   const goal=field(panel,'goal',pageLabel('Goal of converted sessions','Цель для целевых сеансов','Ціль для цільових сеансів'),'select');
   for(const [key,...labels] of [['','Unknown','Не указана','Не вказано'],['lead','Lead','Заявка','Заявка'],['purchase','Purchase','Покупка','Покупка'],['other','Other','Другая','Інша']])
    add(goal,'option',pageLabel(...labels)).value=key;
   field(panel,'landing',pageLabel('Landing sessions only','Только сеансы входа на страницу','Лише сеанси входу на сторінку'),'checkbox');
  }else if(service==='backlinks'){
   field(panel,'competitor',pageLabel('Competitor export','Выгрузка конкурента','Експорт конкурента')+' (JSON: target_url, observed_at, rows)','textarea');
  }else{
   field(panel,'baseline',pageLabel('Previous equal period','Предыдущий равный период','Попередній рівний період')+' (JSON: start, end, rows, _source_context)','textarea');
   add(panel,'p',pageLabel('Both periods need identical source details','Для обоих периодов нужны одинаковые данные источника','Для обох періодів потрібні однакові дані джерела')+' — _source_context: property, timezone, search_type, filters, complete=true, sampled=false.');
  }
 }
 function collectPageOptions(data){
  if(!by('factor-enabled')?.checked)return;
  if(!Number(by('selected-url-id').value)||Object.hasOwn(data,'factor_context'))throw Error('INVALID_SOURCE_CONTEXT');
  const options={};
  for(const key of ['captured_at','max_age_seconds','expected_rows','goal','landing','baseline','competitor']){
   const el=by('factor-'+key);
   if(!el)continue;
   if(el.type==='checkbox'){options[key]=el.checked;continue;}
   const value=el.value.trim();
   if(!value)continue;
   if(el.tagName==='TEXTAREA'){
    try{options[key]=JSON.parse(value);}catch(_){el.focus();throw Error('INVALID_JSON');}
   }else options[key]=el.type==='number'?Number(value):value;
  }
  data.factor_context=options;
 }
 // The project-level history can open without a selected URL.
 function selectedPageUrl(){return by('selected-url')?.textContent??'';}
 function servicePageKey(){
  return JSON.stringify([by('selected-url-id').value,selectedPageUrl()]);
 }
 let htmlOwner=servicePageKey();
 function bindServiceHtml(){htmlOwner=servicePageKey();}
 by('service-html').addEventListener('input',bindServiceHtml);
 function collectServiceHtml(data,allowed){
  const html=by('service-html').value;
  if(!allowed.has('html')||!html.trim()){delete data.html;return;}
  if(htmlOwner!==servicePageKey())throw Error('STALE_PAGE_HTML');
  data.html=html;
 }
 function matchesService(saved,service,project,pageId,pageUrl){
  const result=saved?.result;
  if(result?.service!==service||result.project_id!==project)return false;
  if(!pageId)return saved.url_id===null&&saved.page_url===null;
  return (saved.url_id===pageId||saved.url_id===String(pageId))&&saved.page_url===pageUrl;
 }
 // An in-flight file belongs to the selection at the time it was picked.
 let interruptedRead=false;
 by('selected-url-id').addEventListener('change',()=>{
  if(fileLoading){
   invalidateFileRead();
   interruptedRead=true;
  }
 });
 renderPageOptions();
 by('service-data-file').addEventListener('change',async()=>{const field=by('service-data-file'),generation=++fileGeneration,f=field.files[0],service=by('service-select').value;field.setCustomValidity('');fileLoading=false;by('service-run').disabled=busy;if(!f){invalidateFileRead();return;}if(!f.size||f.size>1048576){const code=f.size?'FILE_SIZE':'FILE_EMPTY';field.setCustomValidity(errorMessage(code));fail(code,field);return;}fileLoading=true;by('service-run').disabled=true;try{const bytes=await f.arrayBuffer();if(generation!==fileGeneration||service!==by('service-select').value)return;let text;try{text=new TextDecoder('utf-8',{fatal:true}).decode(bytes);}catch(_){throw Error('FILE_ENCODING');}if(!text.trim())throw Error('FILE_EMPTY');if(/\.csv$/i.test(f.name)){const data=normalizeCsv(service,parseCsv(text,csvRowLimit(service)));preflightDeclineBranch(service,data);preflightHistory(service,data);preflightDeclineImportDates(service,data);by('service-data').value=JSON.stringify(data,null,2);}else{let data;try{data=JSON.parse(text);}catch(_){throw Error('INVALID_JSON');}checkHistoryJson(service,text);if(!data||Array.isArray(data)||typeof data!=='object')throw Error('INVALID_REQUEST');// Keep original Google wrappers so server checks cannot be bypassed by preview normalization.
data=storeFile(service,data,c.project);
if(['google_gsc','google_ga4'].includes(data.provider)){normalizeProviderJson(service,data);}else data=normalizeProviderJson(service,data);preflightDeclineBranch(service,data);preflightHistory(service,data);preflightDeclineImportDates(service,data);preflightDeclineContent(service,data);preflightDeclineSource(service,data);by('service-data').value=JSON.stringify(data,null,2);}clearFieldError(field);inputOrigin='USER_IMPORTED';syncQueryField();syncProfileFields();if(by('service-html').dataset.profileFromJson==='1')bindServiceHtml();show('');}catch(error){if(generation!==fileGeneration)return;const code=error?.message||'INVALID_REQUEST';field.setCustomValidity(fieldErrorText(code));fail(code,field);}finally{if(generation===fileGeneration){fileLoading=false;by('service-run').disabled=busy;}}});
 const csvTemplates={technical_seo:['url','observed_at','inventory_complete'],gsc:['date','query','url','clicks','impressions','position','device','country'],gsc_queries:['date','query','url','clicks','impressions','position','device','country'],cannibalization:['date','query','url','clicks','impressions','position','device','country'],ga4:['date','url','channel','sessions','converted_sessions','conversions','revenue_cents','currency'],rank_tracking:['observed_at','keyword','location','source_label','url','position','title','snippet','features'],backlinks:['source_url','target_url','anchor','nofollow'],ctr_opportunities:['query','clicks','impressions','position'],ranking_opportunities:['query','clicks','impressions','position'],pagespeed:['observed_at','kind','lcp_ms','inp_ms','cls','ttfb_ms','fcp_ms','lighthouse_performance'],ai_mentions:['provider','model','observed_at','prompt','answer','citations'],competitor_analysis:['start','end','url','keyword'],content_gaps:['start','end','url','keyword'],decline_detection:['date','value'],growth_opportunities:['date','value'],action_plan:['code','severity'],keyword_research:['keyword','volume','difficulty','intent','target_url'],keyword_recommendations:['start','end','keyword','volume','difficulty','intent','target_url'],post_fix_impact:['baseline_gsc_clicks','baseline_gsc_impressions','baseline_ga4_sessions','baseline_ga4_conversions','current_gsc_clicks','current_gsc_impressions','current_ga4_sessions','current_ga4_conversions']};
 const csvTemplate=by('service-csv-template');
 const csvHelp=document.createElement('small');
 csvHelp.id='service-google-csv-help';
 const csvGuidance={
  ru:['Поддерживаются заголовки на русском, украинском и английском.','В revenue_cents укажите целое число копеек или центов. Для суммы в основных единицах замените этот заголовок на «Общий доход».','Для позиции используйте число, например 2.4 или 2,4.','После десятичной запятой допустимы одна или две цифры. Разделяйте столбцы точкой с запятой, не разделяйте тысячи.'],
  uk:['Підтримуються заголовки українською, російською та англійською.','У revenue_cents вкажіть цілу кількість копійок або центів. Для суми в основних одиницях замініть цей заголовок на «Загальний дохід».','Для позиції використовуйте число, наприклад 2.4 або 2,4.','Після десяткової коми дозволено одну або дві цифри. Розділяйте стовпці крапкою з комою, не розділяйте тисячі.'],
  en:['English, Ukrainian and Russian headers are supported.','Enter whole minor units in revenue_cents. To enter amounts in major units, rename this column to Total revenue.','Use a number such as 2.4 or 2,4 for position.','A decimal comma must be followed by one or two digits. Use semicolons between columns and omit thousands separators.']
 }[c.lang==='ua'?'uk':c.lang];
 csvTemplate.after(csvHelp);
 const syncCsvTemplate=()=>{
  const service=by('service-select').value;
  csvHelp.hidden=!googleCsvServices.has(service);
  csvHelp.textContent=csvHelp.hidden?'':[csvGuidance[0],csvGuidance[service==='ga4'?1:2],csvGuidance[3]].join(' ');
  const inventory=service==='technical_seo'&&!!profileSchema().properties?.url_inventory;
  if(inventory){
   csvHelp.hidden=false;
   csvHelp.textContent=pageLabel(
    'Use one full URL per row, up to 5,000 rows. Enter the UTC capture time once in observed_at, for example 2026-12-01T10:00:00Z. Set inventory_complete to true only for a complete list.',
    'Укажите по одному полному URL в строке, до 5 000 строк. Время сбора по UTC укажите один раз в observed_at, например 2026-12-01T10:00:00Z. В inventory_complete укажите true только для полного списка.',
    'Укажіть по одній повній URL-адресі в рядку, до 5 000 рядків. Час збору за UTC укажіть один раз в observed_at, наприклад 2026-12-01T10:00:00Z. Укажіть true у полі inventory_complete лише для повного списку.'
   );
  }
  const file=by('service-data-file');
  const ids=new Set((file.getAttribute('aria-describedby')||'').split(/\s+/).filter(Boolean));
  if(csvHelp.hidden)ids.delete(csvHelp.id);else ids.add(csvHelp.id);
  if(ids.size)file.setAttribute('aria-describedby',[...ids].join(' '));else file.removeAttribute('aria-describedby');
  csvTemplate.hidden=!Object.hasOwn(csvTemplates,service)||(service==='technical_seo'&&!inventory)||(service==='keyword_recommendations'&&!profileSchema().properties?.rows);};csvTemplate.addEventListener('click',()=>{const service=by('service-select').value,columns=csvTemplates[service];if(!columns)return;const blob=new Blob(['\uFEFF'+columns.join(',')+'\r\n'],{type:'text/csv;charset=utf-8'}),href=URL.createObjectURL(blob),link=document.createElement('a');link.href=href;link.download=service+'_template.csv';document.body.append(link);link.click();link.remove();setTimeout(()=>URL.revokeObjectURL(href),1000);});
 by('service-data').addEventListener('input',()=>{
  const before=by('service-html').value;
  syncQueryField();syncProfileFields();
  if(by('service-html').value!==before)bindServiceHtml();
 });renderServiceProfile();syncQueryField();syncCsvTemplate();
 function syncServiceLanguages(){
  for(const link of document.querySelectorAll('.locale-switch a[lang]')){
   if(link.pathname!==location.pathname||!['ru','uk','en'].includes(link.lang))continue;
   const target=new URL(location.href);
   target.searchParams.set('lang',link.lang);
   link.href=target.href;
  }
 }
 // Drafts stay in this document. Each page remembers its last tool and each
 // tool has its own data, import state and controls on that page.
 const serviceDrafts=new Map(),lastTool=new Map();
 const serviceDraftKey=(page,service)=>JSON.stringify([page,service]);
 let draftPage=servicePageKey(),draftService=by('service-select').value;
 function draftFields(){
  return [by('service-data'),by('service-query'),by('service-html'),
   ...document.querySelectorAll(':is(#service-profile-fields,#page-factor-options) :is(input,select,textarea)[id]')];
 }
 function switchServiceDraft(){
  const next=servicePageKey(),select=by('service-select');
  const interrupted=interruptedRead||fileLoading;
  interruptedRead=false;
  if(next===draftPage&&select.value===draftService)return;
  const file=by('service-data-file');
  const importError=interrupted?pageLabel(
   'Import interrupted. Select the file again.',
   'Импорт прерван. Выберите файл ещё раз.',
   'Імпорт перервано. Виберіть файл ще раз.'
  ):file.validity.customError?file.validationMessage:'';
  const fields=new Map(draftFields().map(field=>[field.id,{
   value:field.value,checked:field.checked,fromJson:field.dataset.profileFromJson
  }]));
  serviceDrafts.set(serviceDraftKey(draftPage,draftService),{
   branch:branchSelections[draftService],fields,inputOrigin,importError
  });
  lastTool.set(draftPage,draftService);
  if(next!==draftPage&&lastTool.has(next))select.value=lastTool.get(next);
  draftPage=next;
  draftService=select.value;
  const key=serviceDraftKey(draftPage,draftService);
  const restored=serviceDrafts.get(key);
  serviceDrafts.delete(key);
  invalidateFileRead();
  clearFieldErrors();
  show('');
  branchSelections[draftService]=restored?.branch??0;
  inputOrigin=restored?.inputOrigin??null;
  for(const id of ['service-data','service-query','service-html']){
   by(id).value=restored?.fields.get(id)?.value??'';
   delete by(id).dataset.profileFromJson;
  }
  renderPageOptions();
  renderServiceProfile();
  syncCsvTemplate();
  if(restored){
   for(const field of draftFields()){
    const state=restored.fields.get(field.id);
    if(!state)continue;
    field.value=state.value;
    if(state.checked!==undefined)field.checked=state.checked;
    if(state.fromJson)field.dataset.profileFromJson=state.fromJson;
    else delete field.dataset.profileFromJson;
   }
   by('factor-enabled')?.dispatchEvent(new Event('change'));
   if(restored.importError){
    file.setCustomValidity(restored.importError);
    show(restored.importError,true);
    file.setAttribute('aria-invalid','true');
    const ids=new Set((file.getAttribute('aria-describedby')||'').split(/\s+/).filter(Boolean));
    ids.add('service-message');
    file.setAttribute('aria-describedby',[...ids].join(' '));
   }
  }
  bindServiceHtml();
  by('service-content').replaceChildren();
  for(const id of ['service-permalink','service-pdf','service-csv']){
   by(id).hidden=true;
   by(id).removeAttribute('href');
  }
  const address=new URL(location.href);
  if(!['report_id','network_report_id','set_report_id'].some(name=>address.searchParams.has(name))){
   address.searchParams.delete('service_report_id');
   address.searchParams.set('focus_service',select.value);
   const id=by('selected-url-id').value;
   if(Number(id)>0)address.searchParams.set('url_id',id);
   else address.searchParams.delete('url_id');
   if(/^#(service-content|verification-task-)/.test(address.hash))address.hash='service-workbench';
   window.history.replaceState(window.history.state,'',address.href);
  }
  syncServiceLanguages();
 }
 by('selected-url-id').addEventListener('change',switchServiceDraft);
 by('service-select').addEventListener('change',switchServiceDraft);
 const clearEditedError=event=>{const field=event.target;if(field?.validity?.customError)return;if(field?.getAttribute('aria-invalid')==='true'){clearFieldError(field);if(!by('service-form').querySelector('[aria-invalid="true"]'))show('');}};by('service-form').addEventListener('input',clearEditedError);by('service-form').addEventListener('change',clearEditedError);
 by('service-form').addEventListener('invalid',event=>{if(event.target===by('service-html')){event.preventDefault();fail('REQUIRED_HTML',event.target);}},true);
  by('service-form').addEventListener('submit',async event=>{event.preventDefault();if(busy||fileLoading)return;if(!by('service-data-file').checkValidity()){by('service-data-file').reportValidity();return;}let data;try{try{data=by('service-data').value.trim()?JSON.parse(by('service-data').value):{};}catch(_){throw Error('INVALID_JSON');}checkHistoryJson(by('service-select').value,by('service-data').value);if(!data||Array.isArray(data)||typeof data!=='object')throw Error('INVALID_REQUEST');data=storeFile(by('service-select').value,data,c.project);if(['google_gsc','google_ga4'].includes(data.provider)){
   normalizeProviderJson(by('service-select').value,data);
  }else data=collectProfileData(data);preflightDeclineBranch(by('service-select').value,data);const profile=profileSchema(),allowed=new Set(Object.keys(profile.properties||{}));for(const branch of profile.branches||[])for(const key of Object.keys(branch.properties||{}))if(!allowed.has(key))delete data[key];collectServiceHtml(data,allowed);if(inputOrigin)data._input_origin=inputOrigin;collectPageOptions(data);preflightHistory(by('service-select').value,data);if(profileSchema().properties?.content_context)preflightDeclineImportDates(by('service-select').value,data);}catch(error){fail(error?.message||'INVALID_REQUEST',error.field);return;}const service=by('service-select').value;if(service==='search_intent'&&Number(branchSelections[by('service-select').value]||0)===0){data.query=by('service-query').value.trim();if(typeof data.html!=='string'||!data.html.trim()){fail('REQUIRED_HTML');by('service-html').focus();return;}}const body={csrf:c.csrf,project_id:c.project,report_kind:'service',service,data,lang:c.lang},selected=Number(by('selected-url-id').value);if(selected)body.url_id=selected;const fingerprint=JSON.stringify({...body,csrf:undefined});if(new Blob([JSON.stringify({...body,request_key:'0'.repeat(32)})]).size>1100000){fail('REQUEST_TOO_LARGE');return;}const pageUrl=selectedPageUrl();if(selected&&!pageUrl){fail('INVALID_SOURCE_CONTEXT');return;}const generation=selectionGeneration,isCurrent=()=>generation===selectionGeneration&&selectedPageUrl()===pageUrl&&service===by('service-select').value&&selected===Number(by('selected-url-id').value);if(navigator.onLine===false){fail('OFFLINE');return;}const initiatedHere=event.currentTarget.contains(document.activeElement)||document.activeElement===by('service-repeat');let dispatched=false;const trigger=document.activeElement?.id==='service-repeat'?document.activeElement:by('service-run');
  trigger.setAttribute('aria-busy','true');busy=true;by('service-form').setAttribute('aria-busy','true');by('service-run').disabled=true;if(by('service-repeat'))by('service-repeat').disabled=true;show(t.loading);
  let deadline;
  try{if(!retry)throw Error('PENDING_STATE_UNAVAILABLE');body.request_key=await retry.keyFor(fingerprint);if(!isCurrent()){retry.rejected(body.request_key,0);return;}const headers={'Content-Type':'application/json'};
   const imported=detailKeys[service]==='gap_evidence'?data.pages:data.rows;
   const eligible=!importedList(service)||(Array.isArray(imported)&&!Object.hasOwn(data,'linking_pages')&&!Object.hasOwn(data,'_groq_import'));
   if(c.live_report_details&&eligible&&Object.hasOwn(detailKeys,service))headers['X-AIV-Report-Details']='compact';
   deadline=globalThis.AIVPendingRequests.deadline();
   dispatched=true;const response=await fetch(api,{method:'POST',signal:deadline.signal,redirect:'error',credentials:'same-origin',headers,body:JSON.stringify(body)});if(!response.ok){throw Error(await globalThis.AIVPendingRequests.refusal(response,retry,body.request_key,'service-message'));}const saved=await response.json();if(!globalThis.AIVPendingRequests.confirmed(response.status,saved)
    ||!matchesService(saved.saved,service,c.project,selected,pageUrl))throw Error('SERVICE_UNAVAILABLE');
   retry.complete(body.request_key);if(!isCurrent()){backgroundStatus.textContent=backgroundText[0];await history(1,false,true);return;}render(saved.saved);reportNavigation(generation);document.dispatchEvent(new CustomEvent('workbench-saved',{detail:{report_id:saved.report_id,data,lang:c.lang}}));by('service-permalink').hidden=false;by('service-permalink').href=url(saved.report_id);by('service-pdf').hidden=false;by('service-pdf').href=api+'?'+new URLSearchParams({project_id:c.project,report_kind:'service',report_id:saved.report_id,format:'pdf',lang:c.lang});by('service-csv').hidden=false;by('service-csv').href=api+'?'+new URLSearchParams({project_id:c.project,report_kind:'service',report_id:saved.report_id,format:'csv'});window.history.replaceState(null,'',url(saved.report_id));syncServiceLanguages();show(t.saved);
  // The disabled submit button loses focus. Respect navigation during the request.
  if(initiatedHere&&[document.body,by('service-run')].includes(document.activeElement)){
   const heading=by('service-content').querySelector('h3');
   if(heading){heading.tabIndex=-1;heading.focus();}
  }
  await history();}catch(error){if(!isCurrent()){if(dispatched){backgroundStatus.textContent=backgroundText[1];await history(1,false,true);}return;}if(deadline?.signal.aborted){show(globalThis.AIVPendingRequests.timeoutText(c.lang),true);return;}fail((error instanceof TypeError||error?.message==='Failed to fetch')?'NETWORK':(error?.message||'SERVICE_UNAVAILABLE'));}finally{deadline?.clear();busy=false;trigger.setAttribute('aria-busy','false');by('service-form').setAttribute('aria-busy','false');by('service-run').disabled=fileLoading;if(by('service-repeat'))by('service-repeat').disabled=false;}
 });
 function filterHistory(delay=0){
  clearTimeout(historyTimer);historyTimer=0;
  // Invalidate any earlier response before debouncing the next request.
  historyFilterGeneration++;
  submittedHistoryFilters=readHistoryFilters();
  historyRefreshPending=false;
  if(delay)historyTimer=setTimeout(()=>{historyTimer=0;history();},delay);
  else history();
 }
 historyForm.addEventListener('submit',event=>{event.preventDefault();filterHistory();});
 historyForm.addEventListener('input',event=>{
  if(event.target.name==='q'&&!event.isComposing)filterHistory(250);
 });
 historyForm.addEventListener('compositionend',event=>{if(event.target.name==='q')filterHistory(250);});
 historyForm.addEventListener('change',event=>{if(event.target.matches('select'))filterHistory();});
 historyNav.addEventListener('click',event=>{
  const button=event.target.closest('button[data-page]');
  if(!button||historyBusy||historyTimer)return;
  if(displayedHistoryFilters.toString()!==submittedHistoryFilters.toString()){filterHistory();return;}
  history(Number(button.dataset.page),!!button.dataset.append,false,displayedHistoryFilters,button);
 });
 // A saved decline report opened by its URL starts at the report heading.
 if(by('service-select').value==='decline_detection'&&new URLSearchParams(location.search).has('service_report_id')){
  const heading=by('service-content').querySelector('h3');
  if(heading){
   const returnLabel={en:'Back to analysis form',ru:'Вернуться к форме анализа',uk:'Повернутися до форми аналізу'};
   const back=document.createElement('button');
   back.id='service-return-to-form';back.type='button';back.className='secondary';
   back.textContent=returnLabel[c.lang==='ua'?'uk':c.lang]||returnLabel.en;
   heading.after(back);
   const focusInPanel=element=>{
    for(let panel=element.closest('details');panel;panel=panel.parentElement?.closest('details'))panel.open=true;
    element.focus();
   };
   back.addEventListener('click',()=>focusInPanel(by('service-select')));
   heading.tabIndex=-1;
   if(!location.hash)focusInPanel(heading);
  }
 }
 // Reports saved before the server-side localization change still contain stable
 // reason codes. Localize only the rendered comparison paragraph; do not alter
 // the JSON shown in the input details or the persisted report.
 function comparisonReasonText(code){const language=c.lang==='ua'?'uk':c.lang,m={en:{INVALID_SOURCE_CONTEXT:"Source resource, time zone or filter metadata is missing or invalid.",MISSING_PROJECT_SCOPE:"The project is missing from one report.",IDENTITY_MISMATCH:"Reports differ in project, page, service, source, scope or method version.",MISSING_METRIC_PROVENANCE:"Metric provenance is missing from one report.",NO_COMPARABLE_METRICS:"There are no comparable measured metrics.",MISSING_IN_ONE_REPORT:'The metric is missing from one report.',INVALID_METRIC_PROVENANCE:'Metric provenance is invalid.',CURRENCY_MISMATCH_OR_UNKNOWN:'Currency differs or is unknown.',SOURCE_CONTEXT_INCOMPLETE_OR_SAMPLED:'Source context is incomplete or sampled.',SAMPLE_SCOPE_MISMATCH:'Dataset scope or filters differ.',MISSING_SOURCE_CONTEXT:'Required source context is missing.',PERIOD_SCOPE_MISMATCH:'Periods differ or are not comparable.',SOURCE_UNIT_OR_MEASUREMENT_MISMATCH:'Source, unit, or measurement status differs.',NOT_MEASURED:'The metric was not measured in one report.'},ru:{INVALID_SOURCE_CONTEXT:"Ресурс, часовой пояс или метаданные фильтров источника отсутствуют либо некорректны.",MISSING_PROJECT_SCOPE:"В одном из отчётов не указан проект.",IDENTITY_MISMATCH:"Различаются проект, страница, сервис, источник, охват или версия методики.",MISSING_METRIC_PROVENANCE:"В одном из отчётов нет данных о происхождении метрик.",NO_COMPARABLE_METRICS:"Нет измеренных метрик, пригодных для сравнения.",MISSING_IN_ONE_REPORT:'Метрика отсутствует в одном из отчётов.',INVALID_METRIC_PROVENANCE:'Метаданные происхождения метрики некорректны.',CURRENCY_MISMATCH_OR_UNKNOWN:'Валюта различается или неизвестна.',SOURCE_CONTEXT_INCOMPLETE_OR_SAMPLED:'Контекст источника неполон либо содержит выборку.',SAMPLE_SCOPE_MISMATCH:'Набор данных или фильтры различаются.',MISSING_SOURCE_CONTEXT:'Для источника нет обязательного контекста.',PERIOD_SCOPE_MISMATCH:'Периоды различаются или несопоставимы.',SOURCE_UNIT_OR_MEASUREMENT_MISMATCH:'Источник, единицы или статус измерения различаются.',NOT_MEASURED:'Метрика не измерена в одном из отчётов.'},uk:{INVALID_SOURCE_CONTEXT:"Ресурс, часовий пояс або метадані фільтрів джерела відсутні чи некоректні.",MISSING_PROJECT_SCOPE:"В одному зі звітів не вказано проєкт.",IDENTITY_MISMATCH:"Відрізняються проєкт, сторінка, сервіс, джерело, охоплення або версія методики.",MISSING_METRIC_PROVENANCE:"В одному зі звітів немає даних про походження метрик.",NO_COMPARABLE_METRICS:"Немає виміряних метрик, придатних для порівняння.",MISSING_IN_ONE_REPORT:'Метрика відсутня в одному зі звітів.',INVALID_METRIC_PROVENANCE:'Метадані походження метрики некоректні.',CURRENCY_MISMATCH_OR_UNKNOWN:'Валюта відрізняється або невідома.',SOURCE_CONTEXT_INCOMPLETE_OR_SAMPLED:'Контекст джерела неповний або містить вибірку.',SAMPLE_SCOPE_MISMATCH:'Набір даних або фільтри відрізняються.',MISSING_SOURCE_CONTEXT:'Для джерела немає обов’язкового контексту.',PERIOD_SCOPE_MISMATCH:'Періоди відрізняються або непорівнювані.',SOURCE_UNIT_OR_MEASUREMENT_MISMATCH:'Джерело, одиниці або статус вимірювання відрізняються.',NOT_MEASURED:'Метрику не виміряно в одному зі звітів.'}};return (m[language]||m.en)[code]||code;};
 const localizeComparisonReasons=()=>{for(const p of document.querySelectorAll('#service-content .service-evidence p'))for(const code of ['INVALID_SOURCE_CONTEXT','MISSING_PROJECT_SCOPE','IDENTITY_MISMATCH','MISSING_METRIC_PROVENANCE','NO_COMPARABLE_METRICS','MISSING_IN_ONE_REPORT','INVALID_METRIC_PROVENANCE','CURRENCY_MISMATCH_OR_UNKNOWN','SOURCE_CONTEXT_INCOMPLETE_OR_SAMPLED','SAMPLE_SCOPE_MISMATCH','MISSING_SOURCE_CONTEXT','PERIOD_SCOPE_MISMATCH','SOURCE_UNIT_OR_MEASUREMENT_MISMATCH','NOT_MEASURED'])if(p.textContent.includes(code))p.textContent=p.textContent.replaceAll(code,comparisonReasonText(code));};
 new MutationObserver(localizeComparisonReasons).observe(by('service-content'),{childList:true,subtree:true});
})();
