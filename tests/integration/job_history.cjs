'use strict';
const assert=require('node:assert/strict');
const engines=require('playwright-core');
const {DASHBOARD_ADDRESS:address,PROJECT:project,SID:sid}=process.env;
assert.match(address,/^127\.0\.0\.1:[1-9]\d{3,4}$/);
assert.equal(process.env.AIVISIORY_DISPOSABLE_DB,'YES');
const base='http://'+address;
const words={
 ru:['Создано','Проверено','Ошибка','Не удалось загрузить задания','Нет заданий с таким состоянием.'],
 ua:['Створено','Перевірено','Помилка','Не вдалося завантажити завдання','Немає завдань із таким станом.'],
 en:['Created','Validated','Failed','Unable to load jobs','No jobs match this state.']
};
(async()=>{
 const engine=process.env.UI_ENGINE||'chromium';
 const browser=await engines[engine].launch(engine==='chromium'?{executablePath:process.env.CHROME_BIN}:{});
 try{
  const p=await browser.newPage(),errors=[];
  p.setDefaultTimeout(6000);
  p.on('pageerror',e=>errors.push(e.name));
  await p.context().addCookies([{name:'PHPSESSID',value:sid,url:base}]);
  let fail=false,hold,denied,fault;
  const requests=[];
  await p.route('**/*',async route=>{
   const url=new URL(route.request().url());
   if(url.origin!==base)return route.abort();
   if(url.pathname.endsWith('/offline-jobs')&&url.searchParams.get('action')==='list'){
    requests.push(url.searchParams.get('status')+':'+url.searchParams.get('page'));
    if(fault){
     const action=fault;fault=null;
     if(action==='offline')return route.abort('internetdisconnected');
     const item={job_id:'duplicate',status:'VALIDATED'};
     return route.fulfill({json:{items:[item,item],total:2,page:1,pages:1}});
    }
    if(denied){
     const status=denied;denied=null;
     return route.fulfill({status,json:{error:'denied'}});
    }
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
   const [label,missing,invalid,first,second]={
    en:['Job ID','Enter a job ID.','Use 1 to 64','Job created','Job validated'],
    ru:['ID задания','Введите ID задания.','Используйте от 1 до 64','Задание создано','Задание проверено'],
    ua:['ID завдання','Введіть ID завдання.','Використовуйте від 1 до 64','Завдання створено','Завдання перевірено']
   }[lang];
   const api=[];
   const capture=req=>{
    if(/\/api\/(job-billing|offline-jobs)(\?|$)/.test(req.url())&&!req.url().includes('action=list'))api.push(req.url());
   };
   p.on('request',capture);
   for(const id of ['offline-job-id','billing-job-id']){
    const input=p.locator('#'+id),alert=p.locator('#'+id+'-error');
    assert.equal(await p.locator('label[for="'+id+'"]').textContent(),label);
    for(const value of ['','x y','а','a'.repeat(65)]){
     await input.fill(value);
     await input.press('Enter');
     await alert.waitFor({state:'visible'});
     assert.ok((await alert.textContent()).startsWith(value?invalid:missing));
     assert.equal(await input.getAttribute('aria-invalid'),'true');
     assert.ok(await input.evaluate(n=>n===document.activeElement));
     assert.equal(await input.inputValue(),value);
    }
    await input.fill('A_9-'+'y'.repeat(60));
    assert.ok(await input.evaluate(n=>n.checkValidity()));
    assert.equal(await alert.textContent(),'');
    assert.equal(await input.getAttribute('aria-invalid'),null);
   }
   await p.fill('#billing-job-id','bad id');
   await p.click('#billing-cancel');
   await p.locator('#billing-job-id-error').waitFor({state:'visible'});
   p.off('request',capture);
   assert.deepEqual(api,[]);
   const lookup=p.locator('#offline-job-id'),result=p.locator('#offline-job-result');
   for(const [id,heading] of [['history-1',first],['history-2',second]]){
    await lookup.fill(id);
    await lookup.press('Enter');
    await result.getByText(heading,{exact:true}).waitFor();
    await lookup.fill('editing');
    assert.equal(await result.textContent(),'');
   }
   let resume;
   const delayed=new Promise(resolve=>{resume=resolve;});
   const pattern='**/offline-jobs?*job_id=history-3&*';
   await p.route(pattern,async route=>{await delayed;await route.abort().catch(()=>{});});
   const sent=p.waitForRequest(pattern);
   await lookup.fill('history-3');
   await lookup.press('Enter');
   await sent;
   await lookup.fill('history-4');
   resume();
   await p.unroute(pattern);
   assert.equal(await result.getAttribute('aria-busy'),null);
   assert.equal(await result.textContent(),'');
   assert.ok(await p.locator('#offline-job-form button').isEnabled());
   console.log('PASS job IDs',lang,width,'labels, empty, malformed, 64/65, invalid cancel, two MySQL states, stale request');
   // Isolate pagination from the delayed background refresh triggered by the status checks.
   await p.reload();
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
   for(const status of [401,403]){
    await select.selectOption('all');
    await check('1 / 3 · 41');
    denied=status;
    await next.press('Enter');
    await root.locator('[role=alert]').waitFor();
    assert.equal(await rows.count(),0,'inaccessible history after HTTP '+status);
    assert.equal(await next.isDisabled(),true);
    assert(await root.locator('button').first().evaluate(el=>el===document.activeElement));
    await select.selectOption('RUNNING');
    await check(empty);
   }
   await select.selectOption('all');
   await check('1 / 3 · 41');
   await next.press('Enter');
   await check('2 / 3 · 41');
   for(const action of ['duplicate','offline']){
    fault=action;
    await next.press('Enter');
    await root.locator('[role=alert]').waitFor();
    assert.equal(await rows.count(),20);
    assert.equal((await message.textContent())===error,action==='duplicate');
   }
   const beforeRestore=requests.length;
   denied=403;
   await p.evaluate(()=>{
    window.dispatchEvent(new PageTransitionEvent('pagehide',{persisted:true}));
    window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true}));
   });
   await root.locator('[role=alert]').waitFor();
   assert.equal(await rows.count(),0,'stale rows when returning to a revoked project');
   assert.deepEqual(requests.slice(beforeRestore),['all:1']);
   await root.locator('button').first().press('Enter');
   await check('1 / 3 · 41');
   denied=401;
   await p.evaluate(()=>{
    Object.defineProperty(document,'hidden',{configurable:true,value:true});
    document.dispatchEvent(new Event('visibilitychange'));
    delete document.hidden;
    document.dispatchEvent(new Event('visibilitychange'));
   });
   await root.locator('[role=alert]').waitFor();
   assert.equal(await rows.count(),0,'stale rows on session expiry while backgrounded');
   assert.deepEqual(errors,[]);
   console.log('PASS history',lang,width,'503 retry, page 3, stale filter, background focus, empty, denied 401/403');
  }
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
