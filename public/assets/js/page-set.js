'use strict';
(()=>{
 const cfg=document.getElementById('workspace-config');if(!cfg)return;const c=JSON.parse(cfg.textContent);if(!c.project)return;
 const t=c.set_text,g=c.set_graph_text||{},by=id=>document.getElementById(id),inputs=by('page-set-inputs'),form=by('page-set-form'),message=by('set-message'),run=by('set-run'),list=by('set-report-list'),nav=by('set-pages');let busy=false,historyBusy=false;
 const retry=globalThis.AIVPendingRequests?.forWorkspace(c,'page_set');
 const filter=by('set-filter');
 const historyMessage=document.createElement('p');
 historyMessage.id='set-history-message';historyMessage.setAttribute('role','status');filter.after(historyMessage);
 let requestedFilters=new URLSearchParams(new FormData(filter)),appliedFilters=requestedFilters,queuedFilter=false;
 const add=(p,tag,text,cls='')=>{const n=document.createElement(tag);n.textContent=String(text);if(cls)n.className=cls;p.append(n);return n;};
 const link=id=>'/aivisiory/analysis-workspace?'+new URLSearchParams({project_id:c.project,lang:c.lang,set_report_id:id});
 const show=(text,error=false)=>{
  message.setAttribute('role',error?'alert':'status');
  message.setAttribute('aria-live',error?'assertive':'polite');
  message.textContent=text;
  const active=document.activeElement;
  if(error&&(active===document.body||form.closest('#page-set-panel')?.contains(active))){
   message.tabIndex=-1;message.focus();
  }
 };
 const api='/aivisiory/api/local-reports';
 // A pending read must never replace a newer file, edit or submitted draft.
 const picker=by('set-csv-file');
 let revision=0;
 inputs.addEventListener('input',()=>{revision++;});
 const addPageInput=(id,url,html='')=>{if(!Number.isSafeInteger(id)||id<1||inputs.children.length>=20||[...inputs.children].some(n=>Number(n.dataset.urlId)===id))throw Error('INVALID_SET_ROW');const row=add(inputs,'fieldset','');row.dataset.urlId=String(id);add(row,'legend',url);const label=add(row,'label',t.html),area=add(label,'textarea','');area.rows=6;area.required=true;area.maxLength=1048576;area.spellcheck=false;area.value=html;
  const remove=add(row,'button',t.remove,'secondary');remove.type='button';remove.addEventListener('click',()=>{if(!busy){revision++;row.remove();run.disabled=inputs.children.length<2;}});run.disabled=inputs.children.length<2;
 };
 by('set-add-page').addEventListener('click',()=>{const id=Number(by('selected-url-id').value),url=by('selected-url').textContent;if(busy||!id||inputs.children.length>=20||[...inputs.children].some(n=>Number(n.dataset.urlId)===id)){show(t.select,true);return;}try{revision++;addPageInput(id,url);}catch(_){show(t.select,true);}});
 picker.addEventListener('change',async()=>{
  const file=picker.files[0];
  if(!file||busy)return;
  const current=++revision;
  picker.value='';
  try{
   if(file.size>1048576)throw Error('CSV_LIMIT');
   const text=await file.text();
   if(current!==revision)return;
   let pages=[];if(/\.json$/i.test(file.name)){let data;try{data=JSON.parse(text);}catch(_){throw Error('JSON_FORMAT');}if(!data||Array.isArray(data)||typeof data!=='object'||!Array.isArray(data.pages)||Object.keys(data).some(k=>k!=='pages'))throw Error('JSON_FORMAT');pages=data.pages.map(row=>{if(!row||Array.isArray(row)||typeof row!=='object'||Object.keys(row).some(k=>!['url_id','html'].includes(k))||!Number.isSafeInteger(row.url_id)||typeof row.html!=='string'||!row.html.trim())throw Error('JSON_FORMAT');return {id:row.url_id,html:row.html};});}else{const source=text.replace(/^\uFEFF/,'');let records=[],row=[],cell='',quoted=false,closed=false;for(let i=0;i<source.length;i++){const ch=source[i];if(quoted){if(ch==='"'&&source[i+1]==='"'){cell+='"';i++;}else if(ch==='"'){quoted=false;closed=true;}else cell+=ch;continue;}if(closed&&![' ',',','\n','\r'].includes(ch))throw Error('CSV_QUOTE');if(ch==='"'){if(cell!==''||closed)throw Error('CSV_QUOTE');quoted=true;continue;}if(ch===','){row.push(cell);cell='';closed=false;continue;}if(ch==='\n'||ch==='\r'){if(ch==='\r'&&source[i+1]==='\n')i++;row.push(cell);if(row.some(v=>v!==''))records.push(row);row=[];cell='';closed=false;continue;}cell+=ch;}if(quoted)throw Error('CSV_QUOTE');row.push(cell);if(row.some(v=>v!==''))records.push(row);if(records.length<3||records.length>21)throw Error('CSV_ROWS');const headers=records.shift().map(v=>v.trim().toLowerCase());if(headers.length!==2||headers[0]!=='url_id'||headers[1]!=='html'||new Set(headers).size!==2)throw Error('CSV_HEADER');pages=records.map(values=>{if(values.length!==2)throw Error('CSV_COLUMNS');const idText=values[0].trim(),html=values[1];if(!/^[1-9]\d{0,9}$/.test(idText)||!html.trim())throw Error('CSV_ROW');return {id:Number(idText),html};});}if(pages.length<2||pages.length>20)throw Error('CSV_ROWS');const ids=new Set();let bytes=0;for(const page of pages){if(!Number.isSafeInteger(page.id)||page.id<1||ids.has(page.id))throw Error('CSV_ROW');ids.add(page.id);bytes+=new TextEncoder().encode(page.html).length;if(bytes>1048576)throw Error('CSV_LIMIT');}inputs.replaceChildren();for(const page of pages)addPageInput(page.id,'URL ID '+page.id,page.html);show(t.csv_hint);}catch(_){
   if(current===revision)show(t.csv_error,true);
  }
 });
 by('set-csv-template').addEventListener('click',()=>{const blob=new Blob(['\uFEFFurl_id,html\r\n'],{type:'text/csv;charset=utf-8'}),href=URL.createObjectURL(blob),link=document.createElement('a');link.href=href;link.download='page_set_template.csv';document.body.append(link);link.click();link.remove();setTimeout(()=>URL.revokeObjectURL(href),1000);});
 function render(saved){const root=by('page-set-content'),r=saved.result;root.replaceChildren();add(root,'h3',t.title+' #'+saved.id);add(root,'p',t.source+' · '+r.source+' · '+r.version+' · '+saved.created_at);add(root,'p',t.limit,'notice');const counts=add(root,'div','','counts');for(const [key,label] of [['pages','pages'],['duplicate_groups','groups'],['issues','issues']])add(counts,'span',t[label]+': '+r.summary[key]);
  const graph=r.internal_link_graph;if(graph&&Array.isArray(graph.pages)){const section=add(root,'section','','service-evidence');add(section,'h4',g.graph||'Link graph in the selected sample');add(section,'p',g.scope||graph.scope||'');for(const [key,label] of [['unique_edges_within_sample','edges'],['pages_without_sample_inlinks','no_incoming'],['internal_targets_outside_sample','outside'],['query_targets_not_compared','queries'],['empty_anchor_instances','empty']])add(section,'p',(g[label]||key)+': '+graph[key]);const links=new Map(graph.pages.map(page=>[page.url_id,page.url]));for(const page of graph.pages){add(section,'p',page.url+' · '+(g.in||'Inlinks')+': '+page.in_sample_inlinks+' · '+(g.out||'Outlinks')+': '+page.in_sample_outlinks+' · '+(g.outside||'Outside sample')+': '+page.out_of_sample_internal_targets+(page.no_sample_inlink?' · '+(g.not_orphan||'No sample inlinks only'):''));const targets=(page.sample_target_url_ids||[]).map(id=>links.get(id)||('#'+id));if(targets.length)add(section,'small',(g.targets||'Targets in sample')+': '+targets.join(' · '));}}
  for(const page of r.pages){const details=add(root,'details','','set-document');add(details,'summary',page.url);add(details,'p',page.content_scope+' · '+page.content_method+' · '+page.content_chars);
   for(const check of page.checks){const item=add(details,'details','');add(item,'summary',c.diagnostic_rules[check.code].title+' · '+(c.diagnostic_labels[check.status]||check.status));add(item,'pre',JSON.stringify(check.evidence,null,2));}
   for(const rec of r.recommendations.filter(rec=>rec.url===page.url)){const rule=c.diagnostic_rules[rec.evidence.rule],article=add(details,'article','','recommendation');add(article,'h4',rec.priority+' · '+rule.title);add(article,'p',rule.fix);const steps=add(article,'ol','');for(const step of rule.steps)add(steps,'li',step);if(rec.suggested_code_or_content!==null)add(article,'pre',rec.suggested_code_or_content);}
  }
  const comparison=add(root,'details','');add(comparison,'summary',t.comparison);add(comparison,'p',c.diagnostic_labels[r.comparison.status]||r.comparison.status);for(const key of ['new_issues','resolved_issues','persistent_issues','newly_measured','not_measured_now'])if(r.comparison[key]){add(comparison,'p',c.diagnostic_labels[key]+': '+r.comparison[key].length);for(const item of r.comparison[key])add(comparison,'p',item.url+' · '+c.diagnostic_rules[item.code].title);}const gc=r.comparison.internal_link_graph;if(gc){add(comparison,'h4',(g.graph_comparison||'Sample graph changes')+' · '+gc.status);for(const row of gc.changes||[])for(const change of row.changes||[])add(comparison,'p',row.url+' · '+(g.changed||'Changed')+': '+change.metric+' '+JSON.stringify(change.before)+' → '+JSON.stringify(change.after));for(const row of gc.not_measured||[])add(comparison,'p',(g.not_measured||'Not measured')+': '+(row.url||row.url_id||'')+' · '+row.reason);}const pdf=add(root,'a',t.pdf,'button secondary');pdf.href=api+'?'+new URLSearchParams({project_id:c.project,report_kind:'page_set',report_id:saved.id,format:'pdf',lang:c.lang});
 }
 async function history(page=1,append=false,filters=appliedFilters){if(historyBusy)return;historyBusy=true;list.setAttribute('aria-busy','true');try{const params=new URLSearchParams(filters);params.set('project_id',c.project);params.set('report_kind','page_set');params.set('page',page);const response=await fetch(api+'?'+params,{credentials:'same-origin',signal:globalThis.AbortSignal?.timeout?.(15000)});if(!response.ok)throw Error('FAILED');const data=await response.json();if(queuedFilter)return;if(!Array.isArray(data.items))throw Error('INVALID_HISTORY');appliedFilters=filters;historyMessage.textContent='';if(!append)list.replaceChildren();for(const n of list.querySelectorAll('.empty'))n.remove();const seen=new Set([...list.querySelectorAll('[data-row]')].map(n=>n.dataset.row));
   for(const row of data.items){if(seen.has(String(row.id)))continue;const item=add(list,'li','');item.dataset.row=String(row.id);add(item,'strong','#'+row.id);add(item,'small',row.created_at+' · '+t.issues+': '+row.issues);add(item,'a',t.open).href=link(row.id);}if(!list.children.length)add(list,'li',t.empty,'empty');nav.replaceChildren();add(nav,'span',c.text.total+': '+data.total);
   for(const p of [...new Set([1,data.page-1,data.page,data.page+1,data.pages].filter(p=>p>0&&p<=data.pages))].sort((a,b)=>a-b)){const b=add(nav,'button',p,'secondary');b.type='button';b.dataset.page=String(p);if(p===data.page)b.setAttribute('aria-current','page');}
   if(data.page<data.pages){const b=add(nav,'button',t.more,'secondary');b.type='button';b.dataset.page=String(data.page+1);b.dataset.append='1';}
  }catch(_){if(!queuedFilter){historyMessage.setAttribute('role','alert');historyMessage.textContent=t.error;}}finally{historyBusy=false;list.removeAttribute('aria-busy');if(queuedFilter){queuedFilter=false;history(1,false,requestedFilters);}}}
 form.addEventListener('submit',async event=>{event.preventDefault();if(busy)return;revision++;const pages=[...inputs.children].map(row=>({url_id:Number(row.dataset.urlId),html:row.querySelector('textarea').value})).sort((a,b)=>a.url_id-b.url_id);if(pages.length<2||pages.some(p=>!p.html.trim())){show(t.empty,true);return;}
  const payload={project_id:c.project,report_kind:'page_set',pages,lang:c.lang};
  if(new Blob([JSON.stringify({...payload,csrf:c.csrf,request_key:'0'.repeat(32)})]).size>1100000){show(t.error,true);return;}
  let deadline;
  busy=true;picker.disabled=true;run.disabled=true;run.setAttribute('aria-busy','true');
  try{
   const key=await retry.keyFor(JSON.stringify(payload));
   deadline=globalThis.AIVPendingRequests.deadline();
   const response=await fetch(api,{method:'POST',signal:deadline.signal,redirect:'error',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({...payload,csrf:c.csrf,request_key:key})});
   if(!response.ok){
    const pending=globalThis.AIVPendingRequests;
    const code=await pending.refusal(response,retry,key,'set-message');
    show(pending.refusalText(c,code)||t.retry,true);
    return;
   }
   const data=await response.json();
   if(!globalThis.AIVPendingRequests.confirmed(response.status,data))throw Error('SAVE_FAILED');
   retry.complete(key);
   render(data.saved);const permalink=by('set-permalink');permalink.href=link(data.report_id);permalink.hidden=false;window.history.replaceState(null,'',permalink.href);show(t.saved);await history();}
  catch(_){show(deadline?.signal.aborted?globalThis.AIVPendingRequests.timeoutText(c.lang):t.retry,true);}finally{deadline?.clear();run.setAttribute('aria-busy','false');busy=false;picker.disabled=false;run.disabled=inputs.children.length<2;}
 });
 filter.addEventListener('submit',event=>{event.preventDefault();requestedFilters=new URLSearchParams(new FormData(filter));if(historyBusy)queuedFilter=true;else history(1,false,requestedFilters);});nav.addEventListener('click',event=>{const b=event.target.closest('button[data-page]');if(b)history(Number(b.dataset.page),!!b.dataset.append);});
})();
