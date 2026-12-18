// Isolated local QA driver. No production credentials or remote navigation.
const {webkit,devices,expect}=require('@playwright/test');
const {spawn}=require('node:child_process');
const {createInterface}=require('node:readline');
const assert=require('node:assert/strict');
const url=process.argv[2];
const origin='http://127.0.0.1:8123';
async function run(){
  assert(/^http:\/\/127\.0\.0\.1:8123\/aivisiory\/login(?:\?lang=(?:en|ru|ua))?$/.test(url));
  const data=require('node:fs').readFileSync(0,'utf8');
  const fixture=spawn('php',['tests/support/iphone_session.php'],{env:{...process.env,REAUTH_TEST:'YES'},stdio:['pipe','pipe','inherit']});
  const ended=new Promise(resolve=>fixture.once('exit',resolve));
  const output=createInterface({input:fixture.stdout})[Symbol.asyncIterator]();
  let browser;
  const checks=[];
  try{
    const user=JSON.parse((await output.next()).value);
    const count=async()=>{fixture.stdin.write('count\n');return Number((await output.next()).value)};
    browser=await webkit.launch();
    const profile=devices['iPhone 15'];
    assert(profile?.hasTouch && profile.isMobile);
    const ctx=await browser.newContext({...profile,serviceWorkers:'block'});
    await ctx.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
    const page=await ctx.newPage();
    page.setDefaultTimeout(12000);
    const errors=[];
    page.on('pageerror',e=>errors.push(e.name));
    await page.goto(url,{waitUntil:'networkidle'});
    await page.fill('[name=email]',user.email);
    await page.fill('[name=password]',user.password);
    await page.fill('[name=tenant_id]',String(user.tenant));
    await page.locator('form:has(input[name=password]) button').first().click();
    await page.waitForURL('**/dashboard?*');
    for(const lang of ['ru','en','ua']){
      const before=await count();
      await page.goto(origin+user.path.replace('lang=ru','lang='+lang),{waitUntil:'networkidle'});
      await page.evaluate(()=>{window.touchSeen=false;document.addEventListener("touchstart",e=>{if(e.isTrusted)window.touchSeen=true},{once:true})});
      await page.tap('#service-workbench > details > summary');
      assert(await page.evaluate(()=>window.touchSeen),"trusted touch event missing");
      await page.selectOption('#service-select','backlinks');
      await page.tap('#service-data-label');
      const field=page.locator('#service-data'),submit=page.locator('#service-run');
      await field.fill(data);
      await field.fill('{');
      await field.blur();
      await submit.tap();
      await expect(field).toHaveAttribute('aria-invalid','true');
      await expect(field).toBeFocused();
      await expect(page.locator('#service-message[role=alert]')).toHaveText(/\S/);
      assert.equal(await count(),before);
      await field.fill(data);
      await field.blur();
      await ctx.setOffline(true);
      try{
        await submit.tap();
        await expect(page.locator('#service-message[role=alert]')).toHaveText(/\S/);
        await expect(field).toHaveValue(data);
        await expect(submit).toBeEnabled();
        assert.equal(await count(),before);
      }finally{await ctx.setOffline(false)}
      await submit.tap();
      const link=page.locator('#service-permalink');
      await expect(link).toBeVisible();
      for(const stage of ['live','saved']){
        if(stage==='saved')await page.goto(await link.evaluate(el=>el.href),{waitUntil:'networkidle'});
        const content=page.locator('#service-content');
        await expect(content).toBeVisible();
        for(const id of ['F01','F06','F07','F15'])await expect(content).toContainText(id);
        await expect(page.locator('#service-pdf')).toBeVisible();
        const bounds=await content.evaluate(el=>({iphone:/iPhone/.test(navigator.userAgent),viewport:innerWidth,doc:document.documentElement.scrollWidth,content:el.clientWidth,scroll:el.scrollWidth}));
        console.error(lang,stage,JSON.stringify(bounds));
        assert(bounds.iphone && bounds.viewport===profile.viewport.width && bounds.doc<=bounds.viewport+1 && bounds.content>0 && bounds.scroll<=bounds.content+1);
        assert.equal(await count(),before+1);
      }
      checks.push({lang,invalidJson:true,offlineRetry:true,savedOnce:true,reopened:true});
    }
    // Exercise a real login after invalidating the current credentials version.
    const command=async name=>{fixture.stdin.write(name+'\n');return (await output.next()).value};
    const report=new URL(page.url());
    const rid=report.searchParams.get('service_report_id');
    assert(Number(rid)>0);
    const api=new URL('/aivisiory/api/local-reports',origin);
    api.search=new URLSearchParams({project_id:report.searchParams.get('project_id'),report_kind:'service',report_id:rid});
    const savedCount=await count();
    for(const switched of [false,true]){
      await page.goto(origin+user.path,{waitUntil:'networkidle'});
      await page.locator('#service-workbench > details').evaluate(el=>el.open=true);
      await page.selectOption('#service-select','backlinks');
      await page.tap('#service-data-label');
      await page.fill('#service-data',data);
      await page.locator('#service-data').blur();
      assert.equal(await command('invalidate'),'invalidated');
      await page.tap('#service-run');
      await expect(page.locator('#service-message[role=alert]')).toHaveText(/Сеанс/);
      await expect(page.locator('#workspace-sign-in')).toBeVisible();
      await page.tap('#workspace-sign-in');
      await page.waitForURL('**/login?*');
      const who=switched?JSON.parse(await command('second')):user;
      await page.fill('[name=email]',who.email);
      await page.fill('[name=password]',who.password);
      await page.fill('[name=tenant_id]',String(who.tenant));
      await page.locator('form:has(input[name=password]) button').first().click();
      await page.waitForURL(switched?'**/dashboard?*':'**/analysis-workspace?*');
      if(switched)assert.equal(new URL(page.url()).searchParams.has('project_id'),false);
      else assert.equal(page.url(),origin+user.path);
      assert.equal(await count(),savedCount);
      for(const url of [report.href,api.href,api.href+'&format=pdf',api.href+'&format=csv']){
        const result=await ctx.request.get(url,{maxRedirects:0});
        assert.equal(result.status(),switched?404:200);
        if(switched)assert(!result.headers()['content-disposition']);
        await result.dispose();
      }
    }
    assert.deepEqual(errors,[]);
    return {ok:true,engine:'WebKit',device:'iPhone 15 emulation',viewport:profile.viewport,screen:profile.screen,checks,reauth:true,isolatedFormats:4};
  }finally{
    fixture.stdin.end('stop\n');
    if(browser)await browser.close();
    assert.equal(await ended,0);
  }
}
run().then(report=>console.log(JSON.stringify(report))).catch(e=>{
  console.error(e.name,e.stack?.split('\n').filter(l=>l.includes('iphone15.cjs:')));process.exitCode=1;
});
