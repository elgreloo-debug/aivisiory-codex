'use strict';
const assert=require('node:assert/strict');
const {chromium}=require('playwright-core');
const {DASHBOARD_ADDRESS:address,PROJECT:project,SID:sid}=process.env;
assert.equal(address,'127.0.0.1:8123');
const base='http://'+address;
const words={
 ru:['Создано','Проверено','Ошибка','Не удалось загрузить задания','Нет заданий с таким состоянием.'],
 ua:['Створено','Перевірено','Помилка','Не вдалося завантажити завдання','Немає завдань із таким станом.'],
 en:['Created','Validated','Failed','Unable to load jobs','No jobs match this state.']
};
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROME_BIN});
 try{
  const p=await browser.newPage(),errors=[];
  p.setDefaultTimeout(6000);
  p.on('pageerror',e=>errors.push(e.name));
  await p.context().addCookies([{name:'PHPSESSID',value:sid,url:base}]);
  let fail=false,hold;
  const requests=[];
  await p.route('**/*',async route=>{
   const url=new URL(route.request().url());
   if(url.origin!==base)return route.abort();
   if(url.pathname.endsWith('/offline-jobs')&&url.searchParams.get('action')==='list'){
    requests.push(url.searchParams.get('status')+':'+url.searchParams.get('page'));
    if(fail){fail=false;return route.fulfill({status:503,body:'offline'});}
    if(hold){
     const wait=hold;
     hold=null;
     const response=await route.fetch();
     await wait;
     return route.fulfill({response});
    }
   }
   return route.continue();
  });
  const root=p.locator('#job-history'),select=root.locator('select'),rows=root.locator('li a');
  const next=root.locator('nav button').last(),message=root.locator('p');
  const check=async text=>{
   await root.getByText(text,{exact:true}).waitFor();
   assert.equal(await message.getAttribute('role'),'status');
  };
  for(const [lang,[created,validated,failed,error,empty]] of Object.entries(words))for(const width of [360,1280]){
   await p.goto('about:blank');
   await p.setViewportSize({width,height:800});
   await p.goto(base+'/aivisiory/analysis-workspace?project_id='+project+'&lang='+lang+'#job-history');
   await check('1 / 3 · 41');
   assert.equal(await select.locator('[value=CREATED]').textContent(),created);
   assert.equal(await select.locator('[value=VALIDATED]').textContent(),validated);
   fail=true;
   await next.press('Enter');
   await root.locator('[role=alert]').waitFor();
   assert.equal(await message.textContent(),error);
   assert.equal(await rows.count(),20);
   await p.keyboard.press('Enter');
   await check('2 / 3 · 41');
   assert.deepEqual(requests.slice(-2),['all:2','all:2']);
   await next.press('Enter');
   await check('3 / 3 · 41');
   assert.equal(await root.locator('a:focus').textContent(),'history-1 · '+created);
   let release;
   hold=new Promise(resolve=>{release=resolve;});
   const started=p.waitForRequest(r=>r.url().includes('status=VALIDATED'));
   await select.selectOption('VALIDATED');
   await started;
   await select.selectOption('FAILED');
   release();
   await check('1 / 1 · 1');
   assert.equal(await rows.textContent(),'history-41 · '+failed);
   await rows.focus();
   const old=await rows.elementHandle();
   await p.evaluate(()=>document.dispatchEvent(new Event('workbench-job-background-change')));
   await old.waitForElementState('hidden');
   assert.equal(await root.locator('a:focus').textContent(),'history-41 · '+failed);
   fail=true;
   await select.selectOption('RUNNING');
   await root.locator('[role=alert]').waitFor();
   assert.equal(await rows.count(),0);
   await root.locator('button').first().press('Enter');
   await check(empty);
   assert.equal(await rows.count(),0);
   assert.deepEqual(errors,[]);
   console.log('PASS history',lang,width,'503 retry, page 3, stale filter, background focus, empty');
  }
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
