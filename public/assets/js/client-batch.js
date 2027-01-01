'use strict';
((root)=>{
 const modes=Object.freeze(['page_seo','technical_seo','metadata','content','geo_readiness','mobile','schema','images','internal_links','broken_links','indexability','robots_sitemap']);
 // Optional enrichment from a single page export. Never infer zeros for omitted dates.
 function deriveGoogle(pack,url,guard){
  const supplied=pack.inputs,g=supplied.gsc,a=supplied.ga4,derived=[];
  const put=(id,data)=>{
   if(Object.hasOwn(supplied,id))return;
   supplied[id]=data;derived.push(id);
  };
  const date=value=>{
   guard(typeof value==='string'&&/^20\d\d-\d\d-\d\d$/.test(value));
   const ms=Date.parse(value);
   guard(Number.isFinite(ms)&&new Date(ms).toISOString().slice(0,10)===value);
   return ms/86400000;
  };
  const count=n=>Number.isSafeInteger(n)&&n>=0;
  const sum=(x,y)=>{guard(count(x)&&count(y)&&count(x+y));return x+y;};
  guard(g&&Array.isArray(g.rows)&&g.rows.length>0&&g.rows.length<=1000);
  const {start,end}=g,days=date(end)-date(start)+1;
  guard(days>0&&days<=365);
  const daily=new Map(),queries=new Set(),seen=new Set();
  const checkRow=r=>guard(r.url===url&&date(r.date)>=date(start)&&r.date<=end);
  for(const r of g.rows){
   checkRow(r);
   guard(typeof r.query==='string'&&r.query.trim()&&
    [r.device,r.country].every(s=>s===undefined||s==='all')&&
    count(r.clicks)&&count(r.impressions)&&r.clicks<=r.impressions&&
    (r.impressions?Number.isFinite(r.position)&&r.position>=1&&r.position<=1000:r.position==null));
   const key=r.date+'|'+r.query.trim().normalize('NFC').toLowerCase();
   guard(!seen.has(key));seen.add(key);queries.add(r.query.trim());
   const point=daily.get(r.date)||{clicks:0,impressions:0};
   for(const k of ['clicks','impressions'])point[k]=sum(point[k],r[k]);
   daily.set(r.date,point);
  }
  put('gsc_queries',g);
  const metrics=g.rows.filter(r=>r.impressions>0);
  if(metrics.length)for(const id of ['ctr_opportunities','ranking_opportunities'])
   put(id,{start,end,gsc_metrics:metrics});
  const dates=[...daily.keys()].sort();
  if(days===daily.size&&days>=2){
   const history=dates.map(date=>({date,value:daily.get(date).clicks}));
   put('decline_detection',{history});
   if(queries.size<=500)put('growth_opportunities',{history,keywords:[...queries]});
  }
  if(a){
   guard(a.start===start&&a.end===end&&Array.isArray(a.rows)&&a.rows.length<=1000);
   const organic=new Map();
   for(const r of a.rows){
    checkRow(r);
    if(r.channel!=='organic_search')continue;
    guard(!organic.has(r.date)&&count(r.sessions)&&count(r.conversions));
    organic.set(r.date,r);
   }
   if(daily.size===days&&organic.size===days){
    const totals=range=>{
     const total={gsc:{clicks:0,impressions:0},ga4:{sessions:0,conversions:0}};
     for(const d of range){
      for(const k of Object.keys(total.gsc))total.gsc[k]=sum(total.gsc[k],daily.get(d)[k]);
      for(const k of Object.keys(total.ga4))total.ga4[k]=sum(total.ga4[k],organic.get(d)[k]);
     }
     return total;
    };
    put('conversion_opportunities',{start,end,...totals(dates)});
    if(pack.fix_date!==undefined){
     date(pack.fix_date);
     const i=dates.indexOf(pack.fix_date);
     const width=Math.min(i,days-i-1);
     guard(width>0);
     put('post_fix_impact',{change_date:dates[i],baseline:totals(dates.slice(i-width,i)),...totals(dates.slice(i+1,i+1+width)),
      baseline_period:{start:dates[i-width],end:dates[i-1]},current_period:{start:dates[i+1],end:dates[i+width]}});
    }
   }
  }
  if(pack.fix_date!==undefined)guard(derived.includes('post_fix_impact'));
  return derived;
 }
 // Data bundles never select a project, URL, payment mode, network operation or recurring schedule.
 function plan(raw,input,catalog){
  const object=v=>v&&typeof v==='object'&&!Array.isArray(v);
  const guard=ok=>{if(!ok)throw Error('BUNDLE');};
  const bytes=v=>new TextEncoder().encode(v).length;
  guard(typeof raw==='string'&&bytes(raw)<=4194304);
  const pack=JSON.parse(raw);
  guard(object(pack)&&Object.keys(pack).every(k=>['project_id','url','inputs','derive_from_google','fix_date'].includes(k))&&
   pack.project_id===Number(input.project)&&pack.url===input.url&&object(pack.inputs));
  guard(pack.derive_from_google===undefined||pack.derive_from_google===true);
  guard(pack.fix_date===undefined||pack.derive_from_google);
  const derived=pack.derive_from_google?deriveGoogle(pack,input.url,guard):[];
  const supplied=pack.inputs;
  const allowed=Object.keys(catalog);
  guard(Object.keys(supplied).every(id=>allowed.includes(id)));
  const all=new Map(modes.map(id=>[id,{html:input.html}]));
  const pageData=['gsc','gsc_queries','ga4','backlinks'];
  for(const [id,data] of Object.entries(supplied)){
   guard(object(data)&&!['schedule','_groq_import','_input_origin','request_key','csrf','project_id','url_id'].some(k=>Object.hasOwn(data,k)));
   if(Object.hasOwn(data,'lighthouse'))guard(id==='pagespeed'&&data.kind==='lab'&&data.lighthouse?.url===input.url);
   if(Object.hasOwn(data,'url'))guard(data.url===input.url);
   if(Object.hasOwn(data,'html'))guard((modes.includes(id)||id==='fix_verification')&&data.html===input.html);
   if(!Object.keys(data).length&&id!=='history')continue;
   if(modes.includes(id)||id==='fix_verification'){
    guard(!('site_graph' in data||'url_inventory' in data));
    // Mobile accepts either field measurements or supplied HTML.
    all.set(id,id==='mobile'&&Object.hasOwn(data,'viewport_width')?data:{...data,html:input.html});
   }else if(pageData.includes(id)){
    if(id==='backlinks')guard(data.target_url===input.url&&data.rows?.every(r=>r.target_url===input.url));
    else if(data.rows)guard(data.rows.every(r=>r.url===input.url));
    all.set(id,{...data,factor_context:data.factor_context??{}});
   }else{
    if(['competitor_analysis','content_gaps'].includes(id))guard(data.pages?.[0]?.url===input.url);
    if(id==='rank_tracking')guard(data.rows?.some(row=>row.url===input.url));
    all.set(id,data);
   }
  }
  const rows=[];
  for(const [service,data] of all){
   guard(bytes(JSON.stringify(data))<=1048576);
   const page=Object.hasOwn(data,'lighthouse')||Object.hasOwn(data,'html')||Object.hasOwn(data,'factor_context')||['history','reports','seo_copilot'].includes(service);
   rows.push({service,data,page});
  }
  return {rows,derived,missing:allowed.filter(id=>!all.has(id))};
 }
 // Only keep page-level evidence. An empty index result cannot start a paid run.
 function backlinkBundle(raw,existing,scope,modified){
  const check=ok=>{if(!ok)throw Error('BACKLINKS');};
  const body=JSON.parse(raw),task=body?.tasks?.[0],result=task?.result?.[0];
  const target=scope.url,host=new URL(target).hostname.replace(/^www\./,'');
  check(Number.isSafeInteger(scope.project)&&scope.project>0&&Number.isSafeInteger(modified)&&
   modified>=Date.UTC(2000,0,1)&&modified<=Date.now()+300000);
  check(body.status_code===20000&&Array.isArray(body.tasks)&&body.tasks.length===1&&task?.status_code===20000&&
   JSON.stringify(task.path)==='["v3","backlinks","backlinks","live"]'&&task.data?.target===target&&
   (task.data.backlinks_status_type??'live')==='live'&&Array.isArray(task.result)&&task.result.length===1&&
   result?.target===target&&Number.isSafeInteger(result.total_count)&&result.total_count>=0);
  const items=result.items===null?[]:result.items;
  check(Array.isArray(items)&&items.length===result.items_count&&items.length<=1000&&
   result.total_count>=items.length&&(items.length>0||result.total_count===0));
  const pack=existing.trim()?JSON.parse(existing):{project_id:scope.project,url:target,inputs:{}};
  check(pack?.project_id===scope.project&&pack.url===target&&pack.inputs&&typeof pack.inputs==='object'&&
   !Array.isArray(pack.inputs)&&!Object.hasOwn(pack.inputs,'backlinks'));
  if(!items.length)return null;
  const rows=[],seen=new Set();
  for(const item of items){
   check(item.url_to===target&&item.is_lost===false&&typeof item.url_from==='string'&&
    item.url_from.length<=2048&&!/[?#]/.test(item.url_from));
   const from=new URL(item.url_from),domain=from.hostname.replace(/^www\./,'');
   check(['http:','https:'].includes(from.protocol)&&!from.username&&!from.password&&domain!==host&&
    !domain.endsWith('.'+host)&&!host.endsWith('.'+domain)&&!seen.has(from.href));
   seen.add(from.href);
   check(item.dofollow==null||typeof item.dofollow==='boolean');
   check(item.anchor==null||(typeof item.anchor==='string'&&item.anchor.length<=500));
   rows.push({source_url:from.href,target_url:target,anchor:item.anchor??null,nofollow:item.dofollow==null?null:!item.dofollow});
  }
  pack.inputs.backlinks={target_url:target,rows,observed_at:new Date(modified).toISOString().slice(0,19)+'Z',
   scope:'DataForSEO exact URL (file timestamp)',complete:false,sampled:true};
  const output=JSON.stringify(pack);
  check(new TextEncoder().encode(output).length<=4194304);
  return output;
 }
 // Import a compact per-page record. The server matches each destination against the supplied HTML.
 function linkResponseBundle(raw,existing,scope){
  const check=ok=>{if(!ok)throw Error('LINK_RESPONSES');};
  const record=JSON.parse(raw);
  check(scope.url&&Number.isSafeInteger(scope.project)&&scope.project>0&&record?.page_url===scope.url);
  const rows=record.link_responses;
  check(Array.isArray(rows)&&rows.length>0&&rows.length<=200);
  const seen=new Set();
  const responses=rows.map(row=>{
   const {url,status,observed_at}=row;
   check(typeof url==='string'&&url.length<=2048&&url.trim()===url);
   const target=new URL(url);
   check(['https:','http:'].includes(target.protocol)&&!target.username&&!target.password&&!url.includes('#'));
   check(!seen.has(target.href));seen.add(target.href);
   check(Number.isInteger(status)&&((status>=100&&status<=599)||status===999));
   check(typeof observed_at==='string'&&/^20\d\d-\d\d-\d\dT\d\d:\d\d:\d\dZ$/.test(observed_at)&&
    Number.isFinite(Date.parse(observed_at))&&new Date(observed_at).toISOString()===observed_at.replace('Z','.000Z')&&
    Date.parse(observed_at)<=Date.now()+300000);
   return {url,status,observed_at};
  });
  const pack=existing.trim()?JSON.parse(existing):{project_id:scope.project,url:scope.url,inputs:{}};
  check(pack?.project_id===scope.project&&pack.url===scope.url&&pack.inputs&&typeof pack.inputs==='object'&&
   !Array.isArray(pack.inputs)&&!Object.hasOwn(pack.inputs,'broken_links'));
  pack.inputs.broken_links={link_responses:responses};
  const output=JSON.stringify(pack);
  check(new TextEncoder().encode(output).length<=4194304);
  return output;
 }
 // Never retain Lighthouse screenshots, request logs, cookies or unrelated audits.
 function lighthouseBundle(raw,existing,scope,previewLab){
  const fail=()=>{throw Error('LIGHTHOUSE');};
  const input=JSON.parse(raw),report=input?.lighthouseResult??input;
  const score=report?.categories?.performance?.score,at=report?.fetchTime;
  if(!scope.url||!Number.isSafeInteger(scope.project)||scope.project<1||
    report?.requestedUrl!==scope.url||report.finalUrl!==scope.url||
    (report.finalDisplayedUrl!=null&&report.finalDisplayedUrl!==scope.url)||
    report.runtimeError||typeof report.lighthouseVersion!=='string'||!report.lighthouseVersion||
    !Number.isFinite(score)||score<0||score>1||typeof at!=='string'||
    !/^20\d\d-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d{1,3})?Z$/.test(at)||
    !Number.isFinite(Date.parse(at))||new Date(at).toISOString().slice(0,19)!==at.slice(0,19)||
    Date.parse(at)>Date.now()+300000)fail();
  const pack=existing.trim()?JSON.parse(existing):{project_id:scope.project,url:scope.url,inputs:{}};
  if(pack?.project_id!==scope.project||pack.url!==scope.url||!pack.inputs||
    typeof pack.inputs!=='object'||Array.isArray(pack.inputs)||Object.hasOwn(pack.inputs,'pagespeed'))fail();
  pack.inputs.pagespeed={observed_at:at.slice(0,19)+'Z',kind:'lab',lighthouse_performance:score};
  const metrics={};
  for(const [id,label,unit] of [['largest-contentful-paint','LCP','millisecond'],['first-contentful-paint','FCP','millisecond'],['total-blocking-time','TBT','millisecond'],['cumulative-layout-shift','CLS','unitless']]){
   const audit=report.audits?.[id];
   if(audit?.numericUnit===unit&&Number.isFinite(audit.numericValue)&&audit.numericValue>=0&&audit.numericValue<=3600000&&
      audit.errorMessage==null&&audit.scoreDisplayMode!=='error')metrics[label]=audit.numericValue;
  }
  // Only accept the document's measured duration, never the estimated savings.
  const response=report.audits?.['server-response-time'],items=response?.details?.items;
  if(response?.numericUnit==='millisecond'&&response.errorMessage==null&&
     !['error','notApplicable','manual'].includes(response.scoreDisplayMode)&&
     Array.isArray(items)&&items.length===1&&items[0]?.url===scope.url&&
     Number.isFinite(response.numericValue)&&response.numericValue>=0&&response.numericValue<=3600000&&
     items[0].responseTime===response.numericValue)metrics.response_ms=response.numericValue;
  const device=report.configSettings?.formFactor,throttling=report.configSettings?.throttlingMethod;
  const version=report.lighthouseVersion;
  const complete=['desktop','mobile'].includes(device)&&['simulate','devtools','provided'].includes(throttling)&&/^\d{1,3}(?:\.\d{1,4}){1,3}$/.test(version);
  if(complete)pack.inputs.pagespeed.lighthouse={url:scope.url,device,throttling,version,metrics};
  const output=JSON.stringify(pack);
  if(output.length>4194304||new TextEncoder().encode(output).length>4194304)fail();
  if(typeof previewLab==='function')previewLab(Math.round(score*100),metrics,complete);
  return output;
 }
 function preview(rows,prices){
  let total=0;
  for(const row of rows){
   const price=prices?.[row.service];
   if(!Number.isSafeInteger(price)||price<=0||!Number.isSafeInteger(total+price))return null;
   total+=price;
  }
  return rows.length?total:null;
 }
 function matches(scope,row,saved){
  const r=saved?.result;
  if(!Number.isSafeInteger(saved?.id)||saved.id<1||r?.service!==row.service||
     !Number.isSafeInteger(scope.url_id)||scope.url_id<1||
     (saved.url_id!==scope.url_id&&saved.url_id!==String(scope.url_id))||saved.page_url!==scope.url||
     !['string','number'].includes(typeof r.project_id)||String(r.project_id)!==String(scope.project)||r.billing_status!=='NOT_BILLABLE'||r.status!=='PARTIAL')return false;
  if(row.page===false)return r.url===null&&r.scope==='SUPPLIED_DATASET';
  return r.url===scope.url;
 }
 function create(input){
  if(!Number.isSafeInteger(input.url_id)||input.url_id<1||!input.html.trim()||!input.url)throw Error('INPUT');
  if(new TextEncoder().encode(JSON.stringify({html:input.html})).length>1048576)throw Error('SIZE');
  const rows=(input.bundle?plan(input.bundle,input,input.catalog).rows:modes.map(service=>({service}))).map(row=>({...row,state:'waiting'}));
  const scope=Object.freeze({...input});
  let running=false;
  async function run(send,notify,current,stopped=()=>false){
   if(running)return;
   running=true;
   try{
    for(const row of rows){
     if(!current()||stopped())break;
     if(row.state==='done')continue;
     row.state='running';delete row.error;notify(rows);
     try{
      const saved=await send(scope,row.service,row);
      if(!current()){row.state='waiting';break;}
      if(!matches(scope,row,saved))throw Error('SCOPE');
      row.saved=saved;row.state='done';delete row.error;
     }catch(e){
      if(!current()){row.state='waiting';break;}
      row.state='failed';
      row.error=Number.isInteger(e?.status)&&e.status>=400&&e.status<=599?e.status:0;
      if([401,403,413,429,503].includes(row.error)){notify(rows);break;}
     }
     notify(rows);
    }
   }finally{running=false;}
  }
  return {run,rows,scope};
 }
 function tasks(rows){
  const map=new Map();
  for(const {saved,state,page} of rows){
   if(state!=='done'||saved.result.detail?.data_quality?.recommendations_suppressed)continue;
   for(const r of saved.result.recommendations||[]){
    const rule=r.evidence?.rule||r.recommendation_id;
    const key=JSON.stringify([page===false?saved.result.service:'page',rule,r.problem,r.recommended_fix]);
    const level=r.estimated_effort?.level;
    const complexity=({LOW:1,MEDIUM:2,HIGH:3})[level]||
     (/^(MISSING_TITLE|MISSING_DESCRIPTION|MISSING_ALT_ATTRIBUTE|H1_COUNT)$/.test(rule)?1:0);
    const priority=/^P[0-4]$/.test(r.priority)?r.priority:'P4';
    if(!map.has(key)||map.get(key).priority>priority)
     map.set(key,{rule,priority,complexity,dataset:page===false?saved.result.service:null,report:saved.id,problem:r.problem,fix:r.recommended_fix,
      steps:(r.implementation_steps||[]).join(' · '),test:r.verification_method});
   }
  }
  return [...map.values()].sort((a,b)=>a.priority.localeCompare(b.priority)||(a.complexity||4)-(b.complexity||4));
 }
 // Reuse only the saved analyses of this batch. Do not infer traffic or revenue.
 // The timestamp must come from the captured response, never the user's clock or file metadata.
 function headingReading(report,url){
  const at=report?.data_provenance?.http_observed_at;
  const row=report?.canonical_factor_report?.factors?.B03;
  const count=row?.evidence?.h1_count;
  if(!url||report?.url!==url||report?.source!=='LIVE_HTML'||report?.data_provenance?.page_html!=='CAPTURE_BOUND_HTML'||
     !['OBSERVED','NEEDS_REVIEW'].includes(row?.status)||!Number.isSafeInteger(count)||count<0||
     typeof at!=='string'||!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(at)||
     !Number.isFinite(Date.parse(at))||new Date(at).toISOString()!==at.slice(0,-1)+'.000Z')return null;
  return {observed_at:at,readings:{headings:count},rules:[{id:'missing-h1',metric:'headings',operator:'lt',threshold:1}]};
 }
 function nextReports(job,query='',previous=[]){
  const existing=new Set(job.rows.map(row=>row.service));
  const source=job.rows.find(row=>row.service==='page_seo'&&row.state==='done');
  if(!source||!matches(job.scope,source,source.saved))return [];
  const next=[];
  const put=(service,data,page=true)=>{
   if(!existing.has(service)&&Object.hasOwn(job.scope.catalog||{},service))
    next.push({service,data,page,state:'waiting'});
  };
  const issues=new Map(),levels=['critical','high','medium','low'];
  for(const row of job.rows){
   if(!modes.includes(row.service)||row.state!=='done'||!matches(job.scope,row,row.saved))continue;
   for(const {code,status,severity} of row.saved.result.checks||[]){
    if(status!=='ISSUE'||!levels.includes(severity)||!/^[A-Z][A-Z0-9_]{1,63}$/.test(code))continue;
    if(!issues.has(code)||levels.indexOf(severity)<levels.indexOf(issues.get(code).severity))
     issues.set(code,{code,severity});
   }
  }
  if(issues.size)put('action_plan',{findings:[...issues.values()]},false);
  put('keyword_recommendations',{html:job.scope.html,heading_phrases:true});
  if(query.trim())put('search_intent',{query:query.trim(),html:job.scope.html});
  if(job.scope.heading)put('monitoring',job.scope.heading,false);
  const prior=comparableBaseline(previous,source);
  if(prior){
   const data={html:job.scope.html,report_id:prior.id};
   if(new TextEncoder().encode(JSON.stringify(data)).length<=1048576)put('fix_verification',data);
  }
  put('history',{});
  put('reports',{report_id:source.saved.id});
  return next;
 }
  function eligible(row){
   const saved=row?.saved,r=saved?.result;
   if(row?.state!=='done'||row.page===false||!modes.includes(row.service)||!r||
      r.service!==row.service||!r.url||saved.page_url!==r.url||!Number.isSafeInteger(Number(saved.url_id))||
      Number(saved.url_id)<1||!Number.isSafeInteger(saved.id)||saved.id<1||
      r.scope!=='SELECTED_SUPPLIED_PAGE'||r.source!=='USER_SUPPLIED_HTML'||
      r.status!=='PARTIAL'||r.billing_status!=='NOT_BILLABLE'||!Array.isArray(r.checks))return false;
   if(row.data&&Object.keys(row.data).some(key=>key!=='html'))return false;
   return r.checks.every(c=>typeof c?.code==='string'&&c.code.length>0)&&new Set(r.checks.map(c=>c.code)).size===r.checks.length;
  }
 function comparableBaseline(previous,row){
  if(!eligible(row))return null;
  const prior=previous.filter(p=>p.service===row.service);
  if(prior.length!==1||!eligible(prior[0]))return null;
  const base=prior[0].saved,saved=row.saved;
  if(String(base.url_id)!==String(saved.url_id)||base.id>=saved.id)return null;
  if(['url','project_id','version'].some(k=>!base.result[k]||base.result[k]!==saved.result[k]))return null;
  return base;
 }
 function compare(previous,rows){
  const changes=[];
  // The quick comparison only covers equivalent HTML-only runs. Dataset reports have their own scope rules.
  for(const row of rows){
   const base=comparableBaseline(previous,row);
   if(!base)continue;
   const {service,saved}=row,r=saved.result,b=base.result;
   const changedRules=b.detail?.diagnostics?.rule_version!==r.detail?.diagnostics?.rule_version;
   const old=new Map(b.checks.map(c=>[c.code,c.status]));
   for(const c of r.checks){
    if(changedRules&&['FORM_LABELS','INTERACTIVE_NAMES'].includes(c.code))continue;
    const before=old.get(c.code);
    if(before==='ISSUE'&&c.status==='PASS'||before==='PASS'&&c.status==='ISSUE')
     changes.push({service,code:c.code,fixed:c.status==='PASS'});
   }
  }
  return changes;
 }
 function exportTable(rows,excel){
  if(!excel)return '\uFEFF'+rows.map(row=>row.map(value=>{
   const s=String(value??'');
   return '"'+(/^[\s\u0000-\u001f]*[=+@-]/.test(s)?"'":'')+s.replaceAll('"','""')+'"';
  }).join(',')).join('\r\n');
  const xml=s=>String(s??'').replace(/[^\u0009\u000a\u000d\u0020-\ud7ff\ue000-\ufffd\u{10000}-\u{10ffff}]/gu,'')
   .replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;');
  return '<?xml version="1.0" encoding="UTF-8"?><?mso-application progid="Excel.Sheet"?>'+
   '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"><Worksheet ss:Name="Tasks"><Table>'+
   rows.map(row=>'<Row>'+row.map(v=>'<Cell><Data ss:Type="String">'+xml(v)+'</Data></Cell>').join('')+'</Row>').join('')+
   '</Table></Worksheet></Workbook>';
 }
 function verificationGroups(parent,summary,add,saved=false){
  const grid=add(parent,'div','');grid.className='verification-groups';
  const targets=new Map();
  for(const {key,label,hint,items} of summary.groups){
   const group=add(grid,'section','');
   group.setAttribute('data-delta',key);
   group.setAttribute('data-delta-count',String(items.length));
   add(group,saved?'h5':'h4',label+' · '+items.length);
   if(hint)add(group,'small',hint);
   if(!items.length)continue;
   const list=add(group,'ul','');
   for(const {code,name,target} of items){
    const li=add(list,'li','');
    if(saved&&Number.isInteger(target))add(li,'a',name).href='#verification-task-'+target;
    else li.textContent=name;
    if(!saved&&key!=='resolved_issues')targets.set(code,li);
   }
  }
  return targets;
 }
 const api={verificationGroups,modes,plan,backlinkBundle,lighthouseBundle,preview,matches,create,tasks,linkResponseBundle,headingReading,nextReports,compare,exportTable};
 if(typeof module!=='undefined')module.exports=api;else root.AIVClientBatch=api;
})(globalThis);
