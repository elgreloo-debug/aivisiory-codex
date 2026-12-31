'use strict';
const assert=require('node:assert/strict');
const engines=require('playwright-core');
assert.equal(process.env.AIVISIORY_ENV,'test');
assert.equal(process.env.AIVISIORY_DISPOSABLE_DB,'YES');
assert.match(process.env.DASHBOARD_ADDRESS,/^127\.0\.0\.1:\d+$/);
const base='http://'+process.env.DASHBOARD_ADDRESS;
const {execFileSync}=require('node:child_process');
const app=base+'/aivisiory',api=app+'/api/local-reports';
async function context(browser,errors){
 const ctx=await browser.newContext({serviceWorkers:'block'});
 ctx.setDefaultTimeout(60000);
 ctx.on('page',p=>p.on('pageerror',err=>errors.push(err.name)));
 await ctx.route('**/*',r=>new URL(r.request().url()).origin===base?r.continue():r.abort());
 return ctx;
}
async function submit(p,selector){
 const [response]=await Promise.all([p.waitForNavigation({waitUntil:'load'}),p.locator(selector).click()]);
 assert.equal(response.status(),200,'form response');
}
async function login(p,person){
 await p.fill('[name=email]',person.email);
 await p.fill('[name=password]',person.password);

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
 await p.goto(target,{waitUntil:'load'});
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
(async()=>{const browser=await engines.chromium.launch({executablePath:process.env.CHROME_BIN});
try { for(const lang of ['ru','en','ua']){
const errors=[],customer=await context(browser, errors),p=await customer.newPage();
const tag=require('node:crypto').randomBytes(9).toString('hex');
const person={email:tag+'@example.invalid',password:'Temporary'+tag+'!1',host:'site-'+tag+'.example'};
const checkView=async(access=false)=>{
 assert.ok(await p.locator('link[href$="/vision.css"]').count());
 if(access) assert.equal(await p.locator('.client-rail').count(),0);
 else await p.locator('.client-rail').waitFor({state:'attached'});
 assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),new URL(p.url()).pathname+' overflow');
};
await p.setViewportSize({width:390,height:844});
for(const route of ['login','forgot-password','resend-verification','reset-password','verify-email','register']){
 const token=['verify-email','reset-password'].includes(route)?'&token='+'0'.repeat(64):'';
 await p.goto(app+'/'+route+'?lang='+lang+token);
 await checkView(true);
 assert.equal(await p.locator('html').getAttribute('lang'),lang==='ua'?'uk':lang);
}
await p.fill('[name=email]',person.email);await p.fill('[name=password]',person.password);await p.fill('[name=password_confirm]',person.password);await submit(p,'form:has([name=password_confirm]) button');await p.locator('[role=status]').first().waitFor();
const verify=execFileSync('php',['tests/integration/client_signup_token.php',person.email],{encoding:'utf8'}).trim().split('\n').at(-1); assert.ok(verify.startsWith(app+'/verify-email?'));
await p.goto(verify); await submit(p,'form:has(input[name=token]) button');
await p.goto(app+'/login?lang='+lang);await checkView(true);await login(p,person);
assert.equal(new URL(p.url()).pathname,'/aivisiory/dashboard');
console.log(lang,"PASS signup verification login");
await checkView();
const dashboard=p.url();
const shot=async(name)=>{
 const dir=process.env.CLIENT_SHOTS;
 if(lang==='ru'&&dir)await p.screenshot({path:dir+'/'+name+'.png'});
};
await shot('dashboard-mobile');
assert.equal(await p.locator('.av-balance strong').innerText(),'$0.00');
await p.locator('.av-mast .account-links summary').click();
await p.locator('.av-pop a[href$="#profile"]').click();
await p.fill('[name=first_name]','Анна');
await p.fill('[name=last_name]','Соколова');
await submit(p,'.av-profile-form button');
await p.locator('.av-mast .av-initial').waitFor();
assert.equal(await p.locator('.av-mast .av-initial').textContent(),'А');
assert.equal(await p.locator('.av-mast .av-name').textContent(),'Анна Соколова');
await p.goto(dashboard);
assert.equal(await p.locator('.av-mast .av-name').textContent(),'Анна Соколова');
console.log('PASS saved profile and available balance',lang);
await p.goto(app+'/dashboard/wallet?lang='+lang);
await checkView();
const balance=async()=>Promise.all(['free','held','spent'].map(k=>p.locator('#practice-'+k).innerText()));
const real=()=>p.locator('#available-balance').innerText();
assert.equal(await real(),'$0.00');
assert.deepEqual(await balance(),['$100.00','$0.00','$0.00']);
const post=await p.locator('#practice-wallet form').evaluate(f=>Object.fromEntries(new FormData(f)));
const wallet=p.url();
assert.equal((await customer.request.post(wallet,{form:{...post,csrf:'wrong',practice:'hold'}})).status(),403);
const act=async(name)=>{await submit(p,'#practice-wallet button[value="'+name+'"]');await checkView();};
await act('hold');assert.deepEqual(await balance(),['$99.96','$0.04','$0.00']);
assert.equal((await customer.request.post(wallet,{form:{...post,practice:'hold'}})).status(),422);
await act('cancel');assert.deepEqual(await balance(),['$100.00','$0.00','$0.00']);
await act('hold');await act('finish');
await p.reload();assert.deepEqual(await balance(),['$99.96','$0.00','$0.04']);assert.equal(await real(),'$0.00');
await shot('wallet-mobile');
await p.setViewportSize({width:1536,height:1024});
await checkView();
await shot('wallet');
await p.setViewportSize({width:390,height:844});
console.log('PASS mobile demo funds, replay, cancellation, CSRF, real wallet unchanged');
await p.goto(dashboard);
await p.fill('#hostname',person.host);await submit(p,'form.create-project button[type=submit]:not([name=connect_google])');
const project=new URL(p.url()).searchParams.get('project_id');assert.ok(project);
await workspace(p,project,lang);await checkView();assert.equal(await p.locator('#service-select option').count(),39);console.log("PASS project");
const factorIndex=p.locator('#page-factor-index');
await factorIndex.evaluate(n=>n.open=true);
await p.locator('#factor-lookup').fill('K01');
const route=p.locator('#factor-input-guide a');
await route.waitFor({state:'attached'});
const target=new URL(await route.evaluate(a=>a.href));
assert.equal(target.searchParams.get('focus_service'),'gsc');
assert.equal(target.searchParams.get('project_id'),project);
await factorIndex.evaluate(n=>n.open=false);
await upload(p); const result=await analyze(p); console.log("POST",result.status());assert.equal(result.status(),201);
const body=await result.json(),id=String(body.report_id);
assert.equal(body.charged_cents,0);
assert.equal(body.saved.result.source,'USER_IMPORTED');
assert.equal(body.saved.result.detail.alerts[0].current,80);
await p.waitForSelector('#service-permalink:visible');
const firstLink=await p.locator('#service-permalink').evaluate(n=>n.href);
const firstPdf=await p.locator('#service-pdf').evaluate(n=>n.href);
const firstText=await pdfText(customer,firstPdf,id);
const ids=new Set([id]);
let posts=0;
p.on('request',req=>{if(req.url()===api&&req.method()==='POST')posts++;});
for(let i=0;i<2;i++){
 await p.waitForFunction(()=>document.querySelector('#service-form').getAttribute('aria-busy')==='false');
 const [response]=await Promise.all([
  p.waitForResponse(r=>r.url()===api&&r.request().method()==='POST'),
  p.locator('#service-repeat').evaluate(button=>{button.click();button.click();})
 ]);
 assert.equal(response.status(),201);
 const again=await response.json();
 assert.equal(again.charged_cents,0);
 assert.equal(again.saved.result.detail.alerts[0].current,80);
 ids.add(String(again.report_id));
}
await p.waitForFunction(()=>document.querySelector('#service-form').getAttribute('aria-busy')==='false');
assert.equal(posts,2);assert.equal(ids.size,3);
await p.goto(firstLink);
await p.locator('#service-repeat').click();
assert.equal(await p.evaluate(()=>document.activeElement.id),'service-select');
assert.equal(posts,2);
assert.equal(await pdfText(customer,firstPdf,id),firstText);
console.log('PASS three independent reports, double clicks, original PDF',lang);
const pdf=await p.locator('#service-pdf').evaluate(n=>n.href);assert.equal(new URL(pdf).searchParams.get('report_id'),id);const original=await pdfText(customer,pdf,id);const link=await p.locator('#service-permalink').evaluate(n=>n.href); await p.goto(link,{waitUntil:'load'}); const reopened=await p.locator('#service-pdf').evaluate(n=>n.href); assert.equal(await pdfText(customer,reopened,id),original);assert.deepEqual(errors,[]);console.log("PASS analysis save reopen PDF");
await customer.clearCookies();
assert.equal((await customer.request.get(wallet,{maxRedirects:0})).status(),303);
assert.equal((await customer.request.get(pdf,{maxRedirects:0})).status(),401);
console.log("PASS private PDF");await customer.close();}
}finally{await browser.close()}})().catch(e=>{console.error(e.name,e.code,e.message.split('\n')[0].split('http')[0],e.stack.split('\n').filter(x=>x.includes('client_signup_journey.cjs')),e instanceof assert.AssertionError?e.message:'');process.exitCode=1;})
