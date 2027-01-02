'use strict';
(()=>{
 const configNode=document.getElementById('workspace-config');if(!configNode)return;
 const c=JSON.parse(configNode.textContent);if(!c.project)return;
 const t=c.text,byId=id=>document.getElementById(id),message=byId('workflow-message');
 const add=(parent,tag,text,className='')=>{const node=document.createElement(tag);node.textContent=String(text);if(className)node.className=className;parent.append(node);return node;};
 const confirmPanel=byId('confirm-page-days');
 if(confirmPanel){
  const form=confirmPanel.closest('form'),save=form.elements.save_search,consent=form.elements.confirm_page_days;
  const syncConsent=()=>{
   confirmPanel.hidden=!save.checked;
   consent.disabled=!save.checked;
   consent.checked=false;
  };
  save.addEventListener('change',syncConsent);
  form.elements.gsc.addEventListener('change',syncConsent);
  form.addEventListener('reset',()=>queueMicrotask(syncConsent));
  window.addEventListener('pageshow',syncConsent);
  syncConsent();
 }
 function openPageSpeed(){
  const exports=byId('standard-google-export');
  if(exports&&location.hash==='#standard-google-export')exports.open=true;
  const tabs=byId('gsc-table');
  if(tabs&&location.hash==='#gsc-table')tabs.open=true;
  const ga=byId('ga4-table');
  if(ga&&location.hash==='#ga4-table')ga.open=true;
  const links=byId('gsc-external-links');
  if(links&&location.hash==='#gsc-external-links')links.open=true;
  const panel=byId('pagespeed-connect');
  if(panel&&location.hash==='#pagespeed-connect')panel.querySelector('details').open=true;
 }
 window.addEventListener('hashchange',openPageSpeed);
 openPageSpeed();
 const googleLink=byId('google-page');
 if(googleLink){
  const domainLink=byId('google-sources')?.querySelector('a:not(#google-page)');
  if(domainLink){
   domainLink.hash='traffic';
   domainLink.textContent=({ru:'Источники трафика домена',uk:'Джерела трафіку домену'})[c.lang==='ua'?'uk':c.lang]||'Domain traffic sources';
  }
  googleLink.textContent=({ru:'Источники трафика страницы',uk:'Джерела трафіку сторінки'})[c.lang==='ua'?'uk':c.lang]||'Page traffic sources';
  googleLink.hash='traffic';
 }
 const retry=globalThis.AIVPendingRequests?.forWorkspace(c,'page');
 let plan=c.initialPlan||'',previewReady=false,intakeBusy=false;
 const states={urls:{...c.urls,busy:false,sequence:0},reports:{...c.reports,busy:false,sequence:0}};
 const show=(text,error=false,origin=null)=>{
  message.setAttribute('role',error?'alert':'status');
  message.setAttribute('aria-live',error?'assertive':'polite');
  message.textContent=text;
  message.className=error?'error':'';
  if(error&&origin&&(document.activeElement===origin||document.activeElement===document.body)){
   message.tabIndex=-1;message.focus();
  }
 };
 const query=kind=>{
  const fields=new FormData(byId(kind==='urls'?'url-filter':'report-filter'));
  return new URLSearchParams([...fields].filter(([name])=>['q','sort','state'].includes(name)));
 };
 const reportUrl=id=>'/aivisiory/analysis-workspace?'+new URLSearchParams({project_id:String(c.project),lang:c.lang,report_id:String(id)});
 const filters=kind=>{const p=query(kind);p.set('project_id',String(c.project));return p;};
 function navigation(kind,data){
  const nav=byId(kind==='urls'?'url-pages':'report-pages');nav.replaceChildren();add(nav,'span',t.total+': '+data.total);
  const pages=[...new Set([1,data.page-1,data.page,data.page+1,data.pages].filter(x=>x>0&&x<=data.pages))].sort((a,b)=>a-b);
  for(const p of pages){const b=add(nav,'button',p,'secondary');b.type='button';b.dataset.list=kind;b.dataset.page=String(p);if(p===data.page)b.setAttribute('aria-current','page');}
  if(data.page<data.pages){const b=add(nav,'button',t.more,'secondary');b.type='button';b.dataset.list=kind;b.dataset.page=String(data.page+1);b.dataset.append='1';}
 }
 // The existing list remains authoritative, including filtering and pagination.
 const picker=document.createElement('select');
 const selectedId=byId('selected-url-id'),selectedUrl=byId('selected-url');
 if(selectedId&&selectedUrl){
  const label=document.createElement('label');label.className='ux-picker';
  add(label,'span',({ru:'Выбрать страницу',uk:'Вибрати сторінку'})[c.lang==='ua'?'uk':c.lang]||'Select page');
  picker.id='workspace-page-picker';label.append(picker);selectedUrl.before(label);
  picker.addEventListener('change',()=>{
   const match=[...byId('url-list').querySelectorAll('.select-url')].find(b=>b.dataset.urlId===picker.value);
   if(match)match.click();
  });
  refreshPicker();
 }
 function refreshPicker(){
  if(!picker.isConnected)return;
  const entries=new Map();
  if(Number(selectedId.value)>0)entries.set(selectedId.value,selectedUrl.textContent);
  for(const b of byId('url-list').querySelectorAll('.select-url'))entries.set(b.dataset.urlId,b.dataset.url);
  picker.replaceChildren();
  if(!entries.size||!Number(selectedId.value))picker.add(new Option(entries.size?t.select:t.empty,''));
  for(const [id,url] of entries)picker.add(new Option(url,id,false,id===selectedId.value));
  picker.disabled=!entries.size;
 }
 function renderRows(kind,items,append){
  const list=byId(kind==='urls'?'url-list':'report-list');if(!append)list.replaceChildren();for(const old of list.querySelectorAll('.empty'))old.remove();
  const seen=new Set([...list.querySelectorAll('[data-row]')].map(n=>n.dataset.row));
  let first;
  for(const row of items){if(seen.has(String(row.id)))continue;seen.add(String(row.id));const li=add(list,'li','');first??=li;li.dataset.row=String(row.id);add(li,'strong',row.url);
   if(kind==='urls'){
    if(Number(row.has_check)===0)add(li,'small',({ru:'Ожидает анализа сайта',uk:'Очікує аналізу сайту',ua:'Очікує аналізу сайту'})[c.lang]||'Awaiting site analysis','av-pending');
    const b=add(li,'button',t.select,'secondary select-url');b.type='button';b.dataset.urlId=String(row.id);b.dataset.url=row.url;}
   else{add(li,'small',t.date+': '+row.created_at+' · '+t.issues+': '+row.issues);const a=add(li,'a',t.open);a.href=reportUrl(row.id);}
  }
  if(!list.children.length)add(list,'li',t.empty,'empty');
  if(kind==='urls')refreshPicker();
  return first;
 }
 async function load(kind,page=1,append=false){
  const state=states[kind];
  if(state.busy&&append)return;
  const prefix=kind==='urls'?'url':'report';
  const list=byId(prefix+'-list'),nav=byId(prefix+'-pages'),notice=byId(prefix+'-history-message');
  const params=filters(kind),requested=params.toString();
  if(requested!==state.applied){page=1;append=false;}
  if(append&&page!==state.page+1)return;
  state.controller?.abort();
  const request=state.controller=new AbortController();
  const timer=setTimeout(()=>request.abort(),20000);
  state.busy=true;
  const serial=++state.sequence;
  const current=()=>serial===state.sequence&&requested===filters(kind).toString();
  params.set('page',String(page));
  list.setAttribute('aria-busy','true');
  notice.setAttribute('role','status');
  notice.textContent=t.loading;
  try{
   const response=await fetch('/aivisiory/api/'+(kind==='urls'?'project-urls':'local-reports')+'?'+params,
    {credentials:'same-origin',cache:'no-store',redirect:'error',signal:request.signal});
   if(serial!==state.sequence)return;
   if(response.status===401||response.status===403){
    list.replaceChildren();
    nav.replaceChildren();
    if(kind==='urls')refreshPicker();
    notice.setAttribute('role','alert');
    notice.textContent=c.report_errors?.[response.status===401?'unauthenticated':'denied']||t.error;
    return;
   }
   if(!response.ok)throw Error('REQUEST_FAILED');
   const data=await response.json();
   if(!current())return;
   if(!Array.isArray(data.items)||!Number.isSafeInteger(data.total)||data.total<0||
      data.pages!==Math.max(1,Math.ceil(data.total/20))||data.page!==Math.min(page,data.pages)||
      data.items.length>20||data.items.some(row=>!row||!/^\d+$/.test(row.id)||typeof row.url!=='string'))
     throw Error('INVALID_PAGE');
   const restore=nav.contains(document.activeElement);
   const first=renderRows(kind,data.items,append&&page===data.page);
   Object.assign(state,{page:data.page,pages:data.pages,total:data.total,applied:requested});
   navigation(kind,data);
   if(restore)(append&&first?first.querySelector('button,a'):nav.querySelector('[aria-current=page]'))?.focus();
   notice.textContent=data.total?t.total+': '+data.total:t.empty;
  }catch{
   if(current()){
    notice.setAttribute('role','alert');
    notice.textContent=t.error;
   }
  }finally{
   clearTimeout(timer);
   if(serial===state.sequence){
    state.busy=false;
    list.removeAttribute('aria-busy');
    if(!current()&&notice.getAttribute('role')==='status')notice.textContent='';
   }
  }
 }
 for(const [kind,form] of [['urls','url-filter'],['reports','report-filter']]){
  states[kind].applied=filters(kind).toString();
  const notice=document.createElement('p');
  notice.id=form.replace('-filter','-history-message');
  notice.setAttribute('role','status');
  byId(form).after(notice);
  byId(form).addEventListener('submit',event=>{event.preventDefault();load(kind);});
 }
 document.addEventListener('click',event=>{
  const p=event.target.closest('button[data-list]');if(p&&['urls','reports'].includes(p.dataset.list)){load(p.dataset.list,Number(p.dataset.page),p.dataset.append==='1');return;}
  const b=event.target.closest('.select-url');if(b){
   if(selectedId.value===b.dataset.urlId&&selectedUrl.textContent===b.dataset.url)return;
   const googlePage=byId('google-page');
   if(googlePage){googlePage.href=googlePage.dataset.base+'&url_id='+encodeURIComponent(b.dataset.urlId)+'#traffic';googlePage.hidden=!b.dataset.url.startsWith('https://'+googlePage.dataset.host+'/');}
   byId('selected-url-id').value=b.dataset.urlId;byId('selected-url').textContent=b.dataset.url;byId('analyze-save').disabled=savingPage;
   refreshPicker();selectedId.dispatchEvent(new Event('change'));}
 });
 selectedId.addEventListener('change',()=>{
  for(const link of document.querySelectorAll('#google-sources [data-google-import]')){
   const target=new URL(link.href);
   if(Number(selectedId.value)>0)target.searchParams.set('url_id',selectedId.value);
   else target.searchParams.delete('url_id');
   link.href=target.href;
  }
 });
 let selectionRevision=0,savingPage=false;
 // Keep unsaved source material in this tab only, never in persistent storage.
 const drafts=new Map(),draftFields=['analysis-html','http-evidence','crawl-evidence'].map(byId).filter(Boolean);
 const draftKey=()=>JSON.stringify([selectedId.value,selectedUrl.textContent]);
 let draftPage=draftKey();
 selectedId.addEventListener('change',()=>{
  const next=draftKey();
  if(next===draftPage)return;
  if(draftFields.length){
   const values=draftFields.map(f=>f.value);
   if(values.some(Boolean))drafts.set(draftPage,values);
   const restored=drafts.get(next);
   draftFields.forEach((field,i)=>{field.value=restored?.[i]??'';});
   selectedId.dataset.restoredDraft=restored?'1':'0';
   drafts.delete(next);
   draftPage=next;
   plan='';
   byId('report-content').replaceChildren();
   byId('report-permalink').hidden=true;
   byId('copy-saved-plan').hidden=true;
   show('');
   const address=new URL(location.href);
   if(!['service_report_id','network_report_id','set_report_id'].some(k=>address.searchParams.has(k))){
    address.searchParams.delete('report_id');
    if(Number(selectedId.value)>0)address.searchParams.set('url_id',selectedId.value);
    else address.searchParams.delete('url_id');
    history.replaceState(null,'',address.href);
   }
  }
  document.querySelectorAll('#pagespeed-connect .psi-page').forEach(field=>field.value=selectedId.value);
  document.querySelectorAll('#pagespeed-connect .psi-result').forEach(result=>result.hidden=result.dataset.page!==selectedId.value);
  if(byId('psi-select'))byId('psi-select').hidden=Number(selectedId.value)>0;
  if(byId('psi-target'))byId('psi-target').textContent=selectedUrl.textContent;
  if(byId('psi-run'))byId('psi-run').disabled=!Number(selectedId.value);
  selectionRevision++;
  if(savingPage){
   byId('analyze-save').disabled=true;
   show('');
  }
 });
 // A separate login tab keeps the URL draft (including its File object) in
 // this document. Never put the draft into the login URL or resubmit on focus.
 function sessionExpired(target){
  const [note,label]=({
   ru:['Сессия истекла. Войдите в новой вкладке. Перед обновлением страницы скопируйте введённые данные.','Войти снова'],
   uk:['Сеанс завершено. Увійдіть у новій вкладці. Перед оновленням сторінки скопіюйте введені дані.','Увійти знову'],
   en:['Your session expired. Sign in in a new tab. Copy your input before reloading this page.','Sign in again']
  })[c.lang==='ua'?'uk':c.lang];
  target.textContent=note+' ';
  const link=add(target,'a',label);
  link.href='/aivisiory/login?'+new URLSearchParams({lang:c.lang});
  link.target='_blank';
  link.rel='noopener noreferrer';
 }
 const live=byId('check-published');
 if(live){
  const note=byId('check-feedback'),batch=byId('check-with-batch');
  const copyLabel={
   ru:['Сначала сохраните или очистите черновик и дополнительные данные.', 'Проверка сохранена. Для пакета нужна страница без перенаправления, в UTF-8, до 1 МиБ.'],
   uk:['Спершу збережіть або очистьте чернетку та додаткові дані.', 'Перевірку збережено. Для пакета потрібна сторінка без переспрямування, у UTF-8, до 1 МіБ.'],
   en:['Save or clear your draft and additional data first.', 'Check saved. Batch analysis needs a UTF-8 page up to 1 MiB without redirects.']
  }[c.lang==='ua'?'uk':c.lang];
  const occupied=()=>!batch?.canRefresh?.()||draftFields.some(field=>field.id!=='analysis-html'&&field.value.trim());
  const words={
   ru:['Выберите сохранённый адрес или добавьте страницу выше.','Проверяем страницу…','Открыть результаты и задачи','Лимит проверок исчерпан. Повторите через 15 минут.','Проверьте доступ к проекту и обновите страницу.','Не удалось получить отчёт. Проверьте доступность адреса и повторите позже.'],
   uk:['Виберіть збережену адресу або додайте сторінку вище.','Перевіряємо сторінку…','Відкрити результати й завдання','Ліміт перевірок вичерпано. Повторіть через 15 хвилин.','Перевірте доступ до проєкту й оновіть сторінку.','Не вдалося отримати звіт. Перевірте доступність адреси й повторіть пізніше.'],
   en:['Select a saved URL or add a page above.','Checking page…','View results and tasks','Check limit reached. Try again in 15 minutes.','Check your project access and reload the page.','Report unavailable. Check the URL and try again later.']
  }[c.lang==='ua'?'uk':c.lang];
  let busy=false;
  const sync=()=>{
   live.disabled=busy||!Number(selectedId.value);
   if(batch)batch.disabled=live.disabled||!batch.runCopy;
   note.textContent=busy?words[1]:live.disabled?words[0]:'';
  };
  selectedId.addEventListener('change',()=>{
   if(busy)note.textContent='';
   else sync();
  });
  sync();
  live.addEventListener('click',()=>check(false));
  batch?.addEventListener('click',()=>check(true));
  async function check(withBatch){
   if(live.disabled||withBatch&&batch.disabled)return;
   if(withBatch&&occupied()){note.textContent=copyLabel[0];return;}
   const url_id=selectedId.value,url=selectedUrl.textContent,project_id=String(c.project);
   const revision=selectionRevision;
   const current=()=>revision===selectionRevision&&selectedId.value===url_id&&selectedUrl.textContent===url;
   const trigger=withBatch?batch:live;
   trigger.setAttribute('aria-busy','true');
   const deadline=globalThis.AIVPendingRequests.deadline();
   busy=true;sync();
   try{
    const body=new URLSearchParams({project_id,url_id,csrf:byId('intake-form').elements.csrf.value});
    if(withBatch)body.set('batch_copy','1');
    const res=await fetch('/aivisiory/page-check',{method:'POST',credentials:'same-origin',redirect:'error',signal:deadline.signal,body});
    if(!current())return;
    if(res.status===401){sessionExpired(note);return;}
    if(!res.ok){note.textContent=words[res.status===429?3:res.status===403?4:5];return;}
    const data=await res.json();
    if(!current())return;
    deadline.clear();
    if(data.status!=='SAVED_CHECK'||data.report?.url!==url||!Number.isSafeInteger(data.check_id)||data.check_id<1)throw Error();
    const params=new URLSearchParams({project_id,url_id,lang:c.lang,check_id:String(data.check_id)});
    const href='/aivisiory/seo-action-workspace?'+params;
    note.textContent=url+' · ';
    const link=add(note,'a',words[2]);link.href=href;
    for(const item of byId('url-list').querySelectorAll('[data-row]')){
     if(item.dataset.row===url_id)item.querySelector('.av-pending')?.remove();
    }
    document.dispatchEvent(new Event('aiv:page-check-saved'));
    if(withBatch){
     if(occupied())note.append(' '+copyLabel[0]);
     else if(!data.batch_html)note.append(' '+copyLabel[1]);
     else if(!await batch.runCopy(data.batch_html,data.report)&&current())note.append(' '+copyLabel[0]);
    }
   }catch{
    if(current())note.textContent=deadline.signal.aborted?({
     ru:'Ответ не получен. Перед повторной проверкой откройте историю анализов.',
     uk:'Відповідь не надійшла. Перед повторною перевіркою відкрийте історію аналізів.',
     en:'No response received. Check analysis history before trying again.'
    }[c.lang==='ua'?'uk':c.lang]):words[5];
   }
   finally{deadline.clear();trigger.setAttribute('aria-busy','false');busy=false;live.disabled=!Number(selectedId.value);if(batch)batch.disabled=live.disabled||!batch.runCopy;}
  }
 }
 const intake=byId('intake-form'),saveUrls=byId('save-urls');
 const intakeOutput=byId('intake-preview');
 let intakeRevision=0;
 function resetIntake(){
  intakeRevision++;
  previewReady=false;
  saveUrls.disabled=true;
  intakeOutput.textContent='';
 }
 intake.addEventListener('input',resetIntake);
 // A textarea fires change again on blur. Clearing the error then would move
 // the link or button between pointerdown and click. File selection needs both events.
 intake.addEventListener('change',event=>{if(event.target.type==='file')resetIntake();});
 async function importUrls(mode){
  if(intakeBusy||mode==='save'&&!previewReady)return;intakeBusy=true;show(t.loading);saveUrls.disabled=true;
  const preview=intake.querySelector('[data-mode=preview]'),trigger=mode==='save'?saveUrls:preview;
  preview.disabled=true;trigger.setAttribute('aria-busy','true');
  const fd=new FormData(intake);fd.set('mode',mode);const fingerprint=()=>JSON.stringify([...new FormData(intake)].map(([key,value])=>[key,typeof value==='string'?value:(value.size?[value.name,value.size,value.lastModified]:null)]));const submitted=fingerprint();
  const revision=intakeRevision,deadline=globalThis.AIVPendingRequests.deadline();
  const current=()=>revision===intakeRevision&&submitted===fingerprint();
  intakeOutput.textContent='';
  try{
   const response=await fetch('/aivisiory/url-intake',{method:'POST',credentials:'same-origin',redirect:'error',signal:deadline.signal,body:fd});
   if(response.status===401){
    previewReady=false;
    if(message.textContent===t.loading)show('');
    sessionExpired(intakeOutput);
    if(current()&&(document.activeElement===document.body||document.activeElement===trigger))
     intakeOutput.querySelector('a').focus();
    return;
   }
   const data=await response.json();
   if(!response.ok||String(data.project_id)!==String(c.project)||!Array.isArray(data.valid)||
      ![data.valid_count,data.duplicate_count,data.invalid_count,...(mode==='save'?[data.saved_count]:[])].every(n=>Number.isSafeInteger(n)&&n>=0))throw Error('REQUEST_FAILED');
   deadline.clear();
   if(mode==='save'){
    previewReady=false;
    document.dispatchEvent(new Event('aiv:urls-saved'));
    show(t.save_urls+': '+data.saved_count);
    await load('urls');
    return;
   }
   if(!current()){
    if(message.textContent===t.loading)show('');
    return;
   }
   const counts=t.valid+': '+data.valid_count+' · '+t.duplicate+': '+data.duplicate_count+' · '+t.invalid+': '+data.invalid_count;
   const sample=(data.valid||[]).slice(0,10).join('\n');intakeOutput.textContent=counts+(sample?'\n'+sample:'');
   previewReady=data.valid_count>0;
   saveUrls.disabled=!previewReady;
   show(t.ready);
  }catch(_){
   previewReady=false;
   saveUrls.disabled=true;
   if(mode==='save'&&deadline.signal.aborted){
    show(({
     ru:'Ответ не получен. Проверьте список страниц перед повторным сохранением.',
     uk:'Відповідь не надійшла. Перевірте список сторінок перед повторним збереженням.',
     en:'No response received. Check the page list before saving again.'
    })[c.lang==='ua'?'uk':c.lang],true);
   }else if(mode==='save'||current())show(t.error,true);
   else if(message.textContent===t.loading)show('');
  }finally{
   deadline.clear();
   intakeBusy=false;
   preview.disabled=false;
   trigger.setAttribute('aria-busy','false');
  }
 }
 intake.addEventListener('submit',event=>{event.preventDefault();importUrls('preview');});saveUrls.addEventListener('click',()=>importUrls('save'));
 function renderDiagnostics(report,container,urlId){
  const r=report.diagnostics;if(!r)return '';const dt=c.diagnostic_text,labels=c.diagnostic_labels,rules=c.diagnostic_rules;
  const section=add(container,'section','','diagnostics');
  section.dataset.pass=r.checks.filter(check=>check.status==='PASS').length;
  section.dataset.issues=r.checks.filter(check=>check.status==='ISSUE').length;
  add(section,'h3',dt.heading);add(section,'p',dt.scope+' '+dt.review,'notice');add(section,'p',dt.provenance+': USER_SUPPLIED_HTML'+(r.http_evidence&&Object.keys(r.http_evidence).length?' + USER_SUPPLIED_HTTP_CAPTURE':'')+(r.technical_evidence&&Object.keys(r.technical_evidence).length?' + USER_SUPPLIED_CRAWL_CAPTURE':'')+' · '+r.version);
  if(r.http_metric_provenance&&Object.keys(r.http_metric_provenance).length){const http=add(section,'details','');add(http,'summary',dt.provenance+': HTTP');const dl=add(http,'dl','','http-metrics');for(const [name,metric] of Object.entries(r.http_metric_provenance)){const row=add(dl,'div','');add(row,'dt',name);add(row,'dd',metric.value+' '+metric.unit+' · '+metric.period.start+' · USER_SUPPLIED_HTTP_CAPTURE');}}
  const details=add(section,'details','');add(details,'summary',dt.dimensions);const dims=add(details,'dl','','metrics');
  for(const dim of r.dimensions){const div=add(dims,'div','');add(div,'dt',labels[dim.dimension]||dim.dimension);add(div,'dd',(labels[dim.status]||dim.status)+' · '+dim.checks+' / '+dim.issues);}
  const checks=add(section,'details','');add(checks,'summary',dt.checks+' ('+r.checks.length+')');
  for(const check of r.checks){const rule=rules[check.code],detail=add(checks,'details','');add(detail,'summary',rule.title+': '+(labels[check.status]||check.status)+' · '+check.factors.join(', '));add(detail,'pre',JSON.stringify(check.evidence,null,2));}
  const plans=[];
  for(const rec of report.recommendations){const rule=rules[rec.evidence.rule];const article=add(section,'details','','recommendation');add(article,'summary',rec.priority+' · '+rule.title);add(article,'p',rule.fix);add(article,'pre',JSON.stringify(rec.evidence.observations,null,2));add(article,'h4',dt.steps);const ol=add(article,'ol','');for(const step of rule.steps)add(ol,'li',step);
   const routes=c.issue_links?.[rec.evidence.rule]||[];
   if(routes.length&&Number(urlId)>0){
    const related=add(article,'div','','av-issue-links');
    for(const id of routes){
     const title=c.service_catalog[id]['title_'+(c.lang==='ua'?'uk':c.lang)];
     add(related,'a',title+' →').href='/aivisiory/analysis-workspace?'+new URLSearchParams({project_id:c.project,lang:c.lang,url_id:urlId,focus_service:id})+'#service-workbench';
    }
   }
   if(rec.suggested_code_or_content!==null){add(article,'h4',dt.draft);add(article,'pre',rec.suggested_code_or_content);}
   add(article,'p',dt.verification+': '+rule.verification);add(article,'p',dt.confidence+': '+dt.confidence_note);add(article,'p',dt.expected+': '+dt.outcome_note);plans.push(rec.priority+' — '+rule.title+'\n'+rule.fix+'\n'+rule.steps.join('\n')+(rec.suggested_code_or_content!==null?'\n'+rec.suggested_code_or_content:''));
  }
  const history=add(section,'details','');add(history,'summary',dt.history);add(history,'p',labels[r.comparison.status]||r.comparison.status);
  if(r.comparison.status==='COMPARABLE')for(const key of ['new_issues','resolved_issues','persistent_issues','newly_measured','not_measured_now','no_longer_applicable'])add(history,'p',labels[key]+': '+(r.comparison[key]||[]).length+((r.comparison[key]||[]).length?' · '+(r.comparison[key]||[]).map(code=>rules[code].title).join('; '):''));
  return plans.join('\n\n');
 }
 function renderReport(saved){
  const report=saved.result,container=byId('report-content');container.replaceChildren();add(container,'h2',t.report_prefix+' #'+saved.id);add(container,'p',saved.url);add(container,'p',t.date+': '+saved.created_at+' · '+t.version+': '+saved.analyzer_version,'muted');add(container,'p',t.limit,'notice');if(report.result_metadata&&report.result_metadata.verified_for_production===false)add(container,'p',(c.recommendation_text?.unverified||'Offline result; acceptance is pending.'),'notice');add(container,'h3',t.summary);const counts=add(container,'div','','counts');
  for(const [key,value] of Object.entries(report.summary))add(counts,'span',(key==='findings'?t.issues:key.toUpperCase())+': '+value);
  add(container,'h3',t.actions);if(!report.recommendations.length)add(container,'p',t.clear);
  const rt=c.recommendation_text||{};
  for(const rec of (report.diagnostics?[]:report.recommendations)){
   const article=add(container,'article','','recommendation');add(article,'strong',t.priority+': '+(rec.priority||rec.severity||'—'));
   add(article,'h4',c.actions[rec.action_code]||rec.title||rec.action||rec.action_code||rec.check_id||'Recommendation');
   if(rec.problem)add(article,'p',(rt.problem||'Problem')+': '+rec.problem);
   if(rec.why)add(article,'p',(rt.why||'Why it matters')+': '+rec.why);
   if(typeof rec.evidence==='object'&&rec.evidence!==null){const evidence=Object.entries(rec.evidence).map(([key,val])=>(c.metrics[key]||key)+': '+(typeof val==='boolean'?(val?t.yes:t.no):(typeof val==='object'?JSON.stringify(val):String(val)))).join('; ');if(evidence)add(article,'pre',t.evidence+': '+evidence);}
   const steps=Array.isArray(rec.implementation_steps)?rec.implementation_steps:(Array.isArray(rec.steps)?rec.steps:[]);
   if(steps.length){add(article,'h5',rt.steps||'Implementation steps');const ol=add(article,'ol','');for(const step of steps)add(ol,'li',step);}
   const draft=rec.suggested_code_or_content??rec.suggested_fix??null;
   if(typeof draft==='string'&&draft!==''){add(article,'h5',rt.draft||'Draft');add(article,'pre',draft);if(rec.auto_apply!==true)add(article,'p',rt.manual||'Apply manually.');}
   if(rec.verification_method||rec.verification)add(article,'p',(rt.verification||'How to verify')+': '+(rec.verification_method||rec.verification));
   if(rec.data_source)add(article,'p',(rt.source||'Source')+': '+rec.data_source);
   if(rec.confidence!==undefined)add(article,'p',(rt.confidence||'Confidence')+': '+(rec.confidence===null?'—':rec.confidence));
   const effect=rec.expected_effect;if(effect&&effect.type==='FORECAST')add(article,'p',(rt.impact||'Expected effect')+': '+(effect.note||rt.unquantified||'Estimate only; no outcome is guaranteed.'));
  }
  add(container,'h3',t.metrics);const metrics=add(container,'dl','','metrics');for(const [key,val] of Object.entries(report.metrics)){const div=add(metrics,'div','');add(div,'dt',c.metrics[key]||key);add(div,'dd',typeof val==='boolean'?(val?t.yes:t.no):(val===''?'—':val));}
  plan=report.diagnostics?renderDiagnostics(report,container,saved.url_id):report.recommendations.map(r=>[r.priority||r.severity||'—',c.actions[r.action_code]||r.title||r.action||r.action_code||r.check_id||'Recommendation',r.problem||'',r.why||'',...(Array.isArray(r.implementation_steps)?r.implementation_steps:[]),r.suggested_code_or_content||''].filter(Boolean).join(' — ')).join('\n\n');copyPlan.hidden=!plan.trim();
  const link=byId('report-permalink');link.href=reportUrl(saved.id);link.hidden=false;history.replaceState(null,'',link.href);
 }
 byId('saved-analysis-form').addEventListener('submit',async event=>{
  event.preventDefault();const button=byId('analyze-save');if(button.disabled||savingPage)return;const origin=document.activeElement;button.disabled=true;show(t.loading);
  savingPage=true;button.setAttribute('aria-busy','true');
  const revision=selectionRevision,pageUrl=selectedUrl.textContent;
  const current=()=>revision===selectionRevision&&Number(selectedId.value)===urlId&&selectedUrl.textContent===pageUrl
   &&byId('analysis-html').value===html&&(byId('http-evidence')?.value||'')===httpRaw&&(byId('crawl-evidence')?.value||'')===crawlRaw;
  const urlId=Number(byId('selected-url-id').value),html=byId('analysis-html').value,httpRaw=byId('http-evidence')?.value||'',crawlRaw=byId('crawl-evidence')?.value||'';
  let deadline;
  try{
   const payload={project_id:c.project,url_id:urlId,html,lang:c.lang,http_evidence:httpRaw.trim()?JSON.parse(httpRaw):[],crawl_evidence:crawlRaw.trim()?JSON.parse(crawlRaw):[]};
   const key=await retry.keyFor(JSON.stringify(payload));
   if(!current()){retry.rejected(key,0);return;}
   deadline=globalThis.AIVPendingRequests.deadline();
   const response=await fetch('/aivisiory/api/local-reports',{method:'POST',signal:deadline.signal,redirect:'error',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({...payload,csrf:c.csrf,request_key:key})});
   if(!response.ok){
    const pending=globalThis.AIVPendingRequests;
    const code=await pending.refusal(response,retry,key,'workflow-message');
    if(current())show(pending.refusalText(c,code)||(response.status===409?t.conflict:t.save_failed),true,origin);
    return;
   }
   const data=await response.json();
   if(!globalThis.AIVPendingRequests.confirmed(response.status,data)||data.saved.result.source!=='USER_SUPPLIED_HTML')throw Error('REQUEST_FAILED');
   if(data.saved.url!==pageUrl||String(data.saved.url_id)!==String(urlId))throw Error('REPORT_PAGE_MISMATCH');
   retry.complete(key);
   if(current()){renderReport(data.saved);show(t.saved);}
   await load('reports');
  }catch(_){if(current())show(deadline?.signal.aborted?globalThis.AIVPendingRequests.timeoutText(c.lang):t.save_failed,true,origin);}finally{deadline?.clear();savingPage=false;button.setAttribute('aria-busy','false');button.disabled=!Number(selectedId.value);if(!current()&&message.textContent===t.loading)show('');}
 });
 const copyPlan=byId('copy-saved-plan');
 copyPlan.hidden=!plan.trim();
 copyPlan.addEventListener('click',async()=>{
  if(!plan.trim())return;
  try{await navigator.clipboard.writeText(plan);show(t.copied);}catch(_){show(t.copy_error,true);}
 });
})();
