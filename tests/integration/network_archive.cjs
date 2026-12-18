'use strict';
const assert=require('node:assert/strict');
const {chromium}=require('playwright-core');
const {DASHBOARD_ADDRESS:address,PROJECT:project,SID:sid}=process.env;
assert.equal(address,'127.0.0.1:8123');
const base='http://'+address;
const words={ru:['Всего','Запрос не выполнен.','Записей пока нет.'],
 ua:['Усього','Запит не виконано.','Записів поки немає.'],
 en:['Total','Request failed.','No records yet.']};
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROME_BIN});
 try{
  const p=await browser.newPage(),errors=[];
  p.setDefaultTimeout(6000);
  p.on('pageerror',e=>errors.push(e.name));
  await p.context().addCookies([{name:'PHPSESSID',value:sid,url:base}]);
  let fail=false,hold;
  await p.route('**/*',async route=>{
   const url=new URL(route.request().url());
   if(url.origin!==base)return route.abort();
   if(url.searchParams.get('report_kind')==='network'){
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
   assert.deepEqual(errors,[]);
   console.log('PASS archive',lang,width,'503, retry, focus, append, latest search');
  }
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
