'use strict';
((root)=>{
 const modes=Object.freeze(['page_seo','technical_seo','metadata','content','geo_readiness','mobile','schema','images','internal_links','broken_links','indexability','robots_sitemap']);
 // Data bundles never select a project, URL, payment mode, network operation or recurring schedule.
 function plan(raw,input,catalog){
  const object=v=>v&&typeof v==='object'&&!Array.isArray(v);
  const guard=ok=>{if(!ok)throw Error('BUNDLE');};
  const bytes=v=>new TextEncoder().encode(v).length;
  guard(typeof raw==='string'&&bytes(raw)<=4194304);
  const pack=JSON.parse(raw);
  guard(object(pack)&&Object.keys(pack).every(k=>['project_id','url','inputs'].includes(k))&&
   pack.project_id===Number(input.project)&&pack.url===input.url&&object(pack.inputs));
  const supplied=pack.inputs;
  const allowed=Object.keys(catalog);
  guard(Object.keys(supplied).every(id=>allowed.includes(id)));
  const all=new Map(modes.map(id=>[id,{html:input.html}]));
  const pageData=['gsc','gsc_queries','ga4','backlinks'];
  for(const [id,data] of Object.entries(supplied)){
   guard(object(data)&&!['schedule','_groq_import','_input_origin','request_key','csrf','project_id','url_id'].some(k=>Object.hasOwn(data,k)));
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
   const page=Object.hasOwn(data,'html')||Object.hasOwn(data,'factor_context')||['history','reports','seo_copilot'].includes(service);
   rows.push({service,data,page});
  }
  return {rows,missing:allowed.filter(id=>!all.has(id))};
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
 function compare(previous,rows){
  const changes=[];
  for(const {service,saved} of rows){
   if(!modes.includes(service))continue;
   const r=saved?.result,b=previous.find(p=>p.service===service)?.saved?.result;
   if(!r||!b||['url','project_id','version','service','scope','source'].some(k=>!b[k]||b[k]!==r[k]))continue;
   const old=new Map(b.checks.map(c=>[c.code,c.status]));
   for(const c of r.checks){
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
 const api={modes,plan,preview,matches,create,tasks,compare,exportTable};
 if(typeof module!=='undefined')module.exports=api;else root.AIVClientBatch=api;
})(globalThis);
