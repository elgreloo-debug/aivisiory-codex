'use strict';
const test=require('node:test'),assert=require('node:assert/strict'),vm=require('node:vm');
const js=require('node:fs').readFileSync(__dirname+'/../public/assets/js/google-reports.js','utf8');
function part(from,to){
 const i=js.indexOf(from),j=js.indexOf(to,i);
 assert.ok(i>=0&&j>i);return js.slice(i,j);
}
const code=part(' function readReport(',' function share(').split(' const combine=')[0]+
 part(' function validPage(',' el(\'direct\').onsubmit')+
 part(' function pageMetrics(','\n paint();\n const setup=')+'\n({pageMetrics,loadPages})';
const gsc=(clicks=4,impressions=100,ctr=.04,position=5.5)=>({keys:['https://one.test/a'],clicks,impressions,ctr,position});
function fixture(){
 const rowsBySource={};
 const helpers=vm.runInNewContext(code,{URL,rowsBySource,cfg:{host:'one.test'},gaNames:['sessions','activeUsers'],
  duration:()=>'',tr:s=>s,loading:'loading',paint(){},combine:()=>[],check:async()=>{},failure:()=>'invalid',
  query:()=>['local',{metrics:[{name:'sessions'},{name:'activeUsers'}]}]});
 return {...helpers,rowsBySource};
}
const ga=(path,count)=>({dimensionValues:[{value:'one.test'},{value:path}],metricValues:[{value:String(count)},{value:'2'}]});
test('GSC percent and average position',()=>assert.deepEqual([...fixture().pageMetrics(false,gsc())],[4,100,4,5.5]));
for(const [label,row] of [['excess clicks',gsc(100001,100000,1)],['impossible rank',gsc(0,10,0,0)],['CTR mismatch',gsc(1,50,.2)]]){
 test(label,()=>assert.equal(fixture().pageMetrics(false,row),null));
}
test('GA4 attributed events and negative revenue',()=>{
 const row={metricValues:['10','8','6','9','20','4','32.6','23','1.75','-4.5'].map(value=>({value}))};
 assert.deepEqual([...fixture().pageMetrics(true,row)],row.metricValues.map(m=>m.value));
});
for(const [name,rows] of [['ga4',[ga('/a',10),ga('/a',12)]],['gsc',[gsc(),gsc(5,100,.05)]]]){
 test(name+' duplicate page rejects whole batch',async()=>{
  const f=fixture();f.loadPages(name,'key',7,async()=>({rows}));
  await new Promise(r=>setImmediate(r));
  assert.equal(f.rowsBySource[name].failed,true);assert.equal(f.rowsBySource[name].rows.size,0);
 });
}
test('GA4 repeated page between offsets preserves first result',async()=>{
 const f=fixture();let i=0;
 f.loadPages('ga4','key',7,async()=>({rowCount:3,rows:i++?[ga('/b',3),ga('/a',14)]:[ga('/a',12)]}));
 await new Promise(r=>setImmediate(r));
 const state=f.rowsBySource.ga4;
 await state.more();
 assert.equal(state.failed,true);assert.equal(state.rows.size,1);
 assert.equal(state.rows.get('https://one.test/a')[0],'12');
});
const nextTurn=()=>new Promise(resolve=>setImmediate(resolve));
function report(path){
 return {rowCount:2,rows:[ga(path,3)],metadata:{timeZone:'Europe/Kyiv',currencyCode:'UAH'},
  dimensionHeaders:[{name:'hostName'},{name:'pagePathPlusQueryString'}],
  metricHeaders:[{name:'sessions'},{name:'activeUsers'}]};
}
for(const [name,alter] of [
 ['row count',d=>d.rowCount++],['timezone',d=>d.metadata.timeZone='UTC'],
 ['currency',d=>d.metadata.currencyCode='USD'],['reordered metrics',d=>d.metricHeaders.reverse()],
 ['dimension mismatch',d=>d.dimensionHeaders.pop()],['malformed metric header',d=>d.metricHeaders=null]
]){
 test('GA4 prevents mixed pages on '+name,async()=>{
  const f=fixture(),pages=[report('/a'),report('/b')];alter(pages[1]);
  f.loadPages('ga4','key',7,async()=>pages.shift());await nextTurn();
  const state=f.rowsBySource.ga4;await state.more();
  assert.equal(state.failed,true);assert.equal(state.rows.size,1);assert.ok(state.rows.has('https://one.test/a'));
 });
}
test('GA4 keeps the same report over two offsets and ignores repeated clicks',async()=>{
 const f=fixture(),offsets=[];
 f.loadPages('ga4','key',7,async(_,body)=>{offsets.push(body.offset);return report(body.offset==='0'?'/a':'/b');});
 await nextTurn();const state=f.rowsBySource.ga4,more=state.more;
 await Promise.all([more(),more()]);await more();
 assert.deepEqual(offsets,['0','1']);assert.equal(state.rows.size,2);
 assert.equal(state.more,null);assert.equal(state.failed,false);
});
test('GA4 does not append relative dates across midnight',async()=>{
 const f=fixture(),pages=[report('/a'),report('/b')];
 const OriginalDate=Date;
 let now=OriginalDate.parse('2026-12-01T23:59:00Z');
 const context={URL,Date:class extends OriginalDate{constructor(...args){super(...(args.length?args:[now]));}},
  rowsBySource:f.rowsBySource,cfg:{host:'one.test'},gaNames:['sessions','activeUsers'],duration:()=>'',tr:s=>s,
  loading:'loading',paint(){},combine:()=>[],check:async()=>{},failure:()=>'invalid',
  query:()=>['local',{metrics:[{name:'sessions'},{name:'activeUsers'}]}]};
 const helpers=vm.runInNewContext(code,context);
 helpers.loadPages('ga4','key',7,async()=>{const d=pages.shift();d.metadata.timeZone='UTC';return d;});
 await nextTurn();now+=120000;
 const state=f.rowsBySource.ga4;await state.more();
 assert.equal(state.failed,true);assert.equal(state.rows.size,1);
});
const contract=()=>vm.runInNewContext(part(' function readReport(',' const combine=')+'\n({reportShape,groupPage})');
const body={metrics:[{name:'sessions'},{name:'activeUsers'}]};
function breakdown(label,overrides={}){
 return {rowCount:2,metricHeaders:body.metrics,dimensionHeaders:[{name:'city'}],
  metadata:{timeZone:'Europe/Kyiv',currencyCode:'UAH'},
  rows:[{dimensionValues:[{value:label}],metricValues:[{value:'12'},{value:'8'}]}],...overrides};
}
const breakdownBody={...body,dimensions:[{name:'city'}]};
test('totals do not interpret a different metric order or an unexpected breakdown',()=>{
 const {reportShape}=contract();
 const totals={metricHeaders:body.metrics,rows:[{metricValues:ga('/x',10).metricValues}]};
 reportShape(totals,true,body);
 assert.throws(()=>reportShape({...totals,metricHeaders:[...body.metrics].reverse()},true,body));
 assert.throws(()=>reportShape(breakdown('A'),true,body));
 assert.throws(()=>reportShape({rows:[gsc()]},false,{}));
});
for(const [reason,change] of Object.entries({
 duplicate:d=>d.rows[0].dimensionValues[0].value='Kyiv',
 field:d=>d.dimensionHeaders=[{name:'country'}],
 extra:d=>d.rows[0].dimensionValues.push({value:'new'}),
 currency:d=>d.metadata.currencyCode='USD',
 timezone:d=>d.metadata.timeZone='UTC',
 count:d=>d.rowCount=99,
 metric:d=>d.metricHeaders=[...body.metrics].reverse(),
 malformed:d=>d.metadata.timeZone={},
})){
 test('reject split breakdown on '+reason+' without discarding the prior page',()=>{
  const {groupPage}=contract(),first=breakdown('Kyiv'),state={seen:new Set(['Kyiv'])};
  state.snapshot=groupPage(first,true,breakdownBody,{},first.metadata).snapshot;
  const second=breakdown('Lviv');change(second);
  assert.throws(()=>groupPage(second,true,breakdownBody,state,first.metadata));
  assert.deepEqual([...state.seen],['Kyiv']);
  assert.deepEqual([...groupPage(breakdown('Lviv'),true,breakdownBody,state,first.metadata).labels],['Lviv']);
 });
}
test('GSC grouped queries reject duplicate, malformed and repeated offsets',()=>{
 const {groupPage}=contract(),query={dimensions:['query']},row={...gsc(),keys:['brakes']};
 for(const rows of [[row,row],[{...row,keys:[]}],[{...row,keys:['q','x']}],[{...row,keys:'bad'}]])
  assert.throws(()=>groupPage({rows},false,query,{}));
 assert.throws(()=>groupPage({rows:[row]},false,query,{seen:new Set(['brakes'])}));
});
