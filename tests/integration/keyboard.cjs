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
   // Test both states of the nested page picker. Closed details may still
   // expose layout rectangles for controls that cannot receive focus.
   const picker=panel.locator('#service-pages-shared');
   const toggle=picker.locator(':scope > summary');
   await toggle.press('Enter');
   await p.keyboard.press(tab);
   assert.ok(await picker.locator('form input').evaluate(n=>document.activeElement===n),lang+' page URL');
   await p.keyboard.press('Shift+'+tab);
   assert.ok(await toggle.evaluate(n=>document.activeElement===n),lang+' picker summary');
   await p.keyboard.press('Enter');
   assert.equal(await picker.evaluate(n=>n.open),false);
   for(const id of catalog){
    await p.selectOption('#service-select',id);
    const selector=p.locator('#service-input-branch');
    const modes=await selector.count()?await selector.locator('option').count():1;
    for(let k=0;k<modes;k++){
     if(modes>1)await selector.selectOption(String(k));
     if(!await p.locator('#service-data').isVisible())await p.locator('#service-data-label').press('Enter');
     await summary.focus();
     // Hints contain links and nested summaries, including controls without IDs.
     // Keep DOM identity so two anonymous controls cannot satisfy the same step.
     const order=await panel.evaluateHandle(root=>Array.from(root.querySelectorAll('select,input,button,textarea,summary,a[href]'))
      .filter(n=>{
       if(!n.getClientRects().length||n.matches(':disabled')||n.tabIndex<0)return false;
       for(let parent=n.parentElement;parent;parent=parent.parentElement){
        if(parent.matches('details:not([open])')&&!parent.querySelector(':scope > summary')?.contains(n))return false;
       }
       return true;
      }).slice(1));
     const fields=await order.evaluate(elements=>elements.map(n=>n.id||n.tagName));
     assert.ok(fields.includes('service-select')&&fields.includes('service-data')&&fields.includes('service-run'));
     const last=fields.indexOf('service-run');
     assert.equal(fields[last-1],'service-data');
     for(const [index,field] of fields.slice(0,last+1).entries()){
      // Native date controls expose multiple segments under one DOM focus target.
      const previous=await p.evaluate(()=>[document.activeElement.id,document.activeElement.type]);
      await p.keyboard.press(tab);
      if(["date","datetime-local","time"].includes(previous[1])){
       for(let step=0;step<8&&await active()===previous[0];step++)await p.keyboard.press(tab);
      }
      const reached=await p.evaluate(([elements,i])=>document.activeElement===elements[i]?'OK':
       document.activeElement.tagName+'#'+document.activeElement.id,[order,index]);
      assert.equal(reached,'OK',lang+'/'+id+'/'+k+' step '+index+' expected '+field);
      const visible=await p.evaluate(()=>{
       const n=document.activeElement,s=getComputedStyle(n);
       return n.matches(':focus-visible')&&((s.outlineStyle!=='none'&&parseFloat(s.outlineWidth)>0)||s.boxShadow!=='none');
      });
      if(!visible)issues.add(id+'/'+field);
     }
     await order.dispose();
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
  const [cases,texts]=JSON.parse(process.env.GRAPH33);
  const seen=new Set();
  const compact=s=>s.replace(/[\s\u00ad]/gu,'');
  for(const lang of ['en','ru','ua']){
   for(const [name,graph] of Object.entries(cases)){
    await p.goto(base+'/aivisiory/analysis-workspace?project_id='+PROJECT+'&lang='+lang);
    const details=p.locator('#service-workbench > details').first();
    if(!await details.evaluate(n=>n.open))await details.locator('summary').first().press('Enter');
    await p.selectOption('#service-select','technical_seo');
    await p.selectOption('#service-input-branch','2');
    if(!await p.locator('#service-data').isVisible())await p.locator('#service-data-label').press('Enter');
    await p.fill('#service-data',JSON.stringify({site_graph:graph}));
    await p.locator('#service-data').blur();
    await p.locator('#service-run').press('Enter');
    const link=p.locator('#service-permalink');
    await link.waitFor({state:'visible'});
    const href=await link.evaluate(n=>n.href);
    assert.ok(!seen.has(href)); seen.add(href);
    const pdf=await p.locator('#service-pdf').evaluate(n=>n.href);
    assert.equal(new URL(pdf).origin,base);
    const res=await p.request.get(pdf,{maxRedirects:0});
    assert.equal(res.status(),200);
    const extracted=require('node:child_process').execFileSync('pdftotext',['-','-'],{input:await res.body(),encoding:'utf8'});
    await res.dispose();
    for(const stage of ['live','reopened']){
     if(stage==='reopened')await p.goto(href);
     const articles=p.locator('#service-content .evidence-item');
     for(const [id,advice] of Object.entries(texts[lang])){
      const conditional=['A19','E06','A30','B20'].includes(id);
      const status=name==='empty'||(conditional&&name==='open')?'NOT_MEASURED':
       conditional&&name==='base'?'NEEDS_REVIEW':'OBSERVED';
      const row=articles.filter({has:p.locator('h5',{hasText:new RegExp('^'+id+'$')})});
      assert.equal(await row.count(),1,id+' '+stage);
      assert.ok((await row.innerText()).includes(advice[status]),id+' '+name+' '+stage);
      assert.ok(compact(extracted).includes(compact(advice[status])),id+' PDF');
      const data=JSON.parse(await row.locator('pre').textContent());
      assert.equal(data.observed_at,graph.observed_at);
      if(id==='E07'&&name!=='empty'){
       // Compact responses put the URL list in the MySQL grid and full download.
       const expected=name==='fixed'?1:2;
       const target=graph.root+'b';
       if(Object.hasOwn(data,'shortest_depth_by_url')){
        assert.equal(data.shortest_depth_by_url[target],expected);
       }else{
        const grid=p.locator('#service-content [data-grid="detail_"][data-ready="1"]');
        const link=grid.locator('tbody a[href="'+target+'"]');
        await link.waitFor({state:'attached'});
        assert.equal(await link.count(),1);
        const full=await p.locator('#service-content a[download$=".json"]').evaluate(n=>n.href);
        assert.equal(new URL(full).origin,base);
        const download=await p.request.get(full,{maxRedirects:0});
        assert.equal(download.status(),200);
        const detail=(await download.json()).result.detail;
        await download.dispose();
        const observation=detail.site_graph_factor_observations.E07.evidence;
        assert.equal(observation.observed_at,graph.observed_at);
        assert.equal(observation.shortest_depth_by_url[target],expected);
       }
      }
     }
    }
    console.log('GRAPH',lang,name,'PASS');
   }
  }
  assert.equal(issues.size,0);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
