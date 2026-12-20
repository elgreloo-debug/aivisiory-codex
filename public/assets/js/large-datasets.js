'use strict';
(()=>{
 class DisplayError extends Error {}
 const c=JSON.parse(document.getElementById('large-dataset-config').textContent),t=c.text,by=id=>document.getElementById(id),selected=()=>by('dataset-select').value;let busy=false,cursor=0;
 const node=(parent,tag,text)=>{const n=document.createElement(tag);if(text!==undefined)n.textContent=text;parent.append(n);return n;};
 function clear(){by('dataset-message').textContent='';for(const id of ['dataset-select','dataset-confirm']){by(id).removeAttribute('aria-invalid');by(id).setAttribute('aria-describedby',id==='dataset-select'?'dataset-help':'');}}
 function error(message,field,focus=true){by('dataset-status').textContent='';by('dataset-message').textContent=message;if(field){field.setAttribute('aria-invalid','true');field.setAttribute('aria-describedby',(field.id==='dataset-select'?'dataset-help ':'')+'dataset-message');if(focus)field.focus();}else if(focus)by('dataset-message').focus();}
 function working(value){busy=value;by('dataset-controls').disabled=value;by('delete-controls').disabled=value;by('dataset-results').setAttribute('aria-busy',String(value));if(value)by('dataset-status').textContent=t.loading;}
 function choose(){cursor=0;by('dataset-confirm').checked=false;by('result-content').replaceChildren();by('dataset-next').hidden=true;by('dimension-field').hidden=by('dataset-action').value!=='groups';const item=c.items.find(x=>x.id===selected()),dims=item?.service==='ga4'?['url','channel']:['query','url','device','country'];by('dataset-dimension').replaceChildren();for(const d of dims){const o=node(by('dataset-dimension'),'option',t[d]);o.value=d;}clear();}
 async function request(action,extra={},post=false){if(!navigator.onLine)throw new DisplayError(t.offline);const controller=new AbortController(),timer=setTimeout(()=>controller.abort(),action==='erase'?180000:20000);try{const data={project_id:c.project_id,id:selected(),action,lang:c.lang,...extra};const options={signal:controller.signal};let url='/aivisiory/api/large-datasets?lang='+encodeURIComponent(c.lang);if(post){options.method='POST';options.headers={'Content-Type':'application/json'};options.body=JSON.stringify({...data,csrf:c.csrf});}else url+='&'+new URLSearchParams(data).toString();const response=await fetch(url,options);const body=await response.json();if(!response.ok)throw new DisplayError(typeof body.message==='string'?body.message:c.fallback);return body;}catch(e){if(e instanceof DisplayError)throw e;throw new DisplayError(navigator.onLine?c.fallback:t.offline);}finally{clearTimeout(timer);}}
 function table(headers,rows,caption){const wrap=node(by('result-content'),'div');wrap.className='table-wrap';const table=node(wrap,'table');node(table,'caption',caption);const head=node(node(table,'thead'),'tr');for(const h of headers){const th=node(head,'th',t[h]||h);th.scope='col';}const body=node(table,'tbody');for(const row of rows){const tr=node(body,'tr');for(const v of row){
   const cell=node(tr,'td');
   if(v instanceof HTMLButtonElement)cell.append(v);
   else cell.textContent=v===null||v===undefined?t.unknown:String(v);
  }}}
 function sourceContext(context){
  const note=node(by('result-content'),'p');note.setAttribute('role','note');note.className='source-quality-note';
  if(!context||typeof context!=='object'){note.textContent=t.source_unknown;return;}
  note.textContent=context.complete===false||context.sampled===true?t.source_limited:(context.complete!==true||context.sampled!==false?t.source_unknown:t.source_unverified);
  const complete=context.complete===true?t.claim_complete:context.complete===false?t.claim_incomplete:t.claim_unknown;
  const sampled=context.sampled===true?t.sampling_yes:context.sampled===false?t.sampling_no:t.claim_unknown;
  table(['metric','value'],[[t.source_property,context.property??t.claim_unknown],[t.source_timezone,context.timezone??t.claim_unknown],[t.source_coverage,complete],[t.source_sampling,sampled]],t.source_context);
 }
 function factorRow(f){
  const key=f.factor_id,e=f.evidence,label=t[key]||key;
  let value=null,advice=c.recommendations[f.status];
  if(e.dimension){
   advice=e.dimension_complete?t.compare_groups:t.missing_dimension;
   if(e.group_action==='groups'){
    const button=document.createElement('button');
    button.type='button';
    button.textContent=t.open_groups+' · '+t[e.dimension];
    button.addEventListener('click',()=>{
     if(busy)return;
     by('dataset-action').value='groups';
     choose();
     by('dataset-dimension').value=e.dimension;
     by('dataset-action').focus();
     load();
    });
    value=button;
   }
  }else if(key==='O11')advice=t.missing_landing;
  else{
   const metric={K01:'impressions',K02:'clicks',K03:'ctr',K04:'position',H25:'session_conversion_rate',
    H27:'revenue_minor_units_per_session',H31:'revenue_cents',O13:'revenue_cents'}[key];
   value=e[metric];
   if(f.status==='OBSERVED')advice=t['tip_'+key]||advice;
   if(f.status==='NOT_MEASURED')advice=key==='H25'?t.tip_converted:key==='H27'?t.tip_sessions:t.tip_impressions;
   if(value!=null&&['K03','H25'].includes(key))value=new Intl.NumberFormat(c.lang,{style:'percent',maximumFractionDigits:6}).format(value);
   if(value!=null&&['H27','H31','O13'].includes(key))value+= ' · '+e.currency+' · '+(key==='H27'?t.minor_per_session:t.revenue_cents);
  }
  return [label,t[f.status],value,advice];
 }
 function render(result,action){by('result-content').replaceChildren();by('dataset-next').hidden=true;sourceContext(result.source_context);
  if(action==='summary'){const info=node(by('result-content'),'p');info.textContent=[result.metadata.start,result.metadata.end,result.metadata.currency||''].filter(Boolean).join(' · ');table(['metric','value'],[[t.rows,result.rows],...Object.entries(result.metrics).map(([k,v])=>[t[k]||k,v])],t.summary);}
  if(action==='rows'){const columns=c.items.find(x=>x.id===selected())?.service==='ga4'?['date','url','channel','sessions','converted_sessions','conversions','revenue_cents']:['date','query','url','device','country','clicks','impressions','position'];table(columns,result.rows.map(r=>columns.map(k=>r[k])),t.rows);cursor=result.next_cursor;by('dataset-next').hidden=!result.has_more;}
  if(action==='groups'){const columns=['group_key','row_count',...(c.items.find(x=>x.id===selected())?.service==='ga4'?['sessions','converted_sessions','conversions','revenue_cents']:['clicks','impressions','ctr','position'])];table(columns,result.items.map(r=>columns.map(k=>r[k])),t.groups);cursor=result.next_cursor;by('dataset-next').hidden=!result.has_more;}
  if(action==='factors')table(['factor','state','value','recommendation'],Object.values(result.factors).map(factorRow),t.factors);
  by('dataset-status').textContent=t.loaded;
 }
 async function load(next=false){if(busy)return;clear();if(!selected()){error(t.choose,by('dataset-select'));return;}const action=by('dataset-action').value;working(true);try{const extra=action==='factors'?{dimensions:1}:action==='rows'?{after:next?cursor:0,limit:25}:action==='groups'?{dimension:by('dataset-dimension').value,after:next?cursor:'',limit:25}:{};render(await request(action,extra),action);}catch(e){error(e instanceof DisplayError?e.message:c.fallback);}finally{working(false);}}
 by('dataset-view').addEventListener('submit',e=>{e.preventDefault();load();});by('dataset-next').addEventListener('click',()=>load(true));by('dataset-select').addEventListener('change',choose);by('dataset-action').addEventListener('change',choose);
 by('dataset-dimension').addEventListener('change',()=>{
  cursor=0;by('dataset-next').hidden=true;by('result-content').replaceChildren();by('dataset-status').textContent='';
 });by('dataset-confirm').addEventListener('change',clear);
 by('dataset-delete').addEventListener('submit',async e=>{e.preventDefault();if(busy)return;clear();if(!selected()){error(t.choose,by('dataset-select'));return;}if(!by('dataset-confirm').checked){error(t.confirm,by('dataset-confirm'));return;}working(true);try{const id=selected();await request('erase',{confirmation:'DELETE LARGE DATASET'},true);by('dataset-select').querySelector('option[value="'+id+'"]').remove();c.items=c.items.filter(x=>x.id!==id);by('dataset-select').value='';by('dataset-confirm').checked=false;by('result-content').replaceChildren();choose();by('dataset-status').textContent=t.deleted;}catch(e){error(e instanceof DisplayError?e.message:c.fallback);}finally{working(false);}});
 window.addEventListener('large-datasets-changed',e=>{c.items=e.detail;by('dataset-select').replaceChildren();const blank=node(by('dataset-select'),'option',t.choose);blank.value='';for(const item of c.items){const o=node(by('dataset-select'),'option',`${item.service.toUpperCase()} · ${item.rows} ${t.rows} · ${t[item.state]}`);o.value=item.id;}choose();});
 window.addEventListener('offline',()=>error(t.offline,null,false));window.addEventListener('online',()=>{if(by('dataset-message').textContent===t.offline)clear();by('dataset-status').textContent=t.online;});choose();
})();
