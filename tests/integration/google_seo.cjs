'use strict';
const assert=require('node:assert/strict');
const engine=process.env.GOOGLE_TEST_ENGINE||'chromium';
const {SID,PROJECT,CHROME_BIN}=process.env;
const base='http://localhost:8124', root=base+'/aivisiory/';
(async()=>{
 const browser=await require('playwright-core')[engine].launch(engine==='chromium'?{executablePath:CHROME_BIN}:{});
 try{
  const page=await browser.newPage();
  page.setDefaultTimeout(4500);
  const errors=[],requests=[];
  page.on('pageerror',e=>errors.push(e.name));
  await page.context().addCookies([{name:'PHPSESSID',value:SID,url:base}]);
  let mode='ok';
  await page.route('**/*',route=>{
   const req=route.request(),url=new URL(req.url());
   if(url.origin!==base)return route.abort();
   if(url.pathname==='/aivisiory/action-progress')
    return route.fulfill({json:{status:'OK',check_id:1,latest_check_id:1,action_plan:[]}});
   if(url.pathname!=='/aivisiory/api/google/metrics')return route.continue();
   const body=new URLSearchParams(req.postData()),source=body.get('source');
   requests.push(Object.fromEntries(body));
   if(source==='GA4'&&mode==='partial')return route.fulfill({status:409,json:{status:'NEEDS_CONNECTION'}});
   if(source==='GA4'&&mode==='denied')return route.fulfill({status:403,json:{status:'ERROR'}});
   const summary=source==='GSC'?{clicks:25,impressions:100,position:5,ctr:25}:{sessions:12,key_events:3};
   return route.fulfill({json:{source,status:'VERIFIED',scope:'PAGE',url_id:mode==='wrong'?99:2,
    metric_scope:source==='GA4'?'ga4_landing_page_sessions_organic_search':'gsc_page_exact_filter',
    start:'2026-10-01',end:'2026-10-07',rows:[summary],row_count:1,summary,
    previous:{start:'2026-09-24',end:'2026-09-30',row_count:1,summary}}});
  });
  for(const lang of ['ru','en','ua']){
   mode='ok';requests.length=0;
   await page.goto(root+'analysis-workspace?lang='+lang);
   const add=page.locator('a[href*="google-resources?new_project=1"]').first();
   await page.goto(new URL(await add.getAttribute('href'),page.url()).href);
   const start=page.locator('form[action="/aivisiory/google-connect"]');
   assert.equal(await page.locator('select').count(),0);
   const ticket=await start.locator('[name=csrf]').inputValue();
   const request=await page.request.post(root+'google-connect',{form:{csrf:ticket,new_project:'1',lang},maxRedirects:0});
   assert.equal(request.status(),303);
   const target=new URL(request.headers().location);
   assert.equal(target.origin,'https://accounts.google.com');
   assert.equal(target.searchParams.get('prompt'),'select_account consent');
   const failed=await page.request.get(root+'oauth/google/callback',{params:{error:'access_denied',state:target.searchParams.get('state')}});
   assert.equal(failed.status(),403);
   assert.ok((await failed.text()).includes('new_project=1'));
   await page.goto(root+'analysis-workspace?lang='+lang);
   const domains=page.locator('#project-selector');
   assert.equal(await domains.inputValue(),'');
   assert.equal(await page.locator('#intake-form').count(),0);
   await domains.selectOption(PROJECT);
   await page.locator('button[formaction="/aivisiory/google-resources"]').click();
   await page.locator('form[action="/aivisiory/google-connect"]').waitFor();
   assert.equal(new URL(page.url()).searchParams.get('project_id'),PROJECT);
   await page.goto(root+'analysis-workspace?lang='+lang);
   await domains.selectOption(PROJECT);
   await page.locator('form[action="/aivisiory/analysis-workspace"] button[type=submit]:not([formaction])').click();
   await page.locator('#intake-form').waitFor();
   assert.equal(await domains.inputValue(),PROJECT);
   await page.goto(root+'seo-action-workspace?project_id='+PROJECT+'&url_id=2&check_id=1&lang='+lang);
   const link=page.locator('#impact a'),button=page.locator('#impact-load'),grid=page.locator('#impact-grid .metric');
   await link.waitFor();
   const href=await link.getAttribute('href');
   assert.equal(new URL(href,base).searchParams.get('project_id'),PROJECT);
   assert.equal(requests.length,0);
   for(mode of ['ok','partial','wrong','denied']){
    await page.selectOption('#impact-days','7');
    await button.click();
    await page.locator('#impact-load:enabled').waitFor();
    assert.equal(await grid.count(),mode==='ok'?6:mode==='partial'?4:0);
    assert.deepEqual(requests.splice(0).map(x=>[x.project_id,x.url_id,x.days,x.source,x.organic_only]),
      [[PROJECT,'2','7','GSC',undefined],[PROJECT,'2','7','GA4','1']]);
    await page.selectOption('#impact-days','90');
    assert.equal(await grid.count(),0);
   }
   for(const source of ['GSC','GA4','BOTH']){
    await page.goto(base+href);
    const form=page.locator('form[action="/aivisiory/google-connect"]');
    assert.ok(await form.locator('button[value='+source+']').isEnabled());
    const csrf=await form.locator('input[name=csrf]').inputValue();
    const res=await page.request.post(root+"google-connect",{form:{csrf,project_id:PROJECT,source,lang},maxRedirects:0});
    assert.equal(res.status(),303);
    const dest=new URL(res.headers().location);
    assert.equal(dest.origin,"https://accounts.google.com");
    const consent=dest.searchParams;
    assert.equal(consent.get('prompt'),'select_account consent');
    assert.equal(consent.get('code_challenge_method'),'S256');
    assert.equal(consent.get('redirect_uri'),root+'oauth/google/callback');
    const scopes=source==='BOTH'?['webmasters','analytics']:[source==='GSC'?'webmasters':'analytics'];
    assert.equal(consent.get('scope'),scopes.map(x=>'https://www.googleapis.com/auth/'+x+'.readonly').join(' ')+' openid email');
   }
   await page.goto(root+'analysis-workspace?lang='+lang);
   const host='new-google-'+lang+'.example';
   await page.locator('details summary').click();
   await page.locator('input[name=hostname]').fill(host);
   await page.locator('form[action="/aivisiory/project-create"] button').click();
   await page.locator('#continue-analysis').waitFor();
   assert.equal(new URL(page.url()).pathname,'/aivisiory/google-resources');
   const created=new URL(page.url()).searchParams.get('project_id');
   assert.ok(Number(created)>0 && created!==PROJECT);
   assert.ok((await page.locator('main').innerText()).includes(host));
   assert.equal(await page.locator('form[action="/aivisiory/google-connect"] button:enabled').count(),3);
   assert.equal(await page.locator('select[name=resource]').count(),0);
   await page.locator('#continue-analysis').click();
   await page.locator('#intake-form').waitFor();
   assert.equal(await domains.inputValue(),created);
   console.log('PASS new project, optional Google sources and skip '+lang);
   console.log('PASS SEO OAuth '+engine+' '+lang);
  }
  assert.deepEqual(errors,[]);
 }finally{await browser.close();}
})().catch(e=>{console.error(e.message.slice(0,200));process.exitCode=1;});
