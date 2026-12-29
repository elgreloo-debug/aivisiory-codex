'use strict';
(()=>{const c=JSON.parse(document.getElementById('batch-config').textContent),by=id=>document.getElementById(id),key=`aivisiory:import:${c.user}:${c.project}`,api='/aivisiory/api/batch-imports';let selected=null,busy=false,paused=false,pausable=false,interacted=false;const removeButton=by('import-delete-report')||Object.assign(document.createElement('button'),{id:'import-delete-report',type:'button',disabled:true,textContent:{en:'Delete completed report',ru:'Удалить завершённый отчёт',uk:'Видалити завершений звіт'}[c.lang]||'Delete completed report'});if(!removeButton.parentNode)by('import-cancel').after(removeButton);
const words={en:['Accepted rows','Import completed','Paused. Reselect the same file to continue.','Import failed. Temporary state is preserved; fix data or resume/discard.','Select an import and the same source file.','Temporary import discarded.','Import state','Processing batches','File up to 64 MiB; CSV and JSON above 16 MiB are streamed.'],ru:['Принято строк','Импорт завершён','Пауза. Выберите тот же файл для продолжения.','Ошибка импорта. Временное состояние сохранено; исправьте данные либо продолжите/удалите импорт.','Выберите импорт и тот же исходный файл.','Временный импорт удалён.','Состояние импорта','Обработка пакетов','Файл до64 MiB; CSV и JSON свыше16 MiB читаются потоком.'],uk:['Прийнято рядків','Імпорт завершено','Пауза. Виберіть той самий файл для продовження.','Помилка імпорту. Тимчасовий стан збережено; виправте дані або продовжте/видаліть імпорт.','Виберіть імпорт і той самий вхідний файл.','Тимчасовий імпорт видалено.','Стан імпорту','Обробка пакетів','Файл до64 MiB; CSV і JSON понад16 MiB читаються потоком.']}[c.lang]||[];
const errors={RAW_SOURCE_REQUIRED:[c.raw_source_error,c.raw_source_error,c.raw_source_error],ROW_LIMIT:[c.row_limit_error,c.row_limit_error,c.row_limit_error],LEGAL_HOLD:['A retention hold prevents discarding or deleting this import.','Legal hold запрещает очистку или удаление этого импорта.','Legal hold забороняє очищення або видалення цього імпорту.'],ATTRIBUTION_PRECISION_LOSS:["Conversion events must retain numeric precision and use at most six decimal places.", "События конверсии должны сохранять точность и содержать не более шести знаков после запятой.", "Події конверсії мають зберігати точність і містити не більше шести знаків після коми."],INVALID_ATTRIBUTED_COUNT:["Conversion events must be nonnegative numbers.", "События конверсии должны быть неотрицательными числами.", "Події конверсії мають бути невід’ємними числами."],ATTRIBUTION_TOTAL_TOO_LARGE:["The conversion event total exceeds the supported numeric limit.", "Сумма событий конверсии превышает поддерживаемый числовой предел.", "Сума подій конверсії перевищує підтримувану числову межу."],IMPORT_TOTAL_TOO_LARGE:["An aggregate exceeds the supported numeric limit.", "Итоговое значение превышает поддерживаемый числовой предел.", "Підсумкове значення перевищує підтримувану числову межу."],NATIVE_MANIFEST_MISMATCH:['Native file metadata differs from the selected import.','Метаданные нативного файла отличаются от выбранного импорта.','Метадані нативного файлу відрізняються від вибраного імпорту.'],NATIVE_ROW_COUNT_MISMATCH:['File contains more rows than its declared total.','В файле больше строк, чем указано в его метаданных.','У файлі більше рядків, ніж зазначено в його метаданих.'],NATIVE_FILE_INCOMPLETE:['All declared file rows must be uploaded before completion.','Перед завершением нужно загрузить все строки файла.','Перед завершенням потрібно завантажити всі рядки файлу.'],MONEY_PRECISION_LOSS:['Revenue has excessive currency precision.','Точность выручки превышает точность валюты.','Точність виручки перевищує точність валюти.'],NATIVE_PROPERTY_URL_MISMATCH:['A page URL does not belong to the declared GSC property.','URL страницы не относится к указанному ресурсу GSC.','URL сторінки не належить указаному ресурсу GSC.'],NATIVE_TIMEZONE_MISMATCH:['Request and response timezones differ.','Часовые пояса запроса и ответа различаются.','Часові пояси запиту та відповіді відрізняються.'],DUPLICATE_IMPORT_ROW:['Duplicate row across batches.','Повтор строки между пакетами.','Повтор рядка між пакетами.'],IMPORT_REPLAY_CONFLICT:['Previously accepted batch differs.','Ранее принятый пакет отличается.','Раніше прийнятий пакет відрізняється.'],IMPORT_EXPIRED:['Import expired; start a new one.','Срок импорта истёк; начните новый.','Строк імпорту минув; почніть новий.'],IMPORT_TOTAL_LIMIT:['Import exceeds the row or byte limit.','Превышен лимит строк или объёма импорта.','Перевищено ліміт рядків або обсягу імпорту.'],FILE_SIZE:[c.source_file_error,c.source_file_error,c.source_file_error],CANONICAL_JSON_REQUIRED:['Canonical JSON required.','Нужен канонический JSON.','Потрібен канонічний JSON.'],IMPORT_METADATA_MISMATCH:['File period/currency/context differs from the manifest.','Период, валюта или контекст файла отличаются от параметров импорта.','Період, валюта або контекст файлу відрізняються від параметрів імпорту.']};
const progress=by('import-progress');
let invalid=null,previousHint=null;
errors.FILE_EMPTY=['The file is empty. Choose a file with data.','Файл пуст. Выберите файл с данными.','Файл порожній. Виберіть файл із даними.'];
errors.CONTEXT_OBJECT=['Enter a JSON object or clear the field.','Введите объект JSON или очистите поле.','Введіть об’єкт JSON або очистьте поле.'];
errors.DATE_ORDER=['End date must be on or after the start date.','Дата окончания не может быть раньше начала.','Дата завершення не може бути раніше початку.'];
function resetError(){
 if(invalid){
  invalid.removeAttribute('aria-invalid');
  if(previousHint===null)invalid.removeAttribute('aria-describedby');
  else invalid.setAttribute('aria-describedby',previousHint);
  invalid=null;
 }
 if(progress.getAttribute('role')==='alert'){
  progress.textContent='';progress.setAttribute('role','status');progress.setAttribute('aria-live','polite');
 }
}
function fail(e,text){
 resetError();
 const id=({FILE_EMPTY:'file',FILE_SIZE:'file',ROW_LIMIT:'file',CONTEXT_OBJECT:'context',DATE_ORDER:'end'})[e.message];
 progress.setAttribute('role','alert');progress.setAttribute('aria-live','assertive');progress.textContent=text;
 if(!id)return;
 invalid=by('import-'+id);previousHint=invalid.getAttribute('aria-describedby');
 invalid.setAttribute('aria-invalid','true');
 invalid.setAttribute('aria-describedby',[(previousHint||''),progress.id].join(' ').trim());
 if(document.activeElement===document.body||by('batch-import-form').contains(document.activeElement))invalid.focus();
}
function controls(){for(const id of ['import-file','import-service','import-start','import-end','import-currency','import-context'])by(id).disabled=busy;by('import-sessions').disabled=busy;by('import-new').disabled=busy;by('import-resume').disabled=busy||!selected||selected.state!=='OPEN';by('import-pause').disabled=!busy||!pausable||paused;by('import-cancel').disabled=busy||!selected||!['OPEN','EXPIRED'].includes(selected.state);by('import-delete-report').disabled=busy||!selected||selected.state!=='COMPLETED'||!selected.report_id;}
function show(s){resetError();selected=s;by('import-service').value=s.service;by('import-start').value=s.metadata.start;by('import-end').value=s.metadata.end;by('import-currency').value=s.metadata.currency||'USD';by('import-context').value=s.metadata._source_context?JSON.stringify(s.metadata._source_context):'';let option=Array.from(by('import-sessions').options).find(o=>o.value===s.id);if(!option){option=document.createElement('option');option.value=s.id;by('import-sessions').append(option);}option.textContent=`${s.service} · ${s.state} · ${s.rows} · ${s.id}`;by('import-sessions').value=s.id;try{sessionStorage.setItem(key,s.id);}catch{}by('import-progress').textContent=`${words[6]}: ${s.state} · ${words[0]}: ${s.rows} · ${s.id}`;by('import-report').hidden=!s.report_id;if(s.report_id)by('import-report').href='/aivisiory/analysis-workspace?'+new URLSearchParams({project_id:c.project,lang:c.lang,service_report_id:s.report_id});controls();}
function checkPause(){if(paused)throw Error('paused');}
// Once an atomic raw upload or finalization starts, pausing cannot undo it.
function lockPause(){checkPause();pausable=false;controls();}
function serverError(body){const e=Error(body?.error||'REQUEST_FAILED');e.userMessage=typeof body?.message==='string'?body.message:'';return e;}
async function request(action,data={}){const ctl=new AbortController(),timer=setTimeout(()=>ctl.abort(),30000);try{const response=await fetch(api,{method:'POST',credentials:'same-origin',signal:ctl.signal,headers:{'Content-Type':'application/json'},body:JSON.stringify({action,project_id:c.project,csrf:c.csrf,lang:c.lang,...data})});const r=await response.json();if(!response.ok)throw serverError(r);return r;}finally{clearTimeout(timer);}}
function fill(meta,service){by('import-service').value=service;by('import-start').value=meta.start;by('import-end').value=meta.end;by('import-currency').value=meta.currency||'USD';by('import-context').value=meta._source_context?JSON.stringify(meta._source_context):'';}
function metadata(){const m={start:by('import-start').value,end:by('import-end').value};if(by('import-service').value==='ga4')m.currency=by('import-currency').value;const text=by('import-context').value.trim();if(m.end<m.start)throw Error('DATE_ORDER');
 if(text){
  let context;
  try{context=JSON.parse(text);}catch{throw Error('CONTEXT_OBJECT');}
  if(!context||typeof context!=='object'||Array.isArray(context))throw Error('CONTEXT_OBJECT');
  m._source_context=context;
 }return m;}
errors.PENDING_STATE_INVALID=errors.PENDING_STATE_UNAVAILABLE=[
 'Check import history. The retry key could not be saved or recovered.',
 'Проверьте историю импортов. Не удалось сохранить или восстановить ключ повтора.',
 'Перевірте історію імпортів. Не вдалося зберегти або відновити ключ повтору.'
];
let attempts;
function rawAttempts(){
 if(!attempts){
  if(!globalThis.AIVPendingRequests)throw Error('PENDING_STATE_UNAVAILABLE');
  attempts=AIVPendingRequests.create({name:key+':v2:raw',crypto,storage:()=>sessionStorage,confirmReset:()=>false});
 }
 return attempts;
}
async function rawUpload(file,resume){
 const info=await BatchImportReader.nativeInfo(file),meta=metadata(),service=by('import-service').value;
 const readerMeta={...meta,...(info?{_native:{provider:info.native.header.provider,expected_rows:info.native.rows}}:{})};const rows=await SourceFilePreflight.countChunks(BatchImportReader.chunks(file,readerMeta),c.row_limit,()=>paused);
 const sha256=await RawSourceUpload.hash(file,()=>paused);checkPause();
 const format=file.name.toLowerCase().endsWith('.csv')?'csv':'json';
 const receipt=resume?selected?.metadata?._source_file:null;
 if(resume&&!receipt)throw Error('RAW_SOURCE_REQUIRED');
 if(receipt&&(receipt.sha256!==sha256||receipt.format!==format||receipt.bytes!==file.size||
    selected.service!==service||selected.metadata.start!==meta.start||selected.metadata.end!==meta.end||
    selected.metadata.currency!==meta.currency))throw Error('IMPORT_METADATA_MISMATCH');
 // Preserve an unresolved request from the previous single-key client.
 let previous=null;
 try{previous=JSON.parse(sessionStorage.getItem(key+':raw')||'null');}
 catch{if(!receipt)throw Error('PENDING_STATE_UNAVAILABLE');}
 const legacy=previous?.sha256===sha256?previous.request_key:null;
 const request_key=receipt?.request_key||legacy||await rawAttempts().keyFor(
  JSON.stringify([service,format,c.lang,sha256,meta]));
 if(typeof request_key!=='string'||!/^[0-9a-f]{32}$/.test(request_key))throw Error('PENDING_STATE_INVALID');
 lockPause();
 const result=await RawSourceUpload.send(api,{csrf:c.csrf,project_id:c.project,service,metadata:meta,
  request_key,format,lang:c.lang,sha256},file,{kind:'batch',id:resume?selected.id:null,rows});
 show(result.result);
 if(result.result.state==='COMPLETED'){
  if(legacy===request_key){try{sessionStorage.removeItem(key+':raw');}catch{}}
  else rawAttempts().complete(request_key);
  by('import-progress').textContent=words[1]+` · ${words[0]}: ${result.result.rows}`;
 }
}
async function upload(resume){if(busy)return;resetError();interacted=true;busy=true;paused=false;pausable=true;controls();by('import-progress').textContent=words[7];try{const file=by('import-file').files[0];if(file?.size===0)throw Error('FILE_EMPTY');SourceFilePreflight.validate(file,c.source_file_bytes);if(!resume)metadata();if(c.raw_source){await rawUpload(file,resume);return;}if(resume){if(!selected)throw Error('IMPORT_NOT_FOUND');const response=await fetch(api+'?'+new URLSearchParams({project_id:c.project,id:selected.id,lang:c.lang}),{credentials:'same-origin'});const s=await response.json();if(!response.ok)throw serverError(s);show(s);if(s.state!=='OPEN')throw Error(s.state==='EXPIRED'?'IMPORT_EXPIRED':'IMPORT_NOT_OPEN');}else{const info=await BatchImportReader.nativeInfo(file),meta=metadata();if(info)meta.native=info.native;await SourceFilePreflight.countChunks(BatchImportReader.chunks(file,{...meta,...(info?{_native:{provider:info.native.header.provider,expected_rows:info.native.rows}}:{})}),c.row_limit,()=>paused);checkPause();const requestKey=crypto.getRandomValues(new Uint8Array(16));show(await request('create',{service:by('import-service').value,metadata:meta,request_key:Array.from(requestKey,x=>x.toString(16).padStart(2,'0')).join(''),lang:c.lang}));}
 checkPause();if(resume)await SourceFilePreflight.countChunks(BatchImportReader.chunks(file,selected.metadata),c.row_limit,()=>paused);
 checkPause();let sequence=0,rows=0;for await(const chunk of BatchImportReader.chunks(file,selected.metadata)){if(paused)break;show(await request('append',{id:selected.id,sequence,payload:chunk.payload}));sequence++;rows+=chunk.rows;}
 if(paused)by('import-progress').textContent=words[2]+` · ${words[0]}: ${selected.rows}`;else{lockPause();show(await request('finish',{id:selected.id,expected_rows:rows,expected_sequence:sequence}));by('import-progress').textContent=words[1]+` · ${words[0]}: ${selected.rows}`;}
 }catch(e){if(e.message==='paused'){by('import-progress').textContent=words[2];return;}const index=c.lang==='ru'?1:c.lang==='uk'?2:0,row=/^CSV_ROW_(\d+)_FIELD_(.+)__(.+)$/.exec(e.message||'');const detail=row?({en:`CSV row ${row[1]}, field ${row[2]}: ${errors[row[3]]?.[index]||row[3]}.`,ru:`Строка CSV ${row[1]}, поле ${row[2]}: ${errors[row[3]]?.[index]||row[3]}.`,uk:`Рядок CSV ${row[1]}, поле ${row[2]}: ${errors[row[3]]?.[index]||row[3]}.`}[c.lang]||`CSV row ${row[1]}, field ${row[2]}: ${errors[row[3]]?.[index]||row[3]}.`):(e.userMessage||errors[e.message]?.[index]||'');busy=false;pausable=false;controls();fail(e,words[3]+' '+detail);}finally{busy=false;pausable=false;controls();}}
by('batch-import-form').addEventListener('input',event=>{if(!busy&&(!invalid||invalid===event.target||invalid.id==='import-end'&&event.target.id==='import-start'))resetError();interacted=true;});
by('import-file').addEventListener('change',async()=>{interacted=true;const file=by('import-file').files[0];if(!file||busy)return;by('import-report').hidden=true;busy=true;controls();try{if(file?.size===0)throw Error('FILE_EMPTY');SourceFilePreflight.validate(file,c.source_file_bytes);const info=await BatchImportReader.nativeInfo(file);if(info){SourceFilePreflight.rowCount(info.native.rows,c.row_limit);const probe=await request('inspect',{service:info.service,native:info.native});fill(probe.metadata,probe.service);const ctx=probe.metadata._source_context||{},eligible=typeof ctx.property==='string'&&typeof ctx.timezone==='string'&&ctx.sampled===false&&ctx.complete===true;by('import-progress').textContent=eligible?({en:'File metadata loaded; supplied source is not independently verified.',ru:'Метаданные файла загружены; источник не проверен независимо.',uk:'Метадані файлу завантажено; джерело не перевірене незалежно.'}[c.lang]):({en:'Source context is incomplete, unknown or sampled; comparisons are unavailable.',ru:'Контекст источника неполон, неизвестен или содержит выборку; сравнение недоступно.',uk:'Контекст джерела неповний, невідомий або містить вибірку; порівняння недоступне.'}[c.lang]);}}catch(e){const index=c.lang==='ru'?1:c.lang==='uk'?2:0;busy=false;controls();fail(e,words[3]+' '+(e.userMessage||errors[e.message]?.[index]||''));}finally{busy=false;controls();}});
by('batch-import-form').addEventListener('submit',e=>{e.preventDefault();upload(false);});by('import-resume').addEventListener('click',()=>upload(true));by('import-pause').addEventListener('click',()=>{if(!busy||!pausable||paused)return;paused=true;controls();});by('import-cancel').addEventListener('click',async()=>{if(busy||!selected)return;busy=true;controls();try{show(await request('cancel',{id:selected.id}));by('import-progress').textContent=words[5];}catch(e){const index=c.lang==='ru'?1:c.lang==='uk'?2:0;by('import-progress').textContent=words[3]+' '+(e.userMessage||errors[e.message]?.[index]||'');}finally{busy=false;controls();}});by('import-delete-report').addEventListener('click',async()=>{if(busy||!selected||selected.state!=='COMPLETED'||!selected.report_id)return;const ask={en:'Delete this completed report and its retained import metadata?',ru:'Удалить этот завершённый отчёт и сохранённые метаданные импорта?',uk:'Видалити цей завершений звіт і збережені метадані імпорту?'}[c.lang]||'Delete this completed report and its retained import metadata?';if(!window.confirm(ask))return;busy=true;controls();try{const removed=await request('delete_completed',{id:selected.id});by('import-sessions').querySelector(`option[value="${CSS.escape(removed.id)}"]`)?.remove();selected=null;by('import-report').hidden=true;by('import-progress').textContent={en:'Completed report deleted.',ru:'Завершённый отчёт удалён.',uk:'Завершений звіт видалено.'}[c.lang]||'Completed report deleted.';}catch(e){const index=c.lang==='ru'?1:c.lang==='uk'?2:0;by('import-progress').textContent=words[3]+' '+(e.userMessage||errors[e.message]?.[index]||'');}finally{busy=false;controls();}});
by('import-sessions').addEventListener('change',async()=>{
 if(busy)return;
 interacted=true;
 const select=by('import-sessions'),id=select.value;
 selected=null;by('import-report').hidden=true;
 try{sessionStorage.removeItem(key);}catch{}
 resetError();progress.textContent='';
 if(!id){controls();return;}
 busy=true;pausable=false;controls();
 const ctl=new AbortController(),timer=setTimeout(()=>ctl.abort(),30000);
 try{
  const r=await fetch(api+'?'+new URLSearchParams({project_id:c.project,id,lang:c.lang}),{credentials:'same-origin',signal:ctl.signal});
  const body=await r.json();
  if(!r.ok)throw serverError(body);
  if(body?.id!==id)throw Error('IMPORT_NOT_FOUND');
  show(body);
 }catch(e){
  selected=null;select.value='';
  const index=c.lang==='ru'?1:c.lang==='uk'?2:0;
  fail(e,words[3]+' '+(e.userMessage||errors[e.message]?.[index]||''));
 }finally{clearTimeout(timer);busy=false;controls();}
});
let saved=null;try{saved=sessionStorage.getItem(key);}catch{}fetch(api+'?'+new URLSearchParams({action:'list',project_id:c.project,lang:c.lang}),{credentials:'same-origin'}).then(async r=>{if(!r.ok)return;const data=await r.json();for(const s of data.items){if(Array.from(by('import-sessions').options).some(o=>o.value===s.id))continue;const option=document.createElement('option');option.value=s.id;option.textContent=`${s.service} · ${s.state} · ${s.rows} · ${s.id}`;by('import-sessions').append(option);}const initial=data.items.find(s=>s.id===saved)||data.items.find(s=>s.state==='OPEN');if(initial&&!busy&&!interacted)show(initial);}).catch(()=>{});controls();
})();
