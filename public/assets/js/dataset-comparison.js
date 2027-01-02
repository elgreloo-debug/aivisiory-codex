/* Read-only saved-report comparisons. Server data is rendered through textContent only. */
(()=>{'use strict';
 const form=document.getElementById('dataset-comparison-form'),config=document.getElementById('workspace-config');
 if(!form||!config)return;
 const c=JSON.parse(config.textContent),t=JSON.parse(document.getElementById('dataset-comparison-text').textContent);
 const root=document.getElementById('dataset-comparison-result'),message=document.getElementById('dataset-comparison-message'),nav=document.getElementById('dataset-comparison-pages'),pdf=document.getElementById('dataset-comparison-pdf');
 let busy=false,selection=null;
 const add=(parent,tag,text)=>{const node=document.createElement(tag);node.textContent=text;parent.append(node);return node;};
 function parameters(){const fields=new FormData(form),p=new URLSearchParams({project_id:String(c.project),report_kind:'service',compare_baseline:fields.get('compare_baseline'),compare_current:fields.get('compare_current'),group_by:fields.get('group_by'),lang:c.lang});for(const key of (fields.get('group_by')==='__metrics'?['metric']:['query','url','device','country','channel'])){const value=fields.get('filter_'+key);if(value!==null&&value!=='')p.set('comparison_filters['+key+']',value);}return p;}
 const showMessage=(text,error=false)=>{
  message.setAttribute('role',error?'alert':'status');
  message.setAttribute('aria-live',error?'assertive':'polite');
  message.textContent=text;
 };
 function clearResult(){
  for(const attr of ['aria-labelledby','aria-describedby','role'])root.removeAttribute(attr);
  root.replaceChildren();
 }
 async function load(page=1){
  if(busy)return;busy=true;const origin=document.activeElement;
  let target=null;
  const mayMoveFocus=()=>document.activeElement===origin||document.activeElement===document.body;
  showMessage(t.loading);root.setAttribute('aria-busy','true');pdf.hidden=true;pdf.removeAttribute("href");clearResult();nav.replaceChildren();
  const controls=[...form.querySelectorAll('input,select,button')];controls.forEach(n=>n.disabled=true);
  const request=new AbortController();
  const deadline=setTimeout(()=>request.abort(),15000);
  try{
   const p=new URLSearchParams(selection);p.set('comparison_page',String(page));
   const response=await fetch('/aivisiory/api/local-reports?'+p,{credentials:'same-origin',signal:request.signal});if(!response.ok)throw Error('REQUEST');const data=await response.json(),r=data.comparison,d=data.display,mt=c.metric_text||{};const metric=name=>{const split=name.lastIndexOf(' :: ');return split<0?name:name.slice(0,split+4)+(mt[name.slice(split+4)]||name.slice(split+4));};const unit=value=>{const parts=String(value).split(' ');return (mt[parts[0]]||parts[0])+parts.slice(1).map(p=>' '+p).join('');};
   root.replaceChildren();
   const title=add(root,'h4',(r.comparison_kind==='SCALAR_METRICS'?t.scalar_title:t.title)+' · '+r.baseline.id+' → '+r.current.id);
   const state=add(root,'p',t.states[d.status]||d.status);
   // Announce the summary at focus. The individual rows remain available in reading order.
   title.id='dataset-comparison-heading';
   state.id='dataset-comparison-state';
   root.setAttribute('role','region');
   root.setAttribute('aria-labelledby',title.id+' '+state.id);
   if(d.reason)add(root,'p',d.reason);
   for(const row of d.changes||[])add(root,'p',(row.grouped?row.metric:metric(row.metric))+': '+String(row.before)+' → '+String(row.after)+' '+unit(row.unit)+(row.currency?' '+row.currency:''));
   const firstChange=state.nextElementSibling;
   if(!d.reason && firstChange && r.comparison_kind==='SCALAR_METRICS'){
    firstChange.id='dataset-comparison-first';
    root.setAttribute('aria-describedby',firstChange.id);
   }
   for(const row of d.not_measured||[])add(root,'p',(row.grouped?row.metric:metric(row.metric))+': '+row.reason);
   for(const limit of d.limitations||[])add(root,'p',limit);
   add(nav,'span',t.page+' '+r.page+(r.total_pages?' / '+r.total_pages:'')+' · '+(r.comparison_kind==='SCALAR_METRICS'?t.scalar_items:t.groups)+': '+r.total_groups);
   for(const [label,target] of [[t.previous,r.page-1],[t.next,r.page+1]])if(target>=1&&target<=r.total_pages){const b=add(nav,'button',label);b.type='button';b.addEventListener('click',()=>load(target));}
   p.set('format','pdf');pdf.href='/aivisiory/api/local-reports?'+p;pdf.hidden=false;showMessage(r.total_groups?'':d.reason||t.empty);target=root;
  }catch(_){
   clearResult();
   const timedOut=({ru:'Сервер не ответил за 15 секунд. Повторите сравнение.',uk:'Сервер не відповів за 15 секунд. Повторіть порівняння.'})[c.lang]||'No response after 15 seconds. Try comparing again.';
   showMessage(request.signal.aborted?timedOut:t.error,true);
   message.tabIndex=-1;target=message;
  }
  finally{clearTimeout(deadline);controls.forEach(n=>n.disabled=false);syncMode();root.removeAttribute('aria-busy');busy=false;}
  // Expose the finished region before screen readers receive the focus event.
  if(target && mayMoveFocus())target.focus();
 }
 const list=document.getElementById('service-report-list');
 const dimensions=['query','url','device','country','channel'];
 const group=form.elements.namedItem('group_by');
 const family=service=>service==='ga4'?'ga4':
  ['gsc','gsc_queries'].includes(service)?'gsc':t.metricServices.includes(service)?'metrics':null;
 const allowedGroups={ga4:['url','channel'],gsc:['query','url','device','country'],metrics:['__metrics']};
 const selectedFamily=field=>field.value&&field.value===field.dataset.selectedId?family(field.dataset.source):null;
 function chooseReport(side,row){
  if(busy)return;
  const service=row.dataset.service;
  const allowed=allowedGroups[family(service)];
  if(!group.value.split(',').every(key=>allowed.includes(key))){
   group.value=service==='ga4'?'channel':allowed[0];
  }
  const field=form.elements.namedItem('compare_'+side);
  field.value=row.dataset.row;
  field.dataset.selectedId=field.value;
  field.dataset.source=service;
  field.dispatchEvent(new Event('input',{bubbles:true}));
  field.focus();
 }
 function selectReports(){
  if(!list)return;
  for(const row of list.querySelectorAll('[data-row]')){
   if(row.dataset.comparisonBound)continue;
   if(!family(row.dataset.service)){
    if(t.standalone&&!row.querySelector('[data-comparison-note]')){
     add(row,'small',t.standalone).dataset.comparisonNote='true';
    }
    continue;
   }
   row.dataset.comparisonBound='true';
   for(const side of ['baseline','current']){
    const button=add(row,'button',t[side]);
    button.type='button';
    button.setAttribute('aria-label',t[side]+' '+row.dataset.row);
    button.addEventListener('click',()=>chooseReport(side,row));
   }
  }
 }
 selectReports();if(list)new MutationObserver(selectReports).observe(list,{childList:true,subtree:true});
 function syncMode(){
  const scalar=group.value==='__metrics';
  const sources=new Set(['compare_baseline','compare_current'].map(name=>form.elements.namedItem(name))
   .filter(field=>field.value&&field.value===field.dataset.selectedId)
   .map(field=>field.dataset.source));
  const source=sources.size===1?[...sources][0]:null;
  const shared=group.value==='url';
  const ga=shared?source==='ga4':group.value.split(',').includes('channel');
  const gsc=shared?['gsc','gsc_queries'].includes(source):!ga;
  for(const key of dimensions){
   const input=form.elements.namedItem('filter_'+key);
   // URL alone is valid for either source. Never submit a hidden filter.
   const hide=scalar||(ga&&!['url','channel'].includes(key))||(gsc&&key==='channel');
   input.closest('label').hidden=hide;
   input.disabled=hide;
  }
  document.getElementById('dataset-metric-filter').hidden=!scalar;
 }
 form.addEventListener('input',event=>{
  if(['compare_baseline','compare_current'].includes(event.target.name))syncMode();
 });
 group.addEventListener('change',syncMode);syncMode();
 const current=form.elements.namedItem('compare_current');
 const hints=new Map([current,group].map(field=>[field,field.getAttribute('aria-describedby')]));
 function reject(field,reason){
  showMessage(reason,true);
  field.setAttribute('aria-invalid','true');
  field.setAttribute('aria-describedby',[(hints.get(field)||''),message.id].join(' ').trim());
  field.focus();
 }
 form.addEventListener('submit',event=>{
  event.preventDefault();if(busy)return;
  invalidate();selection=parameters();
  if(Number(selection.get('compare_baseline'))===Number(selection.get('compare_current'))){
   return reject(current,({ru:'Выберите два разных отчёта.',uk:'Виберіть два різні звіти.',ua:'Виберіть два різні звіти.'})[c.lang]||'Choose two different reports.');
  }
  // Manually typed IDs still require server-side resolution and access checks.
  const kinds=new Set([form.elements.namedItem('compare_baseline'),current].map(selectedFamily).filter(Boolean));
  if(kinds.size>1)return reject(current,t.pair_type);
  const [kind]=kinds;
  if(kind&&!group.value.split(',').every(key=>allowedGroups[kind].includes(key))){
   return reject(group,t.group_type);
  }
  load();
 });
 // Editing makes the previous output explicitly stale; it cannot retain an old export link.
 const invalidate=()=>{if(!busy){
 for(const [field,hint] of hints){
  field.removeAttribute('aria-invalid');
  if(hint===null)field.removeAttribute('aria-describedby');else field.setAttribute('aria-describedby',hint);
 }
 pdf.hidden=true;pdf.removeAttribute('href');nav.replaceChildren();clearResult();showMessage('');}};form.addEventListener('input',invalidate);form.addEventListener('change',invalidate);
})();
