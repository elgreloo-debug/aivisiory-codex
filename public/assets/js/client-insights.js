'use strict';
((root)=>{
 const clean=s=>String(s||'').normalize('NFC').replace(/\s+/gu,' ').trim();
 const words=s=>clean(s).toLowerCase().match(/[\p{L}\p{N}]+/gu)||[];
 const shorten=(s,n)=>Array.from(clean(s)).slice(0,n).join('').replace(/\s+\S*$/u,m=>Array.from(clean(s)).length>n?'':m).trim();
 function entities(blocks){
  const names=new Set();
  for(const raw of blocks.slice(0,50)){
   if(raw.length>262144)continue;
   let graph;try{graph=JSON.parse(raw);}catch{continue;}
   const stack=[graph];let visited=0;
   while(stack.length&&visited++<2000&&names.size<100){
    const obj=stack.pop();if(!obj||typeof obj!=='object')continue;
    if(typeof obj.name==='string'&&clean(obj.name)&&obj.name.length<=120&&
      [obj['@type']].flat().some(k=>typeof k==='string'&&/^(?:https?:\/\/schema\.org\/)?(?:Person|Place|Organization|Brand|Product|Service|LocalBusiness|Thing|SoftwareApplication|Event)$/.test(k)))
     names.add(clean(obj.name));
    for(const v of Object.values(obj))if(v&&typeof v==='object'&&stack.length<2000)stack.push(v);
   }
  }
  return [...names];
 }
 function extract(html){
  // Never attach untrusted markup to a live document or request its resources.
  const template=document.createElement('template');
  template.innerHTML=html;
  const doc=template.content;
  const named=entities([...doc.querySelectorAll('script[type="application/ld+json" i]')].map(el=>el.textContent));
  doc.querySelectorAll('script,style,noscript,template,svg,nav,footer,form,[hidden],[aria-hidden="true"]').forEach(n=>n.remove());
  const main=doc.querySelector('main,article')||doc;
  const author=clean(doc.querySelector('meta[name="author" i]')?.getAttribute('content'))||
   clean(main.querySelector('[rel~="author"],[itemprop="author"]')?.textContent);
  const date=doc.querySelector('meta[property="article:modified_time"],meta[property="article:published_time"]')?.getAttribute('content')||
   main.querySelector('time[datetime]')?.getAttribute('datetime');
  const sources=[...main.querySelectorAll('a[href]')].filter(a=>clean(a.textContent)).map(a=>a.getAttribute('href'));
  const text=tag=>clean(main.querySelector(tag)?.textContent);
  return {entities:named,heading:text('h1'),sub:text('h2'),title:clean(doc.querySelector('title')?.textContent),
   summary:[...main.querySelectorAll('p')].map(p=>clean(p.textContent)).find(s=>s.length>=40)||'',
   body:[...main.querySelectorAll('h1,h2,h3,h4,h5,h6,p,li,td,dd,dt,figcaption,blockquote')].map(x=>x.textContent).join(' ')||main.textContent,
   author,date,sources};
 }
 function citation(page,url,checks){
  const site=new URL(url);
  const external=new Set();
  for(const raw of page.sources||[]){
   try{
    const u=new URL(raw,site);
    if(['https:','http:'].includes(u.protocol)&&!u.username&&!u.password&&u.hostname!==site.hostname)external.add(u.hostname);
   }catch{}
  }
  const raw=typeof page.date==='string'?page.date.trim():'';
  const day=raw.slice(0,10),timestamp=Date.parse(day);
  const dated=/^\d{4}-\d{2}-\d{2}(?:[T ](?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d(?:\.\d+)?)?(?:Z|[+-](?:[01]\d|2[0-3]):?[0-5]\d)?)?$/i.test(raw)
   &&Number.isFinite(timestamp)&&new Date(timestamp).toISOString().slice(0,10)===day&&Date.parse(raw)<=Date.now();
  const flags={summary:Boolean(page.summary),byline:Boolean(page.author),dated,links:external.size>0};
  for(const code of ['H1_COUNT','HEADING_STRUCTURE','NOINDEX_META','SCHEMA_SYNTAX']){
   const status=checks.find(c=>c.code===code)?.status;
   flags[code]=status==='PASS'?true:status==='ISSUE'?false:null;
  }
  return flags;
 }
 function draft(page,url){
  const h1=shorten(page.heading||page.sub||page.title,100);
  if(!h1)return null;
  const title=shorten(h1,60),description=shorten(page.summary,155);
  const schema={'@context':'https://schema.org','@type':'WebPage',url,name:h1};
  if(description)schema.description=description;
  const json=JSON.stringify(schema,null,2).replaceAll('<','\\u003c');
  const escape=value=>value.replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;');
  const head=['<title>'+escape(title)+'</title>'];
  if(description)head.push('<meta name="description" content="'+escape(description)+'">');
  head.push('<script type="application/ld+json">'+json+'</script>');
  return {title,description,h1,schema:json,head:head.join('\n'),body:'<h1>'+escape(h1)+'</h1>'};
 }
 function count(value){
  if(typeof value==='string'&&/^\d+$/.test(value.trim()))value=Number(value);
  return Number.isSafeInteger(value)&&value>=0?value:null;
 }
 function percent(value){
  if(typeof value!=='string'&&typeof value!=='number')return null;
  const text=String(value).trim().replace(',','.');
  if(text.length>160||!/^(?:\d+(?:\.\d*)?|\.\d+)$/.test(text))return null;
  const [whole,fraction='']=text.split('.');
  const numerator=BigInt(whole+fraction),denominator=100n*10n**BigInt(fraction.length);
  return numerator<=denominator?{numerator,denominator}:null;
 }
 // Keep decimal rates exact until rounding the change, with ties away from zero.
 function scenario(impressions,ctr,target,actualClicks=null){
  const n=count(impressions),to=percent(target);
  if(n===null||!to)return null;
  let delta=BigInt(n)*to.numerator,scale=to.denominator;
  if(actualClicks!==null){
   const clicks=count(actualClicks);
   if(clicks===null||clicks>n)return null;
   delta-=BigInt(clicks)*scale;
  }else{
   const from=percent(ctr);
   if(!from)return null;
   delta=delta*from.denominator-BigInt(n)*from.numerator*scale;
   scale*=from.denominator;
  }
  return Number((delta+(delta<0n?-1n:1n)*(scale/2n))/scale);
 }
 function trend(visits,orders,now,sales){
  [visits,orders,now,sales]=[visits,orders,now,sales].map(count);
  if(![visits,orders,now,sales].every(n=>Number.isSafeInteger(n)&&n>=0)||!visits||orders>visits||sales>now)return null;
  const traffic=(now-visits)*orders/visits;
  return {traffic,rate:sales-orders-traffic,total:sales-orders};
 }
 // Only accepted, page-bound rows. Do not equate GSC clicks with GA4 sessions.
 function observed(rows,scope){
  const result={};
  const get=id=>{
   const r=rows.find(row=>row?.service===id&&row.state==='done')?.saved?.result;
   if(!r||r.service!==id||r.project_id!==scope.project||r.url!==scope.url||
      r.scope!=='SELECTED_SUPPLIED_PAGE'||r.detail?.data_quality?.recommendations_suppressed)return null;
   const data=r.detail?.rows;
   return Array.isArray(data)&&data.length&&data.every(x=>x?.url===scope.url)?r:null;
  };
  const valid=n=>Number.isSafeInteger(n)&&n>=0;
  const search=get('gsc');
  if(search?.metrics){
   const {impressions,clicks}=search.metrics;
   if(valid(clicks)&&valid(impressions)&&impressions&&clicks<=impressions&&search.detail.period?.start&&search.detail.period?.end)
    result.gsc={impressions,clicks,ctr:100*clicks/impressions,period:search.detail.period};
  }
  const ga=get('ga4');
  if(!ga)return result;
  const period=ga.detail.period;
  const calendarDay=value=>{
   if(typeof value!=='string'||!/^\d{4}-\d{2}-\d{2}$/.test(value))return NaN;
   const ms=Date.parse(value);
   return Number.isFinite(ms)&&new Date(ms).toISOString().slice(0,10)===value?ms:NaN;
  };
  const start=calendarDay(period?.start),end=calendarDay(period?.end);
  const count=(end-start)/86400000+1;
  if(!valid(count)||!count||count%2||count>ga.detail.rows.length)return result;
  const days=new Set(),totals=[0,0,0,0];
  for(const r of ga.detail.rows){
   if(r.channel!=='organic_search')continue;
   const i=(calendarDay(r.date)-start)/86400000;
   if(!valid(i)||i>=count||days.has(i)||!valid(r.sessions)||!valid(r.converted_sessions)||r.converted_sessions>r.sessions)return result;
   days.add(i);
   const offset=i<count/2?0:2;
   totals[offset]+=r.sessions;totals[offset+1]+=r.converted_sessions;
  }
  if(days.size===count&&totals[0]>0&&totals[2]>0&&totals.every(valid))
   result.ga4={period,days:count/2,totals,change:trend(...totals)};
  return result;
 }
 function topics(content,competitors,selected){
  const own=' '+words(content).join(' ')+' ',counts=new Map(),seen=new Set();
  const target=new URL(selected);target.hash='';
  if(!Array.isArray(competitors)||competitors.length>10)throw Error('INPUT');
  for(const row of competitors){
   const u=new URL(row.url);u.hash='';
   if(!['https:','http:'].includes(u.protocol)||u.username||u.password||seen.has(u.href)||u.href===target.href||
      !Array.isArray(row.keywords)||row.keywords.length>200)throw Error('INPUT');
   seen.add(u.href);
   const phrases=new Set();
   for(const term of row.keywords){
    if(typeof term!=='string'||!clean(term)||term.length>180)throw Error('INPUT');
    const key=words(term).join(' ');
    if(key&&!own.includes(' '+key+' '))phrases.add(key);
   }
   for(const key of phrases)counts.set(key,(counts.get(key)||0)+1);
  }
  return [...counts].sort((a,b)=>b[1]-a[1]||a[0].localeCompare(b[0]));
 }
 function entityGaps(page,rows,selected){
  if(!Array.isArray(rows)||!rows.length||rows.length>10)throw Error('INPUT');
  const normalized=rows.map(row=>{
   if(!Array.isArray(row.entities)||row.entities.length>100)throw Error('INPUT');
   return {url:row.url,keywords:row.entities};
  });
  // Match contiguous names. Having "York" and "New" separately cannot establish "New York".
  topics('',normalized,selected);
  const own=new Set((page.entities||[]).map(n=>words(n).join(' ')));
  const text=' '+words(page.body).join(' ')+' ',counts=new Map();
  for(const row of normalized){
   for(const name of new Set(row.keywords.map(n=>words(n).join(' ')))){
    if(name&&!own.has(name)&&!text.includes(' '+name+' '))counts.set(name,(counts.get(name)||0)+1);
   }
  }
  return [...counts].sort((a,b)=>b[1]-a[1]||a[0].localeCompare(b[0]));
 }
 function intent(query,body){
  const tokens=[...new Set(words(query))];if(!tokens.length)return null;
  const found=new Set(words(body)),missing=tokens.filter(t=>!found.has(t));
  const flags=[['buy',/^(buy|order|купить|купити|заказать|замовити)$/u],
   ['compare',/^(vs|best|compare|сравнить|порівняти|лучшие|найкращі)$/u],
   ['learn',/^(how|why|what|как|что|почему|як|що|чому)$/u]];
  return {types:flags.filter(([,p])=>tokens.some(t=>p.test(t))).map(([name])=>name),missing};
 }
 function compareTitles(title,snapshots){
  const own=new Set(words(title)),seen=new Set(),out=[];
  if(!own.size||!Array.isArray(snapshots))return out;
  for(const snapshot of snapshots){
   if(typeof snapshot?.query!=='string'||!clean(snapshot.query))continue;
   const market=snapshot.market||'US/en',key=JSON.stringify([market,snapshot.query]);
   if(seen.has(key))continue;
   seen.add(key);
   if(snapshot.corrected||!Array.isArray(snapshot.rows))continue;
   const terms=new Set(words(snapshot.query));
   const coverage=set=>[...terms].filter(w=>set.has(w)).length;
   if(!terms.size)continue;
   const rows=[],counts=new Map(),ranks=new Set();
   for(const entry of snapshot.rows){
    if(typeof entry?.host!=='string'||!clean(entry.host)||typeof entry.title!=='string'||!clean(entry.title)
      ||!Number.isInteger(entry.rank)||entry.rank<1||entry.rank>10||ranks.has(entry.rank))continue;
    ranks.add(entry.rank);
    const values=new Set(words(entry.title));
    rows.push({...entry,hits:coverage(values)});
    for(const term of values)if(term.length>=3&&!own.has(term))counts.set(term,(counts.get(term)||0)+1);
   }
   rows.sort((a,b)=>a.rank-b.rank);
   if(rows.length)out.push({market,query:snapshot.query,at:snapshot.at,total:terms.size,own:coverage(own),rows,
    gaps:[...counts].filter(([,n])=>n>=2).sort((a,b)=>b[1]-a[1]).slice(0,10)});
  }
  return out;
 }
 function validateMetadata(raw){
  if(typeof raw!=='string'||raw.length>8192)return null;
  try{
   const value=JSON.parse(raw);
   if(typeof value?.title!=='string'||typeof value.description!=='string')return null;
   const title=clean(value.title),description=clean(value.description);
   if(!title||[...title].length>65||[...description].length<90||[...description].length>160||
      /[<>\p{Cc}\p{Cf}]/u.test(title+description))return null;
   return {title,description};
  }catch{return null;}
 }
 const api={validateMetadata,observed,entities,entityGaps,citation,compareTitles,extract,draft,scenario,trend,topics,intent};
 if(typeof module!=='undefined')module.exports=api;else root.AIVClientInsights=api;
})(globalThis);
