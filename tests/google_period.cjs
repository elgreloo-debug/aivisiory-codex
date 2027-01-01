'use strict';
const assert=require('node:assert/strict');
const src=require('node:fs').readFileSync(__dirname+'/../public/assets/js/google-reports.js','utf8');
function part(start,end){
 const i=src.indexOf(start),j=src.indexOf(end,i);
 assert(i>=0&&j>i,start);
 return src.slice(i,j);
}
const cfg={host:'example.org'},url='https://example.org/Page/?ref=ABC';
const {periodQuery,periodValues,query,sourceDay,shiftDay,pacific,periodPanel}=new Function('cfg','url','tr',
 part(' const dateLabel=', ' const sources =')+
 part(' const add =',' function tableRegion')+part(' const within=', ' // Validate the entire response')+
 part(' function validPage',' el(\'direct\').onsubmit')+part(' function periodQuery',' // Generative AI contract')+
 part(' function pageMetrics',' function loadPages')+
 'return {periodQuery,periodValues,query,sourceDay,shiftDay,pacific,periodPanel:function(output,send){'+
 'const ga=true,sequence=1,token=true,key="properties/123",chooser={},check=async()=>{},targetId=1,loading="loading",failure=()=>"error",metricFormat=new Intl.NumberFormat("en");'+
 part('  function periodPanel','  async function refresh(reloadPages')+
 'periodPanel(1,url,key);}}')(cfg,url,a=>a);
// One instant can span two years for the two reports. Use each source's calendar.
const instant=new Date('2027-01-01T05:00:00Z');
assert.equal(sourceDay(instant,pacific),'2026-12-31');
assert.equal(sourceDay(instant,'Europe/Kyiv'),'2027-01-01');
assert.equal(shiftDay('2024-03-01',-1),'2024-02-29');
const range=['2026-12-01','2026-12-28'],key='properties/123',site='sc-domain:example.org';
const [path,ga]=periodQuery(true,key,url,...range);
assert(path.endsWith('/properties/123:runReport'));
assert.deepEqual(ga.dateRanges,[{startDate:range[0],endDate:range[1]}]);
assert.deepEqual(ga.metrics.map(m=>m.name),['sessions','totalUsers','keyEvents','totalRevenue']);
assert.deepEqual(ga.dimensionFilter.andGroup.expressions.map(({filter:f})=>[f.fieldName,f.stringFilter.value,f.stringFilter.caseSensitive,f.stringFilter.matchType]),
 [['hostName',cfg.host,true,'EXACT'],['landingPagePlusQueryString','/Page/?ref=ABC',true,'EXACT'],['sessionDefaultChannelGroup','Organic Search',true,'EXACT']]);
assert.equal(query(true,key,28,url)[1].dimensionFilter.andGroup.expressions[1].filter.fieldName,'pagePathPlusQueryString');
const [,gsc]=periodQuery(false,site,url,...range);
assert.deepEqual(gsc,{startDate:range[0],endDate:range[1],type:'web',dimensionFilterGroups:[{filters:[{dimension:'page',operator:'equals',expression:url}]}]});
for(const args of [[false,'sc-domain:other.org',url,...range],[true,key,'',...range],[true,key,'https://other.org/',...range],[true,key,url,...range.slice().reverse()],[true,key,url,'2026-02-30',range[1]]])assert.throws(()=>periodQuery(...args));
const reply=(...values)=>({metricHeaders:ga.metrics,rows:[{metricValues:values.map(value=>({value}))}],metadata:{currencyCode:'UAH'}});
const good=reply('9','5','0.5','-2');
assert.deepEqual(periodValues(true,good,ga).values,['9','5','0.5','-2']);
for(const bad of [reply('1','1'),reply('-2','1','0','0'),{...good,metricHeaders:ga.metrics.slice().reverse()},{...good,rowCount:3},{error:{}}])assert.throws(()=>periodValues(true,bad,ga));
assert.deepEqual(periodValues(false,{rows:[{clicks:2,impressions:10,ctr:0.2,position:2}]},gsc).values,[2,10,20,2]);
assert.equal(periodValues(false,{},gsc).values,undefined);
class Element{
 constructor(tag){this.tag=tag;this.isConnected=true;this.children=[];}
 append(node){this.children.push(node);}
 replaceChildren(){this.children=[];}
 setAttribute(){}
}
global.document={createElement:t=>new Element(t)};
(async()=>{
 const output=new Element();
 let resolve;
 periodPanel(output,()=>new Promise(r=>{resolve=r;}));
 const [,,line,note,result]=output.children[0].children;
 const [from,to,run]=line.children;
 from.children[0].value=range[0];to.children[0].value=range[1];
 const pending=run.onclick();await Promise.resolve();
 from.children[0].value='2026-12-02';from.children[0].oninput();
 resolve(good);await pending;
 assert.equal(result.children.length,0);assert.equal(note.textContent,'');assert.equal(run.disabled,false);
 const latest=run.onclick();await Promise.resolve();resolve(good);await latest;
 assert.equal(result.children[0].children[3].children[0].textContent,'Revenue · UAH');
 console.log('PASS GA4 organic, exact GSC, scope, shapes, dates, stale response, currency');
})().catch(e=>{console.error(e);process.exitCode=1;});
// Simulate two Merchant pages and verify that the UI distinguishes scope from an empty catalog.
(async()=>{
 const list=new Function('request','shops','cfg','url','tr','status','output','validPage',
  "const version=1,token='test',controller=new AbortController(),mismatch='scope';"+
  part('  async function collect(account,v)','  function authorize()')+
  part('  function display({rows,scanned})','   const problems=rows.filter')+
  '}return async()=>{const result=await collect("accounts/1",1);if(!result.rows.length)display(result);return result;}');
 const pages=[],status={};
 const check=list(async(path,options)=>{
  assert.equal(options.method,'GET');
  assert(path.startsWith('https://merchantapi.googleapis.com/products/v1/accounts/1/products?'));
  return pages.shift();
 },new Map([['accounts/1',cfg]]),cfg,url,t=>t,status,{},()=>true);
 pages.push({});
 assert.equal((await check()).scanned,0);assert.match(status.textContent,/empty catalog/);
 const row={name:'accounts/1/products/abcd',productAttributes:{link:url}};
 pages.push({products:[{...row,archived:true}],nextPageToken:'next'},{products:[{...row,productAttributes:{link:url+'2'}}]});
 assert.deepEqual(await check(),{rows:[],scanned:2});assert.match(status.textContent,/No active products/);
 pages.push({products:[row]});assert.deepEqual((await check()).rows,[row]);
 for(const bad of [{products:null},{error:{}},{products:[{name:'accounts/2/products/a'}]},{nextPageToken:false}]){
  pages.push(bad);await assert.rejects(check);
 }
 console.log('PASS Merchant empty, filtered, exact match, pagination, invalid payload and cross-account isolation');
})().catch(e=>{console.error(e);process.exitCode=1;});
