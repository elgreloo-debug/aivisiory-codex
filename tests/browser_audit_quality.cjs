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
   await p.addStyleTag({path:'public/assets/css/project-audit.css'});
   await p.addScriptTag({path:'public/assets/js/project-audit.js'});
   const upload=async data=>{
    const body={project:'42',domain:'demo.example',demo:false,market:'Test',days:7,date:'2026-01-01',...data};
    await p.setInputFiles('#audit-file',{name:'sample.json',mimeType:'application/json',buffer:Buffer.from(JSON.stringify(body))});
    await p.waitForFunction(()=>!document.querySelector('#audit-csv').disabled||document.querySelector('#audit-error').textContent);
   };
   const checkEvents=async (data,expected)=>{
    await upload(data);
    assert.equal(await p.locator('#audit-error').textContent(),'');
    const section=p.locator('#audit-content dl').nth(1);
    assert.deepEqual((await section.locator('dd').allTextContents()).slice(-3),expected);
    await p.click('#audit-csv');
    const csv=await p.evaluate(()=>window.rows.filter(row=>row[0]==='Google Search Console · GA4'));
    assert.deepEqual(csv.slice(-3).map(row=>row[2]),expected);
   };
   const decimal=lang==='en'?'.':',';
   await checkEvents({keyEvents:'12.34567800',convertedSessions:2,sessions:8},['12'+decimal+'345678','2','25%']);
   await checkEvents({conversions:0.000001,sessions:1},['0'+decimal+'000001','—','—']);
   await checkEvents({conversions:5.5,keyEvents:'5.50',convertedSessions:0,sessions:5},['5'+decimal+'5','0','0%']);
   await checkEvents({keyEvents:0,convertedSessions:0,sessions:0},['0','0','—']);
   await checkEvents({keyEvents:null,convertedSessions:1},['—','1','—']);
   const coverage=async expected=>{
    assert.equal(await p.locator('#audit-csv').isDisabled(),false);
    const summary=await p.locator('#audit-coverage').textContent({timeout:1500});
    assert(summary.includes(expected),summary);
    await p.click('#audit-csv');
    assert(await p.evaluate(text=>window.rows.some(row=>row.includes(text)),summary));
   };
   await coverage('4/4');
   const checkRates=async expected=>{
    const rendered=await p.locator('dl[data-rates] dd').allTextContents();
    assert.deepEqual(rendered,expected);
    await p.click('#audit-csv');
    const exported=await p.evaluate(()=>{
     const groups=[...document.querySelectorAll('dl[data-rates]')].map(dl=>dl.previousElementSibling.textContent);
     return window.rows.filter(row=>groups.includes(row[0])).map(row=>row[2]);
    });
    assert.deepEqual(exported,expected);
   };
   await upload({geo:{A:[10,6,1],B:[30,4,7],C:[0,0,0]},tracked:100,top3:0,top10:15,top20:30,
     top100:50,inOverview:4,overviews:20,referrals:5,sessions:20,submitted:80,indexed:60});
   const fractional=lang==='en'?'13.33%':'13,33%';
   await checkRates(['0%','15%','30%','50%','20%','20%','20%','25%','60%','10%',fractional,
     lang==='en'?'23.33%':'23,33%','—','—']);
   assert.equal(await p.locator('#audit-content dl').last().locator('dd').nth(1).textContent(),'75%');
   await upload({tracked:0,top10:0,overviews:0,inOverview:0,referrals:0,sessions:0,geo:{A:[0,0,0]}});
   await checkRates(Array(10).fill('—'));
   await upload({sessions:10,referrals:0});
   await checkRates([...Array(7).fill('—'),'0%']);
   await upload({clicks:0,impressions:0});
   await coverage('0/4');
   await upload({broken:0,cls:0});
   await coverage('2/4');
   const advice=p.locator('#audit-content details[data-issue]');
   const hypothesis={ru:'Гипотеза',uk:'Гіпотеза',en:'Hypothesis'}[lang];
   const noAdvice=async()=>{
    assert.equal(await advice.count(),0);
    assert(!await p.evaluate(label=>window.rows.some(row=>row[0]===label),hypothesis));
   };
   await noAdvice();
   await upload({broken:1,lcp:2.51,inp:201,cls:.101});
   await coverage('4/4');
   assert.deepEqual(await advice.evaluateAll(items=>items.map(item=>item.dataset.issue)),['HTTP','LCP','INP','CLS']);
   await p.locator(".audit-overview button").press("Enter");
   assert(await advice.first().evaluate(d=>d.open&&document.activeElement===d.querySelector("summary")));
   await advice.first().locator("summary").press("Enter");
   for(const group of await advice.all()){
    const toggle=group.locator('summary');
    assert((await toggle.boundingBox()).height>=44);
    await toggle.press('Enter');
    const lines=group.locator('p');
    assert(await lines.first().isVisible());
    const rows=await p.evaluate(title=>window.rows.filter(row=>row[1]===title),await toggle.textContent());
    assert.equal(rows.length,5);
    assert(rows[0][2].includes('demo.example · Test · ')&&rows[0][2].endsWith('2026-01-01'));
    assert.equal(rows[1][0],hypothesis);
    assert.deepEqual(await lines.allTextContents(),rows.map(([label,,text])=>label+' · '+text));
   }
   const after=await p.evaluate(()=>window.rows.slice(-2));
   assert(after.every(row=>row[1]==='demo.example'));
   assert(after[1][2].startsWith({ru:'Ещё не выполнена',uk:'Ще не виконана',en:'Not performed yet'}[lang]));
   assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
   await upload({broken:1,inp:201,cls:0.1,lcp:2.5});
   await coverage('4/4');
   assert.equal(await p.locator('#audit-content strong').count(),2);
   const localized=value=>lang==='en'?value:value.replace('.',',');
   const da=[0,null,...Array(11).fill(100)];
   await upload({da,broken:0,cls:0.101,lcp:2.5001,inp:200,tracked:100000,top3:1,top10:99999,top20:100000,top100:100000});
   await coverage('4/4');
   const alerts=await p.locator('#audit-content strong').allTextContents();
   for(const [key,value] of [['LCP','2.5001'],['CLS','0.101']]){
    const metric=localized(value);
    assert(alerts.some(text=>text.includes(key+' '+metric+' →')),JSON.stringify(alerts));
    assert((await p.locator('#audit-content dl').last().locator('dd').allTextContents()).some(text=>text.startsWith(metric)));
    assert(await p.evaluate(text=>window.rows.some(row=>row[2].startsWith(text)),metric));
   }
   await checkRates([localized('<0.01%'),localized('>99.99%'),'100%','100%',...Array(4).fill('—')]);
   const months=p.locator('#audit-months');
   await months.locator('summary').press('Enter');
   const dates=await months.locator('li').allTextContents();
   assert.equal(dates.length,13);
   assert.deepEqual([dates[0],dates[1],dates[12]],['2025-01 · DA 0','2025-02 · DA —','2026-01 · DA 100']);
   assert(await months.locator('li').last().isVisible());
   assert.equal(await p.locator('.audit-bars').getAttribute('aria-hidden'),'true');
   assert.deepEqual(await p.locator('.audit-axis span').allTextContents(),['2025-01','2025-07','2026-01']);
   assert.equal(await p.evaluate(()=>window.rows.filter(row=>row[0]==='Domain Authority').length),13);
   await upload({broken:0,cls:0.1,lcp:2.5,inp:200});
   assert.equal(await p.locator('#audit-content strong').count(),0);
   await coverage('4/4');
   await noAdvice();
   assert.equal(await months.count(),0);
   for(const invalid of [{keyEvents:1,conversions:2},{keyEvents:'1.0000001'},{keyEvents:-1},
      {keyEvents:true},{keyEvents:'1e3'},{keyEvents:1e12+1},{convertedSessions:0.5},{convertedSessions:4,sessions:3},{domain:'other.example'},{top10:3,tracked:2},{geo:{'   ':[1,0,0]}},{average:0},{market:'a\nb'}]){
    await upload(invalid);
    await p.waitForFunction(()=>document.querySelector('#audit-error').textContent.length>0,null,{timeout:1800});
    assert(await p.locator('#audit-csv').isDisabled());
    assert.equal(await p.locator('#audit-content').textContent(),'');
    await p.click('#audit-reset');
   }
   await coverage('4/4');
   // Simulate a slow disk, a lost read and a late completion, without a network.
   await p.evaluate(()=>{
    const read=File.prototype.text;
    File.prototype.text=function(){
     if(this.name!=='slow.json')return read.call(this);
     return new Promise(resolve=>{window.finishRead=()=>resolve(JSON.stringify({
       project:'42',domain:'demo.example',demo:false,market:'Slow',days:7,date:'2025-03-12'
     }));});
    };
   });
   const slow=async()=>{
    await p.evaluate(()=>{window.finishRead=null;});
    await p.setInputFiles('#audit-file',{name:'slow.json',mimeType:'application/json',buffer:Buffer.from('{}')});
    await p.waitForFunction(()=>!!window.finishRead);
    assert.equal(await p.locator('#audit-content').textContent(),'');
    assert.equal(await p.locator('#audit-content').getAttribute('aria-busy'),'true');
    assert.equal(await p.locator('#audit-error').textContent(),'');
    assert(await p.locator('#audit-csv').isDisabled());
    assert.equal(await p.locator('#audit-file').inputValue(),'');
   };
   await slow();
   await p.click('#audit-reset');
   await p.evaluate(()=>window.finishRead());
   await coverage('4/4');
   assert((await p.locator('#audit-source').textContent()).includes('DEMO'));
   await slow();
   await upload({date:'2026-02-28',inp:99});
   await p.evaluate(()=>window.finishRead());
   assert((await p.locator('#audit-source').textContent()).includes('2026-02-28'));
   assert.equal(await p.locator('#audit-content').getAttribute('aria-busy'),'false');
   await p.evaluate(()=>{
    const timer=window.setTimeout.bind(window);
    window.setTimeout=(fn,ms,...args)=>{
     if(ms===15000)window.expireRead=fn;
     return timer(fn,ms,...args);
    };
   });
   await slow();
   await p.evaluate(()=>window.expireRead());
   await p.waitForFunction(()=>document.querySelector('#audit-error').textContent);
   await p.evaluate(()=>window.finishRead());
   assert.equal(await p.locator('#audit-content').getAttribute('aria-busy'),'false');
   assert.equal(await p.locator('#audit-content').textContent(),'');
   assert(await p.locator('#audit-csv').isDisabled());
   await upload({inp:200});
   assert.equal(await p.locator('#audit-error').textContent(),'');
   assert.equal(await p.locator('#audit-csv').isDisabled(),false);
   assert.deepEqual(errors,[]);
   await p.close();
   console.log('PASS project audit GA4 attribution, guidance, coverage, zero, missing, invalid, reset, delayed reads, timeout and CSV',engine,lang);
  }
 } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exitCode=1;});
