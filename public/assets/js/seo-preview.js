(() => { 'use strict'; const cfgEl=document.getElementById('seo-config');if(!cfgEl)return;const cfg=JSON.parse(cfgEl.textContent);const result=document.getElementById('result');if(!result)return;const el=(tag,cls,text)=>{const node=document.createElement(tag);if(cls)node.className=cls;if(text!==undefined)node.textContent=String(text);return node;};const localCheck=window.AIVisioryCheckText.localCheck;
const locale=document.documentElement.lang;
const text=(ru,uk,en)=>locale==='ru'?ru:locale==='uk'?uk:en;
const requested=text('Время запроса','Час запиту','Requested at');
const address=id=>document.getElementById('url-'+id)?.textContent.trim()||'';
const utc=value=>{
  if(!value)return '—';
  const input=String(value);
  // Database DATETIMEs represent UTC, independent of the browser's local time zone.
  const date=new Date(/^\d{4}-\d\d-\d\d[ T]\d\d:\d\d:\d\d(?:\.\d+)?$/.test(input)?
    input.replace(' ','T')+'Z':input);
  return Number.isFinite(date.getTime())?date.toISOString().slice(0,19).replace('T',' ')+' UTC':'—';
};
const render=data=>{
  const report=data.report;
  result.replaceChildren(el('h2','',cfg.copy.result),el('p','muted url result-url',report.url),
    el('p','',cfg.copy.checked+utc(data.checked_at||report.checked_at)+cfg.copy.passed+report.passed+cfg.copy.issues+report.issues));
  const ul=el('ul','result-list');for(const original of report.checks||[]){const c=localCheck(original,report);const li=el('li');li.append(el('strong',c.status==='PASS'?'pass':'issue',(c.status==='PASS'?'✓ ':'! ')+c.id),el('p','fact',c.evidence));if(c.recommendation)li.append(el('p','',c.recommendation));ul.append(li);}if(report.score_status==='CALCULATED'&&Number.isInteger(report.score)){result.append(el('h3','','AIVisiory HTML Score: '+report.score+' / 100'),el('p','muted',cfg.copy.scoreScope));const breakdown=el('ul','result-list');for(const item of report.criteria||[]){breakdown.append(el('li','',item.id+': '+item.earned+' / '+item.weight+cfg.copy.points));}result.append(breakdown);}else{result.append(el('p','muted',cfg.copy.scoreError));}const summary=report.actionable_summary;if(summary&&Array.isArray(summary.findings)){const heading=el('h3','',cfg.copy.advice);result.append(heading);const stats=summary.priorities||{};result.append(el('p','muted',cfg.copy.critical+(stats.critical||0)+cfg.copy.high+(stats.high||0)+cfg.copy.medium+(stats.medium||0)));const findings=summary.findings.map(item=>localCheck(item,report));
const next=summary.next_action===summary.findings[0]?.recommendation?findings[0]?.recommendation:summary.next_action;
if(next)result.append(el('p','next-action',cfg.copy.next+next));const actions=el('ol','result-list');for(const item of findings){const li=el('li');li.append(el('strong','issue',String(item.priority||'')+' · '+String(item.id||'')),el('p','fact',String(item.evidence||'')),el('p','',String(item.recommendation||'')));actions.append(li);}result.append(actions);}const canonical=report.canonical_factor_report;if(canonical&&canonical.factors){const factors=Object.values(canonical.factors);const counts=canonical.counts||{};const measured=factors.filter(f=>f&&['OBSERVED','NEEDS_REVIEW'].includes(f.status));const section=el('details','factor-evidence');section.append(el('summary','',cfg.copy.evidence+measured.length+cfg.copy.of+(canonical.canonical_total||349)+cfg.copy.observed));section.append(el('p','muted',cfg.copy.limits+(counts.NOT_MEASURED||0)+cfg.copy.unconfirmed));const list=el('ul','result-list');for(const factor of measured){const li=el('li');li.append(el('strong',factor.status==='NEEDS_REVIEW'?'issue':'',String(factor.factor_id||'')+' · '+String(factor.name||factor.factor_id||'')));li.append(el('p','muted',cfg.copy.status+String(factor.status||'')+cfg.copy.source+String(factor.source||cfg.copy.unknown)));const evidence=el('pre','fact',JSON.stringify(factor.evidence||{},null,2));li.append(evidence);if(factor.limitation)li.append(el('p','muted',cfg.copy.limit+String(factor.limitation)));if(factor.recommendation&&factor.recommendation.text)li.append(el('p','',String(factor.recommendation.text)));list.append(li);}section.append(list);result.append(section);}const signals=report.html_signals;if(signals){result.append(el('h3','',cfg.copy.signals));const details=el('ul','result-list');const links=signals.links||{};details.append(el('li','',cfg.copy.internal+(links.internal||0)+cfg.copy.external+(links.external||0)+cfg.copy.fragments+(links.fragment||0)));const schema=signals.structured_data||{};details.append(el('li','',cfg.copy.validJson+(schema.valid_json||0)+cfg.copy.invalidJson+(schema.invalid_json||0)));const images=signals.images||{};details.append(el('li','',cfg.copy.images+(images.total||0)+cfg.copy.missingAlt+(images.missing_alt_attribute||0)));details.append(el('li','',cfg.copy.indexing));result.append(details);}result.append(ul,el('p','muted',cfg.copy.saved));};
// Only the last selected action owns #result. Its controller is used for GETs only.
let active;
const posting=new Set();
function retire(){
  active?.controller.abort();
  active=null;
  result.removeAttribute('aria-busy');
  delete result.dataset.urlId;
}
function display(action,title,message='',kind='muted'){
  result.replaceChildren(el('h2','',title));
  if(action.url)result.append(el('p','muted url result-url',action.url));
  if(message)result.append(el('p','muted',requested+' · '+action.timestamp),el('p',kind,message));
}
function start(id,title,loading,url=address(id)){
  retire();
  active={id,url,controller:new AbortController(),timestamp:utc(new Date().toISOString())};
  result.dataset.urlId=id;
  result.setAttribute('aria-busy','true');
  display(active,title,loading);
  return active;
}
function finish(action){
  if(action===active)result.removeAttribute('aria-busy');
}
async function read(action,endpoint,params,code){
  const query=new URLSearchParams({project_id:String(cfg.project_id),...params});
  const response=await fetch(endpoint+'?'+query,{
    credentials:'same-origin',cache:'no-store',redirect:'error',signal:action.controller.signal
  });
  if(!response.ok)throw Error(code);
  const data=await response.json();
  // Cancellation may race with an already-buffered response or JSON decoding.
  if(action!==active)throw Error('SUPERSEDED');
  return data;
}
async function showReport(action,checkId){
  const saved=await read(action,cfg.history_endpoint,{url_id:action.id,check_id:checkId},'REPORT_LOAD_FAILED');
  if(action!==active)return;
  if(!saved.report?.url||String(saved.id)!==String(checkId)||
     (action.url&&action.url!==saved.report.url))throw Error('REPORT_LOAD_FAILED');
  render(saved);
  const link=el('a','',text('Управление рекомендациями','Керування рекомендаціями','Manage recommendations'));
  const q=new URLSearchParams({project_id:cfg.project_id,url_id:action.id,check_id:checkId,lang:locale});
  const back=document.querySelector('main nav a');
  if(back)for(const [key,value] of new URL(back.href).searchParams){
    if(key.startsWith('report_')||key.startsWith('service_'))q.set(key,value);
  }
  link.href='/aivisiory/seo-action-workspace?'+q;
  link.id='manage-actions';
  result.prepend(link);
}
async function openSaved(urlId,checkId,url){
  const action=start(urlId,cfg.copy.result,cfg.copy.loading,url);
  result.focus();
  try{
    await showReport(action,checkId);
  }catch{
    if(active===action)display(action,cfg.copy.result,cfg.copy.reportError,'issue');
  }finally{finish(action);}
}
const params=new URLSearchParams(location.search);
if(params.has('check_id')||params.has('url_id')){
  const ids=['project_id','url_id','check_id'];
  if(ids.every(key=>params.getAll(key).length===1&&/^[1-9][0-9]*$/.test(params.get(key)))&&
     params.get('project_id')===String(cfg.project_id)){
    openSaved(params.get('url_id'),params.get('check_id'));
  }else result.replaceChildren(el('p','issue',cfg.copy.reportError));
}
async function history(action){
  const data=await read(action,cfg.history_endpoint,{url_id:action.id},'HISTORY_UNAVAILABLE');
  if(active!==action)return;
  if(!Array.isArray(data.history))throw Error('HISTORY_UNAVAILABLE');
  display(action,cfg.copy.historyTitle,data.history.length?'':cfg.copy.empty);
  const list=el('ul','result-list');
  for(const row of data.history){
    const li=el('li');
    const open=el('button','history-open',utc(row.checked_at)+' · HTTP '+row.http_status+
      cfg.copy.passed+row.passed+cfg.copy.issues+row.issues);
    open.type='button';
    open.addEventListener('click',()=>{
      if(active===action)openSaved(action.id,row.id,action.url);
    });
    li.append(open);
    list.append(li);
  }
  result.append(list);
}
async function compare(action){
  const data=await read(action,cfg.diff_endpoint,{url_id:action.id},'COMPARISON_UNAVAILABLE');
  if(active!==action)return;
  if(data.status==='INSUFFICIENT_HISTORY'){
    display(action,cfg.copy.comparison,cfg.copy.needTwo);
    return;
  }
  display(action,cfg.copy.comparison);
  result.append(el('p','muted',cfg.copy.before+utc(data.older.checked_at)+cfg.copy.afterInline+utc(data.newer.checked_at)));
  const labels={fixed:cfg.copy.fixed,new_issues:cfg.copy.newIssues,remaining:cfg.copy.remaining,
    still_passed:cfg.copy.passing,added_checks:cfg.copy.added,removed_checks:cfg.copy.removed};
  for(const [key,label] of Object.entries(labels)){
    const entries=data.comparison[key]||[];
    result.append(el('h3','',label+' ('+entries.length+')'));
    if(!entries.length)continue;
    const list=el('ul','result-list');
    for(const entry of entries){
      const li=el('li');
      li.append(el('strong','',entry.id));
      if(entry.before)li.append(el('p','fact',cfg.copy.before+entry.before.evidence));
      if(entry.after)li.append(el('p','fact',cfg.copy.after+entry.after.evidence));
      if(!entry.before&&!entry.after)li.append(el('p','fact',entry.evidence));
      list.append(li);
    }
    result.append(list);
  }
  result.append(el('p','muted',cfg.copy.diffScope));
}
function pause(signal){
  return new Promise(resolve=>{
    const done=()=>{clearTimeout(timer);signal.removeEventListener('abort',done);resolve();};
    const timer=setTimeout(done,2000);
    signal.addEventListener('abort',done,{once:true});
  });
}
async function enqueue(action){
  const form=new URLSearchParams({csrf:cfg.csrf,project_id:String(cfg.project_id),url_id:action.id});
  // A new selection can stop status polling, never the enqueue itself.
  const response=await fetch(cfg.endpoint,{method:'POST',body:form,credentials:'same-origin',
    headers:{'Content-Type':'application/x-www-form-urlencoded'}});
  const data=await response.json();
  if(active!==action)return;
  if(!response.ok)throw Error(data.error||'CHECK_UNAVAILABLE');
  if(!data.job_id)throw Error('NO_JOB');
  for(let attempt=0;attempt<25;attempt++){
    await pause(action.controller.signal);
    if(active!==action)return;
    const state=await read(action,cfg.job_endpoint,{job_id:data.job_id},'JOB_STATUS_UNAVAILABLE');
    if(active!==action)return;
    const job=state.job;
    if(!job||String(job.id)!==String(data.job_id))throw Error('JOB_STATUS_UNAVAILABLE');
    if(job.status==='completed'){
      await showReport(action,job.check_id);
      return;
    }
    if(job.status==='failed')throw Error('JOB_FAILED');
    const label=job.status==='running'?text('Выполняется','Виконується','Running'):
      text('В очереди','У черзі','Queued');
    display(action,cfg.copy.queuedTitle,cfg.copy.state+label+cfg.copy.attempt+(job.attempts||0));
    finish(action);
  }
  result.append(el('p','muted',cfg.copy.running));
}
document.addEventListener('click',async event=>{
  const button=event.target.closest('button.history,button.diff,button.url-check');
  if(!button||button.disabled)return;
  const id=button.dataset.urlId;
  const write=button.matches('.url-check'),diff=button.matches('.diff');
  if(write&&posting.has(id))return;
  const title=write?cfg.copy.result:diff?cfg.copy.comparison:cfg.copy.historyTitle;
  const action=start(id,title,write?cfg.copy.fetching:cfg.copy.loading);
  button.disabled=true;
  if(write)posting.add(id);
  try{
    if(write)await enqueue(action);
    else if(diff)await compare(action);
    else await history(action);
  }catch(error){
    if(action!==active)return;
    if(write){
      const code=/^[A-Z_]{1,64}$/.test(error.message)?error.message:'CHECK_UNAVAILABLE';
      display(action,cfg.copy.checkError,cfg.copy.requestError+code,'issue');
    }else display(action,title,diff?cfg.copy.diffError:cfg.copy.historyError,'issue');
  }finally{
    finish(action);
    button.disabled=false;
    if(write){
      posting.delete(id);
      const current=document.getElementById('url-'+id)?.closest('tr').querySelector('button.url-check');
      if(current)current.disabled=false;
    }
  }
});
document.addEventListener('aiv-grid-updated',event=>{
  if(event.detail.prefix!=='urls_')return;
  for(const button of document.querySelectorAll('button.url-check'))button.disabled=posting.has(button.dataset.urlId);
  if(active&&!event.detail.append&&!address(active.id)){
    retire();
    result.replaceChildren(el('h2','',cfg.copy.result),el('p','muted',cfg.copy.prompt));
  }
});
})();
;(()=>{'use strict';const config=document.getElementById('seo-config');if(!config)return;const cfg=JSON.parse(config.textContent);const summary=document.getElementById('queue-summary'),output=document.getElementById('batch-result'),start=document.getElementById('batch-start'),refresh=document.getElementById('queue-refresh'),all=document.getElementById('select-visible');let boxes=[...document.querySelectorAll('input.batch-url')];if(!summary||!output||!start||!refresh||!all)return;const make=(tag,content)=>{const n=document.createElement(tag);n.textContent=String(content);return n;};
let limit=Math.min(10,boxes.length);
function syncSelection(){
 const count=boxes.filter(box=>box.checked).length;
 all.checked=count===limit && count>0;
 all.indeterminate=count>0 && count<limit;
}
all.addEventListener('change',()=>{
 const select=all.checked;
 let remaining=limit;
 for(const box of boxes)if(box.checked && select)remaining--;
 for(const box of boxes){
  if(!select)box.checked=false;
  else if(!box.checked && remaining>0){box.checked=true;remaining--;}
 }
 output.replaceChildren();
 syncSelection();
});
document.addEventListener('aiv-grid-updated',event=>{
 if(event.detail.prefix!=='urls_')return;
 boxes=[...document.querySelectorAll('input.batch-url')];
 limit=Math.min(10,boxes.length);
 syncSelection();
});
document.addEventListener('change',event=>{
 const box=event.target;
 if(!boxes.includes(box))return;
 if(box.checked && boxes.filter(b=>b.checked).length>limit){
  box.checked=false;
  output.replaceChildren(make('p',cfg.copy.selection));
 }else output.replaceChildren();
 syncSelection();
});
syncSelection();
const load=async()=>{try{const q=new URLSearchParams({project_id:String(cfg.project_id)}),r=await fetch(cfg.summary_endpoint+'?'+q,{credentials:'same-origin',cache:'no-store'}),d=await r.json();if(!r.ok||!d.summary)throw Error('UNAVAILABLE');const x=d.summary;summary.replaceChildren(make('p',cfg.copy.queued+(Number(x.queued)||0)+cfg.copy.active+(Number(x.running)||0)+cfg.copy.completed+(Number(x.completed)||0)+cfg.copy.failed+(Number(x.failed)||0)));}catch(e){summary.replaceChildren(make('p',cfg.copy.statsError));}};refresh.addEventListener('click',load);start.addEventListener('click',async()=>{const ids=boxes.filter(b=>b.checked).map(b=>Number(b.value));if(!ids.length||ids.length>10){output.replaceChildren(make('p',cfg.copy.selection));return;}start.disabled=true;output.replaceChildren(make('p',cfg.copy.submitting));try{const form=new URLSearchParams({project_id:String(cfg.project_id),csrf:cfg.csrf,url_ids:JSON.stringify(ids)}),r=await fetch(cfg.batch_endpoint,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:form}),d=await r.json();if(!r.ok&&r.status!==207)throw Error(d.error||'UNAVAILABLE');const ul=make('ul',''),labels={queued:cfg.copy.accepted,rate_limited:cfg.copy.quota,forbidden:cfg.copy.denied,unavailable:cfg.copy.missing};for(const x of d.results||[])ul.append(make('li','URL #'+x.url_id+': '+(labels[x.status]||x.status)+(x.job_id?cfg.copy.job+x.job_id:'')));output.replaceChildren(make('h3',cfg.copy.submission),ul);await load();}catch(e){output.replaceChildren(make('p',cfg.copy.submitError));}finally{start.disabled=false;}});load();})();
