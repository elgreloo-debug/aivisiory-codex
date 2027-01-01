'use strict';
const assert=require('node:assert/strict');
const engines=require('playwright-core');
const {DASHBOARD_ADDRESS:address,PROJECT:project,SID:sid}=process.env;
assert.match(address,/^127\.0\.0\.1:[1-9]\d{3,4}$/);
assert.equal(process.env.AIVISIORY_DISPOSABLE_DB,'YES');
const base='http://'+address;
const words={ru:['Всего','Запрос не выполнен.','Записей пока нет.'],
 ua:['Усього','Запит не виконано.','Записів поки немає.'],
 en:['Total','Request failed.','No records yet.']};
(async()=>{
 const engine=process.env.UI_ENGINE||'chromium';
 const browser=await engines[engine].launch(engine==='chromium'?{executablePath:process.env.CHROME_BIN}:{});
 try{
  const p=await browser.newPage(),errors=[];
  p.setDefaultTimeout(6000);
  p.on('pageerror',e=>errors.push(e.name));
  await p.context().addCookies([{name:'PHPSESSID',value:sid,url:base}]);
  let fail=false,hold,fault;
  await p.route('**/*',async route=>{
   const url=new URL(route.request().url());
   if(url.origin!==base)return route.abort();
   if(url.searchParams.get('report_kind')==='network'){
    if(fault){
     const action=fault;fault=null;
     if(action==='offline')return route.abort('internetdisconnected');
     if(action==='malformed')return route.fulfill({json:{total:2,page:1,pages:1,items:[null]}});
     return route.fulfill({status:action,json:{error:'denied'}});
    }
    if(fail){fail=false;return route.fulfill({status:503,body:'offline'});}
    if(hold){const wait=hold;hold=null;await wait;}
   }
   return route.continue();
  });
  const nav=p.locator('#network-pages'),list=p.locator('#network-report-list');
  const message=p.locator('#network-history-message'),search=p.locator('#network-filter input');
  const turn=n=>nav.locator('button[data-page="'+n+'"]:not([data-append])');
  const enter=async el=>{await el.focus();await el.press('Enter');};
  for(const [lang,[total,error,empty]] of Object.entries(words))for(const width of [360,1280]){
   // A same-document fragment navigation retains the preceding search.
   await p.goto("about:blank");
   await p.setViewportSize({width,height:800});
   await p.goto(base+'/aivisiory/analysis-workspace?project_id='+project+'&lang='+lang+'#network-history');
   await message.waitFor({state:'attached'});
   assert.equal(await nav.getAttribute('aria-label'),await p.locator('#network-history h2').textContent());
   assert.equal(await list.locator('[data-row]').count(),20);
   // Live list controls must not select a different URL or navigate away from the current report.
   const picked=await p.inputValue('#selected-url-id'),initial=p.url();
   const pages=p.locator('#url-list'),urlFilter=p.locator('#url-filter input[type=search]');
   const pageRequest=async (action,path,attrs)=>{
    const [response]=await Promise.all([p.waitForResponse(r=>{
     const u=new URL(r.url());
     return u.pathname.endsWith('/api/'+path)&&u.searchParams.get('project_id')===project&&
       Object.entries(attrs).every(([key,value])=>u.searchParams.get(key)===value);
    }),action()]);
    assert.equal(response.status(),200);
    return response.json();
   };
   const next=await pageRequest(()=>p.locator('#url-pages button[data-append]').click(),'project-urls',{page:'2'});
   assert.equal(next.items.length,1);
   await pages.locator('li:nth-child(21)').waitFor();
   assert.equal(new Set(await pages.locator('strong').allTextContents()).size,21);
   await urlFilter.fill('/archive/20');
   await pages.getByText('https://large.example/archive/20',{exact:true}).waitFor();
   await p.waitForFunction(()=>document.querySelectorAll('#url-list [data-row]').length===1);
   assert.equal(await p.inputValue('#workspace-page-picker'),picked);
   await urlFilter.fill('');
   await p.locator('#url-filter select[name=sort]').selectOption('oldest');
   await pages.locator('li:first-child').getByText('https://large.example/archive/1',{exact:true}).waitFor();
   await pageRequest(()=>p.locator('#report-filter input[type=search]').fill('no-match'),'local-reports',{page:'1',q:'no-match'});
   await p.locator('#report-list .empty').waitFor();
   await search.fill('/archive/20');
   await p.waitForFunction(()=>document.querySelectorAll('#network-report-list [data-row]').length===1);
   await search.fill('');
   await p.locator('#network-filter select[name=sort]').selectOption('url');
   await list.locator('li:first-child').getByText('https://large.example/archive/1',{exact:true}).waitFor();
   await p.locator('#network-filter select[name=sort]').selectOption('newest');
   await list.locator('li:first-child').getByText('https://large.example/archive/21',{exact:true}).waitFor();
   assert.equal(await p.inputValue('#selected-url-id'),picked);
   assert.equal(p.url(),initial);
   fail=true;
   await enter(turn(2));
   await p.locator('#network-history-message[role=alert]').waitFor();
   assert.ok((await message.textContent()).startsWith(error));
   assert.equal(await list.locator('[data-row]').count(),20);
   await p.keyboard.press('Enter');
   await nav.locator('[aria-current=page][data-page="2"]:focus').waitFor();
   assert.equal(await message.getAttribute('role'),'status');
   assert.equal(await message.textContent(),total+': 21 · 2 / 2');
   assert.equal(await list.locator('strong').textContent(),'https://large.example/archive/1');
   await enter(turn(1));
   await nav.locator('[aria-current=page][data-page="1"]:focus').waitFor();
   await enter(nav.locator('[data-append]'));
   await list.locator('li:nth-child(21) a:focus').waitFor();
   assert.equal(new Set(await list.locator('strong').allTextContents()).size,21);
   let release;
   hold=new Promise(resolve=>{release=resolve;});
   await search.fill('/archive/20');
   await search.press('Enter');
   await p.locator('#network-report-list[aria-busy=true]').waitFor();
   await search.fill('no-match');
   await search.press('Enter');
   release();
   await list.locator('.empty').waitFor();
   assert.equal(await message.textContent(),empty);
   assert.ok(await search.evaluate(el=>document.activeElement===el));
   await search.fill('/archive/20');
   await search.press('Enter');
   await list.getByText('https://large.example/archive/20',{exact:true}).waitFor();
   assert.equal(await list.locator('strong').count(),1);
   for(const action of ['malformed','offline',401,403]){
    fault=action;
    await search.press('Enter');
    await p.locator('#network-history-message[role=alert]').waitFor();
    assert.equal(await list.locator('strong').count(),typeof action==='number'?0:1,action);
    await enter(p.locator('#network-history-retry'));
    await list.getByText('https://large.example/archive/20',{exact:true}).waitFor();
    await p.locator('#network-history-message[role=status]').waitFor();
    assert.equal(await search.inputValue(),'/archive/20');
   }
   // The visible tab must authorize the list again after a session change.
   fault=403;
   await p.evaluate(()=>{
    Object.defineProperty(document,'hidden',{configurable:true,value:true});
    document.dispatchEvent(new Event('visibilitychange'));
   });
   assert.equal(await list.locator('strong').count(),0);
   assert.equal(await nav.locator('button').count(),0);
   await p.evaluate(()=>{
    delete document.hidden;
    document.dispatchEvent(new Event('visibilitychange'));
   });
   await p.locator('#network-history-message[role=alert]').waitFor();
   assert.equal(await list.locator('strong').count(),0);
   await enter(p.locator('#network-history-retry'));
   await list.getByText('https://large.example/archive/20',{exact:true}).waitFor();
   assert.equal(await list.locator('strong').count(),1);
   await p.goto(base+'/aivisiory/analysis-workspace?project_id='+project+'&lang='+lang+'&research=44');
   const menu=p.locator('#research-menu'),toggle=menu.locator(':scope > summary');
   if(width<820){
    assert.equal(await menu.locator('nav').isVisible(),false);
    await enter(toggle);
   }
   assert.equal(await menu.locator('nav a').count(),49);
   await menu.locator('a[aria-current="page"]').waitFor();
   await enter(p.locator('.skip-report'));
   await p.locator('#research-main:focus').waitFor();
   const summary=p.locator('#report-about summary').filter({hasText:/Как пользоваться примером|Як користуватися прикладом|How to use the sample/});
   await summary.hover();
   assert(await summary.evaluate(el=>{
    const css=getComputedStyle(el);
    const brightness=color=>color.match(/\d+/g).slice(0,3).map(Number).map(v=>v/255)
        .map(v=>v<=.04045?v/12.92:((v+.055)/1.055)**2.4)
        .reduce((s,v,i)=>s+v*[.2126,.7152,.0722][i],0);
    const [a,b]=[brightness(css.color),brightness(css.backgroundColor)].sort((a,b)=>a-b);
    return (b+.05)/(a+.05)>=4.5;
   }));
   assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
   assert.deepEqual(errors,[]);
   console.log('PASS archive',lang,width,'503, retry, focus, append, latest search, malformed, offline, 401/403, menu and contrast');
  }
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
