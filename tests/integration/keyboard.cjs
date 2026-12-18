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
  const tab=engine==='webkit'?'Alt+Tab':'Tab';
  const active=()=>p.evaluate(()=>document.activeElement.id);
  const catalog=require('../../config/services.json').flatMap(s=>[s.id,...(s.features??[]).map(f=>f.id)]);
  let checked=0;
  for(const lang of ['en','ru','ua']){
   await p.setViewportSize({width:360,height:800});
   await p.goto(base+'/aivisiory/analysis-workspace?project_id='+PROJECT+'&lang='+lang);
   const panel=p.locator('#service-workbench > details').first();
   const summary=panel.locator('summary').first();
   if(!await panel.evaluate(n=>n.open))await summary.press('Enter');
   for(const id of catalog){
    await p.selectOption('#service-select',id);
    const selector=p.locator('#service-input-branch');
    const modes=await selector.count()?await selector.locator('option').count():1;
    for(let k=0;k<modes;k++){
     if(modes>1)await selector.selectOption(String(k));
     if(!await p.locator('#service-data').isVisible())await p.locator('#service-data-label').press('Enter');
     await summary.focus();
     const fields=await p.locator('#service-form').evaluate(form=>Array.from(form.querySelectorAll('select,input,button,textarea,summary'))
      .filter(n=>n.getClientRects().length&&!n.disabled&&n.tabIndex>=0).map(n=>n.id));
     assert.ok(fields.includes('service-data')&&fields.at(-1)==='service-run');
     for(const field of fields){
      await p.keyboard.press(tab);
      assert.equal(await active(),field,lang+'/'+id+'/'+k+' expected '+field);
      const visible=await p.evaluate(()=>{
       const n=document.activeElement,s=getComputedStyle(n);
       return n.matches(':focus-visible')&&((s.outlineStyle!=='none'&&parseFloat(s.outlineWidth)>0)||s.boxShadow!=='none');
      });
      if(!visible)issues.add(id+'/'+field);
     }
     await p.keyboard.press('Shift+'+tab);
     assert.equal(await active(),'service-data');
     console.log('KEYS',lang,id,k,fields.length);
     checked++;
    }
   }
  }
  console.log('FINDINGS',[...issues].join(','));
  assert.equal(issues.size,0);
  assert.equal(checked,138);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
