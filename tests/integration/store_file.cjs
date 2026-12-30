'use strict';
const assert=require('node:assert/strict');
const {chromium}=require('playwright-core');
const {SID,PROJECT,DASHBOARD_ADDRESS,CHROME_BIN,SHOP33}=process.env;
assert.equal(DASHBOARD_ADDRESS,'127.0.0.1:8123');
assert.equal(process.env.AIVISIORY_DISPOSABLE_DB,'YES');
const origin='http://'+DASHBOARD_ADDRESS;
const {html,schema_review:review}=JSON.parse(SHOP33).reference_after;
const merchant={store:true,feed_sku:review.feed_sku,feed_price:review.feed_price,feed_currency:review.feed_currency,
 exports:{M11:review.exports.M11}};
(async()=>{
 const browser=await chromium.launch({executablePath:CHROME_BIN});
 try{
  const page=await browser.newPage({viewport:{width:390,height:844}});
  const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.context().addCookies([{name:'PHPSESSID',value:SID,url:origin}]);
  await page.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
  page.setDefaultTimeout(10000);
  for(const lang of ['en','ru','ua']){
   await page.goto(origin+'/aivisiory/analysis-workspace?project_id='+PROJECT+'&lang='+lang);
   const details=page.locator('#service-workbench > details').first();
   if(!await details.evaluate(n=>n.open)) await details.locator('summary').first().press('Enter');
   await page.selectOption('#service-select','schema');
   const file=page.locator('#service-data-file'),raw=page.locator('#service-data');
   const upload=async data=>{
    await file.setInputFiles({name:'M11.json',mimeType:'application/json',buffer:Buffer.from(JSON.stringify(data))});
    await page.waitForFunction(()=>!document.querySelector('#service-run').disabled);
   };
   await page.fill('#service-html',html);
   const wrong=structuredClone(merchant);
   wrong.exports.M11.manifest.project=String(Number(PROJECT)+1);
   const original=await raw.inputValue();
   await upload(wrong);
   assert.equal(await file.evaluate(e=>e.validity.customError),true,'wrong project was accepted');
   assert.equal(await raw.inputValue(),original);
   await upload(merchant);
   assert.deepEqual(JSON.parse(await raw.inputValue()),{schema_review:merchant});
   assert.equal(await page.inputValue('#service-html'),html);
   assert.equal(await file.evaluate(e=>e.validity.valid),true);
   await page.locator('#service-run').press('Enter');
   const link=page.locator('#service-permalink');
   await link.waitFor({state:'visible'});
   const href=await link.evaluate(n=>n.href);
   assert.ok(new URL(href).searchParams.get('service_report_id'));
   for(const phase of ['shown','saved']){
    if(phase==='saved')await page.goto(href);
    const row=page.locator('#service-content .evidence-item').filter({has:page.locator('h5',{hasText:/^M11(?: · |$)/})});
    const evidence=JSON.parse(await row.locator('pre').textContent());
    assert.equal(evidence.reference_rows,1);
    assert.equal(evidence.provider_verified,false);
    assert.equal(evidence.review_errors,0);
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
   }
   console.log('PASS M11 file, project binding, HTML comparison, saved review',lang);
  }
  assert.deepEqual(errors,[]);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
