// Browser driver only. The app and test account run on PHP/MySQL.
const {webkit,devices,expect}=require('@playwright/test');
const {spawn}=require('node:child_process');
const {createInterface}=require('node:readline');
const assert=require('node:assert/strict');
const origin='http://127.0.0.1:8123';
async function run(){
  const fixture=spawn('php',['tests/support/iphone_session.php'],{stdio:['pipe','pipe','inherit']});
  const ended=new Promise(resolve=>fixture.once('exit',resolve));
  const output=createInterface({input:fixture.stdout})[Symbol.asyncIterator]();
  let browser;
  try{
    const user=JSON.parse((await output.next()).value);
    const count=async()=>{fixture.stdin.write('count\n');return Number((await output.next()).value)};
    browser=await webkit.launch();
    const ctx=await browser.newContext({...devices['iPhone 13']});
    await ctx.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
    const page=await ctx.newPage();
    page.setDefaultTimeout(8000);
    page.on("pageerror",e=>console.log("WebKit error",e.name,e.message.slice(0,120)));
    await page.goto(origin+'/aivisiory/login?lang=ru');
    await page.fill('[name=email]',user.email);
    await page.fill('[name=password]',user.password);
    await page.fill('[name=tenant_id]',String(user.tenant));
    await page.locator('form:has(input[name=password]) button').first().click();
    await page.waitForURL('**/dashboard?*');
    let total=0;
    for(const lang of ['ru','en','ua']){
      await page.goto(origin+user.path.replace('lang=ru','lang='+lang));
      await page.tap('#service-workbench > details > summary');
      await page.selectOption('#service-select','decline_detection');
      await page.tap('#service-data-label');
      const field=page.locator('#service-data');
      const submit=page.locator('#service-run');
      await field.fill('{');
      await field.blur();
      await expect(field).toHaveValue("{");
      await submit.tap();
      // On an empty form native required-field validation can precede the JSON handler.
      const history=page.locator("#service-field-history");
      await expect(page.locator("#service-field-history:invalid, #service-data[aria-invalid=true]").first()).toBeVisible();
      if(await history.evaluate(el=>el.validity.valueMissing)){
        await expect(history).toBeFocused();
        console.log("Native history validation on first invalid input",lang);
      }
      assert.equal(await count(),total);
      const data=JSON.stringify({history:[{date:"2026-01-01",value:100},{date:"2026-01-02",value:80}]});
      await field.fill(data);
      await expect(history).not.toHaveValue("");
      await field.fill("{");
      await field.blur();
      await submit.tap();
      await expect(field).toHaveAttribute('aria-invalid','true');
      await expect(field).toBeFocused();
      await expect(page.locator('#service-message[role=alert]')).toHaveText(/\S/);
      assert.equal(await count(),total);
      await field.fill(data);
      await field.blur();
      await expect(field).not.toHaveAttribute("aria-invalid","true");
      await ctx.setOffline(true);
      try{
        await submit.tap();
        await expect(page.locator('#service-message[role=alert]')).toHaveText(/\S/);
        await expect(field).toHaveValue(data);
        await expect(submit).toBeEnabled();
        assert.equal(await count(),total);
      }finally{await ctx.setOffline(false)}
      await submit.tap();
      const link=page.locator('#service-permalink');
      await expect(link).toBeVisible();
      total++;
      for(const stage of ['live','reopened']){
        if(stage==='reopened')await page.goto(await link.evaluate(el=>el.href));
        const rows=page.locator('#service-content .decline-observations tbody tr');
        await expect(rows).toHaveCount(1);
        await expect(page.locator('#service-content')).toContainText('-20');
        await expect(page.locator('#service-pdf')).toBeVisible();
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true);
        assert.equal(await count(),total);
      }
      console.log('PASS WebKit iPhone 13 profile',lang,'invalid JSON, simulated offline, retry, save, reopen');
    }
  }finally{
    fixture.stdin.end('stop\n');
    if(browser)await browser.close();
    assert.equal(await ended,0);
  }
}
run().catch(e=>{console.error(e.message.replace(/[0-9a-f]{32,}/gi,'[redacted]'),e.stack?.split('\n').filter(l=>l.includes('iphone_webkit.cjs:')));process.exitCode=1});
