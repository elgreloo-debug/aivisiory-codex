'use strict';
const assert=require('node:assert/strict');
const engines=require("playwright-core");
const engine=process.env.UI_ENGINE||"chromium";
assert.ok(["chromium","firefox","webkit"].includes(engine));
const {SID,PROJECT,DASHBOARD_ADDRESS}=process.env;
assert.equal(DASHBOARD_ADDRESS,'127.0.0.1:8123');
const base='http://'+DASHBOARD_ADDRESS;
(async()=>{
 const browser=await engines[engine].launch(engine==="chromium"?{executablePath:process.env.CHROME_BIN}:{});
 console.log("BROWSER",engine,browser.version());
 try{
  const issues=new Set();
  const p=await browser.newPage();p.setDefaultTimeout(6000);
  p.on("pageerror",err=>issues.add("PAGE ERROR "+err.message));
  await p.context().addCookies([{name:'PHPSESSID',value:SID,url:base}]);
  await p.route('**/*',route=>new URL(route.request().url()).origin===base?route.continue():route.abort());
  const cases=JSON.parse(process.env.FOUR33);
  const seen=new Set(),compact=s=>s.replace(/[\s\u00ad]/gu,'');
  for(const lang of ['en','ru','ua']){
   for(const [name,data] of Object.entries(cases)){
    const ids=data.html?['A21','E08']:data.site_graph?['A30']:['A14'];
    await p.setViewportSize({width:360,height:800});
    await p.goto(base+'/aivisiory/analysis-workspace?project_id='+PROJECT+'&lang='+lang);
    const details=p.locator('#service-workbench > details').first();
    if(!await details.evaluate(n=>n.open))await details.locator('summary').first().press('Enter');
    await p.selectOption('#service-select',data.html?'broken_links':'technical_seo');
    if(!data.html)await p.selectOption('#service-input-branch',data.site_graph?'2':'1');
    if(data.site_graph)assert.ok((await p.innerText('#service-profile-fields')).includes('content_text'));
    if(!await p.locator('#service-data').isVisible())await p.locator('#service-data-label').press('Enter');
    await p.fill('#service-data',JSON.stringify(data));
    await p.locator('#service-data').blur();
    await p.locator('#service-run').press('Enter');
    const link=p.locator('#service-permalink');
    await link.waitFor({state:'visible'});
    const href=await link.evaluate(n=>n.href);
    const report=new URL(href).searchParams.get('service_report_id');
    assert.ok(report&&!seen.has(report)); seen.add(report);
    const pdf=new URL(await p.locator('#service-pdf').evaluate(n=>n.href));
    assert.equal(pdf.origin,base);
    assert.equal(pdf.searchParams.get('report_id'),report);
    const res=await p.request.get(pdf.href,{maxRedirects:0});
    assert.equal(res.status(),200);
    const text=require('node:child_process').execFileSync('pdftotext',['-','-'],{input:await res.body(),encoding:'utf8'});
    await res.dispose();
    const saved={};
    for(const stage of ['live','reopened']){
     if(stage==='reopened'){
      await p.setViewportSize({width:1280,height:840});
      await p.goto(href);
     }
     assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     for(const id of ids){
      const row=p.locator('#service-content .evidence-item').filter({has:p.locator('h5',{hasText:new RegExp('^'+id+'$')})});
      assert.equal(await row.count(),1,id+' '+stage);
      const evidence=JSON.parse(await row.locator('pre').textContent());
      const advice=(await row.locator('p:not(.muted):not(.factor-limitation)').last().innerText()).replace(/^[^:]+:\s*/,'');
      assert.ok(advice.length>15&&compact(text).includes(compact(advice)),id+' '+name+' '+stage+' '+advice);
      if(stage==='live')saved[id]={advice,evidence};
      else assert.deepEqual({advice,evidence},saved[id]);
      if(id==='A30')assert.equal(evidence.similar_pairs,name==='short'?null:name==='below'?0:1);
      if(id==='A14')assert.equal(evidence.duplicate_occurrences,name==='duplicates'?2:0);
      if(id==='E08')assert.equal(evidence.not_found_observations,name==='missing'?1:0);
      if(id==='A21')assert.equal(evidence.not_found_observations,name==='missing'?2:name==='external'?1:0);
     }
    }
    console.log('FOUR',lang,name,ids.join(','),'PASS');
   }
  }
  assert.equal(seen.size,36);
  assert.equal(issues.size,0,[...issues].join(','));
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
