'use strict';
((root)=>{
 const clean=s=>String(s||'').normalize('NFC').replace(/\s+/gu,' ').trim();
 const words=s=>clean(s).toLowerCase().match(/[\p{L}\p{N}]+/gu)||[];
 const shorten=(s,n)=>Array.from(clean(s)).slice(0,n).join('').replace(/\s+\S*$/u,m=>Array.from(clean(s)).length>n?'':m).trim();
 function extract(html){
  // Never attach untrusted markup to a live document or request its resources.
  const template=document.createElement('template');
  template.innerHTML=html;
  const doc=template.content;
  doc.querySelectorAll('script,style,noscript,template,svg,nav,footer,form,[hidden],[aria-hidden="true"]').forEach(n=>n.remove());
  const main=doc.querySelector('main,article')||doc;
  const text=tag=>clean(main.querySelector(tag)?.textContent);
  return {heading:text('h1'),sub:text('h2'),title:clean(doc.querySelector('title')?.textContent),
   summary:[...main.querySelectorAll('p')].map(p=>clean(p.textContent)).find(s=>s.length>=40)||'',
   body:main.textContent};
 }
 function draft(page,url){
  const h1=shorten(page.heading||page.sub||page.title,100);
  if(!h1)return null;
  const title=shorten(h1,60),description=shorten(page.summary,155);
  const schema={'@context':'https://schema.org','@type':'WebPage',url,name:h1};
  if(description)schema.description=description;
  return {title,description,h1,schema:JSON.stringify(schema,null,2).replaceAll('<','\\u003c')};
 }
 function scenario(impressions,ctr,target){
  if([impressions,ctr,target].some(v=>!String(v).trim()||!Number.isFinite(+v)||+v<0)||
    !Number.isSafeInteger(+impressions)||+ctr>100||+target>100)return null;
  return Math.round(+impressions*(+target- +ctr)/100);
 }
 function trend(visits,orders,now,sales){
  if(![visits,orders,now,sales].every(n=>Number.isSafeInteger(n)&&n>=0)||!visits||orders>visits||sales>now)return null;
  const traffic=(now-visits)*orders/visits;
  return {traffic,rate:sales-orders-traffic,total:sales-orders};
 }
 function topics(content,competitors,selected){
  const own=new Set(words(content)),counts=new Map(),seen=new Set();
  if(!Array.isArray(competitors)||competitors.length>10)throw Error('INPUT');
  for(const row of competitors){
   const u=new URL(row.url);u.hash='';
   if(!['https:','http:'].includes(u.protocol)||u.username||u.password||seen.has(u.href)||u.href===new URL(selected).href||
      !Array.isArray(row.keywords)||row.keywords.length>200)throw Error('INPUT');
   seen.add(u.href);
   const phrases=new Set();
   for(const term of row.keywords){
    if(typeof term!=='string'||!clean(term)||term.length>180)throw Error('INPUT');
    const key=words(term).join(' ');
    if(words(key).some(w=>!own.has(w)))phrases.add(key);
   }
   for(const key of phrases)counts.set(key,(counts.get(key)||0)+1);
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
  if(!own.size)return out;
  for(const snapshot of snapshots){
   if(!snapshot.query||seen.has(snapshot.query))continue;
   seen.add(snapshot.query);
   if(snapshot.corrected)continue;
   const terms=new Set(words(snapshot.query));
   const coverage=set=>[...terms].filter(w=>set.has(w)).length;
   const rows=[],counts=new Map();
   for(const entry of snapshot.rows){
    if(!entry.host||!entry.title||!Number.isInteger(entry.rank)||entry.rank<1||entry.rank>10)continue;
    const values=new Set(words(entry.title));
    rows.push({...entry,hits:coverage(values)});
    for(const term of values)if(term.length>=3&&!own.has(term))counts.set(term,(counts.get(term)||0)+1);
   }
   if(rows.length)out.push({query:snapshot.query,at:snapshot.at,total:terms.size,own:coverage(own),rows,
    gaps:[...counts].filter(([,n])=>n>=2).sort((a,b)=>b[1]-a[1]).slice(0,10)});
  }
  return out;
 }
 const api={compareTitles,extract,draft,scenario,trend,topics,intent};
 if(typeof module!=='undefined')module.exports=api;else root.AIVClientInsights=api;
})(globalThis);
