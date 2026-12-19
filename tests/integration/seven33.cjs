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
  await p.addInitScript({path:require.resolve('axe-core/axe.min.js')});
  p.on("pageerror",err=>issues.add("PAGE ERROR "+err.message));
  await p.context().addCookies([{name:'PHPSESSID',value:SID,url:base}]);
  await p.route('**/*',route=>new URL(route.request().url()).origin===base?route.continue():route.abort());
  const cases=JSON.parse(process.env.SEVEN33);
  const seen=new Set(),compact=s=>s.replace(/[\s\u00ad]/gu,'');
  for(const lang of ['en','ru','ua']){
   for(const [name,data] of Object.entries(cases)){
    const profile=name.startsWith('profile_'),locale=name.startsWith('locale_');
    const images=name.startsWith('images'),brief=name.startsWith('brief_'),nav=name.startsWith('nav_'),ids=profile?Array.from({length:14},(_,i)=>'L'+String(i+1).padStart(2,'0')):locale?['A22','N10','A31','N15']:nav?['E03','E04','E17']:brief?['E09','E11','E13','E15','B19','B22','B25']:images?['B14','B15']:['B16','B17','E09','E14','E16'];
    await p.setViewportSize({width:360,height:800});
    await p.goto(base+'/aivisiory/analysis-workspace?project_id='+PROJECT+'&lang='+lang);
    const details=p.locator('#service-workbench > details').first();
    if(!await details.evaluate(n=>n.open))await details.locator('summary').first().press('Enter');
    await p.selectOption('#service-select',profile?'schema':images?'images':'internal_links');
    if(!await p.locator('#service-data').isVisible())await p.locator('#service-data-label').press('Enter');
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
    const text=require('node:child_process').execFileSync('pdftotext',['-','-'],{input:await res.body(),encoding:'utf8'});
    await res.dispose();
    const saved={};
    for(const stage of ['live','reopened']){
     if(stage==='reopened'){
      await p.setViewportSize({width:1280,height:840});
      await p.goto(href);
     }
     assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     if(nav||profile||locale){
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
      const tab=engine==='webkit'?'Alt+Tab':'Tab';
      for(const [key,target] of [[tab,'service-jump'],['Enter','service-permalink'],[tab,'service-pdf'],[tab,'service-csv'],['Shift+'+tab,'service-pdf']]){
       await p.keyboard.press(key);
       assert.equal(await p.evaluate(()=>document.activeElement.id),target);
       assert.ok(await p.evaluate(()=>document.activeElement.matches(':focus-visible')));
      }
     }
     const reviewLabel=profile?{ru:'Проверки:',ua:'Перевірки:',en:'Checks:'}[lang]:{ru:'Факторы для ручной проверки',ua:'Фактори для ручної перевірки',en:'Factors for manual review'}[lang];
     assert.ok((await p.innerText('#service-content')).includes(reviewLabel),name+' '+stage+' label');
     assert.ok(compact(text).includes(compact(reviewLabel)),name+' PDF label');
     for(const id of ids){
      const row=p.locator('#service-content .evidence-item').filter({has:p.locator('h5',{hasText:new RegExp('^'+id+'$')})});
      assert.equal(await row.count(),1,id+' '+stage);
      const evidence=JSON.parse(await row.locator('pre').textContent());
      if(profile||locale){
       const key=profile?'profile_issues':{A22:'alternate_errors',N10:'return_errors',A31:'canonical_errors',N15:'translation_canonical_errors'}[id];
       const expected=name.endsWith('before')?1:name.endsWith('after')||id==='A31'?0:null;
       assert.equal(evidence[key]??null,expected,name+' '+id);
       if(profile&&expected===null){
        assert.equal(await row.locator('.element-counts').count(),0);
        assert.ok(compact(text).includes(id));
        continue;
       }
      }
      const summary=await row.locator('.element-counts').innerText();
      assert.ok(summary.length>4&&!summary.includes('_'),summary);
      if(id==='B14')assert.equal(evidence.missing_alt_attribute,name==='images_problem'?1:0);
      if(id==='B15')assert.equal(evidence.opaque_names,name==='images_problem'?1:0);
      if(id==='B16')assert.equal(evidence.blank_anchors,name==='links_problem'?1:0);
      if(id==='B17')assert.equal(evidence.external_count,name==='links_base'?2:name==='links_problem'?1:0);
      if(nav){
       const key={E03:'trail_issues',E04:'menu_issues',E17:'pager_issues'}[id];
       assert.equal(evidence[key]??null,name==='nav_unknown'?null:name==='nav_before'?1:0);
      }
      if(brief){
       const keys=['review_anchors','missing_landings','first_difference','candidate_links','faq_answers','over_budget','missing_sections'];
       const expected={
        brief_before:[1,1,1,1,0,1,1],brief_after:[0,0,null,0,1,0,0],
        brief_unknown:[null,null,null,null,0,null,null],brief_boundary:[1,1,null,0,0,0,1]
       };
       const i=ids.indexOf(id);
       assert.equal(evidence[keys[i]]??null,expected[name][i],name+' '+id);
      }else if(id==='E09')assert.equal(evidence.common_word_count,name==='links_fixed'?1:0);
      if(id==='E14')assert.equal(evidence.in_body_paragraphs,name==='links_fixed'?1:name==='links_problem'?2:0);
      if(id==='E16')assert.equal(evidence.declared_link_limit,name==='links_problem'?2:name==='links_fixed'?1:null);
      const advice=(await row.locator('p:not(.muted):not(.factor-limitation)').last().innerText()).replace(/^[^:]+:\s*/,'');
      assert.ok(advice.length>15&&compact(text).includes(compact(advice)),id+' '+name+' '+stage+' '+advice);
      if(stage==='live')saved[id]={advice,evidence,summary};
      else assert.deepEqual({advice,evidence,summary},saved[id]);
     }
    }
    console.log('SEVEN',lang,name,ids.join(','),'PASS');
   }
  }
  assert.equal(seen.size,process.env.CLUSTER33==='1'?21:48);
  assert.equal(issues.size,0,[...issues].join(','));
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
