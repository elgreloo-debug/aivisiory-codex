'use strict';
((root)=>{
 const modes=Object.freeze(['page_seo','technical_seo','metadata','content','geo_readiness','mobile','schema','images','internal_links','broken_links','indexability','robots_sitemap']);
 function create(input){
  if(!Number.isSafeInteger(input.url_id)||input.url_id<1||!input.html.trim()||!input.url)throw Error('INPUT');
  if(new TextEncoder().encode(JSON.stringify({html:input.html})).length>1048576)throw Error('SIZE');
  const rows=modes.map(service=>({service,state:'waiting'}));
  const scope=Object.freeze({...input});
  let running=false;
  async function run(send,notify,current,stopped=()=>false){
   if(running)return;
   running=true;
   try{
    for(const row of rows){
     if(!current()||stopped())break;
     if(row.state==='done')continue;
     row.state='running';notify(rows);
     try{
      const saved=await send(scope,row.service);
      if(!current())break;
      const r=saved?.result;
      if(!Number.isSafeInteger(saved.id)||saved.id<1||r?.service!==row.service||r.url!==scope.url||
         String(r.project_id)!==String(scope.project)||r.billing_status!=='NOT_BILLABLE'||r.status!=='PARTIAL')throw Error('SCOPE');
      row.saved=saved;row.state='done';delete row.error;
     }catch(e){
      if(!current())break;
      row.state='failed';
      row.error=[401,403,413,429,503].includes(e?.status)?e.status:0;
      if(row.error){notify(rows);break;}
     }
     notify(rows);
    }
   }finally{running=false;}
  }
  return {run,rows,scope};
 }
 function tasks(rows){
  const map=new Map();
  for(const {saved,state} of rows){
   if(state!=='done')continue;
   for(const r of saved.result.recommendations||[]){
    const rule=r.evidence?.rule||r.recommendation_id;
    const key=JSON.stringify([rule,r.problem,r.recommended_fix]);
    const level=r.estimated_effort?.level;
    const complexity=({LOW:1,MEDIUM:2,HIGH:3})[level]||
     (/^(MISSING_TITLE|MISSING_DESCRIPTION|MISSING_ALT_ATTRIBUTE|H1_COUNT)$/.test(rule)?1:0);
    const priority=/^P[0-4]$/.test(r.priority)?r.priority:'P4';
    if(!map.has(key)||map.get(key).priority>priority)
     map.set(key,{rule,priority,complexity,report:saved.id,problem:r.problem,fix:r.recommended_fix,
      steps:(r.implementation_steps||[]).join(' · '),test:r.verification_method});
   }
  }
  return [...map.values()].sort((a,b)=>a.priority.localeCompare(b.priority)||(a.complexity||4)-(b.complexity||4));
 }
 function compare(previous,rows){
  const changes=[];
  for(const {service,saved} of rows){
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
 const api={modes,create,tasks,compare,exportTable};
 if(typeof module!=='undefined')module.exports=api;else root.AIVClientBatch=api;
})(globalThis);
