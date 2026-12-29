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
