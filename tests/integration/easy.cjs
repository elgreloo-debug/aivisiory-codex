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
  const requests=[];
  p.on('request',r=>{if(r.method()==='POST'||r.url().includes('compare_baseline='))requests.push(r.url().split('?')[0]);});
  const open=async(path,lang)=>{
   const res=await p.goto(base+'/aivisiory/'+path+'?project_id='+PROJECT+'&lang='+lang,{waitUntil:'networkidle'});
   assert.equal(res.status(),200,path);
  };
  async function rejected(field,alert,re){
   const input=p.locator(field),msg=p.locator(alert);
   await p.waitForFunction(sel=>document.querySelector(sel)?.getAttribute('aria-invalid')==='true',field);
   assert.equal(await msg.getAttribute('role'),'alert');
   assert.match(await msg.innerText(),re);
   assert.ok((await input.getAttribute('aria-describedby')).split(' ').includes(alert.slice(1)));
   assert.ok(await input.evaluate(el=>el===document.activeElement),field+' focus');
   const violations=await p.evaluate(async sel=>(await axe.run(document.querySelector(sel).closest('form'),{runOnly:['label','aria-valid-attr-value','aria-valid-attr','aria-roles','aria-input-field-name']})).violations.map(v=>v.id),field);
   assert.deepEqual(violations,[]);
  }
  async function cleared(field,alert){
   assert.equal(await p.locator(field).getAttribute('aria-invalid'),null);
   assert.equal(await p.locator(alert).textContent(),'');
  }
  const file={name:'empty.csv',mimeType:'text/csv',buffer:Buffer.alloc(0)};
  const data={...file,buffer:Buffer.from('query,clicks\nexample,1\n')};
  for(const lang of ['en','ru','ua']){
   await open('batch-imports',lang);
   await p.setInputFiles('#import-file',file);
   await rejected('#import-file','#import-progress',{en:/empty/,ru:/пуст/,ua:/порож/}[lang]);
   await p.setInputFiles('#import-file',data);
   await p.waitForSelector('#import-file:enabled');
   await cleared('#import-file','#import-progress');
   assert.equal(await p.locator('#import-file').getAttribute('aria-describedby'),'import-limits');
   await p.fill('#import-start','2026-01-01');await p.fill('#import-end','2026-01-02');
   for(const value of ['{','null','[]']){
    await p.fill('#import-context',value);await p.click('#import-new');
    await rejected('#import-context','#import-progress',/JSON/);
    await p.fill('#import-context','');await cleared('#import-context','#import-progress');
   }
   await p.fill('#import-end','2025-12-01');await p.click('#import-new');
   await rejected('#import-end','#import-progress',/date|Дата/i);
   console.log(lang,'batch PASS');
   await open('large-datasets',lang);
   await p.setInputFiles('#upload-file',file);
   await p.fill('#upload-start','2026-01-01');await p.fill('#upload-end','2026-01-02');
   await p.click('#upload-begin');
   await rejected('#upload-file','#upload-error',{en:/data rows/,ru:/нет строк/,ua:/рядків/}[lang]);
   await p.setInputFiles('#upload-file',data);await cleared('#upload-file','#upload-error');
   console.log(lang,'large PASS');
   await open('analysis-workspace',lang);
   const form=p.locator('#dataset-comparison-form');
   await form.evaluate(n=>{for(let el=n.parentElement;el;el=el.parentElement)if(el.tagName==='DETAILS')el.open=true;});
   const current='[name=compare_current]';
   await p.fill('[name=compare_baseline]','12');await p.fill(current,'12');
   await p.locator('#dataset-comparison-pdf').evaluate(el=>el.href='/obsolete');
   await form.evaluate(el=>el.requestSubmit());
   await rejected(current,'#dataset-comparison-message',{en:/different/,ru:/разных/,ua:/різні/}[lang]);
   assert.equal(await p.locator('#dataset-comparison-pdf').getAttribute('href'),null);
   await p.fill(current,'13');await cleared(current,'#dataset-comparison-message');
   assert.deepEqual(requests,[]);assert.deepEqual([...issues],[]);
   console.log(lang,'comparison PASS');
  }
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
