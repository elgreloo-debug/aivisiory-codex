'use strict';
const assert=require('node:assert/strict');
const {spawn}=require('node:child_process');
const {createInterface}=require('node:readline');
const engines=require('playwright-core');
const engine=process.env.UI_ENGINE;
const base='http://127.0.0.1:8123';
assert.equal(process.env.DASHBOARD_ADDRESS,'127.0.0.1:8123');
function fixture(file,...args){
 const child=spawn('php',[file,...args],{stdio:['pipe','pipe','inherit']});
 const ended=new Promise(resolve=>child.once('exit',resolve));
 const lines=createInterface({input:child.stdout})[Symbol.asyncIterator]();
 async function command(cmd){
  if(cmd)child.stdin.write(cmd+'\n');
  const result=await lines.next();assert.ok(!result.done,file);return result.value;
 }
 return {command,async stop(){child.stdin.end('stop\n');assert.equal(await ended,0);}};
}
const {execFileSync}=require('node:child_process');
const app=base+'/aivisiory',api=app+'/api/local-reports';
async function context(browser,errors){
 const ctx=await browser.newContext({serviceWorkers:'block'});
 ctx.setDefaultTimeout(10000);
 ctx.on('page',p=>p.on('pageerror',err=>errors.push(err.name)));
 await ctx.route('**/*',r=>new URL(r.request().url()).origin===base?r.continue():r.abort());
 return ctx;
}
async function submit(p,selector){
 const [response]=await Promise.all([p.waitForNavigation({waitUntil:'networkidle'}),p.locator(selector).click()]);
 assert.equal(response.status(),200,'form response');
}
async function login(p,person,op=null){
 await p.fill('[name=email]',person.email);
 await p.fill('[name=password]',person.password);
 if(op)await p.fill('[name=totp]',await op.command('code'));
 await submit(p,'form:has(input[name=password]) button');
}
async function workspace(p,project,lang){
 const locale=lang==='ua'?'uk':lang;
 // Project creation opens the workspace directly. Its first project link switches languages.
 if(new URL(p.url()).pathname==='/aivisiory/analysis-workspace'){
  assert.equal(new URL(p.url()).searchParams.get('project_id'),project);
  assert.equal(await p.locator('html').getAttribute('lang'),locale);
  await p.locator('#workspace-config').waitFor({state:'attached'});
  return;
 }
 assert.equal(new URL(p.url()).pathname,'/aivisiory/dashboard');
 if(!new URL(p.url()).searchParams.has('project_id')){
  assert.equal(await p.locator('#active-project').inputValue(),'');
  assert.ok(await p.locator('.start-project .go-audit').isVisible());
  await p.selectOption('#active-project',project);
  await submit(p,'.project-switcher button');
  assert.equal(new URL(p.url()).searchParams.get('project_id'),project);
 }
 const links=p.locator('a[href*="/analysis-workspace?"][href*="project_id='+project+'"]');
 const target=await links.evaluateAll((nodes,{project,locale})=>nodes.map(a=>new URL(a.href))
  .find(u=>u.searchParams.get('project_id')===project&&u.searchParams.get('lang')===locale)?.href,{project,locale});
 assert.ok(target,'missing workspace link in the current language');
 assert.equal(new URL(target).searchParams.get('project_id'),project);
 await p.goto(target,{waitUntil:'networkidle'});
 await p.locator('#workspace-config').waitFor({state:'attached'});
}
async function upload(p){
 const details=p.locator('#service-workbench > details').first();
 if(!await details.evaluate(n=>n.open))await details.locator('summary').first().press('Enter');
 await p.selectOption('#service-select','decline_detection');
 const draft=p.locator('#service-data');
 if(!await draft.isVisible())await p.locator('#service-data-label').press('Enter');
 await p.setInputFiles('#service-data-file',{name:'pilot.csv',mimeType:'text/csv',
  buffer:Buffer.from('date,value\n2026-01-01,100\n2026-01-02,80\n')});
 await p.waitForFunction(()=>!document.querySelector('#service-run').disabled);
 assert.deepEqual(JSON.parse(await draft.inputValue()).history.map(d=>d.value),[100,80]);
}
async function analyze(p){
 const [r]=await Promise.all([p.waitForResponse(res=>res.url()===api&&res.request().method()==='POST'),
  p.locator('#service-run').press('Enter')]);
 return r;
}
async function pdfText(ctx,url,id){
 const r=await ctx.request.get(url,{maxRedirects:0});
 assert.equal(r.status(),200);assert.match(r.headers()['content-type'],/^application\/pdf/);
 const text=execFileSync('pdftotext',['-','-'],{input:await r.body(),encoding:'utf8'});
 assert.ok(text.includes('#'+id)&&text.trim().length>50,'PDF identity');
 await r.dispose();return text;
}
async function journey(browser,lang){
 const errors=[],customer=await context(browser,errors),staff=await context(browser,errors),owners=await context(browser,errors);
 const owner=fixture('tests/integration/tab_operator.php','owner');
 const outsider=fixture('tests/support/iphone_session.php');
 const op=fixture('tests/integration/tab_operator.php'),client=fixture('tests/integration/customer_path.php');
 const status=step=>console.log(engine,lang,step);
 try{
  const person=JSON.parse(await client.command()),operator=JSON.parse(await op.command());
  const p=await customer.newPage(),admin=await staff.newPage();
  let posts=0;
  customer.on('request',r=>{if(r.url()===api&&r.method()==='POST')posts++;});
  status('register');
  await p.goto(app+'/register?lang='+lang);
  await p.fill('[name=email]',person.email);await p.fill('[name=password]',person.password);
  await p.fill('[name=password_confirm]',person.password);
  await submit(p,'form:has([name=password_confirm]) button');
  await p.locator('[role=status]').first().waitFor();
  const verify=await client.command('mail');
  assert.ok(verify.startsWith(app+'/verify-email?'));
  await p.goto(verify);
  await submit(p,'form:has(input[name=token]) button');
  assert.equal(await client.command('verified'),'yes');
  await p.goto(app+'/login?lang='+lang);await login(p,person);
  assert.equal(new URL(p.url()).pathname,'/aivisiory/dashboard');
  status('create project');
  await p.fill('#hostname',person.host);await submit(p,'form.create-project button[type=submit]:not([name=connect_google])');
  const project=await client.command('project');
  assert.equal(new URL(p.url()).searchParams.get('project_id'),project);
  await workspace(p,project,lang);
  assert.equal(await p.locator('#seo-menu a[data-service]').count(),39);
  assert.equal(await p.locator('#seo-menu a[data-demo]').count(),49);
  assert.equal(await p.locator('#service-select option').count(),39);
  const audit=p.locator('#project-audit');
  assert.equal(await audit.getAttribute('data-host'),person.host);
  await audit.locator('#audit-content dl').first().waitFor();
  const summary=await audit.innerText();
  assert.match(summary,/30\/100/);
  assert.match(summary,/\+25%/);
  assert.match(summary,/P2 · LCP/);
  const auditFile=async attributes=>{
   const data={demo:false,domain:person.host,project:String(project),date:'2026-11-28',market:'Google',days:28,...attributes};
   await p.setInputFiles('#audit-file',{name:'metrics.json',mimeType:'application/json',buffer:Buffer.from(JSON.stringify(data))});
  };
  await auditFile({domain:'wrong.example',links:300});
  await p.waitForFunction(()=>document.querySelector('#audit-error').textContent.length>0);
  assert.equal(await p.locator('#audit-content').innerText(),'');
  await auditFile({links:123,broken:0,da:[0,1,2,3,4,5,6,7,8,9,10,11,12]});
  await p.waitForFunction(()=>document.querySelector('#audit-content').textContent.includes('12/100'));
  assert.doesNotMatch(await audit.innerText(),/P1 · HTTP|Infinity|NaN|P2 · LCP/);
  await p.locator('#audit-reset').evaluate(b=>b.click());
  assert.match(await audit.innerText(),/P1 · HTTP/);
  const research=await customer.newPage();
  const researchUrl=new URL(await p.locator('#research-link').getAttribute('href'),base);
  assert.equal(researchUrl.searchParams.get('project_id'),project);
  await research.setViewportSize({width:390,height:844});
  assert.equal(researchUrl.searchParams.get('view'),'site');
  assert.equal((await research.goto(researchUrl.href)).status(),200);
  assert.equal(await research.locator('#report-results table').count(),0);
  // Verify the actual sample link. A second navigation here can interrupt WebKit.
  const [sample]=await Promise.all([
   research.waitForNavigation({waitUntil:'load'}),
   research.locator('#report-context a').last().click()
  ]);
  const sampleUrl=new URL(research.url());
  assert.equal(sampleUrl.searchParams.get('view'),'demo');
  assert.equal(sampleUrl.searchParams.get('project_id'),project);
  researchUrl.searchParams.set('view','demo');
  const verifyReport=async (n,res)=>{
   assert.equal(res.status(),200,'research '+n);
   assert.equal(await research.locator('#report-filters [name=research] option').count(),49);
   assert.equal(await research.locator('#report-filters [name=research]').inputValue(),String(n));
   const contextHeader=research.locator('header#report-context');
   assert.ok(await contextHeader.isVisible());
   assert.ok((await contextHeader.innerText()).includes('DEMO'));
   assert.ok(await research.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'overflow '+n);
  };
  const visit=async n=>{
   researchUrl.searchParams.set('research',String(n));
   await verifyReport(n,await research.goto(researchUrl.href));
  };
  await verifyReport(44,sample);
  assert.equal(await research.locator('tbody tr').count(),7);
  await research.selectOption('#report-filters [name=research]','46');
  assert(await research.locator('#undo-filters').isVisible());
  await submit(research,'#report-filters button[type="submit"]');
  assert(await research.locator('#undo-filters').isHidden());
  assert.equal(await research.locator('select[name=research]').inputValue(),'46');
  await research.selectOption('[name=depth]','100');
  assert(await research.locator('#undo-filters').isVisible());
  await submit(research,'#report-filters button[type="submit"]');
  assert(await research.locator('#undo-filters').isHidden());
  assert.equal(await research.locator('select[name=research]').inputValue(),'46');
  assert.equal(await research.locator('tbody tr').count(),25);
  for (const expected of [50,75,100]) {
   await submit(research,'.grid-more');
   assert.equal(await research.locator('tbody tr').count(),expected);
  }
  assert.equal(await research.locator('.grid-more').count(),0);
  await visit(67);
  assert.equal(await research.locator('.remedy').count(),1);
  await visit(85);
  await research.fill('#draft','## Demo\nBuy city bike twice. Buy city bike.');
  assert.match(await research.locator('output').innerText(),/× 2/);
  await visit(90);
  await research.fill('#question','rank <img src=x>');
  await research.press('#question','Enter');
  assert.equal(await research.locator('#dialog img').count(),0);
  assert.equal(await research.locator('#dialog b').innerText(),'rank <img src=x>');
  assert.equal(await research.locator('#dialog a').count(),0);
  const rankPrompt={ru:'Какая у нас позиция?',ua:'Яка позиція?',en:'What is our rank?'}[lang];
  await research.fill('#question',rankPrompt);
  await research.press('#question','Enter');
  const source=research.locator('#dialog p').last().locator('a');
  assert.match(await source.innerText(),/buy city bike · #4 ↗/);
  const evidence=new URL(await source.getAttribute('href'),base);
  assert.equal(evidence.searchParams.get('research'),'50');
  assert.equal(evidence.hash,'#comparison-row-1');
  await research.fill('#question','???');
  await research.click('#ask');
  assert.equal(await research.locator('#dialog p').count(),3);
  assert.equal(await research.locator('#dialog a').count(),1);
  if(engine==='chromium'&&lang==='ru'){
   const purposes=new Set();
   for(let n=44;n<=92;n++){
    await visit(n);
    const purpose=(await research.locator('#report-about .page-purpose').innerText()).trim();
    assert.ok(purpose.length>0);
    purposes.add(purpose);
   }
   assert.equal(purposes.size,49);
  }
  assert.equal((await customer.request.get(researchUrl.href+'&term=900')).status(),422);
  const focus=new URL(await p.locator('#seo-menu [data-service="indexability"]').getAttribute('href'),base);
  await research.goto(focus.href);
  assert.equal(await research.locator('#service-select').inputValue(),'indexability');
  await research.close();
  status('PASS research scope, depth, editor and local questions');
  status('operator read and role limits');
  await admin.goto(app+'/admin/login?lang='+lang);await login(admin,operator,op);
  assert.equal(await op.command('audit'),'1');
  const registry=app+'/admin/projects?lang='+lang;
  assert.equal((await admin.goto(registry)).status(),200);
  assert.equal(await admin.locator('tbody tr').count(),0,'no assignments');
  const panel=registry+'&access_project='+project;
  assert.equal((await staff.request.get(panel)).status(),403);
  const manager=await owners.newPage();
  await manager.goto(app+'/admin/login?lang='+lang);
  await login(manager,JSON.parse(await owner.command()),owner);
  await manager.goto(registry);
  await manager.locator('a[href*="access_project='+project+'#"]').click();
  const grant='#operator-access form:has(input[value="GRANT"])';
  const revoke='#operator-access form:has(input[value="REVOKE"])';
  await manager.fill(grant+' [name=operator_email]',operator.email);
  await manager.check(grant+' [name=confirm]');
  const payload=await manager.locator(grant).evaluate(n=>Object.fromEntries(new FormData(n)));
  assert.equal((await owners.request.post(panel,{form:{...payload,csrf:'invalid'}})).status(),403);
  assert.equal((await staff.request.post(panel,{form:payload})).status(),403);
  await submit(manager,grant+' button');
  assert.equal((await owners.request.post(panel,{form:payload})).status(),409);
  assert.equal(await owner.command('assignments'),'GRANT');
  await admin.goto(registry,{waitUntil:'networkidle'});
  assert.equal(await admin.locator('tbody tr').count(),1);
  assert.ok((await admin.locator('main').innerText()).includes(person.host),'assigned project missing');
  const peer=await staff.newPage();
  await peer.goto(registry+'&q=large.example&order=asc');
  assert.equal(await peer.locator('tbody tr').count(),0,'unassigned hostname via search');
  await peer.goto(registry+'&order=desc');
  assert.equal(await peer.locator('tbody tr').count(),1);
  status('PASS scope before search, CSRF, owner-only grant, stale form rejected');
  assert.equal((await staff.request.get(app+'/admin/users',{maxRedirects:0})).status(),403);
  assert.equal((await staff.request.post(registry,{form:{},maxRedirects:0})).status(),405);
  assert.notEqual((await customer.request.get(registry,{maxRedirects:0})).status(),200);
  status('CSV and idle expiry');
  await p.bringToFront();await upload(p);
  const session=(await customer.cookies(app)).find(c=>c.name==='PHPSESSID');
  assert.ok(session);
  assert.equal(await client.command('expire '+decodeURIComponent(session.value)),'expired');
  assert.equal((await analyze(p)).status(),401);
  await p.locator('#workspace-sign-in:visible').waitFor();
  assert.equal(await p.locator('#workspace-restore:visible').count(),0);
  assert.equal(await client.command('reports'),'[]');
  await p.click('#workspace-sign-in');
  await p.waitForURL('**/login?*');
  await login(p,person);
  assert.equal(new URL(p.url()).searchParams.get('project_id'),project);
  assert.equal(await p.locator('#service-data-file').evaluate(el=>el.files.length),0);
  assert.equal(posts,1);
  status('reselect CSV and save');
  await upload(p);
  const result=await analyze(p);
  assert.equal(result.status(),201);
  const body=await result.json(),id=String(body.report_id);
  assert.match(id,/^[1-9]\d*$/);
  assert.equal(body.charged_cents,0);
  assert.equal(body.saved.result.source,'USER_IMPORTED');
  assert.equal(body.saved.result.detail.alerts[0].current,80);
  await p.waitForSelector('#service-permalink:visible');
  const pdf=await p.locator('#service-pdf').evaluate(n=>n.href);
  assert.equal(new URL(pdf).searchParams.get('report_id'),id);
  assert.equal(new URL(pdf).searchParams.get('lang'),lang==='ua'?'uk':lang);
  const original=await pdfText(customer,pdf,id);
  const expected=await client.command('reports');
  const rows=JSON.parse(expected);
  assert.equal(rows.length,1);assert.equal(String(rows[0].id),id);
  assert.equal(rows[0].source,'USER_IMPORTED');assert.equal(rows[0].service_id,'decline_detection');
  status('private PDF, lost cookie and history');
  await customer.clearCookies();
  for(const ctx of [staff,customer]){
   const rejected=await ctx.request.get(pdf,{maxRedirects:0});
   assert.equal(rejected.status(),401);
   assert.ok(!rejected.headers()['content-disposition']);
   assert.ok(!(await rejected.body()).toString('ascii',0,5).startsWith('%PDF-'));
  }
  // Operator access does not confer membership on an unrelated customer account.
  const other=JSON.parse(await outsider.command());
  await admin.goto(app+'/login?lang='+lang);
  await login(admin,other);
  assert.equal(new URL(admin.url()).pathname,'/aivisiory/dashboard');
  assert.equal((await staff.request.get(registry,{maxRedirects:0})).status(),200);
  assert.equal((await staff.request.get(app+'/analysis-workspace?project_id='+project)).status(),403);
  assert.equal((await staff.request.get(researchUrl.href,{maxRedirects:0})).status(),403);
  const foreign=await staff.request.get(pdf,{maxRedirects:0});
  assert.equal(foreign.status(),403);assert.ok(!foreign.headers()['content-disposition']);
  status('operator and unrelated signed-in account denied client report');
  await p.goto(app+'/login?lang='+lang);await login(p,person);
  await workspace(p,project,lang);
  const history=p.locator('#service-report-list li[data-row="'+id+'"] a').first();
  await history.evaluate(a=>{for(let el=a.parentElement;el;el=el.parentElement)if(el.tagName==='DETAILS')el.open=true;});
  await history.click();await p.waitForSelector('#service-content h3');
  assert.ok((await p.locator('#service-content h3').first().innerText()).includes('#'+id));
  const reopened=await p.locator('#service-pdf').evaluate(el=>el.href);
  assert.equal(new URL(reopened).searchParams.get('report_id'),id);
  assert.equal(new URL(reopened).searchParams.get('lang'),new URL(pdf).searchParams.get('lang'));
  assert.ok(await pdfText(customer,reopened,id)===original,'reopened PDF text differs');
  assert.equal(await client.command('reports'),expected);
  assert.equal(posts,2,'unexpected analysis request');
  await admin.goto(registry,{waitUntil:'networkidle'});
  assert.equal(await admin.locator('tbody tr').count(),1);
  await manager.check(revoke+' [name=confirm]');
  await submit(manager,revoke+' button');
  assert.equal(await owner.command('assignments'),'GRANT,REVOKE');
  for(const tab of [admin,peer]){
   await tab.bringToFront();
   await tab.evaluate(()=>window.dispatchEvent(new Event('focus'))).catch(()=>{});
   await tab.waitForSelector('tbody tr',{state:'detached'});
   await tab.waitForSelector('script[data-scope]',{state:'attached'});
   assert.equal(await tab.locator('tbody tr').count(),0);
  }
  assert.equal(await client.command('reports'),expected);
  status('PASS owner revocation, journal and two operator tabs cleared');
  assert.equal(await op.command('disable'),'1');
  assert.ok([401,403].includes((await staff.request.get(registry,{maxRedirects:0})).status()));
  assert.equal(await client.command('project'),project);
  assert.deepEqual(errors,[]);
  status('PASS registered, verified, project, operator limits, expired, reselected, one imported report, same PDF');
 }finally{
  await Promise.all([staff.close(),customer.close(),owners.close()]);
  await Promise.all([op.stop(),client.stop(),outsider.stop(),owner.stop()]);
 }
}
(async()=>{
 const browser=await engines[engine].launch(engine==='chromium'?{executablePath:process.env.CHROME_BIN}:{});
 try{for(const lang of ['ru','en','ua'])await journey(browser,lang);}
 finally{await browser.close();}
})().catch(err=>{
 // Avoid logging URLs with verification tokens or form secrets.
 console.error(err.name,err.code||'',String(err.stack).split('\n').filter(s=>s.includes('customer_path.cjs:')).join('\n'),
  typeof err.actual==='number'?[err.actual,err.expected]:'');
 process.exitCode=1;
});
