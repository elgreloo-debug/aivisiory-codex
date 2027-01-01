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
    // WebKit viewport emulation, not an iOS device or a native keyboard.
    const layouts=[];
    const measure=async(name,width,height)=>{
      await page.setViewportSize({width,height});
      await page.evaluate(async()=>{await document.fonts.ready;await new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)));});
      const sample=await page.evaluate(()=>({
        viewport:document.querySelector('meta[name="viewport"]')?.content||'',
        width:document.documentElement.clientWidth,scrollWidth:document.documentElement.scrollWidth,
        scale:visualViewport.scale,heading:!!document.querySelector('main h1')?.textContent?.trim()
      }));
      assert.ok(sample.viewport.includes('width=device-width')&&sample.heading,name);
      assert.equal(sample.width,width,name);
      assert.equal(sample.scrollWidth,width,name);
      assert.equal(sample.scale,1,name);
      layouts.push({name,width,height});
    };
    for(const [name,path] of [['dashboard',user.path.replace('analysis-workspace','dashboard')],['analysis-workspace',user.path]]){
      const response=await page.goto(origin+path,{waitUntil:'networkidle'});
      assert.ok(response.ok()&&new URL(page.url()).pathname==='/aivisiory/'+name);
      for(const [width,height] of [[375,667],[390,844],[430,932]]){
        await measure(name,width,height);
        await measure(name,height,width);
      }
    }
    await page.setViewportSize({width:375,height:667});
    await page.tap('#public-page > summary');
    const address=page.locator('#public-page input[name=public_url]');
    await address.tap();
    await expect(address).toBeFocused();
    await address.fill('https://competitor.example/catalog/');
    await page.setViewportSize({width:375,height:370});
    await expect(address).toBeFocused();
    await page.setViewportSize({width:667,height:375});
    await expect(address).toHaveValue('https://competitor.example/catalog/');
    assert.ok(await address.evaluate(n=>n.checkValidity()));
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
    await page.setViewportSize(profile.viewport);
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
    const addresses=JSON.parse(await command('addressFixtures'));
    let addressReports=0;
    for(const [lang,phrases] of Object.entries({
      en:['Address only','Path length in bytes','Query length in bytes'],
      ru:['Проверен только адрес','Длина пути в байтах','Длина строки запроса в байтах'],
      ua:['Перевірено лише адресу','Довжина шляху в байтах','Довжина рядка запиту в байтах']
    })){
      for(const [index,id] of addresses.entries()){
        await page.goto(origin+user.path.replace('lang=ru','lang='+lang),{waitUntil:'networkidle'});
        await page.locator('.select-url[data-url-id="'+id+'"]').evaluate(button=>button.click());
        await page.locator('#service-workbench > details').evaluate(el=>el.open=true);
        await page.selectOption('#service-select','page_seo');
        const capture={status:200,observed_at:'2025-01-01T12:00:00Z',headers:{'X-Robots-Tag':['bingbot: noindex',index?'index, follow':'Googlebot: none']}};
        const file={status:200,observed_at:capture.observed_at};
        const loc=index?'https://large.example/new':'http://large.example/offer?tag=a&amp;tag=b';
        const start=loc.replace('&amp;','&');
        capture.status=index?200:503;
        const crawl_evidence={
          redirects:{observed_at:capture.observed_at,hops:[
            {url:start,status:302,location:index?'/done':start},
            {url:index?'https://large.example/done':start,status:capture.status}
          ]},
          robots:{...file,body:'User-agent: Googlebot\n'+(index?'Allow':'Disallow')+': /'},
          sitemap:{...file,body:'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>'+loc+'</loc></url></urlset>'}
        };
        await page.locator('#service-data').evaluate((el,value)=>{el.value=value},JSON.stringify({http_evidence:capture,crawl_evidence}));
        await page.fill('#service-html','<html><head><meta name="robots" content="index, follow"><title>Example</title></head><body><h1>Example</h1></body></html>');
        await page.locator('#service-html').blur();
        const pending=page.waitForResponse(r=>r.url().includes('local-reports')&&r.request().method()==='POST');
        await page.tap('#service-run');
        const reply=await pending;
        assert.equal(reply.status(),201);
        const {saved}=await reply.json();
        const checks=Object.fromEntries(saved.result.checks.map(row=>[row.code,row]));
        for(const key of ['HTTP_ROBOTS','HTTP_META_CONFLICT'])assert.equal(checks[key]?.status,index?'PASS':'ISSUE',key);
        assert.equal(checks.HTTP_META_CONFLICT.evidence.opposing_rules,index?'':'index/noindex, follow/nofollow');
        if(index===0)phrases.push('A04 · X-Robots-Tag',{en:'A35 · HTTP and HTML rules',ru:'A35 · Правила HTTP и HTML',ua:'A35 · Правила HTTP та HTML'}[lang]);
        for(const key of ['A05','A32'])assert.equal(checks[key]?.status,index?'OBSERVED':'NEEDS_REVIEW',key);
        assert.equal(checks.A06.status,'OBSERVED');
        assert.equal(checks.A32.evidence.listed_but_blocked,!index);
        const advice={
          en:['Listed but blocked','URL listed and allowed','XML parsed'],
          ru:['Адрес в карте заблокирован','Адрес в карте доступен для обхода','XML прочитан'],
          ua:['Адресу в карті заблоковано','Адреса в карті доступна для обходу','XML прочитано']
        }[lang];
        for(const key of ['A08','A09','A26'])assert.equal(checks[key]?.status,index?'OBSERVED':'NEEDS_REVIEW',key);
        assert.deepEqual(checks.A26.evidence.status_chain,[302,capture.status]);
        const redirectText={
          en:['Repeated URL. Check for a loop','No repeated URL in this capture','Server error','No 4xx or 5xx'],
          ru:['Повтор адреса. Проверьте наличие цикла','В снимке нет повторов адреса','Ошибка сервера','В переданных ответах нет 4xx'],
          ua:['Повтор адреси. Перевірте наявність циклу','У знімку немає повторів адреси','Помилка сервера','У наданих відповідях немає 4xx']
        }[lang];
        const required=[...phrases,advice[index],advice[2],redirectText[index],redirectText[index+2],checks.A08.recommendation];
        assert.equal(checks.A10.status,index?'OBSERVED':'NEEDS_REVIEW');
        assert.equal(checks.A10.evidence.declared_url_scheme,index?'https':'http');
        assert.deepEqual(checks.A12.evidence,index?{url_path:'/new',path_length:4}:{url_path:'/offer',path_length:6});
        assert.deepEqual(checks.A13.evidence,{has_query:!index,query_length:index?0:11});
        await expect(page.locator('#service-permalink')).toBeVisible();
        for(const stage of ['live','saved']){
          if(stage==='saved')await page.goto(await page.locator('#service-permalink').evaluate(el=>el.href),{waitUntil:'networkidle'});
          for(const phrase of required)await expect(page.locator('#service-content'),lang+" "+stage+" "+index+" "+required.indexOf(phrase)).toContainText(phrase);
        }
        const pdf=await ctx.request.get(await page.locator('#service-pdf').evaluate(el=>el.href));
        assert.equal(pdf.status(),200);
        const text=require('node:child_process').execFileSync('pdftotext',['-','-'],{input:await pdf.body(),encoding:'utf8'}).replace(/\s+/g,' ');
        for(const phrase of required)assert(text.includes(phrase));
        await pdf.dispose();
        addressReports++;
      }
    }
    const savedCount=await count();
    for(const switched of [false,true]){
      const previous=await ctx.newPage();
      await previous.goto(report.href,{waitUntil:"networkidle"});
      await expect(previous.locator("#service-content")).toBeVisible();
      await page.bringToFront();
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
      const menu=await ctx.request.get(origin+'/aivisiory/dashboard?project_menu=1&lang=ru',{maxRedirects:0});
      assert.equal(menu.status(),401);
      assert.deepEqual(await menu.json(),{error:true});
      await menu.dispose();
      const expired=await ctx.request.get(origin+user.path,{maxRedirects:0});
      assert.equal(expired.status(),401);
      const expiredText=await expired.text();
      assert(expiredText.includes('id="workspace-sign-in"')&&expiredText.includes('resume=')&&!expiredText.includes('workspace-config'));
      await expired.dispose();
      await page.tap('#workspace-sign-in');
      await page.waitForURL('**/login?*');
      const resume=new URL(page.url()).searchParams.get('resume');
      assert(resume);
      for(const language of ['en','ru']){
        await page.locator('a[lang="'+language+'"]').click();
        await page.waitForURL('**/login?lang='+language+'&resume=*');
        assert.equal(await page.inputValue('input[name=resume]'),resume);
      }
      const who=switched?JSON.parse(await command('second')):user;
      await page.fill('[name=email]',who.email);
      await page.fill('[name=password]',who.password);
      await page.fill('[name=tenant_id]',String(who.tenant));
      await page.locator('form:has(input[name=password]) button').first().click();
      await page.waitForURL(switched?'**/dashboard?*':'**/analysis-workspace?*');
      if(switched)assert.equal(new URL(page.url()).searchParams.has('project_id'),false);
      else assert.equal(page.url(),origin+user.path);
      await previous.bringToFront();
      await previous.waitForURL("**/dashboard?*",{timeout:12000});
      assert.equal(await previous.locator("#workspace-config,#service-content").count(),0);
      if(switched)assert.equal(await previous.locator('a[href*="service_report_id='+rid+'"]').count(),0);
      await previous.close();
      await page.bringToFront();
      assert.equal(await count(),savedCount);
      const historyUrl=new URL(api);
      historyUrl.searchParams.delete('report_id');
      const listResponse=await ctx.request.get(historyUrl.href);
      assert.equal(listResponse.status(),200);
      const history=await listResponse.json();
      assert.equal(history.total,switched?0:savedCount);
      assert.equal(history.items.some(row=>Number(row.id)===Number(rid)),!switched);
      await listResponse.dispose();
      for(const url of [report.href,api.href,api.href+'&format=pdf',api.href+'&format=csv']){
        const result=await ctx.request.get(url,{maxRedirects:0});
        assert.equal(result.status(),switched?404:200);
        if(switched)assert(!result.headers()['content-disposition']);
        await result.dispose();
      }
      if(switched){
        await page.goto(origin+user.path,{waitUntil:'networkidle'});
        assert.equal(await command('revoke'),'1');
        assert.equal((await page.goto(origin+user.path)).status(),401);
        const entry=page.locator("#workspace-sign-in");
        await expect(entry).toBeVisible();
        assert((await entry.boundingBox()).height>=44);
        assert(new URL(await entry.getAttribute("href"),origin).searchParams.has("resume"));
        await page.tap('#workspace-sign-in');
        await page.waitForURL('**/login?*');
        await page.fill('[name=email]',who.email);
        await page.fill('[name=password]',who.password);
        await page.fill('[name=tenant_id]',String(who.tenant));
        await page.locator('form:has(input[name=password]) button').first().click();
        await page.waitForURL('**/dashboard?*');
        const forbidden=await ctx.request.get(origin+user.path,{maxRedirects:0});
        assert.equal(forbidden.status(),403);
        assert(!(await forbidden.text()).includes('workspace-config'));
        assert.equal(await count(),savedCount);
      }
    }
    assert.deepEqual(errors,[]);
    return {ok:true,engine:'WebKit',version:browser.version(),layouts,device:'iPhone 15 emulation',viewport:profile.viewport,screen:profile.screen,checks,reauth:true,isolatedFormats:4,addressReports,historyIsolation:true,expiredPage:true,revoked:true,languageReturn:true,crawlReports:addressReports,twoTabs:true,redirectReports:addressReports};
  }finally{
    fixture.stdin.end('stop\n');
    if(browser)await browser.close();
    assert.equal(await ended,0);
  }
}
run().then(report=>console.log(JSON.stringify(report))).catch(e=>{
  console.error("WebKit failure",String(e.message).split("\n")[0].split("http")[0].slice(0,65));
  console.error(e.name,e.stack?.split('\n').filter(l=>l.includes('iphone15.cjs:')));process.exitCode=1;
});
