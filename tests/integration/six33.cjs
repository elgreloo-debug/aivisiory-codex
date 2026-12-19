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
  await p.addInitScript({path:require.resolve('axe-core/axe.min.js')});
  p.on("pageerror",err=>issues.add("PAGE ERROR "+err.message));
  await p.context().addCookies([{name:'PHPSESSID',value:SID,url:base}]);
  await p.route('**/*',route=>new URL(route.request().url()).origin===base?route.continue():route.abort());
  const cases=JSON.parse(process.env.SIX33);
  const seen=new Set(),compact=s=>s.replace(/[\s\u00ad]/gu,'');
  for(const lang of ['en','ru','ua']){
   for(const [name,data] of Object.entries(cases)){
    const ids=['A02','A20','A29','A34','A15','A16'];
    for(const key of ['desktop','disabled','mobile']){
     const view=data.page_capture[key];if(!view)continue;
     const q=await browser.newPage({javaScriptEnabled:key!=='disabled',viewport:{width:view.width,height:800}});
     try{
      await q.route('**/*',r=>r.abort());
      await q.setContent(data.html,{waitUntil:'load'});
      const main=await q.locator('main').innerText();
      assert.equal(main.includes('Tea'),name==='capture_after'||key==='desktop',key);
      Object.assign(view,await q.evaluate(()=>({html:document.documentElement.outerHTML,width:innerWidth,scroll_width:document.documentElement.scrollWidth})));
     }finally{await q.close();}
    }
    await p.setViewportSize({width:360,height:800});
    await p.goto(base+'/aivisiory/analysis-workspace?project_id='+PROJECT+'&lang='+lang);
    const details=p.locator('#service-workbench > details').first();
    if(!await details.evaluate(n=>n.open))await details.locator('summary').first().press('Enter');
    await p.selectOption('#service-select','page_seo');
    const field=p.locator('#service-field-page_capture');
    assert.equal(await field.getAttribute('aria-labelledby'),'service-label-page_capture');
    const caption=await p.locator('#service-label-page_capture').textContent();
    assert.ok(caption.length>6&&!caption.includes('_')&&caption!=='page capture');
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
     {
      const heading=p.locator('#service-heading');
      const title=await heading.innerText();
      assert.equal(await p.getByRole('region',{name:title,exact:true}).count(),1);
      const audit=await p.evaluate(async()=>{
       const r=await axe.run(document,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}});
       return {passed:r.passes.length,violations:r.violations.map(v=>v.id)};
      });
      assert.ok(audit.passed>5);
      assert.deepEqual(audit.violations,[]);
      if(stage==='reopened')await heading.focus();
      assert.equal(await p.evaluate(()=>document.activeElement.id),'service-heading');
      const tab=engine==='webkit'?'Alt+Tab':'Tab';
      for(const [key,target] of [[tab,'service-jump'],['Enter','service-permalink'],[tab,'service-pdf'],[tab,'service-csv'],['Shift+'+tab,'service-pdf']]){
       await p.keyboard.press(key);
       assert.equal(await p.evaluate(()=>document.activeElement.id),target);
       assert.ok(await p.evaluate(()=>document.activeElement.matches(':focus-visible')));
      }
     }
     for(const id of ids){
      const row=p.locator('#service-content .evidence-item').filter({has:p.locator('h5',{hasText:new RegExp('^'+id+' · ')})});
      assert.equal(await row.count(),1,id+' '+stage);
      const evidence=JSON.parse(await row.locator('pre').textContent());
      const expected=name==='capture_before'?1:name==='capture_partial'&&id!=='A29'?null:0;
      assert.equal(evidence.capture_issues,expected,name+' '+id);
      const summary=await row.locator(".element-counts").innerText();
      assert.ok(summary.length>4&&!summary.includes('_'),summary);
      const advice=(await row.locator('p:not(.muted):not(.factor-limitation)').last().innerText()).replace(/^[^:]+:\s*/,'');
      assert.ok(advice.length>15&&compact(text).includes(compact(advice)),id+' '+name+' '+stage+' '+advice);
      if(stage==='live')saved[id]={advice,evidence,summary};
      else assert.deepEqual({advice,evidence,summary},saved[id]);
     }
    }
    console.log('SIX',lang,name,ids.join(','),'PASS');
   }
  }
  assert.equal(seen.size,9);
  assert.equal(issues.size,0,[...issues].join(','));
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
