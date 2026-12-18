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
  await p.addInitScript({path:require.resolve('axe-core/axe.min.js')});
  for(const lang of ['en','ru','ua'])for(const width of [360,1280]){
   await p.setViewportSize({width,height:840});
   for(const route of ['dashboard','analysis-workspace']){
    await p.goto(base+'/aivisiory/'+route+'?project_id='+PROJECT+'&lang='+lang,{waitUntil:'networkidle'});
    assert.equal(await p.locator('html').getAttribute('lang'),lang==='ua'?'uk':lang);
    const audit=async state=>{
     const result=await p.evaluate(async()=>{
      const r=await axe.run(document,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}});
      return {failed:r.violations.flatMap(v=>v.nodes.map(n=>v.id+' '+n.target.join(' '))),passed:r.passes.length};
     });
     assert.ok(result.passed>5);
     for(const issue of result.failed){if(!issues.has(route+' '+issue))console.log('FINDING',route,issue);issues.add(route+' '+issue);}
     console.log('AUDIT',route,state,lang,width,result.passed,result.failed.length);
    };
    if(route==='dashboard'){await p.locator('main').first().waitFor();await audit('loaded');continue;}
    const summary=p.locator('#service-workbench > details > summary').first();
    if(!await p.locator('#service-workbench > details').evaluate(el=>el.open)){
     await summary.focus();await p.keyboard.press('Enter');
    }
    const services=await p.locator('#service-select option').evaluateAll(nodes=>nodes.map(n=>n.value));
    const expected=require('../../config/services.json').flatMap(s=>[s.id,...(s.features??[]).map(f=>f.id)]);
    assert.deepEqual([...services].sort(),expected.sort());
    for(const service of services){
     await p.selectOption('#service-select',service);
     const selector=p.locator('#service-input-branch');
     const count=await selector.count()?await selector.locator('option').count():1;
     for(let branch=0;branch<count;branch++){
      if(count>1)await selector.selectOption({index:branch});
      const label=service+'/'+branch;
      const layout=await p.evaluate(()=>({
       width:document.documentElement.scrollWidth,viewport:window.innerWidth,
       fields:[...document.querySelectorAll('#service-form input,#service-form textarea,#service-form select')].filter(el=>el.getClientRects().length&&el.disabled===false&&!el.labels?.length&&!el.getAttribute('aria-labelledby')&&!el.getAttribute('aria-label')).map(el=>el.id)
      }));
      if(layout.width>layout.viewport+1||layout.fields.length)issues.add(JSON.stringify({label,lang,width,layout}));
      if(!['backlinks','decline_detection'].includes(service))await audit(label);
     }
    }
    for(const service of ['backlinks','decline_detection']){
     await p.selectOption('#service-select',service);
     if(!await p.locator('#service-data').isVisible()){await p.locator('#service-data-label').focus();await p.keyboard.press('Enter');}
     await p.fill('#service-data','{}');
     await p.fill('#service-data','{');
     await p.locator('#service-data').blur();await p.locator('#service-run').press('Enter');
     console.log('FORM',service,await p.evaluate(()=>[document.activeElement.id,document.querySelector('#service-message').getAttribute('role'),document.querySelector('#service-data').value,Array.from(document.querySelectorAll('#service-form :invalid'),n=>n.id)]));
     await audit(service);
     await p.locator('#service-message[role=alert]').waitFor({timeout:4000});
     const msg=await p.locator('#service-message').innerText();
     assert.ok(msg.trim()&&!/^[A-Z_]+$/.test(msg));
     assert.ok(await p.locator('#service-data').evaluate(el=>el===document.activeElement&&el.getAttribute('aria-invalid')==='true'));
    }
   }
  }
  console.log('VIOLATIONS',issues.size);
  for(const issue of issues)console.log('AXE',issue);
  assert.equal(issues.size,0);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
