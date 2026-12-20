'use strict';
const assert=require('node:assert/strict');
const engines=require("playwright-core");
const engine=process.env.UI_ENGINE||"chromium";
assert.ok(["chromium","firefox","webkit"].includes(engine));
const {SID,PROJECT,DASHBOARD_ADDRESS}=process.env;
assert.equal(DASHBOARD_ADDRESS,'127.0.0.1:18235');
const base='http://'+DASHBOARD_ADDRESS;
(async()=>{
 const browser=await engines[engine].launch(engine==="chromium"?{executablePath:process.env.CHROME_BIN}:{});
 console.log("BROWSER",engine,browser.version());
 try{
  const issues=new Set();
  const p=await browser.newPage();p.setDefaultTimeout(15000);
  await p.addInitScript({path:require.resolve('axe-core/axe.min.js')});
  p.on("pageerror",err=>issues.add("PAGE ERROR "+err.message));
  await p.context().addCookies([{name:'PHPSESSID',value:SID,url:base}]);
  await p.route('**/*',route=>new URL(route.request().url()).origin===base?route.continue():route.abort());
  const seen=new Set(),compact=s=>s.replace(/[\s\u00ad]/gu,'');
  for(const {lang,service,data,ids,before,advice} of JSON.parse(process.env.COMPARISONS)){
    await p.setViewportSize({width:360,height:800});
    await p.goto(base+'/aivisiory/analysis-workspace?project_id='+PROJECT+'&lang='+lang);
    const details=p.locator('#service-workbench > details').first();
    if(!await details.evaluate(n=>n.open))await details.locator('summary').first().press('Enter');
    await p.selectOption('#service-select',service);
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
     }
     const visible=compact(await p.innerText('#service-content'));
     const n=before?3:0, shared=before?1:0;
     const tips={
      en:[`Missing phrases: ${n}.`,`Of ${n} missing phrases, ${shared} occur`,`Gaps: ${n}. On multiple pages: ${shared}. On all rival pages: ${shared}.`],
      ru:[`Отсутствующих фраз: ${n}.`,`Из ${n} отсутствующих фраз на двух и более страницах конкурентов встречается ${shared}.`,`Пропуски: ${n}. На нескольких страницах: ${shared}. На всех страницах конкурентов: ${shared}.`],
      ua:[`Відсутніх фраз: ${n}.`,`Із ${n} відсутніх фраз на двох і більше сторінках конкурентів трапляється ${shared}.`,`Пропуски: ${n}. На кількох сторінках: ${shared}. На всіх сторінках конкурентів: ${shared}.`]
     }[lang];
     for(const id of ids){
      const row=p.locator('#service-content .evidence-item').filter({has:p.locator('h5',{hasText:new RegExp('^'+id+'(?: · |$)')})});
      assert.equal(await row.count(),1,id+' '+stage);
      const evidence=JSON.parse(await row.locator('pre').textContent());
      if(service==='schema'){
       assert.equal(evidence.html_sha256,require('node:crypto').createHash('sha256').update(data.html).digest('hex'));
       assert.ok(before?evidence.review_errors>0:evidence.review_errors===0,id);
      }else if(id==='C22'){
       assert.equal(evidence.lab_p75_ms,before?90:50);
       assert.equal(evidence.field_single_ms,0);
      }else{
       assert.equal(evidence.gap_phrases,n);
       if(id==='B27')assert.equal(evidence.matched_phrases,before?1:4);
       if(id==='J07')assert.equal(evidence.pages_with_gaps,before?2:0);
       if(id==='J08')assert.equal(evidence.universal_gaps,shared);
      }
     }
     const expected=[...ids,...(service==='schema'?advice:service==='page_seo'?['lab (n=4) p75 '+(before?90:50)+' ms','field (n=1) 0 ms']:
       service==='content_gaps'?tips.slice(0,2):tips.slice(2))];
     for(const item of expected){
      assert.ok(visible.includes(compact(item)),stage+' '+lang+' '+item);
      assert.ok(compact(text).includes(compact(item)),'PDF '+lang+' '+item);
     }
    }
    console.log('PASS',service,lang,before?'before':'after',report);
  }
  assert.equal(seen.size,24);
  assert.deepEqual([...issues],[]);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
