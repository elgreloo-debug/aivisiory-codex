'use strict';
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const js=fs.readFileSync(process.argv.slice(2).find(arg=>arg!=='--php-evidence')||'public/assets/js/service-workbench.js','utf8');
const start=js.indexOf(' function parseCsv('),end=js.indexOf(' function collectProfileData(',start);
assert(start>0&&end>start);
const parse=vm.runInNewContext(js.slice(start,end)+"\ntext=>normalizeCsv('pagespeed',parseCsv(text))");
const stamp='2026-10-26T08:00:00Z';
let passed=0,failed=0;
function scenario(name,fn){try{fn();passed++;}catch(e){failed++;console.error(name,e.message);}}
function convert(kind,fields){
 const header=['observed_at','kind',...Object.keys(fields)];
 const values=[stamp,kind,...Object.values(fields).map(v=>'"'+String(v).replaceAll('"','""')+'"')];
 return JSON.parse(JSON.stringify(parse(header.join(',')+'\r\n'+values.join(',')+'\r\n')));
}
for(const score of [0,0.49,0.5,0.89,0.9,1])scenario('C06 '+score,()=>assert.deepEqual(convert('lab',{lighthouse_performance:score}),{observed_at:stamp,kind:'lab',lighthouse_performance:score}));
for(const value of ['',-1,1.1])scenario('invalid score '+value,()=>assert.throws(()=>convert('lab',{lighthouse_performance:value}),/CSV_(REQUIRED|NUMBER|VALUE)/));
for(const key of ['lcp_ms','inp_ms','cls','ttfb_ms','fcp_ms']){
 const max=key==='cls'?100:3600000;
 for(const vals of [[0],[max],[2,0,1],Array(1000).fill(0)])scenario(key+' valid',()=>assert.deepEqual(convert('field_samples',{[key]:JSON.stringify(vals),lighthouse_performance:''}),{observed_at:stamp,kind:'field_samples',[key]:vals}));
 for(const vals of [[],[max+1],[-1],[null],['0'],Array(1001).fill(0)])scenario(key+' invalid',()=>assert.throws(()=>convert('field_samples',{[key]:JSON.stringify(vals)}),/CSV_VALUE/));
}
for(const mode of ['lab','field_samples'])scenario(mode+' mixed',()=>assert.throws(()=>convert(mode,{lighthouse_performance:0,cls:'[0]'}),/CSV_VALUE/));
scenario('missing field samples',()=>assert.throws(()=>convert('field_samples',{cls:''}),/CSV_REQUIRED/));
scenario('template',()=>assert.match(js.slice(js.indexOf('const csvTemplates=')),/pagespeed:\['observed_at','kind','lcp_ms','inp_ms','cls','ttfb_ms','fcp_ms','lighthouse_performance'\]/));
console.log({passed,failed});if(failed)process.exitCode=1;
// Use the actual CSV output as the PHP input when the full checkout is available.
if(process.argv.includes('--php-evidence')){
 const {spawnSync}=require('node:child_process');
 const bridge=String.raw`require 'src/Seo/DatasetFactorEvidence.php';
 $data=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
 $r=\AIVisiory\Seo\DatasetFactorEvidence::build('pagespeed',$data);
 echo json_encode(array_intersect_key($r['factors'],array_flip(['C01','C02','C03','C04','C05','C06'])),JSON_THROW_ON_ERROR);`;
 const fields=['lcp_ms','inp_ms','cls','ttfb_ms','fcp_ms','lighthouse_performance'];
 for(const [i,key] of fields.entries()){
  const input=i===5?convert('lab',{[key]:0}):convert('field_samples',{[key]:'[0,0,1,0]'});
  const p=spawnSync('php',['-r',bridge],{input:JSON.stringify(input),encoding:'utf8',timeout:10000});
  if(p.error)throw p.error;
  assert.equal(p.status,0,p.stderr);
  const factors=JSON.parse(p.stdout);
  for(const [j,metric] of fields.entries()){
   const item=factors['C0'+(j+1)];
   assert.equal(item.status,i===j?'OBSERVED':'NOT_MEASURED');
   if(i===j){
    assert.equal(item.evidence[metric],0);
    assert.equal(item.evidence.assessment.band,i===5?'poor':'good');
   }
  }
 }
 console.log('CSV to PHP C01-C06 zero and missing evidence PASS');
}
