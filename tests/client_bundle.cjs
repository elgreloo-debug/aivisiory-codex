'use strict';
const assert=require('node:assert/strict');
const {modes,plan,matches}=require('../public/assets/js/client-batch.js');
const catalog=Object.fromEntries(require('../config/services.json').flatMap(x=>[x,...(x.features||[])]).map(x=>[x.id,x]));
const {inputs,url}=require('./fixtures/service_inputs_v276.json');
const scope={project:7,url_id:9,url,html:inputs.page_seo.html};
const make=(inputs,over={})=>plan(JSON.stringify({inputs,url,project_id:7,...over}),scope,catalog);
for(const id of ['gsc','gsc_queries'])inputs[id].rows=inputs[id].rows.filter(row=>row.url===url);
const full=make({...inputs,history:{}});
assert.equal(full.rows.length,39);
assert.deepEqual(full.missing,[]);
assert.equal(make({}).rows.length,12);
assert.equal(make({}).missing.length,27);
assert.throws(()=>make({}, {project_id:8}));
assert.throws(()=>make({}, {url:url+'?x'}));
assert.throws(()=>make({gsc:{rows:[{url:url+'?x'}]}}));
assert.throws(()=>make({monitoring:{schedule:{}}}));
assert.throws(()=>make({rank_tracking:{rows:[{url:'https://elsewhere.example'}]}}));
assert.throws(()=>make({page_seo:{html:'wrong'}}));
assert.throws(()=>make({fake:{}}));
const row=full.rows.find(x=>x.service==='ai_mentions');
const saved={id:2,url_id:9,page_url:url,result:{service:row.service,url:null,scope:'SUPPLIED_DATASET',project_id:7,billing_status:'NOT_BILLABLE',status:'PARTIAL'}};
assert(matches(scope,row,saved));
assert(!matches(scope,row,{...saved,url_id:10}));
assert(!matches(scope,row,{...saved,page_url:url+'?x'}));
console.log('PASS bundle 35 services + 4 modes, URL and project validation, datasets and schedule exclusion');
const {preview}=require('../public/assets/js/client-batch.js');
const prices=Object.fromEntries(full.rows.map(r=>[r.service,10]));
assert.equal(preview(full.rows,prices),390);
assert.equal(preview(full.rows,{...prices,gsc:0}),null);
assert.equal(preview(full.rows,{...prices,gsc:null}),null);
assert.equal(preview(full.rows,{...prices,gsc:1.5}),null);
console.log('PASS verified cents only, incomplete or invalid tariff withheld');
{
 const dates=['2026-12-01','2026-12-02','2026-12-03'];
 const period={start:dates[0],end:dates[2]};
 const gsc={...period,rows:dates.map((date,i)=>({...inputs.gsc.rows[0],date,clicks:3-i}))};
 const ga4={...period,rows:dates.map((date,i)=>({...inputs.ga4.rows[0],date,sessions:i+10}))};
 const enable={derive_from_google:true,fix_date:dates[1]};
 const data=make({gsc,ga4},enable);
 assert.equal(data.derived.length,7);
 const get=id=>data.rows.find(r=>r.service===id).data;
 assert.equal(get('post_fix_impact').baseline.gsc.clicks,3);
 assert.equal(get('post_fix_impact').ga4.sessions,12);
 const extend=x=>({...x,end:'2026-12-04',rows:x.rows.concat({...x.rows[2],date:'2026-12-04'})});
 for(const i of [1,2]){
  const impact=make({gsc:extend(gsc),ga4:extend(ga4)},{...enable,fix_date:dates[i]}).rows.find(r=>r.service==='post_fix_impact').data;
  assert.equal(impact.change_date,dates[i]);
  assert.equal(impact.baseline.ga4.sessions,9+i);
  assert.equal(impact.ga4.sessions,12);
  assert.equal(impact.current_period.start,impact.current_period.end);
 }
 assert.equal(get('conversion_opportunities').ga4.sessions,33);
 assert.equal(get('decline_detection').history[2].value,1);
 assert.equal(make({gsc,ga4}).derived.length,0);
 for(const fix_date of [dates[0],'2026-02-30'])assert.throws(()=>make({gsc,ga4},{...enable,fix_date}));
 for(const patch of [{clicks:2000},{url:url+'/'},{date:'2026-02-30'},{device:'mobile'}])
  assert.throws(()=>make({gsc:{...gsc,rows:[{...gsc.rows[0],...patch}]}},{derive_from_google:true}));
 assert.throws(()=>make({gsc,ga4:{...ga4,rows:ga4.rows.concat(ga4.rows[0])}},enable));
 assert.throws(()=>make({gsc,ga4:{...ga4,end:dates[1]}},enable));
 assert.equal(make({gsc:{...gsc,rows:gsc.rows.slice(1)},ga4},{derive_from_google:true}).derived.length,3);
 assert(!make({gsc,ga4,ctr_opportunities:inputs.ctr_opportunities},enable).derived.includes('ctr_opportunities'));
 console.log('PASS page-bound Google derivation, seven reports, gaps, duplicates, before/after windows');
}
{
 const {lighthouseBundle}=require('../public/assets/js/client-batch.js');
 const lab={requestedUrl:url,finalUrl:url,lighthouseVersion:'13.0',fetchTime:'2025-01-02T00:10:30.111Z',
  categories:{performance:{score:0}},audits:{private:'DO_NOT_SAVE'}};
 const raw=JSON.stringify(lab);
 const out=lighthouseBundle(raw,'',scope);
 const audits={'largest-contentful-paint':{numericUnit:'millisecond',numericValue:1234},
  'cumulative-layout-shift':{numericUnit:'unitless',numericValue:0},
  'total-blocking-time':{numericUnit:'millisecond',numericValue:-1},
  'first-contentful-paint':{numericUnit:'seconds',numericValue:3}};
 let view;
 assert.equal(lighthouseBundle(JSON.stringify({...lab,audits}),'',scope,(score,metrics)=>{view={score,metrics};}),out);
 assert.deepEqual(view,{score:0,metrics:{LCP:1234,CLS:0}});
 const bound=lighthouseBundle(JSON.stringify({...lab,audits,configSettings:{formFactor:'mobile',throttlingMethod:'simulate'}}),'',scope);
 const response={numericUnit:'millisecond',numericValue:933.61,
  details:{items:[{url,responseTime:933.61}],overallSavingsMs:833.61}};
 const timed=patch=>JSON.parse(lighthouseBundle(JSON.stringify({...lab,
  configSettings:{formFactor:'desktop',throttlingMethod:'simulate'},
  audits:{'server-response-time':{...response,...patch}}}),'',scope)).inputs.pagespeed.lighthouse.metrics;
 assert.deepEqual(timed({}),{response_ms:933.61});
 assert.deepEqual(timed({numericValue:0,details:{items:[{url,responseTime:0}]}}),{response_ms:0});
 for(const patch of [{numericUnit:'second'},{numericValue:833.61},{scoreDisplayMode:'error'},
  {details:{items:[{url:url+'other',responseTime:933.61}]}},{details:{items:[]}},
  {details:{items:[null]}},{details:{items:[...response.details.items,...response.details.items]}}])
  assert.deepEqual(timed(patch),{});
 const imported=JSON.parse(bound).inputs;
 assert.deepEqual(imported.pagespeed.lighthouse.metrics,{LCP:1234,CLS:0});
 assert.equal(make(imported).rows.find(r=>r.service==='pagespeed').page,true);
 imported.pagespeed.lighthouse.url+='2';
 assert.throws(()=>make(imported));
 assert(!out.includes('DO_NOT_SAVE'));
 assert.equal(JSON.parse(out).inputs.pagespeed.lighthouse_performance,0);
 assert.equal(lighthouseBundle(JSON.stringify({lighthouseResult:lab}),'',scope),out);
 assert.throws(()=>lighthouseBundle(raw,out,scope));
 for(const patch of [{requestedUrl:url+'x'},{finalUrl:url+'x'},{finalDisplayedUrl:url+'x'},
    {fetchTime:'2025-02-30T00:00:00Z'},{runtimeError:{code:'FAILED'}},{categories:{performance:{score:1.01}}}])
   assert.throws(()=>lighthouseBundle(JSON.stringify({...lab,...patch}),'',scope));
 console.log('PASS exact Lighthouse URL, scope and date, duplicate exclusion and redaction');
}
{
 const {backlinkBundle}=require('../public/assets/js/client-batch.js');
 const row={url_to:url,url_from:'https://other.test/page',is_lost:false,dofollow:true,extra:'omit-me'};
 const build=(items,total=items?.length??0)=>JSON.stringify({status_code:20000,tasks:[{status_code:20000,
  path:['v3','backlinks','backlinks','live'],data:{target:url},result:[{target:url,items,total_count:total,items_count:items?.length??0}]}]});
 const read=(raw,prior='')=>backlinkBundle(raw,prior,scope,Date.now());
 const good=read(build([row],15));
 assert(!good.includes('omit-me'));
 const data=plan(good,scope,catalog).rows.find(r=>r.service==='backlinks').data;
 assert.equal(data.rows[0].nofollow,false);
 assert.equal(data.complete,false);
 assert.equal(read(build(null)),null);
 assert.throws(()=>read(build(null,2)));
 assert.throws(()=>read(build([row]),good));
 assert.throws(()=>read(build([row,row])));
 for(const patch of [{url_to:url+'wrong'},{url_from:url},{is_lost:true},{url_from:'https://a.test/?key=1'},{dofollow:1}])
  assert.throws(()=>read(build([{...row,...patch}])));
 console.log('PASS scoped backlink sample, empty response, redaction, duplicates and relations');
}
{
 const {linkResponseBundle}=require('../public/assets/js/client-batch.js');
 const row={url:'https://example.org/coffee',status:200,observed_at:'2025-05-12T09:15:00Z',headers:'private'};
 const pack={url,project_id:scope.project,inputs:{history:{}}};
 const add=(rows,o={},prior=pack)=>linkResponseBundle(JSON.stringify({page_url:url,link_responses:rows,...o}),JSON.stringify(prior),scope);
 const next=add([row]);
 assert(!next.includes('private'));
 assert.deepEqual(JSON.parse(next).inputs.history,{});
 assert.equal(plan(next,scope,catalog).rows.find(r=>r.service==='broken_links').data.html,scope.html);
 assert.throws(()=>add([row],{page_url:url+'?other'}));
 assert.throws(()=>add([row],{},JSON.parse(next)));
 assert.throws(()=>add([row],{},{...pack,project_id:scope.project+1}));
 for(const rows of [[],[row,row],Array(201).fill(row),[{...row,status:600}],[{...row,url:'https://user:pass@example.org/'}],
  [{...row,observed_at:'2025-02-30T01:00:00Z'}],[{...row,observed_at:'2099-05-05T00:00:00Z'}]])assert.throws(()=>add(rows));
 assert.equal(JSON.parse(add([{...row,status:999}])).inputs.broken_links.link_responses[0].status,999);
 console.log('PASS per-page HTTP observations, redaction, repeated import, scope and invalid rows');
}
