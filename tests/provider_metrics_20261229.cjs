'use strict';
const test=require('node:test'),assert=require('node:assert/strict'),vm=require('node:vm');
const js=require('node:fs').readFileSync(__dirname+'/../public/assets/js/service-workbench.js','utf8');
function piece(from,to){
 const i=js.indexOf(' function '+from+'('),j=js.indexOf(' function '+to+'(',i);
 assert.ok(i>=0&&j>i);return js.slice(i,j);
}
const normalize=vm.runInNewContext(js.split('\n').find(s=>s.includes('const calendarDateOk='))+'\n'+
 piece('attributedCountValue','csvRowLimit')+piece('normalizeProviderJson','invalidateFileRead')+
 '\nnormalizeProviderJson',{URL,TextEncoder});
const storeFile=vm.runInNewContext(piece('storeFile','invalidateFileRead')+'\nstoreFile');
const period={start:'2026-12-01',end:'2026-12-10'};
function ga4(currencyCode='USD',totalRevenue='12.30',extra={}){
 const metrics={sessions:'5',totalRevenue,keyEvents:'1.50',conversions:'1.5',sessionsWithKeyEvents:'2',...extra};
 const names=Object.keys(metrics).filter(k=>metrics[k]!==undefined);
 return {provider:'google_ga4',period,request_context:{},response:{metadata:{currencyCode},
  dimensionHeaders:['date','pageLocation','sessionDefaultChannelGroup'].map(name=>({name})),
  metricHeaders:names.map(name=>({name})),rows:[{
   dimensionValues:['20261201','https://one.test/','organic'].map(value=>({value})),
   metricValues:names.map(k=>({value:metrics[k]}))}]}};
}
const reject=(data,service='ga4')=>assert.throws(()=>normalize(service,data),/JSON_PROVIDER_CONTEXT|ATTRIBUTION_PRECISION_LOSS/);
test('equivalent fractions and either event header preserve the native payload',()=>{
 for(const override of [{},{keyEvents:undefined},{conversions:undefined}]){
  const data=ga4('USD','12.30',override),before=JSON.stringify(data);
  const row=normalize('ga4',data).rows[0];
  assert.equal(row.conversions,1.5);assert.equal(row.converted_sessions,2);
  assert.equal(JSON.stringify(data),before);
 }
});
for(const [name,extra] of Object.entries({conflict:{conversions:'1.500001'},precision:{keyEvents:'1.0000001'},
 overcount:{sessionsWithKeyEvents:'6'},array:{sessions:['1']},numeric:{sessions:5},
 huge:{sessions:'1000000000000'},badRevenue:{totalRevenue:'10000000000.01'},badRefund:{totalRevenue:'-10000000000.01'}}))
 test('GA4 rejects '+name,()=>reject(ga4('USD','0',extra)));
for(const [currency,amount,expected] of [['USD','-12.300',-1230],['UAH','10000000000',1e12],['JPY','25.00',25],['KWD','0.001',1]])
 test(currency+' minor units',()=>assert.equal(normalize('ga4',ga4(currency,amount)).rows[0].revenue_cents,expected));
for(const [currency,amount] of [['ZZZ','12'],['JPY','0.1'],['KWD','0.0001']])
 test('reject '+currency+' '+amount,()=>reject(ga4(currency,amount)));
function gsc(){return {provider:'google_gsc',period,request_context:{dimensions:['date','query','page','country']},
 response:{rows:[{keys:['2026-12-01','шини','https://one.test/','ukr'],clicks:2,impressions:3,position:2.4}]}};}
for(const service of ['gsc','gsc_queries','cannibalization']){
 test(service+' accepts zero impressions without reporting a rank',()=>{
  const d=gsc();Object.assign(d.response.rows[0],{clicks:0,impressions:0,position:0});
  assert.equal(normalize(service,d).rows[0].position,null);
 });
 test(service+' rejects impossible counts',()=>{const d=gsc();d.response.rows[0].impressions=1e12+1;reject(d,service);});
 test(service+' rejects blank country',()=>{const d=gsc();d.response.rows[0].keys[3]=' ';reject(d,service);});
}
for(const [service,make] of [['gsc',gsc],['ga4',ga4]]){
 test(service+' handles malformed rows',()=>{const d=make();d.response.rows=[null];reject(d,service);});
 test(service+' rejects inconsistent row count',()=>{const d=make();d.response.rowCount=0;reject(d,service);});
 test(service+' rejects duplicate dimensions',()=>{const d=make();d.response.rows.push(structuredClone(d.response.rows[0]));reject(d,service);});
}
const envelopes=[
 ['error response',d=>d.response.error={code:403}],
 ['null metadata',d=>d.response.metadata=null],
 ['false threshold string',d=>d.response.metadata.subjectToThresholding='false'],
 ['malformed grouping',d=>d.response.metadata.dataLossFromOtherRow=1],
 ['malformed sample',d=>d.response.metadata.samplingMetadatas={n:5}],
 ['conflicting zones',d=>{d.request_context.timezone='UTC';d.response.metadata.timeZone='Europe/Kyiv';}],
 ['invalid completeness',d=>d.request_context.complete='true'],
 ['invalid sampled',d=>d.request_context.sampled=0],
 ['invalid filters',d=>d.request_context.filters='organic'],
 ['negative offset',(d,ga)=>d.request_context[ga?'offset':'startRow']=-1],
 ['empty limit',(d,ga)=>d.request_context[ga?'limit':'rowLimit']='0'],
 ['valid partial report',(d,ga)=>{d.response.rowCount='14';d.request_context[ga?'offset':'startRow']='1';},true],
 ['valid metadata',d=>Object.assign(d.response.metadata,{subjectToThresholding:false,samplingMetadatas:[]}),true]
];
const batch=[];
for(const [service,make] of [['gsc',gsc],['ga4',ga4]]){
 for(const [label,mutate,ok=false] of envelopes){
  const data=make();data.response.metadata??={};mutate(data,service==='ga4');
  batch.push([service,data,ok]);
  test(service+' envelope '+label,()=>ok?assert.equal(normalize(service,data).rows.length,1):reject(data,service));
 }
}
if(process.argv.includes('--php'))test('PHP NativeImport independently verifies all envelope decisions',()=>{
 const source=String.raw`
 require 'src/ServiceWorkbench/NativeImport.php';
 $out=[];
 foreach(json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR) as [$service,$data]){
  try{$result=AIVisiory\ServiceWorkbench\NativeImport::normalize($service,$data);$out[]=count($result['rows'])===1;}
  catch(InvalidArgumentException $e){$out[]=false;}
 }
 echo json_encode($out,JSON_THROW_ON_ERROR);`;
 const result=require('node:child_process').execFileSync('php',['-r',source],{input:JSON.stringify(batch),encoding:'utf8'});
 assert.deepEqual(JSON.parse(result),batch.map(([, ,ok])=>ok));
});
test('invalid pasted Google JSON clears stale rows and blocks submission without rewriting the draft',async()=>{
 const valid=ga4(),bad=ga4('USD','12.30',{conversions:'7'});
 const raw={value:JSON.stringify(valid)},row={value:'',dataset:{profileField:'rows'}},fields={
  'service-data':raw,'service-html':{dataset:{}},'service-select':{value:'ga4'},
  'service-data-file':{checkValidity:()=>true},
  'service-message':{getAttribute:()=>''},'service-profile-fields':{querySelectorAll:()=>[row]}
 };
 let error;const scope={storeFile,c:{project:7},by:id=>fields[id],normalizeProviderJson:normalize,checkHistoryJson(){},
  syncContentFields(){},syncSourceBuilder(){},clearFieldError(){},busy:false,fileLoading:false,fail:e=>error=e};
 const sync=vm.runInNewContext(piece('profileValue','sourceScopeBuilder')+'\nsyncProfileFields',scope);
 sync();assert.equal(JSON.parse(row.value)[0].sessions,5);assert.equal(row.disabled,true);
 raw.value=JSON.stringify(bad);sync();
 assert.equal(row.value,'');assert.equal(raw.value,JSON.stringify(bad));
 const start=js.indexOf("by('service-form').addEventListener('submit',"),end=js.indexOf("const service=by('service-select').value;if(service==='search_intent'",start);
 assert.ok(start>=0&&end>start);
 const submit=vm.runInNewContext('('+js.slice(js.indexOf('async event=>',start),end)+'})',scope);
 await submit({preventDefault(){}});assert.equal(error,'JSON_PROVIDER_CONTEXT');
 raw.value='';sync();assert.equal(row.disabled,false);
});
for(const [service,make] of [['gsc',gsc],['gsc_queries',gsc],['cannibalization',gsc],['ga4',ga4]]){
 test(service+' supports omitted rows without mutating the source or accepting malformed lists',()=>{
  const d=make();delete d.response.rows;
  assert.equal(normalize(service,d).rows.length,0);
  assert.equal(Object.hasOwn(d.response,'rows'),false);
  for(const value of [null,{},'']){d.response.rows=value;reject(d,service);}
 });
}

for(const factor of ['M11','M18','M22']){
 test(factor+' downloads map to the schema field without losing the source bytes',()=>{
  const manifest={factor,project:'7'},item={manifest,json:'{"rows": []}'};
  const review={store:true,exports:{[factor]:item}};
  assert.deepEqual(JSON.parse(JSON.stringify(storeFile('schema',review,7))),{schema_review:review});
  const wrapped={html:'<main>SKU</main>',schema_review:review};
  assert.equal(storeFile('schema',wrapped,7),wrapped);
  assert.deepEqual(JSON.parse(JSON.stringify(storeFile('schema',{html:wrapped.html,...review},7))),wrapped);
  assert.throws(()=>storeFile('schema',review,9),/STORE_FILE_CONTEXT/);
  assert.throws(()=>storeFile('images',review,7),/STORE_FILE_CONTEXT/);
  assert.throws(()=>storeFile('schema',{...wrapped,...review},7),/STORE_FILE_CONTEXT/);
  assert.throws(()=>storeFile('schema',{...review,provider:'google_gsc'},7),/STORE_FILE_CONTEXT/);
  assert.equal(item.json,'{"rows": []}');
 });
}
