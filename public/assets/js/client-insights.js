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
  const day=(page.date||'').split('T')[0];
  const timestamp=Date.parse(day);
  const dated=/^\d{4}-\d{2}-\d{2}$/.test(day)&&Number.isFinite(timestamp)&&timestamp<=Date.now()&&new Date(timestamp).toISOString().slice(0,10)===day;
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
 const api={entities,entityGaps,citation,compareTitles,extract,draft,scenario,trend,topics,intent};
 if(typeof module!=='undefined')module.exports=api;else root.AIVClientInsights=api;
})(globalThis);
