'use strict';
const assert=require('node:assert/strict');
const engine=process.env.GOOGLE_TEST_ENGINE||'chromium';
assert.ok(['chromium','firefox','webkit'].includes(engine));
const driver=require('playwright-core')[engine];
const {DASHBOARD_ADDRESS:address,PROJECT:project,SID:sid,REVOKED:revoked,OTHER:other}=process.env;
assert.match(address,/^127\.0\.0\.1:\d+$/);
const base='http://'+address, api=base+'/aivisiory/api/google/metrics';
(async()=>{
 const browser=await driver.launch(engine==='chromium'?{executablePath:process.env.CHROME_BIN,args:['--disable-background-networking']}:{});
 try{
 const page=await browser.newPage();
 page.setDefaultTimeout(6000);
 const errors=[];
 page.on('pageerror',e=>errors.push(e.name));
 await page.context().addCookies([{name:'PHPSESSID',value:sid,url:base}]);
 let mock=null;
 await page.route('**/*',route=>{
  const url=route.request().url();
  if(!url.startsWith(base+'/'))return route.abort();
  return url===api&&mock?mock(route):route.continue();
 });
 const localized={
  en:['Show metrics','Daily metrics','Metrics loaded','There is no data for this period.','Selection changed','Access to this project is denied.','Your session has ended.'],
  ru:['Показать показатели','Показатели по дням','Показатели загружены','Данных за этот период нет.','Параметры изменились','Доступ к этому проекту запрещён.','Сеанс завершён.'],
  ua:['Показати показники','Показники за днями','Показники завантажено','Даних за цей період немає.','Параметри змінилися','Доступ до цього проєкту заборонено.','Сеанс завершено.']
 };
 const form=page.locator('form[action="/aivisiory/api/google/metrics"]'),button=form.locator('button');
 const out=page.locator('#google-analytics-result'),live=page.locator('#google-metrics-status');
 const status=async text=>live.filter({hasText:text}).waitFor({state:'visible'});
 const submit=async()=>{
  await button.focus();
  await page.keyboard.press('Enter');
 };
 for(const [lang,words] of Object.entries(localized)){
  const [label,caption,ready,empty,changed,denied,session]=words;
  for(const width of [360,1280]){
   mock=null;
   await page.setViewportSize({width,height:800});
   const nav=await page.goto(base+'/aivisiory/dashboard?lang='+lang+'&project_id='+project);
   assert.equal(nav.status(),200);
   assert.equal(await button.innerText(),label);
   assert.equal(await live.getAttribute('role'),'status');
   assert.equal(await form.locator('#metrics-project').inputValue(),project);
   const request=page.waitForResponse(api);
   await submit();
   assert.equal((await request).status(),409);
   await page.waitForFunction(()=>document.querySelector('#google-analytics-result').getAttribute('aria-busy')==='false');
   assert.match(await live.innerText(),/Google/);
   const csrf=await form.locator('[name=csrf]').inputValue();
   const guest=await browser.newContext();
   const anonymous=await guest.request.post(api,{form:{source:"GSC",project_id:project}});
   assert.equal(anonymous.status(),401);
   await guest.close();
   const response=await page.request.post(api,{form:{csrf,source:'GSC',project_id:revoked}});
   assert.equal(response.status(),403);
   const payload={status:'VERIFIED',source:'GA4',start:'2026-10-01',end:'2026-10-07',fetched_at:'2026-10-08',
    summary:{sessions:11,active_users:7,key_events:1.5},
    rows:[{date:'2026-10-01',sessions:12,active_users:8,key_events:1.5}],
    previous:{start:'2026-09-24',end:'2026-09-30',row_count:0,summary:{sessions:0}}};
   await form.locator('#metrics-source').selectOption('GA4');
   await form.locator('#metrics-days').selectOption('7');
   mock=r=>r.fulfill({status:429,json:{status:'ERROR',error:'GOOGLE_QUOTA'}});
   await submit();
   await status(({en:'Google request limit',ru:'Достигнут лимит',ua:'Досягнуто ліміту'})[lang]);
   assert.equal(await out.locator('table').count(),0);
   assert.equal(await button.isEnabled(),true);
   mock=r=>r.fulfill({json:payload});
   await submit();await status(ready);
   assert.equal(await button.evaluate(b=>document.activeElement===b),true);
   assert.ok((await out.locator('caption').innerText()).includes(caption));
   assert.equal(await out.getByRole('rowheader').innerText(),'2026-10-01');
   assert.ok((await out.locator('.analytics-comparison').innerText()).includes(empty));
   assert.equal(await out.locator('.analytics-comparison .metric').count(),0);
   assert.equal(await out.locator(':scope > .analytics-summary .metric strong').first().innerText(),'11');
   assert.equal(await out.locator('tbody td').first().innerText(),'12');
   assert.equal(await out.getByRole('table').count(),1);
   if(engine==='chromium'){
   const cdp=await page.context().newCDPSession(page);
   const ax=await cdp.send('Accessibility.getFullAXTree');
   assert.ok(ax.nodes.some(n=>n.role?.value==='table'&&n.name?.value.includes(caption)));
   await cdp.detach();
   }
   const ratio=await out.locator('svg').evaluate(svg=>{
    const luminance=color=>color.match(/\d+/g).slice(0,3).map(c=>Number(c)/255)
      .map(c=>c<=0.04045?c/12.92:((c+0.055)/1.055)**2.4)
      .reduce((sum,c,i)=>sum+c*[0.2126,0.7152,0.0722][i],0);
    const dot=svg.querySelector('circle');
    if(!dot||dot.getBoundingClientRect().width<=0)return 0;
    const a=luminance(getComputedStyle(svg).backgroundColor),b=luminance(getComputedStyle(dot).fill);
    return (Math.max(a,b)+0.05)/(Math.min(a,b)+0.05);
   });
   assert.ok(ratio>=3,'single-day chart contrast '+ratio);
   assert.deepEqual((await out.locator('.analytics-coverage').allTextContents()).map(s=>s.split(': ').pop()),['1 / 7','0 / 7']);
   const daily=payload.rows[0];
   mock=r=>r.fulfill({json:{...payload,rows:[daily,{...daily,date:'2026-10-02',sessions:0},
    {...daily,date:'2026-10-07'}],previous:{...payload.previous,row_count:4}}});
   await submit();await status(ready);
   assert.deepEqual((await out.locator('.analytics-coverage').allTextContents()).map(s=>s.split(': ').pop()),['3 / 7','4 / 7']);
   assert.equal(await out.locator('svg polyline').getAttribute('points'),'16,16 124,154');
   assert.equal(await out.locator('svg circle').getAttribute('cx'),'664');
   mock=r=>r.fulfill({json:{...payload,rows:[]}});
   await submit();await status(empty);
   assert.equal(await out.locator('table').count(),0);
   mock=r=>r.fulfill({json:payload});
   await submit();await status(ready);
   await form.locator('#metrics-project').selectOption(other);
   await status(changed);assert.equal(await out.innerText(),'');
   let release,started;
   const wait=new Promise(resolve=>{release=resolve;});
   const seen=new Promise(resolve=>{started=resolve;});
   mock=async r=>{started();await wait;await r.fulfill({json:payload}).catch(()=>{});};
   await submit();await seen;
   assert.equal(await out.getAttribute('aria-busy'),'true');
   await form.locator('#metrics-project').selectOption(project);
   await status(changed);release();
   for(const [code,text] of [[403,denied],[401,session]]){
    mock=r=>r.fulfill({status:code,body:'not JSON'});
    await submit();await status(text);
    assert.equal(await out.innerText(),'');
    assert.equal(await button.getAttribute('aria-disabled'),'false');
   }
   const settings=await page.goto(base+'/aivisiory/google-resources?lang='+lang+'&project_id='+project);
   assert.equal(settings.status(),200);
   for(const type of ['GSC','GA4']){
    const control=page.locator('button[name=source][value='+type+']');
    assert.equal(await control.isDisabled(),true);
    assert.ok((await control.innerText()).includes('Google'));
    const deniedStart=await page.request.post(base+'/aivisiory/google-connect',{
     form:{csrf,project_id:project,source:type,lang},maxRedirects:0
    });
    assert.equal(deniedStart.status(),403);
    assert.equal(deniedStart.headers().location,undefined);
    assert.ok((await deniedStart.text()).includes({en:'Cannot connect',ru:'Не удалось',ua:'Не вдалося'}[lang]));
   }
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'settings overflow');
   // Without source the active project returns to resource settings without starting OAuth.
   // An archived project must fail before redirect, even with valid membership and CSRF.
   const archived=process.env.ARCHIVED_PROJECT;
   assert.match(archived,/^[1-9][0-9]*$/);
   const start=id=>page.request.post(base+'/aivisiory/google-connect',{
    form:{csrf,project_id:id,lang},maxRedirects:0
   });
   const activeStart=await start(project);
   assert.equal(activeStart.status(),303);
   assert.ok(activeStart.headers().location.startsWith('/aivisiory/google-resources?project_id='+project+'&'));
   const archivedStart=await start(archived);
   assert.equal(archivedStart.status(),403);
   assert.equal(archivedStart.headers().location,undefined);
   const archivedPage=await page.goto(base+'/aivisiory/google-resources?lang='+lang+'&project_id='+archived);
   assert.equal(archivedPage.status(),200);
   const notice={en:'This project is archived',ru:'Проект в архиве',ua:'Проєкт в архіві'}[lang];
   assert.ok((await page.locator('[role=status]').first().innerText()).includes(notice));
   assert.equal(await page.locator('button[name=source]:disabled').count(),2);
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'archive overflow');
   console.log('GOOGLE',engine,lang,width,'PASS');
   console.log('PASS dashboard',lang,width,'HTTP, keyboard, table, comparison, stale response, session');
  }
 }
 assert.deepEqual(errors,[]);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
