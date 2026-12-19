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
  const batch=process.env.BATCH10==='1'?JSON.parse(process.env.BATCH_IDS):null;
  const cases=JSON.parse(process.env.PAIR33);
  const seen=new Set(),compact=s=>s.replace(/[\s\u00ad]/gu,'');
  for(const lang of ['en','ru','ua']){
   let original;
   for(const [name,data] of Object.entries(cases)){
    const access=name.startsWith('access_'),content=name.startsWith('access_text_');
    const formsGeo=name.startsWith('formsgeo_');
    const signals=name.startsWith('signals_');
    const focus=name.startsWith('focus_');
    const resources=Array.isArray(data.page_capture?.network);
    const pilot=name==='pilot',ids=batch?batch[name.split('/')[0]]:content?['B10','I02','I03','I04']:access?['G16','G18','G27','H16','I05']:formsGeo?['H02','H05','H18','I06','I07','G09','G14','G15']:signals?['B06','B13','B11','C13','C15','D12','H11','G01']:focus?['D06','D18','H10','B05','B12','C07','C08','C09']:resources?['D07','D08','D09','C11','C12','C19','C16','C20']:pilot?['P05']:['A17','A25'];
    await p.setViewportSize({width:360,height:800});
    await p.goto(base+'/aivisiory/analysis-workspace?project_id='+PROJECT+'&lang='+lang);
    const details=p.locator('#service-workbench > details').first();
    if(!await details.evaluate(n=>n.open))await details.locator('summary').first().press('Enter');
    await p.selectOption('#service-select',batch?name.split('/')[0]:pilot?'decline_detection':content?'content':'page_seo');
    if(pilot)await p.selectOption('#service-input-branch','1');
    const key=pilot?'history':'page_capture';
    const field=content?p.locator('#service-html'):p.locator('#service-field-'+key);
    if(!batch){
    if(content)assert.ok(await field.evaluate(node=>node.labels.length>0));
    else{
     assert.equal(await field.getAttribute('aria-labelledby'),'service-label-'+key);
     const caption=await p.locator('#service-label-'+key).textContent();
     assert.ok(caption.length>2&&!caption.includes('_'));
    }
    }
    if(!await p.locator('#service-data').isVisible())await p.locator('#service-data-label').press('Enter');
    if(pilot){
     const invalid=structuredClone(data);invalid.history[1].date='2026-01-03';
     await p.fill('#service-data',JSON.stringify(invalid));
     await p.locator('#service-run').press('Enter');
     const alert=p.locator('#service-message[role="alert"]');
     await alert.waitFor({state:'visible'});
     assert.ok((await alert.textContent()).includes({en:'consecutive days',ru:'дней подряд',ua:'днів поспіль'}[lang]));
     assert.equal(await field.getAttribute('aria-invalid'),'true');
     assert.ok((await field.getAttribute('aria-describedby')).split(' ').includes('service-message'));
     assert.ok(await field.evaluate(n=>n===document.activeElement));
    }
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
     {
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
      if(pilot&&stage==='reopened'){
       await p.keyboard.press(tab);
       assert.ok(await p.locator('#service-return-to-form').evaluate(n=>document.activeElement===n&&n.matches(':focus-visible')));
      }
      for(const [key,target] of [[tab,'service-jump'],['Enter','service-permalink'],[tab,'service-pdf'],[tab,'service-csv'],['Shift+'+tab,'service-pdf']]){
       await p.keyboard.press(key);
       assert.equal(await p.evaluate(()=>document.activeElement.id),target);
       assert.ok(await p.evaluate(()=>document.activeElement.matches(':focus-visible')));
      }
     }
     if(pilot){
      const visible=compact(await p.innerText('#service-content'));
      const notice=compact({en:'authenticity is unverified',ru:'подлинность не проверена',ua:'справжність не перевірено'}[lang]);
      assert.ok(visible.includes(notice)&&compact(text).includes(notice),stage+' '+lang+' provenance');
      for(const part of ['-20%','2026-01-01','2026-01-02','example.org/page'])assert.ok(visible.includes(part)&&compact(text).includes(part),stage+' '+lang+' '+part);
      continue;
     }
     for(const id of ids){
      const row=p.locator('#service-content .evidence-item').filter({has:p.locator('h5',{hasText:new RegExp('^'+id+'(?: · |$)')})});
      assert.equal(await row.count(),1,id+' '+stage);
      const evidence=JSON.parse(await row.locator('pre').textContent());
      const expected=name==='failed'?(id==='A17'?3:5):name==='stable'?0:null;
      if(batch){
       const good=name.endsWith('/after');
       if(id==='C22')assert.equal(evidence.lab_p75_ms,good?300:undefined);
       else if(name.startsWith('schema/'))assert.equal(evidence.review_errors,good?0:({H13:2,G30:6}[id]??1));
       else assert.equal(evidence.gap_phrases,good?0:3);
      }else if(access){
       const n=Number(name.endsWith('_after'));
       const keys={B10:'visible_word_count_estimate',I02:'longest_sentence_words',I03:'heading_level_jumps',I04:'nav_faults',G16:'invalid_citations',G18:'timeline_issues',G27:'images_missing_alt_attribute',H16:'unnamed_links_or_buttons',I05:'unlabelled_form_controls'};
       assert.equal(evidence[keys[id]],({B10:n?11:8,I02:6-n,G16:2*(1-n)})[id]??1-n,id);
      }else if(formsGeo){
       const n=Number(name==='formsgeo_after');
       const keys={H02:'cta_label_candidates',H05:'required_unlabelled',H18:'lead_issues',I06:'unlabelled_form_controls',I07:'discovery_unlabelled',G09:'declared_unnamed_entities',G14:'duplicate_heading_texts',G15:'matching_title_declarations'};
       const expected={H02:n,H05:1-n,H18:1-n,I06:2*(1-n),I07:1-n,G09:1-n,G14:1-n,G15:n};
       assert.equal(evidence[keys[id]],expected[id],id);
      }else if(signals){
       const n=Number(name==='signals_after');
       const keys={B06:'secondary_found',B13:'phrase_repeats',B11:'declared_age_days',C13:'cache_invalid',C15:'font_duplicates',D12:'citation_targets',H11:'menu_conflicts',G01:'deny_oaisearchbot'};
       const expected={B06:1+n,B13:1-n,B11:n?17:62,C13:1-n,C15:1-n,D12:n,H11:1-n,G01:1-n};
       assert.equal(evidence[keys[id]],expected[id],id);
      }else if(focus){
       const n=Number(name==='focus_after');
       const keys={D06:'named_organizations',D18:'valid_declarations',H10:'contact_barriers',B05:'keyword_matches',B12:'keyword_h1',C07:'focus_head_css',C08:'focus_css_repeats',C09:'focus_js_repeats'};
       const expected={D06:n,D18:n,H10:1-n,B05:3*n,B12:n,C07:2*(1-n),C08:1-n,C09:1-n};
       assert.equal(evidence[keys[id]],expected[id],id);
      }else if(resources){
       const fixed=name==='corrected';
       const key={D07:'contact_link_candidates',D08:'privacy_link_count',D09:'terms_link_count',C11:'webp_src_references',C12:'lazy_loading_attribute_count',C19:'third_party_script_references',C16:'net_code_bytes',C20:'net_requests'}[id];
       assert.equal(evidence[key],({C16:fixed?150:175,C20:fixed?4:7,C19:fixed?0:1})[id]??Number(fixed),id);
      }else assert.equal(evidence.capture_issues,expected,name+' '+id);
      const summary=id==='D18'?await row.locator('p').first().innerText():await row.locator(".element-counts").innerText();
      assert.ok(summary.length>4&&!summary.includes('_'),summary);
      const advice=(await row.locator('p:not(.muted):not(.factor-limitation)').last().innerText()).replace(/^[^:]+:\s*/,'');
      assert.ok(advice.length>15&&compact(text).includes(compact(advice)),id+' '+name+' '+stage+' '+advice);
      if(stage==='live')saved[id]={advice,evidence,summary};
      else assert.deepEqual({advice,evidence,summary},saved[id]);
     }
    }
    if(name.endsWith('_before'))original={href,saved};
    if(name.endsWith('_after')){
     await p.goto(original.href);
     for(const id of ids){
      const row=p.locator('#service-content .evidence-item').filter({has:p.locator('h5',{hasText:new RegExp('^'+id+'(?: · |$)')})});
      assert.deepEqual(JSON.parse(await row.locator('pre').textContent()),original.saved[id].evidence,id+' prior report changed');
     }
    }
    console.log('PAIR',lang,name,ids.join(','),'PASS');
   }
  }
  assert.equal(seen.size,batch?24:48);
  assert.equal(issues.size,0,[...issues].join(','));
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
