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
  const mobile=process.env.LOCAL_SUITE==='iphone';
  const p=await browser.newPage(mobile?engines.devices['iPhone 15']:{});
  if(mobile){assert.equal(engine,'webkit');await p.addInitScript(()=>window.addEventListener('touchstart',e=>{if(e.isTrusted)window.touchSeen=true},{capture:true}));console.log('EMULATION iPhone 15');}p.setDefaultTimeout(6000);
  p.on("pageerror",err=>issues.add("PAGE ERROR "+err.message));
  await p.context().addCookies([{name:'PHPSESSID',value:SID,url:base}]);
  await p.route('**/*',route=>new URL(route.request().url()).origin===base?route.continue():route.abort());
  await p.addInitScript({path:require.resolve('axe-core/axe.min.js')});
  for (const {lang,kind,subject,text} of JSON.parse(process.env.MAIL_CASES)) {
   for (const width of [320,1024]) {
    await p.setViewportSize({width,height:760});
    // Plain-text preview, never follow verification links.
    await p.setContent('<meta charset=utf-8><h1></h1><pre style="white-space:pre-wrap;overflow-wrap:anywhere"></pre>');
    await p.evaluate(({subject,text})=>{
     document.querySelector('h1').textContent=subject;
     document.querySelector('pre').textContent=text;
    },{subject,text});
    assert.equal(await p.innerText('h1'),subject);
    assert.equal(await p.innerText('pre'),text);
    assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
    console.log('MAIL',lang,kind,width,'PASS');
   }
  }
  const history=[{date:'2026-01-01',value:100},{date:'2026-01-02',value:75}];
  for(const lang of ['ru','ua','en'])for(const service of ['decline_detection','backlinks']){
   await p.setViewportSize({width:mobile?393:360,height:mobile?852:840});
   await p.goto(base+'/aivisiory/analysis-workspace?project_id='+PROJECT+'&lang='+lang);
   const panel=p.locator('#service-workbench > details').first();
   if(!await panel.evaluate(n=>n.open))await panel.locator('summary').first().press('Enter');
   await p.selectOption('#service-select',service);
   if(service==='decline_detection')await p.selectOption('#service-input-branch','1');
   if(!await p.locator('#service-data').isVisible())await p.locator('#service-data-label').press('Enter');
   await p.fill('#service-data',service==='backlinks'?process.env.LINK_CASE:JSON.stringify({history,content_context:{page_url:'https://large.example/new',metric:'clicks',unit:'count',timezone:'UTC',period:'day',complete:true,source:'USER_DECLARED'}}));
   await p.locator('#service-data').blur();
   if(mobile){await p.locator('#service-run').tap();assert.ok(await p.evaluate(()=>window.touchSeen===true));}
   else await p.locator('#service-run').press('Enter');
   const link=p.locator('#service-permalink');
   await link.waitFor({state:'visible'}).catch(async e=>{console.error(lang,service,await p.innerText('#service-message'));throw e;});
   const href=await link.evaluate(n=>n.href);
   const pdf=await p.locator('#service-pdf').evaluate(n=>n.href);
   assert.equal(new URL(pdf).origin,base);
   const res=await p.request.get(pdf,{maxRedirects:0});
   assert.equal(res.status(),200);
   const bytes=await res.body();
   assert.equal(bytes.subarray(0,5).toString(),'%PDF-');
   const compact=s=>s.replace(/\s+/gu,'');
   const pdfText=compact(require('node:child_process').execFileSync('pdftotext',['-','-'],{input:bytes,encoding:'utf8'}));
   await res.dispose();
   let original;
   for(const step of ['live','history']){
    if(step==='history'){
     if(!mobile)await p.setViewportSize({width:1280,height:840});
     await p.goto(href);
    }
    const text=compact(await p.innerText('#service-content'));
    const markers=service==='backlinks'?['F01','F06','F07','F15']:['-25%'];
    for(const marker of markers)assert.ok(text.includes(marker)&&pdfText.includes(marker),lang+' '+service+' '+step+' '+marker);
    const details=(await p.locator('#service-content .evidence-item pre').allTextContents()).map(s=>JSON.parse(s));
    assert.ok(details.length>0);
    if(original)assert.deepEqual(details,original);
    original=details;
    const result=await p.evaluate(async()=>{
     const r=await axe.run(document,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}});
     return [r.passes.length,r.violations.map(x=>x.id),document.documentElement.scrollWidth-innerWidth];
    });
    assert.ok(result[0]>5&&result[2]<=1);
    assert.deepEqual(result[1],[]);
   }
   console.log('JOURNEY',lang,service,'PASS');
  }
  assert.deepEqual([...issues],[]);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
