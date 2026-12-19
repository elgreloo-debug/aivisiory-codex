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
 async function load(page=1){
  if(busy)return;busy=true;const origin=document.activeElement;
  const mayMoveFocus=()=>document.activeElement===origin||document.activeElement===document.body;
  showMessage(t.loading);root.setAttribute('aria-busy','true');pdf.hidden=true;pdf.removeAttribute("href");root.replaceChildren();nav.replaceChildren();
  const controls=[...form.querySelectorAll('input,select,button')];controls.forEach(n=>n.disabled=true);
  try{
   const p=new URLSearchParams(selection);p.set('comparison_page',String(page));
   const response=await fetch('/aivisiory/api/local-reports?'+p,{credentials:'same-origin'});if(!response.ok)throw Error('REQUEST');const data=await response.json(),r=data.comparison,d=data.display,mt=c.metric_text||{};const metric=name=>{const split=name.lastIndexOf(' :: ');return split<0?name:name.slice(0,split+4)+(mt[name.slice(split+4)]||name.slice(split+4));};const unit=value=>{const parts=String(value).split(' ');return (mt[parts[0]]||parts[0])+parts.slice(1).map(p=>' '+p).join('');};
   root.replaceChildren();add(root,'h4',(r.comparison_kind==='SCALAR_METRICS'?t.scalar_title:t.title)+' · '+r.baseline.id+' → '+r.current.id);add(root,'p',t.states[d.status]||d.status);
   if(d.reason)add(root,'p',d.reason);
   for(const row of d.changes||[])add(root,'p',metric(row.metric)+': '+String(row.before)+' → '+String(row.after)+' '+unit(row.unit)+(row.currency?' '+row.currency:''));
   for(const row of d.not_measured||[])add(root,'p',metric(row.metric)+': '+row.reason);
   for(const limit of d.limitations||[])add(root,'p',limit);
   add(nav,'span',t.page+' '+r.page+(r.total_pages?' / '+r.total_pages:'')+' · '+(r.comparison_kind==='SCALAR_METRICS'?t.scalar_items:t.groups)+': '+r.total_groups);
   for(const [label,target] of [[t.previous,r.page-1],[t.next,r.page+1]])if(target>=1&&target<=r.total_pages){const b=add(nav,'button',label);b.type='button';b.addEventListener('click',()=>load(target));}
   p.set('format','pdf');pdf.href='/aivisiory/api/local-reports?'+p;pdf.hidden=false;showMessage(r.total_groups?'':d.reason||t.empty);if(mayMoveFocus())root.focus();
  }catch(_){
   root.replaceChildren();showMessage(t.error,true);
   if(mayMoveFocus()){message.tabIndex=-1;message.focus();}
  }
  finally{controls.forEach(n=>n.disabled=false);root.removeAttribute('aria-busy');busy=false;}
 }
 const list=document.getElementById('service-report-list');
 function selectReports(){if(!list)return;for(const row of list.querySelectorAll('[data-row]')){const service=row.dataset.service;if(row.dataset.comparisonBound||!['gsc','gsc_queries','ga4','post_fix_impact','growth_opportunities','decline_detection'].includes(service))continue;row.dataset.comparisonBound='true';for(const side of ['baseline','current']){const button=add(row,'button',t[side]);button.type='button';button.setAttribute('aria-label',t[side]+' '+row.dataset.row);button.addEventListener('click',()=>{if(busy)return;const field=form.elements.namedItem('compare_'+side);field.value=row.dataset.row;if(['post_fix_impact','growth_opportunities','decline_detection'].includes(service)){form.elements.namedItem('group_by').value='__metrics';syncMode();}else if(form.elements.namedItem('group_by').value==='__metrics'){form.elements.namedItem('group_by').value=service==='ga4'?'channel':'query';syncMode();}field.dispatchEvent(new Event('input',{bubbles:true}));field.focus();});}}}
 selectReports();if(list)new MutationObserver(selectReports).observe(list,{childList:true,subtree:true});
 function syncMode(){const scalar=form.elements.namedItem('group_by').value==='__metrics';for(const key of ['query','url','device','country','channel'])form.elements.namedItem('filter_'+key).closest('label').hidden=scalar;document.getElementById('dataset-metric-filter').hidden=!scalar;}form.elements.namedItem('group_by').addEventListener('change',syncMode);syncMode();
 const current=form.elements.namedItem('compare_current'),hint=current.getAttribute('aria-describedby');
 form.addEventListener('submit',event=>{
  event.preventDefault();if(busy)return;
  invalidate();selection=parameters();
  if(Number(selection.get('compare_baseline'))===Number(selection.get('compare_current'))){
   showMessage(({ru:'Выберите два разных отчёта.',uk:'Виберіть два різні звіти.'})[c.lang]||'Choose two different reports.',true);
   current.setAttribute('aria-invalid','true');
   current.setAttribute('aria-describedby',[(hint||''),message.id].join(' ').trim());current.focus();return;
  }
  load();
 });
 // Editing makes the previous output explicitly stale; it cannot retain an old export link.
 const invalidate=()=>{if(!busy){current.removeAttribute('aria-invalid');
 if(hint===null)current.removeAttribute('aria-describedby');else current.setAttribute('aria-describedby',hint);
 pdf.hidden=true;pdf.removeAttribute('href');nav.replaceChildren();root.replaceChildren();showMessage('');}};form.addEventListener('input',invalidate);form.addEventListener('change',invalidate);
})();
