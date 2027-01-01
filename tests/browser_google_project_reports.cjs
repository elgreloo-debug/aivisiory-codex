'use strict';
const {chromium,webkit,firefox}=require('playwright-core');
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
 const browser=process.env.REPORT_FIREFOX?await firefox.launch():process.env.REPORT_WEBKIT?await webkit.launch():await chromium.launch({executablePath:process.env.CHROME_BIN,args:['--no-sandbox']});
 try {
 const ctx=await browser.newContext({viewport:{width:390,height:844}});
 const p=await ctx.newPage(), errors=[], calls=[];
 p.setDefaultTimeout(5000);
 // June 30 in Pacific time, July 1 in UTC. February 2025 ended on the 28th.

 p.on('pageerror',e=>errors.push(e.message));
 assert.equal((await ctx.request.get(first+'&google=1')).status(),401);
 await ctx.addCookies([{name:'PHPSESSID',value:fixture.session,url:base}]);
 assert.equal((await ctx.request.get(first+'&google=1&url_id='+fixture.foreign)).status(),403);
 const savedRoute=first+'&google=1&list=1';
 assert.equal((await ctx.request.get(savedRoute+'&url_id='+fixture.foreign)).status(),403);
 for(const invalid of ['list=2','sort=date','dir=DESC','snapshot=-1','snapshot=0001','snapshot=99999999999999999999',
   'page=100001','page=0','q%5B%5D=bad','q=%FF','q=%0A','q='+'x'.repeat(201),'check=1','psi=1'])
  assert.equal((await ctx.request.get(savedRoute+'&'+invalid)).status(),422,invalid);
 assert.equal((await ctx.request.post(savedRoute,{form:{source:'gsc'}})).status(),422);
 assert.equal((await ctx.request.post(first+'&google=1',{form:{source:'gsc',key:''}})).status(),403);
 await p.route('**/*',r=>r.request().url().startsWith(base+'/')?r.continue():r.abort());
 const resp=await ctx.request.get(first+'&google=1');
 assert.equal(resp.status(),200);
 const report=await resp.text();
 const config=JSON.parse(report.match(/<script type="application\/json" id="report-config">([^<]+)<\/script>/)[1]);
 if(process.env.AIVISIORY_GOOGLE_REPORTS_CLIENT_ID) assert.equal(config.client===process.env.AIVISIORY_GOOGLE_REPORTS_CLIENT_ID,true);
 assert.ok(report.includes('id="gsc"')&&report.includes('id="ga4"'));
 console.log('PASS current OAuth ID on authenticated Google Reports route with GA4 and GSC');
 await p.route('https://accounts.google.com/gsi/client',r=>r.fulfill({contentType:'application/javascript',body:
 "window.google={accounts:{oauth2:{initTokenClient(o){return {requestAccessToken(){window.last=o; o.callback({access_token:'mock',expires_in:3600})}}},hasGrantedAllScopes(){return !window.refuse}}}}"}));
 let mode='ok', repeated=0;
 const pageCalls=[],detailCalls=[],overlapCalls=[];
 const overlapDimensions=['date','query','page','device','country'];
 const overlapUrls=['https://two.test/coffee','https://two.test/guides/coffee'];
 const metrics=[51,23,18,29,89,40,160,275,12,4.5].map(v=>({value:String(v)}));
 await p.route('https://*.googleapis.com/**',async r=>{
  const req=r.request(), path=new URL(req.url()), ga=path.host.startsWith('analytics');
  let json,status=200;
  if((mode==='loop-accounts'&&path.pathname.endsWith('/accountSummaries'))||
     (mode==='loop-streams'&&path.pathname.endsWith('/dataStreams'))){
   repeated++;
   json={nextPageToken:repeated<4?'again':''};
  } else if(mode==='second-stream'&&path.pathname.endsWith('/dataStreams')){
   repeated++;
   json=path.searchParams.get('pageToken')==='next+/='?
    {dataStreams:[{webStreamData:{defaultUri:'https://one.test/start'}}]}:
    {dataStreams:[{webStreamData:{defaultUri:'https://other.test/'}}],nextPageToken:'next+/='};
  } else if(mode==='bad-sites'&&path.pathname.endsWith('/sites')){
   json={siteEntry:[
    {siteUrl:'sc-domain:one.test',permissionLevel:'siteUnverifiedUser'},
    {siteUrl:'sc-domain:one.test',permissionLevel:'unknown'},
    {siteUrl:'bad',permissionLevel:'siteOwner'},
    {siteUrl:'https://one.test/',permissionLevel:'siteRestrictedUser'},
    {siteUrl:'https://one.test/',permissionLevel:'siteFullUser'}
   ]};
  } else if(path.pathname.endsWith('/dataStreams')) json={dataStreams:['quiet.test','one.test'].map(h=>({webStreamData:{defaultUri:'https://'+h+'/a'}}))};
  else if(path.pathname.endsWith('/sites')) json={siteEntry:['sc-domain:other.test','sc-domain:one.test','sc-domain:two.test'].map(siteUrl=>({siteUrl,permissionLevel:'siteOwner'}))};
  else if(path.pathname.endsWith('/accountSummaries')) {
   const n=path.searchParams.get('pageToken')?2:1;
   json={accountSummaries:[{displayName:'Account',propertySummaries:[{displayName:'Web',property:'properties/'+n}]}],nextPageToken:n===1?'p':''};
  } else {
   const body=req.postDataJSON();
   if(!ga&&body.dimensions?.length===5){
    overlapCalls.push(req);
    json={rows:overlapUrls.map((url,i)=>({
     keys:[body.startDate,'кофе в зёрнах',mode==='overlap-wrong-host'&&i?'https://two.test.evil.test/other':url,'mobile','ukr'],
     clicks:i?2:7,impressions:i?40:100,ctr:i ? .05 : .07,position:i?8:4
    }))};
    if(mode==='overlap-empty')json={rows:[]};
    if(mode==='overlap-provisional')json.metadata={firstIncompleteDate:body.startDate};
    if(mode==='overlap-invalid')json.rows[1].clicks=-1;
    if(mode==='overlap-denied'){status=403;json={error:{status:'PERMISSION_DENIED'}};}
   } else if(body.dimensions?.length===1&&ga&&body.dimensions[0].name==='hostName'){
    if(mode==='loop-hosts'){
     repeated++;
     json={rowCount:4,rows:[{dimensionValues:[{value:'one.test'}]}]};
    } else if(mode==='second-host'){
     repeated++;
     json={rowCount:2,rows:[{dimensionValues:[{value:body.offset==='1'?'one.test':'another.test'}]}]};
    } else json={rows:(['loop-streams','second-stream'].includes(mode)?[]:['one.test','two.test']).map(value=>({dimensionValues:[{value}]}))};
   } else if(body.dimensions?.length===1&&body.dimensions[0]!=='page') {
    detailCalls.push(body);
    json={rows:[ga?{dimensionValues:[{value:'google / organic'}],metricValues:metrics.slice(0,body.metrics.length)}:
     {keys:['seo query'],clicks:3,impressions:30,ctr:0.1,position:3}]};
    if(mode==='limited'&&ga&&body.offset==='1')json.rows[0].dimensionValues=[{value:'bing / organic'}];
    if(mode==='duplicate-group'&&ga)json.rowCount=2;
    if(mode==='channels'&&ga&&body.dimensions[0].name==='sessionSourceMedium'){
     json.rows=[['google / organic',40],['bing / organic',10],['chatgpt.com / referral',15],['chatgpt.com / cpc',5],
      ['instagram.com / referral',10],['chatgpt.com.other.test / referral',8],['digest / email',5],
      ['(direct) / (none)',4],['(not set)',3]].map(([value,count])=>({dimensionValues:[{value}],metricValues:[{value:String(count)},...metrics.slice(1,body.metrics.length)]}));
    }
    if((ga?body.dimensions[0].name:body.dimensions[0])==='country'){
     json.rows=Array.from({length:21},(_,i)=>ga?
      {...json.rows[0],dimensionValues:[{value:'area-'+i}]}:{...json.rows[0],keys:['area-'+i]});
    }
   } else if(body.dimensions) {
    pageCalls.push({ga,body});
    const host=ga?body.dimensionFilter.filter.stringFilter.value:decodeURIComponent(path.pathname).split('sc-domain:')[1].split('/')[0];
    json={rows:[host,'www.'+host,host+'.evil.test','sub.'+host].map(domain=>ga?
     {dimensionValues:[{value:domain},{value:'/found?ref=a'}],metricValues:metrics}:
     {keys:['https://'+domain+'/found?ref=a'],clicks:8,impressions:80,ctr:0.1,position:4})};
    if(host==='two.test'&&!ga) Object.assign(json.rows[1],{clicks:0,impressions:3000,ctr:0,position:12});
    if(host==='two.test')for(let i=0;i<25;i++){
     const path='/sample-'+i;
     if(i<4){
      const impressions=[99,100,200,101][i];
      const clicks=i===3?1:0;
      json.rows.push(ga?{dimensionValues:[{value:host},{value:path}],
       metricValues:metrics.map((m,j)=>j===0?{value:i===0?'100':'99'}:j===8?{value:'0'}:m)}:
       {keys:['https://'+host+path],clicks,impressions,ctr:clicks/impressions,position:[11,10,20,20.01][i]});
      continue;
     }
     json.rows.push(ga?{dimensionValues:[{value:host},{value:path}],metricValues:metrics}:
      {keys:['https://'+host+path],clicks:1,impressions:10,ctr:0.1,position:4});
    }
   } else {
   calls.push({ga,path:decodeURIComponent(path.pathname),body});
   if(mode==='basic'&&ga) {
    if(body.metrics.length===10){status=400;json={error:{status:'INVALID_ARGUMENT'}};}
    else json={rows:[{metricValues:metrics.slice(0,2)}]};
   } else if(mode==='empty') json={};
   else if(mode==='429') {status=429;json={error:{status:'RESOURCE_EXHAUSTED'}};}
   else if(mode==='403'||mode==='401') {status=Number(mode);json={error:{status:'DENIED'}};}
   else {
    json={rows:ga?[{metricValues:metrics}]:[{clicks:mode==='slow'?999:17,impressions:42,ctr:mode==='slow'?0.4:17/42,position:2}]};
    if(mode==='slow') await new Promise(r=>setTimeout(r,400));
   }
  }
  }
  if(mode==='compare'){
   const body=req.postDataJSON();
   if(ga&&body.dimensions?.length===2&&body.dateRanges[0].endDate==='29daysAgo'){
    json.rows=json.rows.map(row=>({...row,metricValues:[{value:'20'},{value:'11'}]}));
   }
   if(!ga&&body.dimensions?.[0]==='page'&&body.endDate==='2026-03-31'){
    json.rows=[
     {keys:['https://two.test/sample-2'],clicks:24,impressions:200,ctr:.12,position:4},
     {keys:['https://www.two.test/sample-1'],clicks:33,impressions:100,ctr:.33,position:4}
    ];
   }
  }
  if(mode==='no-group'&&!ga&&req.postDataJSON().dimensions?.[0]==='page'){
   json.rows=json.rows.filter(row=>row.clicks>0);
  }
  if(mode==='limited'){
   const dims=req.postDataJSON().dimensions;
   if(ga) {
    if(dims?.length===1) {
     json.metadata={samplingMetadatas:[{samplesReadCount:'20',samplingSpaceSize:'100'}]};
     json.rowCount=2;
    } else json.metadata=dims?{dataLossFromOtherRow:true}:{subjectToThresholding:true};
   } else json.metadata=dims?{firstIncompleteHour:'2026-11-01T01:00:00-07:00'}:{first_incomplete_date:'2026-11-01'};
  }
  if(mode==='inconsistent'&&!req.postDataJSON().dimensions){
   if(ga)json.rows[0].metricValues=[{value:'-15'},...metrics.slice(1)];
   else Object.assign(json.rows[0],{clicks:11,impressions:100,ctr:0.94});
  }
  if(mode==='bad-metric'&&!req.postDataJSON().dimensions){
   if(ga) json.rows[0].metricValues=[{value:' '},...metrics.slice(1)];
   else json.rows[0].ctr=null;
  }
  if(mode==='wrong-columns'&&!req.postDataJSON().dimensions){
   if(ga)json.metricHeaders=[...req.postDataJSON().metrics].reverse();
   else json.rows[0].keys=['unexpected'];
  }
  if(mode==='bad-envelope'&&!req.postDataJSON().dimensions)json={error:{code:429}};
  if(ga&&json.rows)json.metadata={...json.metadata,timeZone:'Europe/Kyiv'};
  await r.fulfill({status,json,headers:{'Access-Control-Allow-Origin':'*'}});
 });
 await p.goto(base+'/aivisiory/dashboard?lang=ru&project_id='+fixture.first);
 await p.locator('.v-today a[href*="google=1"]').click();
 await p.locator('#target option').nth(1).waitFor({state:'attached'});
 assert.equal(new URL(p.url()).searchParams.get('project_id'),String(fixture.first));
 assert.equal(await p.locator('#heading').innerText(),'one.test');
 assert(await p.locator('#page-insights').isHidden());
 const combinedBrief=await require('./merchant_reports.cjs')(p,first,second,fixture.first);
 await p.clock.setFixedTime(new Date('2026-07-01T04:00:00Z'));
 for(const lang of ['ru','uk','en']){
  await p.goto(first+'&google=1&lang='+lang);
  await p.locator('#target option').nth(1).waitFor({state:'attached'});
  assert.equal(await p.locator('html').getAttribute('lang'),lang);
  assert.equal(await p.locator('#find label').first().innerText().then(v=>v.match(/URL/g)?.length),1);
  assert.equal(await p.locator('#saved-order option').count(),4);
  assert.equal(await p.locator('#next').innerText(),{ru:'↓ Показать ещё',uk:'↓ Показати ще',en:'↓ Show more'}[lang]);
  assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
 }
 await p.goto(base+'/aivisiory/analysis-workspace?lang=ru');
 const addProject=p.locator('.project-tools .av-switch').getByRole('link',{name:'Добавить проект',exact:true});
 await addProject.waitFor();
 assert.equal(await addProject.getAttribute('href'),'#av-create');
 const selector=p.locator('#project-selector');
 assert.equal(await selector.inputValue(),'');
 assert.equal(await selector.locator('option:checked:disabled').count(),1);
 assert.equal(await selector.locator('option:enabled').count(),2);
 assert.equal(await selector.evaluate(e=>e.checkValidity()),false);
 await addProject.click();
 const createProject=p.locator('#av-create[open] form[action="/aivisiory/project-create"]');
 await createProject.locator('input[name=hostname]').fill('three.test');
 await createProject.locator('button[name=connect_google]').click();
 await p.waitForURL(url=>url.pathname==='/aivisiory/analysis-workspace'&&url.searchParams.get('google')==='1'
  &&Number(url.searchParams.get('project_id'))>0);
 assert(![fixture.first,fixture.second].map(String).includes(new URL(p.url()).searchParams.get('project_id')));
 await p.locator('#target').waitFor();
 assert.equal(await p.locator('h1').innerText(),'three.test');
 await p.locator('.sources button:visible').nth(1).waitFor().catch(err=>{
  console.error('Google controls',errors, p.url());throw err;
 });
 assert.equal(await p.locator('.sources button:visible').count(),2);
 await p.goto(first);
 await p.locator('#workspace-page-picker').selectOption({label:'https://one.test/item?x=21'});
 assert.equal(await p.locator('#selected-url').textContent(),'https://one.test/item?x=21');
 assert.match(await p.locator('#google-page').getAttribute('href'),/url_id=\d+#traffic$/);
 await p.locator('#google-page').click();
 await p.locator('#target option').nth(20).waitFor({state:'attached'});
 assert.equal(await p.locator('#scope').textContent(),'https://one.test/item?x=21');
 const savedSearch=p.locator('#find input[name=q]');
 const savedOptions=()=>p.locator('#target option').allTextContents();
 const savedStatus=(shown,total=shown)=>p.locator('#count').filter({hasText:'Сохранено URL · '+shown+' / '+total}).waitFor();
 const chosen=await p.inputValue('#target');
 const heldUrl=p.url();
 const savedRequests=[];
 const watchSaved=req=>{if(new URL(req.url()).searchParams.get('list')==='1')savedRequests.push(req);};
 p.on('request',watchSaved);
 // Hold the first response until a later search has completed. Neither request may send the direct input.
 await p.fill('#direct-url','https://one.test/private-draft');
 const staleQuery=u=>u.searchParams.get('list')==='1'&&u.searchParams.get('q')==='x=19';
 let release;
 const held=new Promise(resolve=>{release=resolve;});
 await p.route(staleQuery,async route=>{
  await held;
  await route.fulfill({status:403}).catch(()=>{});
 });
 await Promise.all([p.waitForRequest(req=>staleQuery(new URL(req.url()))),savedSearch.fill('x=19')]);
 await savedSearch.fill('X=22');
 await savedStatus(1);
 release();
 await p.unroute(staleQuery);
 const oneItem=i=>'https://one.test/item?x='+i;
 assert.deepEqual(await savedOptions(),['Проект · one.test',oneItem(21),oneItem(22)]);
 assert.equal(await p.inputValue('#target'),chosen);
 assert.equal(await p.inputValue('#direct-url'),'https://one.test/private-draft');
 assert.equal(await p.locator('#scope').innerText(),oneItem(21));
 assert.equal(p.url(),heldUrl);
 await p.fill('#direct-url',oneItem(21));
 await savedSearch.fill('');
 await savedStatus(20,23);
 assert.equal((await savedOptions()).length,21);
 const connect=s=>p.locator('#'+s+' button').first().click();
 const pick=async(s,key)=>{
  await connect(s);
  await p.locator('#'+s+' select').first().waitFor();
  assert.equal(await p.locator('#'+s+' select').first().inputValue(),'');
  assert.deepEqual(await p.evaluate(()=>[last.prompt,last.scope,last.include_granted_scopes]),['select_account consent','https://www.googleapis.com/auth/'+(s==='gsc'?'webmasters':'analytics')+'.readonly',false]);
  await p.locator('#'+s+' select').first().selectOption(key);
  if(s==='ga4'){
   const host=await p.locator('#heading').innerText();
   await p.locator('#ga4-domain').waitFor();
   assert.equal(await p.inputValue('#ga4-domain'),'');
   assert.equal(await p.locator('#ga4 dl').count(),0);
   assert.equal(await p.locator('#ga4-domain option:enabled').count(),1);
   await p.selectOption('#ga4-domain',host);
  }
  await p.locator('#'+s+' dl').waitFor();
 };
 await p.evaluate(()=>window.refuse=true); await connect('gsc');
 await p.getByText(/не предоставил/).waitFor();assert.equal(calls.length,0);
 await p.evaluate(()=>window.refuse=false);
 for(const scenario of ['loop-accounts','loop-streams','loop-hosts']){
  mode=scenario;repeated=0;
  await connect('ga4');
  if(mode!=='loop-accounts')await p.locator('#ga4 select').first().selectOption('properties/1');
  await p.locator('#ga4 [role=status]').filter({hasText:/Ошибка запроса|Некорректный ответ/}).waitFor();
  assert.equal(repeated,2,scenario);
  assert(await p.locator('#ga4-domain').isHidden());
  assert.equal(await p.locator('#ga4 dl').count(),0);
  await p.reload();
 }
 for(const scenario of ['second-host','second-stream']){
  mode=scenario;repeated=0;
  await connect('ga4');
  await p.locator('#ga4 select').first().selectOption('properties/2');
  await p.locator('#ga4-domain').waitFor();
  assert.equal(repeated,2,scenario);
  assert.equal(await p.inputValue('#ga4-domain'),'');
  assert.deepEqual(await p.locator('#ga4-domain option:enabled').evaluateAll(opts=>opts.map(o=>o.value)),['one.test']);
  assert.equal(await p.locator('#ga4 dl').count(),0);
  await p.reload();
 }
 mode='bad-sites';
 await connect('gsc');
 await p.locator('#gsc select').first().waitFor();
 assert.deepEqual(await p.locator('#gsc select option:enabled').evaluateAll(opts=>opts.map(o=>o.value)),['https://one.test/']);
 await p.reload();
 mode='ok';
 await pick('gsc','sc-domain:one.test');
 assert.equal(await p.locator('#gsc option[value="sc-domain:other.test"]').isDisabled(),true);
 assert.equal(calls[0].body.dimensionFilterGroups[0].filters[0].expression,'https://one.test/item?x=21');
 await pick('ga4','properties/2');
 assert.deepEqual(calls[1].body.dimensionFilter.andGroup.expressions.map(f=>f.filter.stringFilter.value),['one.test','/item?x=21']);
 assert.equal(calls[1].body.dateRanges[0].startDate,'2015-08-14');
 assert.equal(calls[1].body.metrics.length,10);
 assert.match(await p.locator('#ga4').innerText(),/30 июня 2026.*Europe\/Kyiv/);
 assert.match(await p.locator('#gsc').innerText(),/29 июня 2026.*America\/Los_Angeles/);
 assert.equal(await p.locator('#ga4 dd').count(),10);
 await combinedBrief();
 await p.getByText('seo query',{exact:true}).waitFor();
 await p.getByRole('cell',{name:'google / organic',exact:true}).waitFor();
 const traffic=p.locator('#ga4 .traffic');
 await traffic.locator('.traffic-tabs button[aria-pressed=true]').waitFor();
 assert.match(await traffic.locator('[data-channel=search] summary').innerText(),/51.*100\s*%/);
 await traffic.getByRole('button',{name:'Входы на страницу'}).click();
 await traffic.locator('tbody tr').first().waitFor();
 const landing=detailCalls.at(-1);
 assert.equal(landing.dimensions[0].name,'sessionSourceMedium');
 assert.deepEqual(landing.dimensionFilter.andGroup.expressions.map(x=>[x.filter.fieldName,x.filter.stringFilter.value]),
  [['hostName','one.test'],['landingPagePlusQueryString','/item?x=21']]);
 assert.deepEqual(landing.metrics.map(m=>m.name),['sessions','activeUsers']);
 assert.equal(await traffic.locator('tbody td').count(),4);
 const dfs=p.locator('#traffic-evidence');
 const exportRows=['https://one.test/item?x=21','https://one.test/item?x=210','https://evil.test/item?x=21'];
 await dfs.locator('input').setInputFiles({name:'traffic.json',mimeType:'application/json',buffer:Buffer.from(JSON.stringify({
  status_code:20000,tasks_error:0,tasks:[{status_code:20000,path:['v3','backlinks','backlinks','live'],
  result:[{target:'one.test',items:exportRows.map(url_to=>({url_to,url_from:'https://ref.test/guide?x=1',anchor:'Guide'}))}]}]}))});
 await dfs.locator('tbody tr').first().waitFor();
 assert.equal(await dfs.locator('tbody tr').count(),1);
 assert.equal(await dfs.locator('td').first().textContent(),'https://ref.test/guide');
 await dfs.locator('th button').first().click();
 assert.equal(await dfs.locator('th').first().getAttribute('aria-sort'),'ascending');
 const range=(Date.parse(calls[0].body.endDate)-Date.parse(calls[0].body.startDate))/86400000;
 assert(range>475&&range<500);
 assert.equal(calls[0].body.endDate,'2026-06-29');
 assert.equal(calls[0].body.startDate,'2025-02-28');
 for(const source of ['ga4','gsc']){
  const select=p.locator('#'+source+' select[aria-label="Детализация"]');
  for(const dim of await select.locator('option').evaluateAll(opts=>opts.slice(1).map(o=>o.value))){
   await select.selectOption(dim);
   await p.locator('#'+source+' tbody tr').first().waitFor();
   if(dim==='country'){
    const box=p.locator('#'+source);
    const region=box.locator('.page-scroll');
    assert.equal(await region.getAttribute('tabindex'),'0');
    assert.equal(await region.getAttribute('role'),'region');
    assert.match(await region.getAttribute('aria-label'),/Страны/);
    assert.equal(await region.locator('th:not([scope=col])').count(),0);
    const forward=box.getByRole('button',{name:'Следующая страница'});
    await forward.press('Enter');
    assert.equal(await region.locator('tbody tr').count(),1);
    assert.equal(await region.locator('tbody td').first().textContent(),'area-20');
    assert(await region.evaluate(node=>node===document.activeElement));
    await box.getByRole('button',{name:'Предыдущая страница'}).press('Enter');
    assert.equal(await region.locator('tbody tr').count(),20);
    assert(await region.evaluate(node=>node===document.activeElement));
   }
  }
 }
 assert(detailCalls.length>=14);
 const [file]=await Promise.all([p.waitForEvent('download'),p.locator('#ga4').getByText(/JSON/).click()]);
 const exported=JSON.parse(require('node:fs').readFileSync(await file.path(),'utf8'));
 assert.equal(exported.site,'one.test');assert(exported.groups.country.length);
 assert(!JSON.stringify(exported).includes('Bearer'));
 const period=(s,n)=>p.locator('#'+s).getByRole('button',{name:n+' дней'}).click();
 await period('ga4',90);
 await p.locator('#ga4 dl').waitFor();
 assert.equal(calls.at(-1).body.dateRanges[0].startDate,'90daysAgo');
 assert.equal(await p.locator('dl').count(),2);
 assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
 for(const s of ['ga4','gsc']){
  const other=s==='ga4'?'gsc':'ga4';
  assert.equal(await p.locator('#'+s+' > a').getAttribute('href'),'https://myaccount.google.com/connections');
  mode='429';const before=calls.length;
  await period(s,28);
  await p.locator('#'+s+' [role=status]').filter({hasText:/HTTP 429.*лимит Google/}).waitFor();
  assert.equal(calls.length,before+1);
  assert.equal(await p.locator('#'+s+' dl').count(),0);
  assert.equal(await p.locator('#'+other+' dl').count(),1);
  mode='ok';await period(s,90);await p.locator('#'+s+' dl').waitFor();
 }
 const downloadReport=async locator=>{
  const [file]=await Promise.all([p.waitForEvent('download'),locator.click()]);
  const raw=require('node:fs').readFileSync(await file.path(),'utf8');
  assert(!raw.includes('Bearer')&&!raw.includes('mock'));
  return JSON.parse(raw);
 };
 mode='limited';
 for(const source of ['gsc','ga4']){
  await period(source,28);
  const card=p.locator('#'+source);
  await card.locator('tbody tr').first().waitFor();
  assert.equal(await card.locator('[data-quality]').count(),2);
  const report=await downloadReport(card.getByText(/JSON/));
  assert.deepEqual(report.quality,source==='ga4'?['THRESHOLDED']:['PROVISIONAL']);
  const group=report.groupQuality[source==='ga4'?'sessionSourceMedium':'query'];
  assert.deepEqual(group.signals,source==='ga4'?['SAMPLED']:['PROVISIONAL']);
  assert.equal(group.more,source==='ga4');
  assert.equal(group.loading,false);
  if(source==='ga4') {
   await card.getByText('Загрузить ещё',{exact:true}).click();
   await card.locator('tbody tr').nth(1).waitFor();
   const next=await downloadReport(card.getByText(/JSON/));
   assert.equal(next.groupQuality.sessionSourceMedium.more,false);
   assert.equal(detailCalls.at(-1).offset,'1');
  }
 }
 const pages=await downloadReport(p.locator('#google-pages').getByText(/JSON/));
 assert.deepEqual(pages.sources.map(s=>s.quality).flat().sort(),['GROUPED','PROVISIONAL']);
 assert.deepEqual(Object.keys(pages.pages),['https://one.test/found?ref=a']);
 mode='duplicate-group';
 await period('ga4',90);
 const groupCard=p.locator('#ga4');
 await groupCard.getByText('Загрузить ещё',{exact:true}).click();
 await groupCard.locator('[role=status]').filter({hasText:/Ошибка запроса/}).waitFor();
 const afterDuplicate=await downloadReport(groupCard.getByText(/JSON/));
 assert.equal(afterDuplicate.groups.sessionSourceMedium.length,1);
 assert.equal(afterDuplicate.groupQuality.sessionSourceMedium.failed,true);
 console.log('PASS rejected duplicate breakdown without polluting exported Google metrics');
 for(mode of ['bad-metric','inconsistent','wrong-columns']){
 for(const source of ['gsc','ga4']){
  await period(source,90);
  await p.locator('#'+source+' [role=status]').filter({hasText:/Ошибка запроса/}).waitFor();
  assert.equal(await p.locator('#'+source+' dl').count(),0);
 }
 }
 mode='bad-envelope';
 await period('gsc',28);
 await p.locator('#gsc [role=status]').filter({hasText:/Ошибка запроса/}).waitFor();
 assert.equal(await p.locator('#gsc dl').count(),0);
 mode='ok';
 await period('ga4',90);
 await p.locator('#ga4 tbody tr').first().waitFor();
 assert.equal(await p.locator('#ga4 [data-quality]').count(),0);
 console.log('PASS report quality, source-specific JSON, short GA4 page, malformed envelope and reset');
 mode='empty';await period('gsc',28);await p.getByText(/Попробуйте 90/).waitFor();
 mode='403';await period('gsc',90);await p.getByText(/HTTP 403/).waitFor();
 assert.equal(await p.locator('#ga4 dl').count(),1);
 mode='slow';await Promise.all([p.waitForRequest('**/searchAnalytics/query'),period('gsc',28)]);
 mode='channels';await p.selectOption('#target','0');
 await p.locator('#gsc dl').waitFor();await p.locator('#ga4 dl').waitFor();
 await p.waitForTimeout(500);
 assert.equal(await p.locator('#gsc dd').first().innerText(),'17');
 assert.equal(calls.findLast(c=>c.ga).body.dimensionFilter.filter.fieldName,'hostName');
 assert.equal(calls.findLast(c=>!c.ga).body.dimensionFilterGroups[0].filters[0].operator,'includingRegex');
 assert.equal(await traffic.getByRole('button',{name:'Входы на страницу'}).count(),0);
 assert.equal(await dfs.locator('tbody tr').count(),0);
 await traffic.locator('.traffic-tabs button').first().click();
 await traffic.locator('tbody tr').first().waitFor();
 assert.equal(detailCalls.at(-1).dimensionFilter.filter.stringFilter.value,'one.test');
 assert.equal(detailCalls.at(-1).dimensions[0].name,'sessionSourceMedium');
 const grouped=traffic.locator('.traffic-channels');
 for(const [id,count] of Object.entries({search:50,ai:15,paid:5,social:10,referral:8,email:5,direct:4,unknown:3})){
  const text=await grouped.locator('[data-channel='+id+'] summary b').innerText();
  assert.equal(text.replace(/\s/g,''),count+'·'+count+'%');
 }
 await grouped.locator('[data-channel=search] summary').press('Enter');
 const firstSource=await grouped.locator('[data-channel=search] li').first().innerText();
 assert.match(firstSource,/google \/ organic[\s\S]*40\s*%[\s\S]*80\s*%/);
 assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
 mode='ok';
 console.log('PASS traffic sources, exact landing URL, domain and page separation');
 // Local ordering, search, append and collapse are independent of OAuth and the selected report.
 const googleBefore=calls.length;
 const oldest=['https://one.test/',...Array.from({length:22},(_,i)=>oneItem(i+1))];
 const alphabetical=[...oldest].sort();
 for(const [sort,expected] of [['id_asc',oldest],['url_asc',alphabetical],['url_desc',[...alphabetical].reverse()],['id_desc',[...oldest].reverse()]]){
  await p.selectOption('#saved-order',sort);
  await savedStatus(20,23);
  assert.deepEqual((await savedOptions()).slice(1),expected.slice(0,20));
  assert.equal(await p.inputValue('#target'),'0');
 }
 const appendRequest=p.waitForRequest(req=>{
  const u=new URL(req.url());
  return u.searchParams.get('list')==='1'&&u.searchParams.get('page')==='2';
 });
 await p.click('#next');
 await savedStatus(23);
 const appended=new URL((await appendRequest).url());
 assert.match(appended.searchParams.get('snapshot'),/^[1-9]\d*$/);
 assert.deepEqual((await savedOptions()).slice(1),[...oldest].reverse());
 assert(await p.locator('#next').isHidden());
 await p.click('#prev');
 await savedStatus(20,23);
 assert.equal((await savedOptions()).length,21);
 await p.click('#next');
 await savedStatus(23);
 assert.equal(calls.length,googleBefore);
 assert(savedRequests.length>=9);
 for(const req of savedRequests){
  assert.equal(req.method(),'GET');
  assert.equal(req.postData(),null);
  assert.equal(req.headers().authorization,undefined);
  assert.equal(req.headers()['x-report-session'],undefined);
  assert(!req.url().includes('private-draft'));
  for(const key of new URL(req.url()).searchParams.keys())
   assert(['google','lang','project_id','list','page','q','sort','dir','snapshot'].includes(key));
 }
 p.off('request',watchSaved);
 await p.selectOption('#target',{label:oneItem(1)});
 await p.locator('#gsc dl').waitFor();await p.locator('#ga4 dl').waitFor();
 assert.equal(calls.findLast(c=>!c.ga).body.dimensionFilterGroups[0].filters[0].expression,'https://one.test/item?x=1');
 for(const name of ['gsc','ga4']){
  const box=p.locator('#'+name+' .fix-comparison');
  await box.locator('button').click();
  await box.locator('b').waitFor();
  assert.match(await box.innerText(),/2 мая 2026.*8 мая 2026[\s\S]*17 мая 2026.*23 мая 2026/);
  const pair=calls.filter(c=>c.ga===(name==='ga4')).slice(-2);
  assert.deepEqual(pair.map(c=>(c.ga?c.body.dateRanges[0]:c.body).startDate),['2026-05-02','2026-05-17']);
  for(const c of pair) {
   if(c.ga)assert.equal(c.body.dimensionFilter.andGroup.expressions[1].filter.stringFilter.value,'/item?x=1');
   else assert.equal(c.body.dimensionFilterGroups[0].filters[0].expression,'https://one.test/item?x=1');
  }
  assert.equal(await box.locator('p').count(),4);
  const choose=box.locator('select'),date=box.locator('input[type=date]');
  await choose.selectOption('manual');
  assert.equal(await box.locator('b').count(),0);
  const noQuery=calls.length;
  await box.locator('button').click();
  await box.getByText(/Укажите корректную дату/).waitFor();
  await date.fill('2026-07-02');
  await box.locator('button').click();
  await box.getByText(/Укажите корректную дату/).waitFor();
  assert.equal(calls.length,noQuery);
  await date.fill('2026-07-01');
  await box.locator('button').click();
  await box.getByText(/Второй период ещё/).waitFor();
  assert.match(await box.innerText(),/23 июня 2026.*29 июня 2026[\s\S]*3 июля 2026.*9 июля 2026/);
  assert.equal(calls.length,noQuery+1);
  assert.equal((name==='ga4'?calls.at(-1).body.dateRanges[0]:calls.at(-1).body).endDate,'2026-06-29');
  await box.getByRole('button',{name:'Обновить данные'}).click();
  await box.getByText(/Второй период ещё/).waitFor();
  assert.equal(calls.length,noQuery+2);
  assert.equal(await box.locator('b').count(),0);
  await date.fill('2026-06-25');
  await box.locator('button').click();
  await box.getByText(/Плановый конец/).waitFor();
  assert.equal(await box.locator('b').count(),0);
  assert.equal((name==='ga4'?calls.at(-1).body.dateRanges[0]:calls.at(-1).body).endDate,
    name==='ga4'?'2026-06-30':'2026-06-29');
  assert.equal(calls.length,noQuery+4);
  if(name==='gsc'){
   await date.fill('2024-01-05');
   await box.locator('button').click();
   await box.getByText(/16 месяцев/).waitFor();
  }
  assert.equal(calls.length,noQuery+4);
  const fullStart=calls.length;
  await date.fill('2026-01-01');
  await box.locator('button').click();
  await box.locator('b').waitFor();
  assert.match(await box.innerText(),/Ваша дата правки · 1 января 2026/);
  assert.match(await box.innerText(),/24 декабря 2025.*30 декабря 2025[\s\S]*3 января 2026.*9 января 2026/);
  const requests=calls.slice(fullStart);
  assert.equal(requests.length,2);
  for(const c of requests){
   assert.equal(c.ga,name==='ga4');
   if(c.ga) assert.equal(c.body.dimensionFilter.andGroup.expressions[1].filter.stringFilter.value,'/item?x=1');
   else {
    assert.equal(c.body.dimensionFilterGroups[0].filters[0].expression,'https://one.test/item?x=1');
    assert.equal(c.body.dataState,'final');
   }
  }
  assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
  await date.fill('2026-05-01');
  assert.equal(await box.locator('b').count(),0);
 }
 console.log('PASS user-supplied edits, buffer dates, explicit URL, immediate refresh, partial weeks, time zones, no stale result');
 mode='empty';
 await p.locator('#gsc .fix-comparison button').click();
 await p.locator('#gsc .fix-comparison').getByText(/Недостаточно сопоставимых/).waitFor();
 assert.equal(await p.locator('#gsc .fix-comparison b').count(),0);
 mode='limited';
 await p.locator('#ga4 .fix-comparison button').click();
 await p.locator('#ga4 .fix-comparison').getByText(/Недостаточно сопоставимых/).waitFor();
 assert.equal(await p.locator('#ga4 .fix-comparison b').count(),0);
 mode='ok';
 console.log('PASS fix comparison, exact URL, periods, missing rows');
 const allSaved=await p.locator('#target option').evaluateAll(list=>list.slice(1).map(opt=>({id:opt.value,url:opt.text})));
 assert.equal(new Set(allSaved.map(o=>o.id)).size,23);
 assert.deepEqual(allSaved.map(o=>o.url),[...oldest].reverse());
 for(const opt of allSaved){
  if(opt.id!==await p.inputValue('#target')){
   await p.selectOption('#target',opt.id);
   await p.locator('#gsc dl').waitFor();await p.locator('#ga4 dl').waitFor();
  }
  assert.equal(calls.findLast(c=>!c.ga).body.dimensionFilterGroups[0].filters[0].expression,opt.url);
  assert.equal(calls.findLast(c=>c.ga).body.dimensionFilter.andGroup.expressions[1].filter.stringFilter.value,opt.url.slice('https://one.test'.length));
 }
 await p.click('#prev');
 await savedStatus(20,23);
 assert.equal(await p.locator('#target option:checked').innerText(),'https://one.test/');
 assert.equal(await p.locator('#scope').innerText(),'https://one.test/');
 console.log('PASS saved URLs, all four orders, 23 exact GSC/GA4 targets, stable selected URL after collapse');
 mode='basic';await period('ga4',365);
 await p.getByText(/только базовые показатели/).waitFor();
 assert.equal(await p.locator('#ga4 dd').count(),2);
 assert.deepEqual(calls.at(-1).body.dimensionFilter,calls.at(-2).body.dimensionFilter);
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
 await pick('ga4','properties/1');await pick('gsc','sc-domain:two.test');
 assert(calls.findLast(c=>c.ga).path.includes('properties/1:runReport'));
 const insights=p.locator('#page-insights');
 await insights.locator('article').nth(2).waitFor();
 await p.locator('#gsc .jump-insights').press('Enter');
 assert(await insights.locator('h2').evaluate(h=>h===document.activeElement));
 assert.equal(await insights.locator('.events .insight-url').innerText(),'/sample-0');
 assert.equal(await insights.locator('.no-clicks .insight-url').innerText(),'/sample-2');
 await insights.locator('.near-top button:last-child').click();
 const segment=p.locator('#google-pages select');
 assert.equal(await segment.inputValue(),'near-top');
 assert.equal(await p.locator('#google-pages tbody tr').count(),1);
 await segment.selectOption('no-clicks');
 const subset=await downloadReport(p.locator('#google-pages').getByText(/JSON/));
 assert.equal(subset.group,'no-clicks');
 assert.deepEqual(Object.keys(subset.pages),['https://two.test/sample-2','https://two.test/sample-1']);
 // Changing the date range must never silently widen a filtered export.
 await period('gsc',90);
 await p.locator('#gsc dl').waitFor();
 await insights.locator('.no-clicks').waitFor();
 assert.equal(await segment.inputValue(),'no-clicks');
 const refreshed=await downloadReport(p.locator('#google-pages').getByText(/JSON/));
 assert.deepEqual(Object.keys(refreshed.pages),Object.keys(subset.pages));
 mode='compare';
 const trends=p.locator('.page-trends');
 await p.locator('#gsc .jump-trends').press('Enter');
 assert(await trends.locator('[data-source=gsc]').evaluate(b=>document.activeElement===b));
 await trends.locator('[data-source=gsc]').press('Enter');
 await trends.locator('.trend-summary').waitFor();
 assert.equal(await trends.locator('.coverage strong').innerText(),'1 / 2');
 assert.equal(await trends.locator('.trend-row b').innerText(),'-24');
 const history=trends.locator('.traffic-history:not(.traffic-plan)');
 assert.match(await trends.locator('.traffic-alert').innerText(),/неполные/);
 await history.locator('summary').press('Enter');
 const write=p.waitForRequest(r=>r.method()==='POST'&&r.postData()?.includes('trend=save'));
 await history.getByText('Сохранить сводку',{exact:true}).click();
 const payload=(await write).postData();
 assert(!/sample-|mock|Bearer/.test(payload));
 await history.getByText('Сводка сохранена',{exact:true}).waitFor();
 assert.equal(await history.locator('li strong').innerText(),'24 → 0');
 const watch=await ctx.newPage();
 await watch.route('**/*',r=>r.request().url().startsWith(base+'/')?r.continue():r.abort());
 await watch.goto(base+'/aivisiory/dashboard?lang=ru&project_id='+fixture.second);
 const warning=watch.locator('.traffic-watch');
 assert.match(await warning.innerText(),/−100%.*GSC.*24 → 0/);
 assert.match(await warning.innerText(),/неполные данные/);
 assert(await warning.evaluate(n=>n.scrollWidth<=n.clientWidth));
 await warning.locator('a').click();
 assert.equal(watch.url(),second+'&google=1#gsc');
 await watch.locator('#gsc h2').waitFor();
 await watch.close();
 assert.equal((await ctx.request.post(second+'&google=1',{form:{trend:'list'}})).status(),403);
 assert.equal(pageCalls.at(-1).body.startDate,'2026-01-01');
 assert.equal(pageCalls.at(-1).body.endDate,'2026-03-31');
 await trends.locator('.traffic-plan summary').press('Enter');
 assert.match(await trends.locator('.traffic-plan li').first().innerText(),/топ-10/);
 await trends.locator('.traffic-plan .trend-url').first().click();
 await p.locator('#gsc dl').waitFor();
 assert.equal(await p.inputValue('#direct-url'),'https://two.test/sample-2');
 await p.getByRole('button',{name:'К отчёту проекта'}).click();
 assert(await trends.locator('[data-source=gsc]').evaluate(b=>document.activeElement===b));
 const searchGroup=p.locator('#google-pages input[type=search]');
 const requests=pageCalls.length;
 await searchGroup.fill('sample-1');
 assert.equal(await history.count(),0);
 assert.equal(await trends.locator('.coverage strong').innerText(),'0 / 1');
 assert.equal(await trends.locator('.loss strong').innerText(),'—');
 await searchGroup.fill('');
 await history.locator('summary').click();
 await history.getByText('Последние 12 записей').click();
 await history.locator('li').waitFor();
 assert.equal(await history.locator('li').count(),1);
 assert.equal(pageCalls.length,requests);
 await period('ga4',28);
 await p.locator('#ga4 dl').waitFor();
 await trends.locator('[data-source=ga4][aria-pressed=false]').click();
 await trends.locator('.trend-row').first().waitFor();
 assert.equal(await trends.locator('.gain strong').innerText(),'2');
 assert.equal(await trends.locator('.traffic-alert').count(),0);
 await history.locator('summary').click();
 await history.getByText('Последние 12 записей').click();
 await history.getByText('Записей пока нет').waitFor();
 assert.equal(await trends.locator('.trend-row b').first().innerText(),'+79');
 assert.deepEqual(pageCalls.at(-1).body.dateRanges,[{startDate:'56daysAgo',endDate:'29daysAgo'}]);
 assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
 await p.locator('#ga4').getByRole('button',{name:'Вся история'}).click();
 await p.locator('#ga4 dl').waitFor();
 assert.equal(await trends.locator('.trend-row').count(),0);
 mode='no-group';
 await period('gsc',28);
 await p.locator('#gsc dl').waitFor();
 await insights.locator('.near-top').waitFor({state:'hidden'});
 await p.waitForFunction(()=>document.querySelector('#google-pages select option:checked')?.textContent.endsWith(' · 0'));
 assert.equal(await segment.inputValue(),'no-clicks');
 assert.equal(await p.locator('#google-pages tbody tr').count(),0);
 assert.equal(await p.locator('#google-pages').getByText(/JSON/).count(),0);
 mode='ok';
 await segment.selectOption('');
 await p.locator('#gsc').getByRole('button',{name:'16 месяцев'}).click();
 await insights.locator('.near-top').waitFor();
 await insights.locator('.events .insight-url').click();
 await p.locator('#ga4 dl').waitFor();
 assert.equal(await p.inputValue('#direct-url'),'https://two.test/sample-0');
 assert(await insights.isHidden());
 await p.getByRole('button',{name:'К отчёту проекта'}).click();
 await insights.locator('h2').waitFor();
 assert.equal(await p.inputValue('#target'),'0');
 await p.selectOption('#target',String(fixture.foreign));
 await p.locator('#ga4 dl').waitFor();await p.locator('#gsc dl').waitFor();
 assert.equal(calls.findLast(c=>c.ga).body.dimensionFilter.andGroup.expressions[0].filter.stringFilter.value,'two.test');
 await p.locator('#google-pages tbody tr').first().waitFor();
 assert.equal(await p.locator('#google-pages tbody tr').count(),25);
 const pagesRegion=p.locator('#google-pages .page-scroll');
 assert.equal(await pagesRegion.getAttribute('role'),'region');
 assert.match(await pagesRegion.getAttribute('aria-label'),/Страницы для анализа/);
 assert.equal(await pagesRegion.locator('th[scope=col]').count(),8);
 await p.locator('#google-pages input[type=search]').press('Tab');
 assert(await pagesRegion.evaluate(node=>node===document.activeElement));
 await pagesRegion.press('ArrowRight');
 await p.waitForFunction(()=>document.querySelector('#google-pages .page-scroll').scrollLeft>0);
 const pagesPanel=p.locator('#google-pages');
 await pagesPanel.getByRole('button',{name:'Следующая страница'}).press('Enter');
 assert.equal(await pagesRegion.locator('tbody tr').count(),1);
 assert(await pagesRegion.evaluate(node=>node===document.activeElement));
 await p.waitForFunction(()=>document.querySelector("#google-pages .page-scroll").scrollLeft===0);
 assert.match(await pagesRegion.getAttribute('aria-label'),/26–26 \/ 26/);
 await pagesPanel.getByRole('button',{name:'Предыдущая страница'}).press('Enter');
 assert.equal(await pagesRegion.locator('tbody tr').count(),25);
 const search=pagesPanel.locator('input[type=search]');
 await search.fill('no-such-page');
 assert(await pagesRegion.isHidden());
 await search.fill('/FOUND');
 const filtered=await downloadReport(pagesPanel.getByText(/JSON/));
 assert.deepEqual(Object.keys(filtered.pages),['https://two.test/found?ref=a']);
 assert.ok(filtered.filtered);
 await search.fill('/found');
 assert.equal(await pagesRegion.locator('tbody tr').count(),1);
 const row=await p.locator('#google-pages tbody tr').first().innerText();
 assert.match(row,/two.test\/found/);assert(!row.includes('www.'));
 assert.equal(pageCalls.findLast(c=>c.ga).body.dimensionFilter.filter.stringFilter.matchType,'EXACT');
 assert.equal(pageCalls.findLast(c=>!c.ga).body.dimensionFilterGroups[0].filters[0].expression,'^https://two\\.test/');
 await p.click('.page-link');
 await p.locator('#gsc dl').waitFor();await p.locator('#ga4 dl').waitFor();
 assert.equal(calls.findLast(c=>!c.ga).body.dimensionFilterGroups[0].filters[0].expression,'https://two.test/found?ref=a');
 await p.fill('#direct-url','https://www.two.test/forbidden');await p.click('#direct button');
 await p.getByText(/Нужен URL/).waitFor();
 await p.fill('#direct-url','https://two.test/another?x=1');await p.click('#direct button');
 await p.locator('#ga4 dl').waitFor();await p.locator('#gsc dl').waitFor();
 assert.equal(calls.findLast(c=>c.ga).body.dimensionFilter.andGroup.expressions[1].filter.stringFilter.value,'/another?x=1');
 assert.equal(calls.findLast(c=>!c.ga).body.dimensionFilterGroups[0].filters[0].expression,'https://two.test/another?x=1');
 const token=await p.evaluate(()=>JSON.parse(document.querySelector('#report-config').textContent).csrf);
 assert.equal((await ctx.request.post(second+'&google=1',{form:{csrf:token,page_url:'https://www.two.test/page'}})).status(),422);
 await p.click('#google-pages td:last-child button');
 await p.getByText('Сохранено',{exact:true}).waitFor();
 const changed=await ctx.request.post(second+'&google=1',{form:{csrf:token,source:'gsc',key:''}});
 assert.equal(changed.status(),204);
 await p.evaluate(()=>document.dispatchEvent(new Event('visibilitychange')));
 await p.locator('#gsc dl').waitFor({state:'detached'});
 assert.equal(await p.locator('#ga4 dl').count(),1);
 assert.match(await p.locator('#gsc').innerText(),/другой вкладке/);
 await p.clock.setFixedTime(new Date('2025-06-30T20:00:00Z'));
 await pick('gsc','sc-domain:two.test');
 assert.equal(calls.findLast(c=>!c.ga).body.startDate,'2024-02-29');
 await p.locator('#gsc tbody tr').first().waitFor();
 const disconnected=await ctx.request.post(second+'&google=1',{form:{csrf:token,source:'gsc',key:''}});
 assert.equal(disconnected.status(),204);
 const invalidDownloads=[];
 const recordDownload=file=>invalidDownloads.push(file.suggestedFilename());
 p.on('download',recordDownload);
 await p.locator('#gsc').getByText(/JSON/).click();
 await p.locator('#gsc dl').waitFor({state:'detached'});
 assert.equal(await p.locator('#ga4 dl').count(),1);
 assert.match(await p.locator('#gsc').innerText(),/другой вкладке/);
 assert.deepEqual(invalidDownloads,[]);
 const denial='**/*&check=1&url_id=*';
 const remaining=await downloadReport(pagesPanel.getByText(/JSON/));
 assert.deepEqual(Object.keys(remaining.pages['https://two.test/found?ref=a']),['ga4']);
 invalidDownloads.length=0;
 await p.route(denial,r=>r.fulfill({status:403}));
 await pagesPanel.getByText(/JSON/).click();
 await p.locator('#scope').getByText(/HTTP 403/).waitFor();
 assert.equal(await p.locator('#ga4 dl, #google-pages tbody tr').count(),0);
 assert.deepEqual(invalidDownloads,[]);
 p.off('download',recordDownload);
 await p.unroute(denial);
 for(const service of ['ga4','gsc']){
  await p.goto(base+'/aivisiory/analysis-workspace?lang=ru&google=1');
  assert.equal(await p.inputValue('#domain'),'');
  await connect(service);
  await p.locator('#'+service+' select').first().selectOption(service==='ga4'?'properties/2':'sc-domain:two.test');
  if(service==='ga4'){
   await p.locator('#ga4-domain').waitFor();
   assert.deepEqual(await p.locator('#ga4-domain option:enabled').evaluateAll(opts=>opts.map(o=>o.value)),['one.test','quiet.test','two.test']);
   await p.selectOption('#ga4-domain','two.test');
  }
  assert.equal(await p.inputValue('#domain'),'two.test');
  await p.click('#open-project');
  await p.locator('#'+service+' dl').waitFor();
  assert.equal(new URL(p.url()).searchParams.get('project_id'),String(fixture.second));
  const links=await p.locator('#vision-menu a').evaluateAll(nodes=>nodes.map(a=>a.href));
  for(const path of ['dashboard','analysis-workspace','project-seo-comparison','seo-reports']){
   const scoped=links.map(href=>new URL(href)).filter(u=>u.pathname==='/aivisiory/'+path);
   assert.ok(scoped.length>0,path);
   for(const u of scoped)assert.equal(u.searchParams.get('project_id'),String(fixture.second));
  }
  assert.equal(await p.locator('#target option:checked').innerText(),'Проект · two.test');
  assert.equal(await p.inputValue('#direct-url'),'https://two.test/');
  if(service==='gsc') await p.fill('#direct-url','');
  await p.click('#direct button');
  await p.locator('#'+service+' dl').waitFor();
  assert.equal(await p.locator('#scope').innerText(),'https://two.test/');
  const home=calls.findLast(c=>c.ga===(service==='ga4')).body;
  if(service==='ga4') assert.equal(home.dimensionFilter.andGroup.expressions[1].filter.stringFilter.value,'/');
  else assert.equal(home.dimensionFilterGroups[0].filters[0].expression,'https://two.test/');
  // The summary appears before the page breakdown. Do not navigate away during its fetch.
  await p.locator('#'+service+' tbody tr').first().waitFor();
  if(service==='ga4'){
   await p.route(denial,r=>r.fulfill({status:403}));
   await period('ga4',90);
   await p.locator('#scope').getByText(/HTTP 403/).waitFor();
   assert.equal(await p.locator('#ga4 dl, #google-pages tbody tr').count(),0);
   await p.unroute(denial);
  }
 }
 await p.goto(base+'/aivisiory/analysis-workspace?lang=ru&google=1');
 await p.fill('#domain','four.test');await p.click('#open-project');
 await p.locator('#heading').getByText('four.test').waitFor();
 // Project creation saves the homepage, but the report starts at project scope.
 const savedCount=n=>savedStatus(n);
 await savedCount(1);
 const fourthProject=new URL(p.url()).searchParams.get('project_id');
 assert(Number(fourthProject)>0&&![fixture.first,fixture.second].map(String).includes(fourthProject));
 assert.equal(await p.inputValue('#target'),'0');
 assert.deepEqual(await p.locator('#target option').allTextContents(),['Проект · four.test','https://four.test/']);
 const homeId=await p.locator('#target option').nth(1).getAttribute('value');
 assert.match(homeId,/^[1-9]\d*$/);
 const findSaved=p.locator('#find input[name=q]');
 await findSaved.fill('/not-saved');
 await p.locator('#count').filter({hasText:/^Совпадений нет$/}).waitFor();
 assert.deepEqual(await p.locator('#target option').allTextContents(),['Проект · four.test']);
 await findSaved.fill('');
 await p.click('#find button');
 await savedCount(1);
 assert.equal(await p.inputValue('#direct-url'),'https://four.test/');
 await p.click('#direct button');
 assert.equal(await p.locator('#scope').innerText(),'https://four.test/');
 assert.equal(await p.inputValue('#target'),homeId);
 assert.equal(new URL(p.url()).searchParams.get('url_id'),homeId);
 assert(await p.getByText(/URL не сохранён/).isHidden());
 await connect('ga4');await p.locator('#ga4 select').first().selectOption('properties/2');
 await p.locator('#ga4-domain').waitFor();
 assert.equal(await p.locator('#ga4-domain option:enabled').count(),0);
 assert.equal(await p.locator('#ga4 dl').count(),0);
 assert.deepEqual(errors,[]);
 await p.fill('#direct-url','https://four.test/check?x=1');
 await p.click('#direct button');
 await p.getByText(/URL не сохранён/).waitFor();
 assert.equal(await p.inputValue('#target'),'live');
 assert(!new URL(p.url()).searchParams.has('url_id'));
 await findSaved.fill('missing-url');
 await p.locator('#count').filter({hasText:/^Совпадений нет$/}).waitFor();
 assert.equal(await p.inputValue('#target'),'live');
 assert.equal(await p.inputValue('#direct-url'),'https://four.test/check?x=1');
 await findSaved.fill('');
 await savedCount(1);
 await p.getByRole('button',{name:'Сохранить страницу'}).click();
 await p.waitForURL(u=>Number(u.searchParams.get('url_id'))>0);
 await savedCount(2);
 const savedId=new URL(p.url()).searchParams.get('url_id');
 assert.notEqual(savedId,homeId);
 assert.equal(new URL(p.url()).searchParams.get('project_id'),fourthProject);
 assert(!p.url().includes('check'));
 await p.reload();
 await savedCount(2);
 assert.equal(await p.inputValue('#direct-url'),'https://four.test/check?x=1');
 assert.equal(await p.inputValue('#target'),savedId);
 assert.equal(await p.locator('#target option[value="'+homeId+'"]').textContent(),'https://four.test/');
 assert.deepEqual(errors,[]);
 console.log('PASS new project homepage, empty filtered list, exact URL save and reload');
 const listRoute=u=>u.origin===base&&u.searchParams.get('list')==='1';
 for(const status of [401,403]){
  await p.route(listRoute,route=>route.fulfill({status}));
  await findSaved.fill('check');
  await p.locator('#count').filter({hasText:'HTTP '+status}).waitFor();
  assert.equal(await p.locator('#target option').count(),0);
  assert(await findSaved.isDisabled());
  assert.equal(await p.locator('#ga4 dl,#gsc dl,#google-pages tbody tr').count(),0);
  await p.unroute(listRoute);
  await p.reload();
  await savedCount(2);
 }
 console.log('PASS Pacific month boundaries, leap year, filtered JSON, access recheck on both exports');
 console.log('PASS 3 pagination cycles, two valid second pages, filtered GSC sites, keyboard tables');
 console.log('PASS 2 projects, scoped pages, OAuth consent, reports, paging, errors, isolation and disconnect',calls.length,'details',detailCalls.length,'pages',pageCalls.length);
 async function quickGoogleTests(){
  // Keep this page's Google routes, but start a fresh document with no active tokens.
  mode='ok';
  const url=second+'&google=1#google-connect';
  const auth='https://www.googleapis.com/auth/';
  const analytics=auth+'analytics.readonly',searchConsole=auth+'webmasters.readonly';
  const combined=[analytics,searchConsole];
  const button=p.locator('#connect-google'),message=p.locator('#google-connect [role=status]');
  const ga=p.locator('#ga4 select').first(),gsc=p.locator('#gsc select').first();
  const access='quick-google-test-token';
  const backend=[],googleCalls=[];
  const record=req=>{
   const u=new URL(req.url());
   if(u.origin===base)backend.push(req);
   if(u.hostname.endsWith('.googleapis.com')&&req.method()!=='OPTIONS')googleCalls.push(u.hostname);
  };
  async function start(grant){
   await p.reload();
   await button.waitFor();
   await p.locator('#target option[value="0"]').waitFor({state:'attached'});
   assert.equal(await p.locator('#ga4 dl,#gsc dl').count(),0);
   googleCalls.length=0;
   await p.evaluate(({grant,access})=>{
    window.quickPrompts=[];
    if(grant==='missing'){delete window.google;return;}
    google.accounts.oauth2={
     initTokenClient(options){
      return {requestAccessToken(){
       const scopes=options.scope.trim().split(/\s+/).sort();
       window.last=options;
       window.quickPrompts.push({scopes,incremental:options.include_granted_scopes});
       if(grant==='cancel')return options.error_callback({type:'popup_closed'});
       const scope=scopes.length>1&&grant?grant:options.scope;
       options.callback({access_token:access,token_type:'Bearer',expires_in:3600,scope});
      }};
     },
     hasGrantedAllScopes(response,...requested){
      const allowed=response.scope.split(/\s+/);
      return requested.every(s=>allowed.includes(s));
     }
    };
   },{grant,access});
   await button.click();
  }
  const prompts=async(...expected)=>{
   assert.deepEqual(await p.evaluate(()=>window.quickPrompts),
    expected.map(scopes=>({scopes,incremental:false})));
  };
  async function manualOverlap(){
   const local=base+'/aivisiory/api/local-reports';
   const writes=()=>backend.filter(req=>req.method()==='POST'&&req.url()===local);
   const save=p.locator('#gsc #gsc-overlap-save'),status=p.locator('#gsc-overlap-status');
   const open=p.locator('#gsc-overlap-open');
   await start(searchConsole);
   await p.locator('#gsc dl').waitFor();
   await save.waitFor();
   assert.equal(await p.inputValue('#target'),'0');
   assert.match(await save.innerText(),/Сохранить сравнение страниц/);
   assert.equal(overlapCalls.length,0,'The comparison must be explicitly requested');
   assert.equal(writes().length,0);
   // An out-of-scope page must reject the whole response, even alongside a valid page.
   for(const failure of ['overlap-empty','overlap-provisional','overlap-invalid','overlap-wrong-host','overlap-denied']){
    mode=failure;
    const [answer]=await Promise.all([p.waitForResponse(r=>overlapCalls.includes(r.request())),save.click()]);
    await answer.finished();
    await p.locator('#gsc-overlap-save:enabled').waitFor();
    await status.filter({hasText:/\S/}).waitFor();
    assert(await open.isHidden());
    assert.equal(writes().length,0,failure);
   }
   mode='ok';
   // The first write reaches MySQL, but the client loses the receipt.
   let firstId;
   await p.route(local,async r=>{
    const first=await r.fetch();
    assert.equal(first.status(),201);
    firstId=(await first.json()).report_id;
    await r.fulfill({status:503,json:{error:'SERVICE_UNAVAILABLE'}});
   },{times:1});
   await save.click();
   await save.filter({hasText:'Повторить сохранение'}).waitFor();
   assert(await open.isHidden());
   const [saved]=await Promise.all([
    p.waitForResponse(r=>r.request().method()==='POST'&&r.url()===local),save.click()
   ]);
   assert.equal(saved.status(),200);
   const report=await saved.json();
   assert.equal(report.report_id,firstId);
   assert.equal(report.replayed,true);
   assert.equal(writes()[0].postData(),writes()[1].postData());
   assert.equal(report.charged_cents,0);
   assert.equal(report.billing_status,'NOT_BILLABLE');
   assert.equal(writes().length,2);
   assert.equal(overlapCalls.length,6);
   const google=overlapCalls.at(-1),body=google.postDataJSON();
   assert.equal(google.method(),'POST');
   assert.match(decodeURIComponent(new URL(google.url()).pathname),/\/sites\/sc-domain:two\.test\/searchAnalytics\/query$/);
   assert.equal((await google.allHeaders()).authorization,'Bearer '+access);
   assert.deepEqual(body.dimensions,overlapDimensions);
   assert.equal(body.dataState,'final');
   assert.equal(body.rowLimit,1000);
   assert.deepEqual(body.dimensionFilterGroups,[{filters:[{dimension:'page',operator:'includingRegex',expression:'^https://two\\.test/'}]}]);
   const posted=saved.request().postDataJSON();
   assert.equal(Number(posted.project_id),Number(fixture.second));
   assert(!posted.url_id);
   assert.equal(posted.service,'cannibalization');
   assert.equal(posted.data.provider,'google_gsc');
   assert.deepEqual(posted.data.request_context.dimensions,overlapDimensions);
   assert.equal(posted.data.request_context.property,'sc-domain:two.test');
   assert.deepEqual(posted.data.response.rows.map(row=>row.keys[2]),overlapUrls);
   await open.waitFor();
   await p.locator('#gsc-overlap-save:enabled').waitFor();
   const href=new URL(await open.getAttribute('href'),base);
   assert.equal(href.origin+href.pathname,base+'/aivisiory/analysis-workspace');
   assert.equal(href.hash,'#detail_rows');
   assert.deepEqual(Object.fromEntries(href.searchParams),{project_id:String(fixture.second),lang:'ru',service_report_id:String(report.report_id)});
   // Read back immutable rows from the test session instead of relying on the POST summary.
   const read=await ctx.request.get(local+'?'+new URLSearchParams({
    project_id:fixture.second,report_id:report.report_id,report_kind:'service',lang:'ru'
   }),{maxRedirects:0});
   assert.equal(read.status(),200);
   const persisted=await read.json();
   assert.equal(Number(persisted.id),report.report_id);
   assert.equal(persisted.result.service,'cannibalization');
   assert.equal(persisted.result.metrics.overlap_contexts,1);
   const detail=persisted.result.detail;
   assert.equal(detail.query_page_summaries[0].same_context_overlap,true);
   assert.equal(detail.overlaps[0].date,body.startDate);
   assert.deepEqual(detail.overlaps[0].pages.map(row=>row.url),overlapUrls);
   assert(!JSON.stringify(persisted).includes(access));
   const view=await ctx.newPage();
   try{
    view.setDefaultTimeout(5000);
    await view.route('**/*',r=>r.request().url().startsWith(base+'/')?r.continue():r.abort());
    assert.equal((await view.goto(href.href)).status(),200);
    const section=view.locator('section[data-report-detail="'+report.report_id+'"]');
    await section.locator('#detail_rows:target').waitFor();
    assert.match(await section.innerText(),/Выборка неполная/);
    for(const prefix of ['detail_','overlap_']){
     const grid=section.locator('[data-grid="'+prefix+'"][data-ready="1"]');
     await grid.waitFor();
     assert.deepEqual(await grid.locator('tbody tr td a[href]').evaluateAll(items=>items.map(a=>a.href)),overlapUrls);
    }
   }finally{await view.close();}
   await p.selectOption('#target',String(fixture.foreign));
   await p.locator('#gsc dl').waitFor();
   assert(await save.isHidden());
   assert(await open.isHidden());
   assert.equal(writes().length,2);
   assert.equal(overlapCalls.length,6);
   await p.goto(url);
   console.log('PASS explicit project GSC comparison, rejected data, scoped MySQL report and both link targets');
  }
  await p.goto(url);
  assert.equal(await p.locator('#heading').innerText(),'two.test');
  // Earlier tests left both resource choices saved. Exercise first-time discovery too.
  const csrf=await p.evaluate(()=>JSON.parse(document.querySelector('#report-config').textContent).csrf);
  for(const source of ['ga4','gsc']){
   const cleared=await ctx.request.post(second+'&google=1',{form:{csrf,source,key:''}});
   assert.equal(cleared.status(),204);
  }
  p.on('request',record);
  try{
   await start('');
   await p.locator('#gsc dl').waitFor();
   assert.equal(await gsc.inputValue(),'sc-domain:two.test');
   await ga.locator('option[value="properties/2"]').waitFor({state:'attached'});
   assert.equal(await ga.inputValue(),'');
   await p.fill('#ga4-search','properties/2');
   assert.equal(await ga.locator('option:enabled').count(),1);
   assert.equal(await ga.inputValue(),'');
   assert.equal(await p.locator('#ga4 dl').count(),0);
   await ga.selectOption('properties/2');
   await p.locator('#ga4 dl').waitFor();
   assert.equal(await p.inputValue('#ga4-domain'),'two.test');
   assert.match(calls.findLast(c=>c.ga).path,/properties\/2:runReport/);
   assert.match(calls.findLast(c=>!c.ga).path,/sc-domain:two\.test\//);
   await prompts(combined);
   assert.deepEqual(new Set(googleCalls),new Set(['analyticsadmin.googleapis.com',
    'analyticsdata.googleapis.com','www.googleapis.com']));
   assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));

   // Even with saved resources, a partial grant must never fetch the other service.
   await start(searchConsole);
   await p.locator('#gsc dl').waitFor();
   await prompts(combined);
   assert.deepEqual(new Set(googleCalls),new Set(['www.googleapis.com']));
   assert.equal(await p.locator('#ga4 dl').count(),0);
   await pick('ga4','properties/2');
   await prompts(combined,[analytics]);
   assert.equal(await p.locator('#gsc dl').count(),1);

   await start(analytics);
   await p.locator('#ga4 dl').waitFor();
   await prompts(combined);
   assert.deepEqual(new Set(googleCalls),new Set(['analyticsadmin.googleapis.com','analyticsdata.googleapis.com']));
   assert.equal(await p.locator('#gsc dl').count(),0);
   await pick('gsc','sc-domain:two.test');
   await prompts(combined,[searchConsole]);
   assert.equal(await p.locator('#ga4 dl').count(),1);

   await manualOverlap();
   for(const failure of ['cancel','missing']){
    await start(failure);
    await message.filter({hasText:failure==='cancel'?/отмен|закры|не предоставил|повторите/i:/модуль Google/i}).waitFor();
    await prompts(...(failure==='cancel'?[combined]:[]));
    assert(await button.isEnabled());
    assert.equal(await p.locator('#ga4 dl,#gsc dl').count(),0);
    assert.deepEqual(googleCalls,[]);
   }
   assert(backend.some(req=>req.method()==='POST'));
   for(const req of backend){
    const headers=await req.allHeaders();
    assert(!headers.authorization&&!JSON.stringify([req.url(),headers,req.postData()]).includes(access),
     'A Google access token reached the application server');
   }
   assert.deepEqual(errors,[]);
   console.log('PASS one Google consent, scoped discovery, partial grants, fallback and cancellation');
  }finally{p.off('request',record);}
 }
 await quickGoogleTests();
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
