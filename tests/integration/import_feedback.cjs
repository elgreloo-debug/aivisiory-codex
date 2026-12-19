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
  const draft=p.locator('#service-data'),file=p.locator('#service-data-file');
  const run=p.locator('#service-run'),message=p.locator('#service-message');
  const api=base+'/aivisiory/api/local-reports';
  let posts=0;
  p.on('request',request=>{if(request.url()===api&&request.method()==='POST')posts++;});
  const data=value=>JSON.stringify({history:[{date:'2026-01-01',value:100},{date:'2026-01-02',value}]});
  const upload=async(name,bytes)=>{
   await file.setInputFiles({name,mimeType:name.endsWith('.csv')?'text/csv':'application/json',buffer:Buffer.from(bytes)});
   await p.waitForFunction(()=>!document.querySelector('#service-run').disabled);
  };
  for(const lang of ['en','ru','ua']){
   await p.setViewportSize({width:360,height:800});
   await p.goto(base+'/aivisiory/analysis-workspace?project_id='+PROJECT+'&lang='+lang,{waitUntil:'networkidle'});
   const details=p.locator('#service-workbench > details').first();
   if(!await details.evaluate(n=>n.open))await details.locator('summary').first().press('Enter');
   const select=service=>p.selectOption('#service-select',service);
   await select('decline_detection');
   if(!await draft.isVisible())await p.locator('#service-data-label').press('Enter');
   const errors=await p.evaluate(()=>JSON.parse(document.querySelector('#workspace-config').textContent).service_errors);
   const reject=async(name,content,expected)=>{
    const previous=await draft.inputValue(),before=posts;
    await upload(name,content);
    assert.equal(await message.getAttribute('role'),'alert');
    assert.ok(expected&&expected.length>10&&!expected.includes('%s'));
    assert.equal(await message.textContent(),expected);
    assert.equal(await file.getAttribute('aria-invalid'),'true');
    assert.ok((await file.getAttribute('aria-describedby')).split(' ').includes('service-message'));
    assert.ok(await file.evaluate(n=>n===document.activeElement&&n.validity.customError));
    assert.equal(await draft.inputValue(),previous);
    await run.press('Enter');
    assert.equal(posts,before);
   };
   await draft.fill(data(95));
   await reject('blank.json','',errors.file_empty);
   await reject('blank.csv',' \n ',errors.file_empty);
   await reject('header.csv','date,value\n',errors.csv_empty);
   await reject('oversize.json',Buffer.alloc(1048577,32),errors.file_size);
   await reject('format.json',Buffer.from([0xc3,0x28]),errors.file_encoding);
   await reject('rows.csv','date,value\n'+'x,y\n'.repeat(1001),errors.csv_rows.replace('%s','1000'));
   await select('ai_mentions');
   assert.equal(await file.getAttribute('aria-invalid'),null);
   assert.equal(await message.textContent(),'');
   await reject('rows.csv','prompt,answer\n'+'x,y\n'.repeat(101),errors.csv_rows.replace('%s','100'));
   await select('decline_detection');
   await upload('boundary.json',data(78).padEnd(1048576,' '));
   assert.equal(JSON.parse(await draft.inputValue()).history[1].value,78);
   assert.ok(await file.evaluate(n=>n.validity.valid&&!n.hasAttribute('aria-invalid')));
   // Delay this synthetic read until after a user edit, without sleeping.
   await p.evaluate(()=>{
    const original=File.prototype.arrayBuffer;
    File.prototype.arrayBuffer=function(){
     File.prototype.arrayBuffer=original;
     return new Promise(resolve=>{window.finishRead=()=>resolve(new TextEncoder().encode('{"history":[]}').buffer);});
    };
   });
   await file.setInputFiles({name:'delayed.json',mimeType:'application/json',buffer:Buffer.from('{}')});
   assert.ok(await run.isDisabled());
   await draft.fill(data(81));
   await p.evaluate(async()=>{window.finishRead();await Promise.resolve();});
   assert.equal(await draft.inputValue(),data(81));
   assert.equal(await message.textContent(),'');
   assert.ok(await run.isEnabled());
   await upload('good.csv','date,value\n2026-01-01,100\n2026-01-02,80\n');
   assert.equal(JSON.parse(await draft.inputValue()).history[1].value,80);
   for(const manual of [false,true]){
    if(manual)await draft.fill(data(75));
    const [response]=await Promise.all([
     p.waitForResponse(r=>r.url()===api&&r.request().method()==='POST'),
     run.press('Enter')
    ]);
    assert.ok(response.ok(),String(response.status()));
    const report=(await response.json()).saved.result;
    assert.equal(report.source,manual?'USER_SUPPLIED_DATA':'USER_IMPORTED');
    assert.equal(report.detail.alerts[0].current,manual?75:80);
    await p.waitForFunction(()=>!document.querySelector('#service-run').disabled);
   }
   console.log('FEEDBACK',lang,'7 rejections, boundary, stale read, imported and edited origins PASS');
  }
  assert.equal(posts,6);
  assert.equal(issues.size,0,[...issues].join(','));
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
