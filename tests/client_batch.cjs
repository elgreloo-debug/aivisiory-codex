'use strict';
const assert=require('node:assert/strict');
const {modes,matches,create,nextReports,tasks,headingReading,compare,exportTable}=require('../public/assets/js/client-batch.js');
const input={url_id:8,url:'https://example.org/item?sku=1',html:'<p>Tea</p>',project:7};
const result=service=>({id:1,url_id:input.url_id,page_url:input.url,result:{service,url:input.url,project_id:7,version:'v1',scope:'SELECTED_SUPPLIED_PAGE',source:'USER_SUPPLIED_HTML',billing_status:'NOT_BILLABLE',status:'PARTIAL',checks:[{code:'TITLE',status:'ISSUE'}],recommendations:[{problem:'title',priority:'P1',evidence:{rule:'MISSING_TITLE'}}]}});
const reading={url:input.url,source:'LIVE_HTML',data_provenance:{page_html:'CAPTURE_BOUND_HTML',http_observed_at:'2026-12-01T12:00:00Z'},
 canonical_factor_report:{factors:{B03:{status:'NEEDS_REVIEW',evidence:{h1_count:0}}}}};
assert.equal(headingReading(reading,input.url).readings.headings,0);
assert.equal(headingReading(reading,input.url+'x'),null);
assert.equal(headingReading({...reading,source:'HTTP_STATUS_ONLY'},input.url),null);
assert.equal(headingReading(null,input.url),null);
reading.data_provenance.http_observed_at='2026-02-30T12:00:00Z';
assert.equal(headingReading(reading,input.url),null);
(async()=>{
 const page={service:'page_seo'}, saved=result(page.service);
 assert(matches(input,page,saved));
 for(const invalid of [{url_id:9},{url_id:[8]},{url_id:null},{page_url:input.url+'2'},{page_url:null}]){
  assert.equal(matches(input,page,{...saved,...invalid}),false,JSON.stringify(invalid));
 }
 const interrupted=create(input);
 let current=true;
 await interrupted.run(async(s,id)=>{current=false;return result(id);},()=>{},()=>current);
 assert(interrupted.rows.every(r=>r.state==='waiting'&&!r.saved));
 await interrupted.run(async(s,id)=>result(id),()=>{},()=>true);
 assert(interrupted.rows.every(r=>r.state==='done'));
 const errors=create(input);
 await errors.run(async()=>{throw {status:422};},()=>{},()=>true);
 assert(errors.rows.every(r=>r.state==='failed'&&r.error===422));
 const b=create(input);let calls=0;
 const send=async(s,id)=>{calls++;if(calls===2)throw Error('secret');return result(id);};
 const run=fn=>b.run(fn,()=>{},()=>true);
 await Promise.all([run(send),run(send)]);
 assert.equal(calls,12);assert.equal(b.rows.filter(r=>r.state==='failed').length,1);
 assert(!JSON.stringify(b.rows).includes('secret'));
 await run(send);assert.equal(calls,13);assert.equal(tasks(b.rows).length,1);
 const before=structuredClone(b.rows);
 b.rows[0].saved.id=2;
 b.rows[0].saved.result.checks[0].status='PASS';
 assert.equal(compare(before,b.rows)[0].fixed,true);
 const repeated={scope:{...input,catalog:{fix_verification:{}}},rows:b.rows};
 const verify=prior=>nextReports(repeated,'',prior).find(row=>row.service==='fix_verification');
 assert.deepEqual(verify(before).data,{report_id:1,html:input.html});
 assert.equal(verify([]),undefined);
 assert.equal(verify([...before,...before]),undefined);
 assert.equal(verify(b.rows),undefined);
 for(const tamper of [r=>r.saved.url_id=9,r=>r.saved.page_url+='2',r=>r.saved.id=2,r=>r.saved.result.version='v2',
  r=>r.saved.result.service='content',r=>r.saved.result.project_id=8,r=>r.state='failed',r=>r.page=false,
  r=>r.data={html:input.html,http_evidence:{}},r=>r.saved.result.checks.push(r.saved.result.checks[0])]){
  const wrong=structuredClone(before);tamper(wrong[0]);assert.deepEqual(compare(wrong,b.rows),[]);assert.equal(verify(wrong),undefined);
 }
 // The local summary must not claim a fix caused by an updated label algorithm.
 const older=structuredClone(before),newer=structuredClone(b.rows);
 for(const row of [older[0],newer[0]])row.saved.result.checks[0].code='FORM_LABELS';
 newer[0].saved.result.detail={diagnostics:{rule_version:'labels-v2'}};
 assert.deepEqual(compare(older,newer),[]);
 older[0].saved.result.detail={diagnostics:{rule_version:'labels-v1'}};
 assert.deepEqual(compare(older,newer),[]);
 older[0].saved.result.detail.diagnostics.rule_version='labels-v2';
 assert.equal(compare(older,newer)[0].fixed,true);
 before[0].saved.result.url+='2';assert.equal(compare(before,b.rows).length,0);
 const stop=create(input);
 await stop.run(async()=>{throw {status:429};},()=>{},()=>true);
 assert.equal(stop.rows.filter(r=>r.state==='waiting').length,11);
 await stop.run(async(s,id)=>{const out=result(id);out.result.url+='2';return out;},()=>{},()=>true);
 assert(stop.rows.every(r=>r.state==='failed'));
 const csv=exportTable([[' =HYPERLINK(1)','a"b']],false);
 assert(csv.includes("' =")&&csv.includes('a""b'));
 assert(exportTable([['<b>&']],true).includes('&lt;b&gt;&amp;'));
 assert.throws(()=>create({...input,html:''}));
 console.log('PASS 12 modes, double click, selective retry, rate limit, scope, comparison, deduplication and safe exports');
})().catch(e=>{console.error(e);process.exitCode=1;});
