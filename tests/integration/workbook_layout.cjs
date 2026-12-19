'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const pw=require('playwright-core');
const engine=process.env.UI_ENGINE||'chromium';
assert.ok(['chromium','firefox','webkit'].includes(engine));
(async()=>{
 const browser=await pw[engine].launch(engine==='chromium'?{executablePath:process.env.CHROME_BIN}:{});
 try{
  const p=await browser.newPage({javaScriptEnabled:true});
  await p.route('**/*',r=>r.abort());
  console.log('BROWSER',engine,browser.version());
  const styles=['public','blog-editorial'].map(name=>fs.readFileSync('public/assets/css/'+name+'.css','utf8')).join('\n');
  const articles=require('../../content/blog/topic_drafts.json');
  assert.equal(articles.length,18);
  for(const {title,locale,body_html,translation_group} of articles){
   assert.ok(!/<script/i.test(body_html));
   await p.setContent('<!doctype html><html lang="'+locale+'"><head><meta charset="utf-8"><title>Preview</title><style>'+styles+'</style></head><body><main><h1></h1>'+body_html+'</main></body></html>');
   await p.locator('h1').evaluate((h,t)=>h.textContent=t,title);
   const summary=p.locator('details > summary').first();
   await summary.focus();
   await summary.press('Enter');
   assert.ok(await summary.evaluate(s=>s.parentNode.open));
   await p.evaluate(()=>document.querySelectorAll('details').forEach(d=>d.open=true));
   for(const width of [360,1280]){
    await p.setViewportSize({width,height:800});
    const result=await p.evaluate(()=>({
     overflow:document.documentElement.scrollWidth>innerWidth+1,
     missing:[...document.querySelectorAll('details li,details summary,.article-cta-primary')].some(el=>!el.innerText.trim()||!el.getClientRects().length),
     rows:document.querySelectorAll('details li').length
    }));
    assert.deepEqual(result,{overflow:false,missing:false,rows:72},translation_group+' '+locale+' '+width+' '+JSON.stringify(result));
   }
   console.log('DRAFT',translation_group,locale,'PASS');
  }
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
