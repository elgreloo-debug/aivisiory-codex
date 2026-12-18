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
  const lang=process.env.LANG32,inputs=JSON.parse(process.env.INPUT32);
  const url=base+'/aivisiory/analysis-workspace?project_id='+PROJECT+'&lang='+lang;
  const audit=async stage=>{
   const result=await p.evaluate(async()=>{
    const r=await axe.run(document,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}});
    return {failed:r.violations.flatMap(v=>v.nodes.map(n=>v.id+' '+n.target.join(' '))),passed:r.passes.length,
      overflow:document.documentElement.scrollWidth-innerWidth};
   });
   assert.ok(result.passed>5);
   if(result.failed.length||result.overflow>1)throw Error(stage+' '+JSON.stringify(result));
  };
  const services=require('../../config/services.json').flatMap(s=>[s.id,...(s.features??[]).map(f=>f.id)]);
  assert.equal(new Set(services).size,39);
  const primary=new Set(services.map(id=>id+(id==='search_intent'?'/html':'/base')));
  const cases=Object.keys(inputs);
  assert.equal(cases.length,51);
  for(const name of primary)assert.ok(cases.includes(name));
  const branch={
   'mobile/base':1,'keyword_recommendations/base':1,'search_intent/base':1,
   'technical_seo/url_inventory':1,'technical_seo/site_graph':2,
   'decline_detection/content_daily':1,'monitoring/schedule':1
  };
  for(const name of cases){
   if(process.env.EXTRA_ONLY==='true'&&primary.has(name))continue;
   const [id]=name.split('/');
   try{
    await p.setViewportSize({width:360,height:840});
    await p.goto(url);
    const details=p.locator('#service-workbench > details').first();
    if(!await details.evaluate(n=>n.open))await details.locator('summary').first().press('Enter');
    await p.selectOption('#service-select',id);
    if(branch[name])await p.selectOption('#service-input-branch',String(branch[name]));
    const data=inputs[name];
    if('report_id' in data)data.report_id=Number(process.env.BASE32);
    const raw=p.locator('#service-data');
    if(!await raw.isVisible())await p.locator('#service-data-label').press('Enter');
    await raw.fill(JSON.stringify(Array.isArray(data)?{}:data));
    await raw.blur();
    if(name==='search_intent/html')await p.fill('#service-query',data.query);
    await p.context().setOffline(true);
    try{
     await p.locator('#service-run').press('Enter');
     const alert=p.locator('#service-message[role=alert]');
     await alert.waitFor({state:'visible'});
     assert.ok((await alert.innerText()).trim());
     assert.equal(await alert.getAttribute('aria-live'),'assertive');
     await audit('offline');
     assert.ok(await p.locator('#service-run').isEnabled());
     assert.ok(!await p.locator('#service-permalink').isVisible());
     assert.deepEqual(JSON.parse(await raw.inputValue()),Array.isArray(data)?{}:data);
    }finally{await p.context().setOffline(false);}
    await p.locator('#service-run').press('Enter');
    await p.waitForSelector('#service-permalink:visible',{timeout:4000});
    const link=p.locator('#service-permalink');
    assert.ok(await link.isVisible(),await p.innerText('#service-message'));
    const href=await link.evaluate(n=>n.href);
    const number=new URL(href).searchParams.get('service_report_id');
    assert.match(number,/^[1-9][0-9]*$/);
    const heading=p.locator('#service-content h3').first();
    assert.ok((await heading.textContent()).includes('#'+number));
    await audit('saved');
    assert.ok(await heading.evaluate(n=>document.activeElement===n),'missing keyboard focus on report');
    const tab=engine==='webkit'?'Alt+Tab':'Tab';
    const jump=p.locator('#service-jump');
    const verifyJump=async(reopened=false)=>{
     const title=await heading.innerText();
     assert.equal(await p.getByRole('region',{name:title,exact:true}).count(),1);
     await p.keyboard.press(tab);
     if(reopened&&id==="decline_detection"){
      assert.equal(await p.evaluate(()=>document.activeElement.id),"service-return-to-form");
      await p.keyboard.press(tab);
     }
     assert.ok(await jump.evaluate(n=>n===document.activeElement&&n.matches(':focus-visible')));
     assert.ok((await jump.innerText()).includes('PDF'));
     await p.keyboard.press('Enter');
     assert.equal(await p.evaluate(()=>document.activeElement.id),'service-permalink');
    };
    await verifyJump();
    for(const key of ['service-pdf','service-csv']){
     await p.keyboard.press(tab);
     assert.equal(await p.evaluate(()=>document.activeElement.id),key);
     assert.ok(await p.evaluate(()=>document.activeElement.matches(':focus-visible')));
    }
    await p.keyboard.press('Shift+'+tab);
    assert.equal(await p.evaluate(()=>document.activeElement.id),'service-pdf');
    const pdf=new URL(await p.locator('#service-pdf').evaluate(n=>n.href));
    assert.equal(pdf.origin,base);
    assert.equal(pdf.searchParams.get('report_id'),number);
    const response=await p.request.get(pdf.href,{maxRedirects:0});
    assert.equal(response.status(),200);
    assert.match(response.headers()['content-type'],/^application\/pdf/);
    const bytes=await response.body();
    assert.equal(bytes.subarray(0,5).toString(),'%PDF-');
    const text=require('node:child_process').execFileSync('pdftotext',['-','-'],{input:bytes,encoding:'utf8'});
    assert.ok(text.trim().length>50&&text.includes('#'+(id==='reports'?process.env.BASE32:number)),'PDF identity');
    await response.dispose();
    await p.setViewportSize({width:1280,height:840});
    await p.goto(href);
    assert.ok((await heading.textContent()).includes('#'+number));
    await audit('reopened');
    await heading.focus();
    await verifyJump(true);
    console.log('PASS',lang,name,bytes.length);
   }catch(e){
    console.log('FAIL',lang,name,e.message.slice(0,300),await p.evaluate(()=>[...document.querySelectorAll('#service-form :invalid')].map(n=>n.id)));
    issues.add(name);
   }
  }
  console.log('ISSUES',[...issues]);
  assert.equal(issues.size,0);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
