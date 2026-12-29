'use strict';
// Offline test of the actual browser helpers; no DOM, tokens or network.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const js=fs.readFileSync(path.join(__dirname,'../public/assets/js/google-reports.js'),'utf8');
const start=js.indexOf('// Generative AI contract:');
const end=js.indexOf('// End generative AI contract.');
assert.ok(start>=0&&end>start);
const {generativeRequest,generativeMetrics}=vm.runInNewContext(js.slice(start,end)+'\n;({generativeRequest,generativeMetrics})');
const plain=value=>JSON.parse(JSON.stringify(value));
const filters=[{filters:[{dimension:'page',operator:'equals',expression:'https://example.com/guide'}]}];
const original={startDate:'2025-10-01',endDate:'2026-12-28',type:'web',dataState:'all',dimensionFilterGroups:filters};
const copy=plain(original);
const expected={startDate:'2026-05-18',endDate:'2026-12-28',type:'web',scope:'generativeAi',dimensionFilterGroups:filters};
assert.deepEqual(plain(generativeRequest(original)),expected);
assert.deepEqual(original,copy);
assert.equal(generativeRequest({...original,endDate:'2026-05-17'}),null);
assert.equal(generativeRequest({...original,startDate:'2026-12-01'}).startDate,'2026-12-01');
assert.deepEqual(plain(generativeMetrics({rows:[{clicks:420,impressions:12500,ctr:0.0336}]})),[420,12500,3.36]);
assert.deepEqual(plain(generativeMetrics({rows:[{clicks:0,impressions:0,ctr:0}]})),[0,0,0]);
assert.equal(generativeMetrics({}),null);
assert.equal(generativeMetrics({rows:[]}),null);
for(const bad of [null,[],{error:{}},{rows:null},{rows:[{},{}]},{rows:[null]},
 {rows:[{clicks:-1,impressions:10,ctr:0}]},{rows:[{clicks:1,impressions:1.5,ctr:0.5}]},
 {rows:[{clicks:'1',impressions:100,ctr:0.01}]},{rows:[{clicks:1,impressions:100,ctr:1.1}]},
 {rows:[{clicks:1,impressions:100,ctr:NaN}]},{rows:[{clicks:1,impressions:100,ctr:0.01,keys:['https://other.example/']}]},
 {rows:[{clicks:10,impressions:100,ctr:0.95}]},{rows:[{clicks:1,impressions:0,ctr:0}]},
 {rows:[{clicks:0,impressions:0,ctr:0.1}]},{rows:[{clicks:101,impressions:100,ctr:1}]}]) {
 assert.throws(()=>generativeMetrics(bad));
}
// A standard report's position is never added to the AI metric result.
assert.deepEqual(plain(generativeMetrics({rows:[{clicks:1,impressions:100,ctr:0.01,position:9}]})),[1,100,1]);
assert.deepEqual(plain(generativeMetrics({rows:[{clicks:1,impressions:3,ctr:0.3333}]})),[1,3,33.33]);
console.log('Google generative AI contract: PASS (offline, 27 assertions)');
