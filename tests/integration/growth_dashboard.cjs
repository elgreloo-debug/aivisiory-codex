'use strict';
const assert=require('node:assert/strict');
const {chromium}=require('playwright-core');
const {DASHBOARD_ADDRESS:address,PROJECT:project,SID:sid,REVOKED:revoked,OTHER:other,LAST_ACTION:last}=process.env;
assert.equal(address,'127.0.0.1:8123');
const base='http://'+address,api=base+'/aivisiory/api/growth/';
const action=api+'actions',opportunity=api+'opportunities';
const words={
 en:['Show tasks','Saved tasks','Planned','Find growth opportunities','Saved','Before'],
 ru:['Показать задачи','Сохранённые задачи','Запланирована','Найти возможности роста','Сохранено','До'],
 ua:['Показати завдання','Збережені завдання','Заплановано','Знайти можливості зростання','Збережено','До']
};
const payload={status:'VERIFIED',start:'2026-10-01',end:'2026-10-07',sampled_pages:1,sample_limit:250,
 opportunities:[{url:'https://large.example/test',type:'CTR_REVIEW',evidence:{impressions:200,clicks:2,ctr:0.01,average_position:5},recommended_action:'Review title, description and search intent; verify impact using later GSC data.'}],
 action_plan:[{id:'1234567890abcdef1234',url:'https://large.example/test',title:'Review organic search snippet',steps:[]}]};
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROME_BIN});
 try{
  const p=await browser.newPage(),errors=[];
  p.setDefaultTimeout(6000);
  p.on('pageerror',e=>errors.push(e.name));
  await p.context().addCookies([{name:'PHPSESSID',value:sid,url:base}]);
  const out=p.locator('#growth-actions-results'),rows=out.locator('tbody > tr'),more=p.locator('#growth-actions-more');
  const list=p.locator('#growth-actions-form button'),find=p.locator('#growth-form button'),offers=p.locator('#growth-results');
  const enter=async el=>{await el.focus();await p.keyboard.press('Enter');};
  let result=null,saveCount=0,wrong=false;
  await p.route('**/*',async r=>{
   const req=r.request(),url=req.url();
   if(!url.startsWith(base+'/'))return r.abort();
   if(url===opportunity&&result)return result(r);
   if(url===action&&req.postData()?.includes('\r\nsave\r\n')){
    saveCount++;
    const body=req.postData();
    for(const [key,value] of Object.entries({project_id:project,days:'7',action_key:payload.action_plan[0].id}))
     if(!body.includes('name="'+key+'"\r\n\r\n'+value+'\r\n'))wrong=true;
    return r.fulfill({json:{status:'OK',action:{id:1}}});
   }
   if(url===api+'impact')return r.fulfill({json:{status:'OBSERVED_COMPARISON',before:{clicks:1,ctr:0.01},after:{clicks:3,ctr:0.03},delta:{clicks:2,ctr_percentage_points:2},verified_fix:false}});
   return r.continue();
  });
  let i=0;
  for(const [lang,[show,caption,planned,findText,saved,before]] of Object.entries(words)){
   for(const width of [360,1280]){
    result=null;
    await p.setViewportSize({width,height:850});
    await p.goto(base+'/aivisiory/dashboard?lang='+lang+'&project_id='+project);
    assert.equal(await list.innerText(),show);
    assert.equal(await find.innerText(),findText);
    await enter(list);await more.waitFor({state:'visible'});
    assert.equal(await rows.count(),30);
    assert.equal(await out.locator('caption').innerText(),caption);
    const selected=rows.nth(i);
    await selected.locator('select').selectOption('PLANNED');
    await enter(selected.locator('button').first());
    await selected.locator('td').nth(2).filter({hasText:planned}).waitFor();
    assert.ok(await selected.locator('select').evaluate(el=>document.activeElement===el));
    assert.match(await selected.locator('td').nth(3).innerText(),/^\d{4}-/);
    await enter(more);await rows.nth(59).waitFor();
    assert.equal(await rows.count(),60);
    assert.ok(await more.isHidden());
    assert.ok(await rows.nth(30).evaluate(el=>document.activeElement===el));
    p.once('dialog',dialog=>dialog.accept('2026-10-01'));
    await enter(rows.nth(59).locator('button').last());
    const impact=out.locator('td table');
    await impact.waitFor();
    assert.ok((await impact.innerText()).includes(before));
    assert.ok((await impact.innerText()).includes("+2"));
    assert.ok(!(await impact.innerText()).includes('verified_fix'));
    await p.selectOption('#actions-project',other);
    assert.equal(await rows.count(),0);
    await enter(list);
    await out.locator('p').waitFor();
    await p.waitForFunction(()=>document.querySelector('#growth-actions-results').getAttribute('aria-busy')==='false');
    assert.equal(await rows.count(),0);
    const csrf=await p.locator('#growth-form [name=csrf]').inputValue();
    const guest=await browser.newContext();
    for(const url of [action,opportunity,api+"impact"])assert.equal((await guest.request.post(url,{form:{project_id:project}})).status(),401);
    await guest.close();
    const post=async params=>p.request.post(action,{form:{csrf,project_id:project,...params}});
    assert.equal((await post({operation:'list',project_id:revoked})).status(),403);
    assert.equal((await post({operation:'save',action_key:'bad',days:7})).status(),422);
    const stale=await post({operation:'status',action_id:last,expected:'SUGGESTED',next:'DISMISSED'});
    assert.equal((await stale.json()).changed,false);
    const disconnected=p.waitForResponse(opportunity);
    await enter(find);
    assert.equal((await disconnected).status(),409);
    await offers.filter({hasText:'Google Search Console'}).waitFor();
    await p.selectOption('#growth-days','7');
    let release,begin;
    const gate=new Promise(resolve=>{release=resolve;});
    const started=new Promise(resolve=>{begin=resolve;});
    result=async r=>{begin();await gate;await r.fulfill({json:payload});};
    await enter(find);await started;
    await p.selectOption('#growth-project',other);
    const delayed=p.waitForResponse(opportunity);
    release();await delayed;
    assert.equal(await offers.locator('button').count(),0);
    await p.selectOption('#growth-project',project);
    result=r=>r.fulfill({json:payload});
    await enter(find);
    const save=offers.locator('button');
    await save.waitFor();
    await enter(save);
    await save.filter({hasText:saved}).waitFor();
    await enter(save);
    assert.equal(await p.inputValue('#actions-project'),project);
    assert.equal(saveCount,i+1);assert.equal(wrong,false);
    await p.selectOption('#growth-days','28');
    assert.equal(await save.count(),0);
    i++;
    console.log('PASS growth',lang,width,'60 tasks, transition, conflict, keyboard, revoked access, stale response and save selection');
   }
  }
  assert.deepEqual(errors,[]);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
