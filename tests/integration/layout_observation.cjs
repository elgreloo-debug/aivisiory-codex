'use strict';
// Browser test only. Serve the PHP renderer and approved styles entirely from local files.
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const {readFileSync}=require('node:fs');
const browsers=require('playwright-core');
const engine=process.env.UI_ENGINE||'chromium';
assert.ok(['chromium','firefox','webkit'].includes(engine));
const php=(args,input)=>execFileSync('php',args,{input,encoding:'utf8',timeout:10000});
const origin='http://127.0.0.1:8123';
const css=new Map(['account','approved-workspace-v813'].map(name=>{
    const file='/assets/css/'+name+'.css';
    return [origin+'/aivisiory'+file,readFileSync('public'+file)];
}));
async function check(browser,mode,lang){
    const body=php(['-r',String.raw`require "src/Account/AccountPage.php";
        echo AIVisiory\Account\AccountPage::render($argv[1],$argv[2],"fixture");`,mode,lang]);
    const page=await browser.newPage({viewport:{width:320,height:700},serviceWorkers:'block'});
    page.setDefaultTimeout(5000);
    try{
        const url=origin+'/aivisiory/'+mode;
        await page.route('**/*',route=>{
            const req=route.request(),target=req.url();
            if(req.method()!=='GET')return route.abort();
            if(target===url)return route.fulfill({contentType:'text/html; charset=utf-8',body});
            if(css.has(target))return route.fulfill({contentType:'text/css',body:css.get(target)});
            return route.abort();
        });
        await page.goto(url);
        assert.equal(await page.evaluate(()=>[...document.styleSheets].filter(s=>s.href&&s.cssRules.length).length),2);
        assert.equal(await page.locator('html').getAttribute('lang'),lang);
        const form=page.locator('form:has(input[type=email])');
        const email=form.locator('input[type=email]');
        await email.fill('sample@example.test');
        const passwords=form.locator('input[type=password]');
        assert.equal(await passwords.count(),{login:1,register:2,forgot:0,resend:0}[mode]);
        for(const field of await passwords.all())await field.fill('example-only-test');
        const button=form.locator('button[type=submit]');
        await button.click({trial:true});
        const data=await page.evaluate(()=>({
            observed_at:new Date().toISOString().slice(0,19)+'Z',
            viewport_width:innerWidth,viewport_height:innerHeight,
            content_width:document.documentElement.scrollWidth,
            navigation_names:[...document.querySelectorAll('nav a')].map(a=>a.innerText)
        }));
        data.form_operable=await form.evaluate(f=>f.checkValidity()&&f.querySelector('input[type=email]').value==='sample@example.test');
        const report=JSON.parse(php(['scripts/review_layout.php'],JSON.stringify(data)));
        assert.equal(report.provider_verified,false);
        assert.equal(report.viewport_width,320);
        assert.equal(report.form_without_horizontal_scroll,true);
        assert.equal(report.unnamed_controls,0);
        console.log('PASS',engine,mode,lang,report.viewport_width,data.content_width);
    }finally{await page.close();}
}
(async()=>{
    const browser=await browsers[engine].launch(engine==='chromium'?{executablePath:process.env.CHROME_BIN}:{});
    try{
        for(const mode of ['login','register','forgot','resend'])
            for(const lang of ['en','ru','uk'])await check(browser,mode,lang);
    }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
