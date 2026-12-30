'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs'),vm=require('node:vm'),cp=require('node:child_process');
const checks=JSON.parse(cp.execFileSync('php',['-r',String.raw`
 require 'src/Seo/PageReportPipeline.php';
 $html='<html><head><title>First</title><title>Second</title><meta name="description"><meta name="description"><link rel="canonical" href="/"><link rel="canonical" href="/other"><meta name="robots" content="noindex"><script type="application/ld+json">{</script></head><body><h1>&nbsp;</h1></body></html>';
 $report=AIVisiory\Seo\PageReportPipeline::analyze($html,'https://example.org/item');
 echo json_encode($report['actionable_summary']['findings'],JSON_THROW_ON_ERROR);
`],{encoding:'utf8'}));
const code=fs.readFileSync('public/assets/js/seo-check-text.js','utf8');
assert(!checks.some(row=>row.id==='multiple_canonicals'));
for(const lang of ['en','uk','ru']){
 const context={document:{documentElement:{lang}},window:{}};
 vm.runInNewContext(code,context);
 const {localCheck}=context.window.AIVisioryCheckText;
 for(const id of ['robots_noindex','canonical','title','meta_description','h1','structured_data_json']){
  const row=checks.find(r=>r.id===id);
  assert(row,id);
  const translated=localCheck(row,{});
  for(const key of ['evidence','recommendation']){
   assert(translated[key]);
   assert.equal(translated[key]===row[key],lang==='ru',lang+' '+id+' '+key);
  }
  const custom={...row,recommendation:'Customer comment'};
  assert.equal(localCheck(custom,{}).recommendation,custom.recommendation);
 }
}
console.log('PASS 6 analyzer findings in 3 languages and custom text preservation');
