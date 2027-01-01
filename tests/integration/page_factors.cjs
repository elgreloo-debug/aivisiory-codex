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
  for(const {lang,service,data,after,source,observed} of JSON.parse(require('node:fs').readFileSync(0,'utf8'))){
    await p.setViewportSize({width:360,height:800});
    await p.goto(base+'/aivisiory/analysis-workspace?project_id='+PROJECT+'&lang='+lang);
    const details=p.locator('#service-workbench > details').first();
    if(!await details.evaluate(n=>n.open))await details.locator('summary').first().press('Enter');
    await p.selectOption('#service-select',service);
    if(!await p.locator('#service-data').isVisible())await p.locator('#service-data-label').press('Enter');
    if(!source&&service!=='page_seo'){
     const fields=data.factor_context;
     delete data.factor_context;
     await p.check('#factor-enabled');
     for(const [key,value] of Object.entries(fields)){
       if(key==='captured_at'&&service==='backlinks')continue;
       const input=p.locator('#factor-'+key);
       if(key==='landing')await input.check();
       else if(key==='goal')await input.selectOption(value);
       else await input.fill(typeof value==='object'?JSON.stringify(value):String(value));
     }
    }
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
    assert.equal((await res.body()).subarray(0,5).toString(),'%PDF-');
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
     const expected=observed?observed:service==='page_seo'?{
       B24:after,J06:after?2:1,J10:after?4:null,J14:after,J16:after,J17:after,J11:after,
       O03:after?95:50,C10:after?60000:-10000,C14:after,C17:after?1800:3700,C18:after?2100:3000,C21:after?0:70,
       B09:!after,B23:after,B30:after,B31:after,D01:after,D02:after,D03:after,D04:after,D10:after,D11:after,
       D13:after,D14:after,D15:after,D16:after,D17:after,D19:after,D20:after,D21:after?20:0,P16:!after,
       B21:after,B32:after,B28:after?true:null,B29:after?2:0,J09:after?[]:['x2 fit'],J12:after?[1,1]:[0,1],
       B07:after?'transactional':'informational',J01:!after,J02:false,J03:after,J04:false,J05:after,
       P04:after?100:50,B08:after,P06:after?[]:['x2 fit'],P08:!after,P11:!after,P13:after?[]:['battery']
     }:source?{O14:true,O17:true,...(service==='ga4'?{P14:after?5:-5,O02:200}:{O01:true,K09:after?4:-1})}:{O15:true,O16:0,...({
      ga4:{O18:after?20:0,H20:after?10:0,H26:after?10:0,P03:after?10:0},
      gsc:{K15:after?-4:1,K16:after?2:1,J19:after,K18:after?null:1},
      backlinks:{O05:true,J13:after?2:1}
     })[service]};
     for(const [id,value] of Object.entries(expected)){
      const row=p.locator('#service-content .evidence-item').filter({has:p.locator('h5',{hasText:new RegExp('^'+id+'(?: · |$)')})});
      assert.equal(await row.count(),1,id+' '+stage);
      const facts=JSON.parse(await row.locator('pre').textContent());
      assert.deepEqual(facts.value,value,id);
      assert.equal(facts.page,'https://example.org/page');
      assert.equal(facts.independently_verified,false);
      const label=value===null?['No estimate','Нет оценки','Немає оцінки']:
       value===true?['Yes','Да','Так']:value===false?['No','Нет','Ні']:null;
      const display=Array.isArray(value)?value.length+(value.length?' · '+value.join(', '):''):value;
      const marker=compact(id+' · '+(label?label[['en','ru','ua'].indexOf(lang)]:display));
      assert.ok(visible.includes(marker),stage+' '+marker);
      assert.ok(compact(text).includes(marker),'PDF '+marker);
      if(process.env.AIVISIORY_FACTOR_SUITE==='answers'){
       assert.equal(facts.engine,'groq');
       assert.equal(facts.provider_verified,false);
       const label=({en:'In this sample',ru:'В этой выборке',ua:'У цій вибірці'})[lang];
       const ratio=({G22:after?'2/2':'1/2',G23:after?'0/1':'1/1',G24:after?'1/1':'0/1',G28:after?'1/2':'1/1'})[id];
       const full=compact(marker+(id==='G24'?'':'%'));
       assert.ok(visible.includes(full)&&compact(text).includes(full),'units '+id);
       const sample=compact(label+' · '+ratio);
       assert.ok(visible.includes(sample)&&compact(text).includes(sample),'sample '+id);
      }
     }
    }
    console.log('PASS',observed?'observed-review':service==='page_seo'?'content-review':source?'source-'+service:service,lang,after?'after':'before',report);
  }
  assert.equal(seen.size,process.env.AIVISIORY_FACTOR_SUITE==='answers'?6:42);
  assert.deepEqual([...issues],[]);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
