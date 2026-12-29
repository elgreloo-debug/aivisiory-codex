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
