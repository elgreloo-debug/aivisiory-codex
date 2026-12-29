'use strict';
// Interpret a local DataForSEO v3 export. Never transmit or retain the original envelope.
function trafficEvidence(data,host,page) {
 const invalid=()=>{throw new Error('INVALID_TRAFFIC_EVIDENCE');};
 const str=v=>typeof v==='string'&&v.trim()&&v.length<=4096?v:invalid();
 const num=v=>v==null?'—':typeof v==='number'&&v>=0&&Number.isFinite(v)?v:invalid();
 const count=(v,min=0)=>v==null?'—':Number.isSafeInteger(v)&&v>=min?v:invalid();
 const percent=v=>v==null?'—':v<=100?num(v):invalid();
 const object=v=>v!==null&&typeof v==='object'&&!Array.isArray(v);
 function matches(value){
  const u=new URL(str(value));
  return u.protocol==='https:'&&!u.username&&!u.password&&!u.port&&u.hostname===host&&
   (!page||u.href===page);
 }
 if(!object(data)||(data.tasks_count!=null&&data.tasks_count!==1)||data.status_code!==20000||data.tasks_error!==0||!Array.isArray(data.tasks)||data.tasks.length!==1)invalid();
 const task=data.tasks[0];
 if(!object(task)||task.status_code!==20000||!Array.isArray(task.result)||task.result.length!==1||!Array.isArray(task.path))invalid();
 const kind=new Map([
  ['v3/dataforseo_labs/google/ranked_keywords/live','keywords'],
  ['v3/dataforseo_labs/google/relevant_pages/live','pages'],
  ['v3/dataforseo_labs/google/domain_rank_overview/live','overview'],
  ['v3/backlinks/backlinks/live','links'],
  ['v3/backlinks/referring_domains/live','domains'],
  ['v3/backlinks/summary/live','summary'],
  ['v3/serp/google/organic/live/advanced','serp']
 ]).get(task.path.join('/'));
 if(!kind)invalid();
 const result=task.result[0],params=task.data??{};
 if(!object(result)||!object(params))invalid();
 for(const field of ['location_code','language_code',...(kind==='serp'?['keyword']:[])]){
  if(params[field]!=null&&result[field]!=null&&params[field]!==result[field])invalid();
 }
 const target=result.target??params.target;
 if(kind!=='serp'){
  if(target!=null&&params.target!=null&&params.target!==target)invalid();
  if(target!==host&&!matches(target))invalid();
  // Aggregated rows have no destination URL. Never infer a page from domain totals.
  if(['domains','summary','overview'].includes(kind)&&target!==(page||host))invalid();
 }
 const items=kind==='summary'?[result]:result.items;
 if(!Array.isArray(items)||items.length>10000||
    (result.items_count!=null&&result.items_count!==items.length))invalid();
 const rows=[];
 for(const item of items){
  if(!object(item))invalid();
  if(kind==='keywords'){
   const rank=item.ranked_serp_element?.serp_item;
   if(!rank||rank.type!=='organic'||!rank.url||!matches(rank.url))continue;
   const kw=item.keyword_data;if(!object(kw))invalid();
   rows.push([str(kw.keyword),rank.url,count(rank.rank_group,1),count(kw.keyword_info?.search_volume),
    num(rank.etv),num(kw.keyword_info?.cpc),percent(kw.keyword_properties?.keyword_difficulty)]);
  }else if(kind==='serp'){
   if(item.type!=='organic'||!item.url||!matches(item.url))continue;
   rows.push([str(result.keyword),item.url,count(item.rank_group,1),count(item.rank_absolute,1),num(item.etv)]);
  }else if(kind==='links'){
   if(!matches(item.url_to))continue;
   const from=new URL(str(item.url_from));
   if(!['https:','http:'].includes(from.protocol)||from.username||from.password)invalid();
   rows.push([from.origin+from.pathname,item.url_to,item.anchor?str(item.anchor):'—',num(item.rank),percent(item.backlink_spam_score),item.first_seen?str(item.first_seen):'—']);
  }else if(kind==='domains'||kind==='summary'){
   rows.push([kind==='domains'?str(item.domain):target,count(item.backlinks),count(item.referring_domains),
    num(item.rank),percent(item.backlinks_spam_score),count(item.broken_backlinks)]);
  }else{
   if(kind==='pages'&&!matches(item.page_address))continue;
   const m=item.metrics?.organic;if(!object(m))invalid();
   rows.push([kind==='pages'?item.page_address:target,count(m.count),num(m.etv),count(m.pos_1),count(m.pos_2_3),
    count(m.pos_4_10),num(m.estimated_paid_traffic_cost)]);
  }
 }
 return {kind,rows,market:[result.location_code??params.location_code,result.language_code??params.language_code,
  result.datetime??params.datetime].filter(v=>typeof v==='number'||typeof v==='string').join(' · ')};
}
if(typeof module!=='undefined')module.exports=trafficEvidence;
