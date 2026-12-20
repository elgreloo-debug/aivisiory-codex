'use strict';
const {chromium,webkit}=require('playwright-core');
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const base='http://127.0.0.1:'+Number(process.env.REPORT_TEST_PORT);
const dir=process.env.REPORT_TEST_SESSIONS;
assert(dir && process.env.AIVISIORY_DISPOSABLE_DB==='YES');
const fixture=JSON.parse(execFileSync('php',['-d','session.save_path='+dir,'tests/integration/google_project_reports.php'],
 {env:{...process.env,REPORT_BROWSER_SESSION:'1'}}));
const workspace=base+'/aivisiory/analysis-workspace?lang=ru&project_id=';
const first=workspace+fixture.first, second=workspace+fixture.second;
(async()=>{
 const browser=process.env.REPORT_WEBKIT?await webkit.launch():await chromium.launch({executablePath:process.env.CHROME_BIN,args:['--no-sandbox']});
 try {
 const ctx=await browser.newContext({viewport:{width:390,height:844}});
 const p=await ctx.newPage(), errors=[], calls=[];
 p.setDefaultTimeout(5000);
 p.on('pageerror',e=>errors.push(e.message));
 assert.equal((await ctx.request.get(first+'&google=1')).status(),401);
 await ctx.addCookies([{name:'PHPSESSID',value:fixture.session,url:base}]);
 assert.equal((await ctx.request.get(first+'&google=1&url_id='+fixture.foreign)).status(),403);
 assert.equal((await ctx.request.post(first+'&google=1',{form:{source:'gsc',key:''}})).status(),403);
 await p.route('https://accounts.google.com/gsi/client',r=>r.fulfill({contentType:'application/javascript',body:
 "window.google={accounts:{oauth2:{initTokenClient(o){return {requestAccessToken(){window.last=o; o.callback({access_token:'mock',expires_in:3600})}}},hasGrantedAllScopes(){return !window.refuse}}}}"}));
 let mode='ok';
 await p.route('https://*.googleapis.com/**',async r=>{
  const req=r.request(), path=new URL(req.url()), ga=path.host.startsWith('analytics');
  let json,status=200;
  if(path.pathname.endsWith('/sites')) json={siteEntry:['sc-domain:other.test','sc-domain:one.test','sc-domain:two.test'].map(siteUrl=>({siteUrl,permissionLevel:'siteOwner'}))};
  else if(path.pathname.endsWith('/accountSummaries')) {
   const n=path.searchParams.get('pageToken')?2:1;
   json={accountSummaries:[{displayName:'Account',propertySummaries:[{displayName:'Web',property:'properties/'+n}]}],nextPageToken:n===1?'p':''};
  } else {
   calls.push({ga,path:decodeURIComponent(path.pathname),body:req.postDataJSON()});
   if(mode==='empty') json={};
   else if(mode==='403'||mode==='401') {status=Number(mode);json={error:{status:'DENIED'}};}
   else {
    json={rows:ga?[{metricValues:[{value:'51'},{value:'23'}]}]:[{clicks:mode==='slow'?999:17,impressions:42,ctr:0.4,position:2}]};
    if(mode==='slow') await new Promise(r=>setTimeout(r,400));
   }
  }
  await r.fulfill({status,json,headers:{'Access-Control-Allow-Origin':'*'}});
 });
 for(const lang of ['ru','uk','en']){
  await p.goto(first+'&google=1&lang='+lang);
  await p.locator('#target option').nth(1).waitFor({state:'attached'});
  assert.equal(await p.locator('html').getAttribute('lang'),lang);
  assert.equal(await p.locator('#find label').innerText().then(v=>v.match(/URL/g)?.length),1);
  assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
 }
 await p.goto(base+'/aivisiory/analysis-workspace?lang=ru');
 await p.locator('details summary').first().click();
 await p.fill('input[name=hostname]','three.test');
 await p.click('[name=connect_google]');
 await p.locator('#target').waitFor();
 assert.equal(await p.locator('h1').innerText(),'three.test');
 assert.equal(await p.locator('.sources button:visible').count(),2);
 await p.goto(first);
 await p.locator('.select-url').nth(1).click();
 await p.locator('#google-page').click();
 await p.locator('#target option').nth(20).waitFor({state:'attached'});
 assert.equal(await p.locator('#scope').textContent(),'https://one.test/item?x=21');
 const connect=s=>p.locator('#'+s+' button').first().click();
 const pick=async(s,key)=>{
  await connect(s);
  await p.locator('#'+s+' select').waitFor();
  assert.equal(await p.locator('#'+s+' select').inputValue(),'');
  assert.deepEqual(await p.evaluate(()=>[last.prompt,last.scope,last.include_granted_scopes]),['select_account consent','https://www.googleapis.com/auth/'+(s==='gsc'?'webmasters':'analytics')+'.readonly',false]);
  await p.selectOption('#'+s+' select',key);
  await p.locator('#'+s+' dl').waitFor();
 };
 await p.evaluate(()=>window.refuse=true); await connect('gsc');
 await p.getByText(/не предоставил/).waitFor();assert.equal(calls.length,0);
 await p.evaluate(()=>window.refuse=false);
 await pick('gsc','sc-domain:one.test');
 assert.equal(await p.locator('#gsc option[value="sc-domain:other.test"]').isDisabled(),true);
 assert.equal(calls[0].body.dimensionFilterGroups[0].filters[0].expression,'https://one.test/item?x=21');
 await pick('ga4','properties/2');
 assert.deepEqual(calls[1].body.dimensionFilter.andGroup.expressions.map(f=>f.filter.stringFilter.value),['one.test','/item?x=21']);
 assert.equal(calls[1].body.dateRanges[0].startDate,'28daysAgo');
 const period=(s,n)=>p.locator('#'+s).getByRole('button',{name:n+' дней'}).click();
 await period('ga4',90);
 await p.locator('#ga4 dl').waitFor();
 assert.equal(calls.at(-1).body.dateRanges[0].startDate,'90daysAgo');
 assert.equal(await p.locator('dl').count(),2);
 assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
 mode='empty';await period('gsc',28);await p.getByText(/Попробуйте 90/).waitFor();
 mode='403';await period('gsc',90);await p.getByText(/HTTP 403/).waitFor();
 assert.equal(await p.locator('#ga4 dl').count(),1);
 mode='slow';await Promise.all([p.waitForRequest('**/searchAnalytics/query'),period('gsc',28)]);
 mode='ok';await p.selectOption('#target','0');
 await p.locator('#gsc dl').waitFor();await p.locator('#ga4 dl').waitFor();
 await p.waitForTimeout(500);
 assert.equal(await p.locator('#gsc dd').first().innerText(),'17');
 assert.equal(calls.findLast(c=>c.ga).body.dimensionFilter.filter.fieldName,'hostName');
 assert.equal(calls.findLast(c=>!c.ga).body.dimensionFilterGroups[0].filters[0].operator,'includingRegex');
 await p.click('#next'); await p.getByText(/2 \/ 2/).waitFor();
 await p.selectOption('#target',{index:2});
 await p.locator('#gsc dl').waitFor();await p.locator('#ga4 dl').waitFor();
 assert.equal(calls.findLast(c=>!c.ga).body.dimensionFilterGroups[0].filters[0].expression,'https://one.test/item?x=1');
 for(const n of [2,1]) {
  const opts=await p.locator('#target option').evaluateAll(list=>list.slice(1).map(opt=>({id:opt.value,url:opt.text})));
  for(const opt of opts) {
   if(opt.id!==await p.inputValue('#target')) {
    await p.selectOption('#target',opt.id);
    await p.locator('#gsc dl').waitFor();await p.locator('#ga4 dl').waitFor();
   }
   assert.equal(calls.findLast(c=>!c.ga).body.dimensionFilterGroups[0].filters[0].expression,opt.url);
   assert.equal(calls.findLast(c=>c.ga).body.dimensionFilter.andGroup.expressions[1].filter.stringFilter.value,opt.url.slice('https://one.test'.length));
  }
  if(n===2){await p.click('#prev');await p.getByText(/1 \/ 2/).waitFor();}
 }
 mode='401';await period('ga4',28);await p.getByText(/HTTP 401/).waitFor();
 await p.locator('#ga4 button').first().waitFor();
 await p.reload();
 assert.equal(await p.locator('dl').count(),0);
 assert.match(await p.locator('#ga4 p').innerText(),/properties\/2/);
 await p.locator('#ga4 .line button').nth(2).click();
 await p.locator('#ga4 .line button').nth(2).waitFor({state:'hidden'});
 await p.reload();assert.equal(await p.locator('#ga4 p').innerText(),'');
 mode='ok';
 await p.goto(second+'&google=1');
 assert.equal(await p.locator('#gsc p').innerText(),'');
 await pick('gsc','sc-domain:two.test');await pick('ga4','properties/1');
 assert(calls.at(-1).path.includes('properties/1:runReport'));
 await p.selectOption('#target',String(fixture.foreign));
 await p.locator('#ga4 dl').waitFor();await p.locator('#gsc dl').waitFor();
 assert.equal(calls.findLast(c=>c.ga).body.dimensionFilter.andGroup.expressions[0].filter.stringFilter.value,'two.test');
 assert.deepEqual(errors,[]);
 console.log('PASS 2 projects, scoped pages, OAuth consent, reports, paging, errors, isolation and disconnect',calls.length);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
