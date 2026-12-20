'use strict';
const {chromium,firefox,webkit}=require('playwright-core');
const assert=require('node:assert/strict');

(async()=>{
 const engine=process.env.UI_ENGINE||'chromium';
 const browser=await ({chromium,firefox,webkit})[engine].launch(engine==='chromium'?{executablePath:process.env.CHROME_BIN}:{});
 try {
  for(const lang of ['ru','uk','en']){
   const p=await browser.newPage({viewport:{width:375,height:812}});
   await p.route('**/*',route=>route.abort());
   const errors=[];
   p.on('pageerror',error=>errors.push(error.message));
   await p.setContent(`<html lang="${lang}"><body><section id="project-audit" data-host="demo.example" data-project="42">
    <input type="file" id="audit-file"><div id="audit-error"></div><div id="audit-content"></div>
    <span id="audit-source"></span><button id="audit-reset"></button><button id="audit-example"></button>
    <button id="audit-csv"></button></section></body></html>`);
   await p.evaluate(()=>{window.downloadReportCsv=(_,rows)=>{window.rows=rows;};});
   await p.addScriptTag({path:'public/assets/js/project-audit.js'});
   const upload=async data=>{
    const body={project:'42',domain:'demo.example',demo:false,market:'Test',days:7,date:'2026-01-01',...data};
    await p.setInputFiles('#audit-file',{name:'sample.json',mimeType:'application/json',buffer:Buffer.from(JSON.stringify(body))});
    await p.waitForFunction(()=>!document.querySelector('#audit-csv').disabled||document.querySelector('#audit-error').textContent);
   };
   const coverage=async expected=>{
    assert.equal(await p.locator('#audit-csv').isDisabled(),false);
    const summary=await p.locator('#audit-coverage').textContent({timeout:1500});
    assert(summary.includes(expected),summary);
    await p.click('#audit-csv');
    assert(await p.evaluate(text=>window.rows.some(row=>row.includes(text)),summary));
   };
   await coverage('4/4');
   await upload({clicks:0,impressions:0});
   await coverage('0/4');
   await upload({broken:0,cls:0});
   await coverage('2/4');
   await upload({broken:1,inp:201,cls:0.1,lcp:2.5});
   await coverage('4/4');
   assert.equal(await p.locator('#audit-content strong').count(),2);
   for(const invalid of [{domain:'other.example'},{top10:3,tracked:2},{geo:{'   ':[1,0,0]}},{average:0},{market:'a\nb'}]){
    await upload(invalid);
    await p.waitForFunction(()=>document.querySelector('#audit-error').textContent.length>0,null,{timeout:1800});
    assert(await p.locator('#audit-csv').isDisabled());
    assert.equal(await p.locator('#audit-content').textContent(),'');
    await p.click('#audit-reset');
   }
   await coverage('4/4');
   assert.deepEqual(errors,[]);
   await p.close();
   console.log('PASS project audit coverage, zero, missing, invalid, reset and CSV',engine,lang);
  }
 } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exitCode=1;});
