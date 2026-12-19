'use strict';
const assert=require('node:assert/strict');
const {spawn}=require('node:child_process');
const {createInterface}=require('node:readline');
const engines=require('playwright-core');
const engine=process.env.UI_ENGINE;
const base='http://127.0.0.1:8123';
assert.equal(process.env.DASHBOARD_ADDRESS,'127.0.0.1:8123');
function fixture(file){
 const child=spawn('php',[file],{env:{...process.env,REAUTH_TEST:'YES'},stdio:['pipe','pipe','inherit']});
 const ended=new Promise(resolve=>child.once('exit',resolve));
 const lines=createInterface({input:child.stdout})[Symbol.asyncIterator]();
 async function command(cmd){
  if(cmd)child.stdin.write(cmd+'\n');
  const result=await lines.next();assert.ok(!result.done,file);return result.value;
 }
 return {command,async stop(){child.stdin.end('stop\n');assert.equal(await ended,0);}};
}
async function main(){
 const browser=await engines[engine].launch(engine==='chromium'?{executablePath:process.env.CHROME_BIN}:{});
 const op=fixture('tests/integration/tab_operator.php'),client=fixture('tests/support/iphone_session.php');
 try{
  const operator=JSON.parse(await op.command()),user=JSON.parse(await client.command());
  const ctx=await browser.newContext(),errors=[];
  ctx.setDefaultTimeout(10000);
  ctx.on('page',page=>page.on('pageerror',err=>errors.push(err.name)));
  await ctx.route('**/*',r=>new URL(r.request().url()).origin===base?r.continue():r.abort());
  const p=await ctx.newPage();
  async function login(person,destination){
   await p.fill('[name=email]',person.email);await p.fill('[name=password]',person.password);
   if(person.tenant)await p.fill('[name=tenant_id]',String(person.tenant));
   else await p.fill('[name=totp]',await op.command('code'));
   await p.locator('form:has(input[name=password]) button').first().click();
   await p.waitForURL('**/'+destination+'?*');
  }
  await p.goto(base+'/aivisiory/login?lang=ru');await login(user,'dashboard');
  const managerLink='a[href*="/account/admin?"]';
  const peer=await ctx.newPage();
  await peer.goto(base+'/aivisiory/dashboard?lang=ru',{waitUntil:'networkidle'});
  for(const page of [p,peer])assert.ok(await page.locator(managerLink).count()>0);
  assert.equal(await client.command('reader'),'1');
  for(const page of [p,peer]){
   await page.bringToFront();
   await page.evaluate(()=>window.dispatchEvent(new Event('focus'))).catch(()=>{});
   await page.waitForSelector(managerLink,{state:'detached'});
   await page.waitForSelector('script[data-dashboard-tab]',{state:'attached'});
   assert.equal(await page.locator(managerLink).count(),0);
  }
  assert.equal(await client.command('owner'),'1');
  await peer.close();await p.bringToFront();
  await p.evaluate(()=>window.dispatchEvent(new Event('focus'))).catch(()=>{});
  await p.waitForSelector(managerLink,{state:'attached'});
  console.log('PASS two tenant dashboards rechecked owner to reader and back');
  const data=JSON.stringify(operator.input);
  const run=p.locator('#service-run'),field=p.locator('#service-data');
  for(const switched of [false,true]){
   const prior=await ctx.newPage();
   await prior.goto(base+user.path,{waitUntil:'networkidle'});
   await p.bringToFront();await p.goto(base+user.path,{waitUntil:'networkidle'});
   await p.locator('#service-workbench > details').evaluate(n=>n.open=true);
   await p.selectOption('#service-select','backlinks');
   await p.click('#service-data-label');await field.fill(data);
   const before=await client.command('count');
   assert.equal(await client.command('invalidate'),'invalidated');
   await run.click();
   await p.locator('#workspace-sign-in:visible').waitFor();
   assert.equal(await field.inputValue(),data);
   await p.locator('#workspace-restore').click();
   await p.waitForURL('**/login?*');
   const encrypted=await p.evaluate(()=>sessionStorage.getItem('aivisiory:manual-draft:v1'));
   assert.ok(encrypted&&!encrypted.includes('large.example'));
   const who=switched?JSON.parse(await client.command('second')):user;
   await login(who,switched?'dashboard':'analysis-workspace');
   await prior.waitForURL('**/dashboard?*');await prior.close();
   assert.equal(await client.command('count'),before);
   assert.equal(await p.evaluate(()=>sessionStorage.getItem('aivisiory:manual-draft:v1')),null);
   if(!switched){
    await p.waitForFunction(()=>document.querySelector('#service-data')?.value.length>0);
    assert.equal(await field.inputValue(),data);assert.equal(await p.inputValue('#service-select'),'backlinks');
    await run.click();await p.locator('#service-permalink:visible').waitFor();
    assert.equal(Number(await client.command('count')),Number(before)+1);
    console.log('PASS same account restored manual draft, no auto-submit, one explicit report');
   }else{
    await p.goto(base+user.path,{waitUntil:'networkidle'});
    assert.ok(!(await field.inputValue()).includes('large.example'));
    assert.equal(await client.command('revoke'),'1');
    assert.equal((await p.goto(base+user.path)).status(),401);
    await p.click('#workspace-sign-in');await login(who,'dashboard');
    assert.equal((await ctx.request.get(base+user.path)).status(),403);
    console.log('PASS different owner isolated and revoked project denied after login');
   }
  }
  // Recheck project-only loss independently from credential expiry.
  await p.goto(base+'/aivisiory/login?lang=ru');
  await login(user,'dashboard');
  await p.goto(base+user.path,{waitUntil:'networkidle'});
  const otherTab=await ctx.newPage();
  await otherTab.goto(base+user.path,{waitUntil:'networkidle'});
  assert.equal(await client.command('removeProject'),'1');
  assert.equal((await ctx.request.get(base+user.path)).status(),403);
  for(const page of [p,otherTab]){
   await page.bringToFront();
   await page.evaluate(()=>window.dispatchEvent(new Event('focus'))).catch(()=>{});
   await page.waitForURL('**/dashboard?*');
   assert.equal(await page.locator('#workspace-config').count(),0);
  }
  await otherTab.close();
  console.log('PASS project-only revocation retires two workspaces with valid session');
  await p.goto(base+'/aivisiory/admin/login?lang=ru');await login(operator,'admin');
  const second=await ctx.newPage();
  const reports=base+'/aivisiory/admin/reports?lang=ru';
  assert.equal((await second.goto(reports)).status(),200);
  assert.equal(await op.command('audit'),'1');
  const tab=await second.locator('script[data-tab]').getAttribute('data-tab');
  const probe=()=>ctx.request.get(base+'/aivisiory/admin',{headers:{'X-Platform-Tab':tab}});
  assert.equal((await probe()).status(),204);
  assert.equal(await op.command('change'),'1');
  assert.equal((await ctx.request.get(reports)).status(),403);
  for(const page of [p,second]){
   await page.bringToFront();
   if(!page.url().includes('/admin/login'))await page.evaluate(()=>window.dispatchEvent(new Event('focus'))).catch(()=>{});
   await page.waitForURL('**/admin/login?*');
   assert.equal(await page.locator('script[data-tab]').count(),0);
  }
  await p.bringToFront();await login(operator,'admin');
  assert.equal(await op.command('audit'),'2');
  assert.equal((await probe()).status(),403);
  assert.equal((await ctx.request.get(reports)).status(),200);
  assert.equal(await op.command('disable'),'1');
  await p.evaluate(()=>window.dispatchEvent(new Event('focus')));
  await p.waitForURL('**/admin/login?*');
  assert.notEqual((await ctx.request.get(reports)).status(),200);
  assert.equal(await op.command('revocations'),'SESSION_ROLE_CHANGED,SESSION_DISABLED');
  assert.deepEqual(errors,[]);
  console.log('PASS operator login and audit, two tabs revoked, auditor login, stale tab isolation, disabled account',engine);
 }finally{await browser.close();await Promise.all([op.stop(),client.stop()]);}
}
main().catch(err=>{console.error(err);process.exitCode=1;});
