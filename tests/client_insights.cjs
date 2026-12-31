'use strict';
const assert=require('node:assert/strict');
const {draft,scenario,trend,topics,intent}=require('../public/assets/js/client-insights.js');
const url='https://example.org/item?sku=1';
assert.equal(draft({},url),null);
const d=draft({heading:'Tea </script>',summary:'Чай для дома'},url);
assert(!d.schema.includes('<'));assert.equal(JSON.parse(d.schema).url,url);
assert.equal(scenario('1000','2.5','3.5'),10);
assert.equal(scenario('1000','','3.5'),null);
assert.equal(scenario('1000','3','101'),null);
assert.deepEqual(trend(100,20,50,5),{traffic:-10,rate:-5,total:-15});
assert.equal(trend(0,0,50,1),null);
const rows=[{url:'https://b.example',keywords:['чай','Зелёный чай','зелёный чай']},{url:'https://c.example',keywords:['Зелёный чай']}];
assert.deepEqual(topics('чай',rows,url),[['зелёный чай',2]]);
assert.throws(()=>topics('чай',[...rows,...rows],url));
assert.throws(()=>topics('',[{url,keywords:['tea']}],url));
assert.deepEqual(intent('Як купити чай','чай'),{types:['buy','learn'],missing:['як','купити']});
console.log('PASS copy drafts, CTR scenarios, conversion decomposition, topic gaps and mixed intent');
const {compareTitles}=require('../public/assets/js/client-insights.js');
const serps=[{query:'tea price',rows:[{rank:1,host:'a.org',title:'Tea price price'},{rank:2,host:'b.org',title:'Price of Tea'},{rank:3,host:'',title:'Tea'},{rank:11,host:'c.org',title:'Tea'}]}];
const diff=compareTitles('Tea store',[...serps,...serps]);
assert.equal(diff.length,1);assert.equal(diff[0].rows.length,2);
assert.equal(diff[0].own,1);assert.equal(diff[0].rows[0].hits,2);
assert.deepEqual(diff[0].gaps,[['price',2]]);
assert.deepEqual(compareTitles('Tea store',[{...serps[0],corrected:true},...serps]),[]);
console.log('PASS latest exact query comparison, repeated title terms, redirects and TOP 10 bounds');
const {citation}=require('../public/assets/js/client-insights.js');
const signals=citation({summary:'Text',author:'John',date:'2024-02-30',sources:['/a','https://example.org/b','javascript:void(0)']},url,
 [{code:'H1_COUNT',status:'PASS'},{code:'SCHEMA_SYNTAX',status:'NOT_APPLICABLE'},{code:'NOINDEX_META',status:'ISSUE'}]);
assert.equal(signals.H1_COUNT,true);assert.equal(signals.NOINDEX_META,false);
assert.equal(signals.SCHEMA_SYNTAX,null);assert.equal(signals.dated,false);assert.equal(signals.links,false);
const good=citation({date:'2024-02-29',sources:['https://source.example/']},url,[]);
assert(good.dated&&good.links);
console.log('PASS citation indicators distinguish absent, failed and unknown evidence');
const {entities,entityGaps}=require('../public/assets/js/client-insights.js');
const names=entities(['not json',JSON.stringify({'@graph':[{'@type':'Brand',name:'Acme'},{'@type':'WebPage',name:'Page'}, {'@type':'Product',name:'Green Tea'}]})]);
assert.deepEqual(names.sort(),['Acme','Green Tea']);
assert.deepEqual(entityGaps({entities:names,body:'York New'},[{url:'https://shop.example/item',entities:['Acme','New York','New York']}],url),[['new york',1]]);
assert.throws(()=>entityGaps({body:''},[{url,entities:['X']}],url));
assert.equal((d.head.match(/<\/script>/g)||[]).length,1);
assert(d.body.includes('&lt;/script&gt;'));
assert(draft({heading:'A&B',summary:'"quoted" text'},url).head.includes('&quot;quoted&quot;'));
console.log('PASS schema entities, phrase order, escaped head and body drafts');
const {observed}=require('../public/assets/js/client-insights.js');
const make=(service,rows)=>({service,state:'done',saved:{result:{service,url,scope:'SELECTED_SUPPLIED_PAGE',project_id:7,
 metrics:{clicks:2,impressions:100},detail:{period:{start:'2026-01-01',end:'2026-01-02'},rows}}}});
const a={url,date:'2026-01-01',channel:'organic_search',sessions:100,converted_sessions:10};
const b={...a,date:'2026-01-02',sessions:80,converted_sessions:4};
const scope={url,project:7};
const calc=observed([make('gsc',[a]),make('ga4',[b,a])],scope);
assert.equal(calc.gsc.ctr,2);
assert.deepEqual(calc.ga4.change,{total:-6,traffic:-2,rate:-4});
for(const rows of [[a],[a,a],[a,{...b,channel:'direct'}],[a,{...b,url:url+'?other'}]]){
 assert.deepEqual(observed([make('ga4',rows)],scope),{});
}
assert.deepEqual(observed([make('gsc',[a])],{url,project:2}),{});
console.log('PASS project and URL isolation, GSC CTR, complete equal GA4 windows, duplicates and missing days');

const markets=compareTitles('Tea store',[...serps,{...serps[0],market:'UA/uk'},{...serps[0],market:'US/en'}]);
assert.deepEqual(markets.map(x=>x.market),['US/en','UA/uk']);

const ten=Array.from({length:11},(_,i)=>({host:'site'+i+'.example',rank:i+1,title:i===10?'Outside':'Tea price'}));
const [top]=compareTitles('Tea store',[{query:'tea price',rows:ten}]);
assert.deepEqual(top.rows.map(x=>x.rank),[1,2,3,4,5,6,7,8,9,10]);
assert.equal(top.own,1);
assert.deepEqual(top.gaps,[['price',10]]);
assert.ok(top.rows.every(x=>x.hits===2));
const windowed=(start,end,dates)=>{
 const sample=make('ga4',dates.map((date,i)=>({...(i%2?b:a),date})));
 sample.saved.result.detail.period={start,end};
 return observed([sample],scope);
};
const leap=Array.from({length:14},(_,i)=>new Date(Date.UTC(2024,1,23+i)).toISOString().slice(0,10));
assert.deepEqual(windowed(leap[0],leap[13],leap).ga4.totals,[640,52,620,46]);
assert.deepEqual(windowed('2026-02-30','2026-03-03',['2026-03-02','2026-03-03']),{});
assert.deepEqual(windowed('2026-03-02','2026-03-03',['2026-02-30','2026-03-03']),{});
assert.deepEqual(observed([make('ga4',[a,null])],scope),{});
const incomplete=make('gsc',[a]);
delete incomplete.saved.result.metrics;
assert.deepEqual(observed([null,incomplete,make('ga4',[a,b])],scope),{ga4:calc.ga4});
console.log('PASS full organic top ten, leap day, impossible dates and damaged records');

assert.equal(scenario('1000','2.2','2.25'),1);
assert.equal(scenario('1000','2.25','2.2'),-1);
assert.equal(scenario('1000','2.2','2.24999999999999999'),0);
assert.equal(scenario('1000','2,2','2,25'),1);
assert.equal(scenario('1000','0','100.000000000000000001'),null);
for(const bad of ['0xff','1e3','100.5',true,[100],null])assert.equal(scenario(bad,'0','100'),null);
assert.equal(scenario('100','0','.5'),1);
assert.equal(trend('0x10','1','50','1'),null);
assert.deepEqual(trend('100','20','50','5'),trend(100,20,50,5));
assert.deepEqual(topics('Чай из Китая. Зелёный цвет.',rows,url),[['зелёный чай',2]]);
assert.deepEqual(topics('ЗЕЛЁНЫЙ-чай',rows,url),[]);
assert.throws(()=>topics('coffee',[{url:url+'#intro',keywords:['tea']}],url+'#title'));
for(const date of ['2024-02-29Twrong','2024-02-29T29:00:00Z','2024-02-29T']){
 assert.equal(citation({date},url,[]).dated,false);
}
assert(citation({date:'2024-02-29T10:00:00+02:00'},url,[]).dated);
console.log('PASS decimal CTR boundaries, literal phrases, fragment exclusion and full timestamp validation');
assert.equal(scenario(3,33.33,'50',1),1);
assert.equal(scenario(3,33.33,'50',4),null);
const missingPeriod=make('gsc',[a]);
delete missingPeriod.saved.result.detail.period;
assert.deepEqual(observed([missingPeriod],scope),{});
const dirty=[null,{query:'broken'}, {query:'tea price',rows:[ten[2],null,ten[0],ten[0],{...ten[1],title:'   '},...ten]}];
const [unique]=compareTitles('Tea store',dirty);
assert.deepEqual(unique.rows.map(r=>r.rank),[1,2,3,4,5,6,7,8,9,10]);
assert.deepEqual(unique.gaps,[['price',10]]);
console.log('PASS exact observed click baseline and incomplete or repeated SERP ranks');
{
 const {validateMetadata:check}=require('../public/assets/js/client-insights.js');
 const input=(n,title=' Тест   1 ' )=>JSON.stringify({title,description:'ї'.repeat(n)});
 for(const v of ['','null','[]',input(87),input(89),input(161),input(203),input(90,' '),input(90,'<i>'),input(90,'a'.repeat(66)),input(90,123)])assert.equal(check(v),null);
 assert.equal(check(input(90)).title,'Тест 1');
 assert.equal(check(input(160,'😀'.repeat(65))).description.length,160);
 console.log('PASS AI metadata boundaries, malformed JSON, markup, Unicode');
}
