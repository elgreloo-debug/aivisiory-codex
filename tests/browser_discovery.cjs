'use strict';
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const engines=require('playwright-core');
const engine=process.env.UI_ENGINE||'chromium';
(async()=>{
  const browser=await engines[engine].launch(engine==='chromium'?{executablePath:process.env.CHROME_BIN}:{});
  try{
    const page=await browser.newPage({viewport:{width:320,height:820}});
    page.setDefaultTimeout(4500);
    const errors=[];
    let html,locale,checkingStyles=false;
    const assets=new Set(['css/research.css','js/research-page.js','js/research.js','js/report-csv.js',
      'css/vision.css','css/grid.css','js/vision.js','vendor/bootstrap/bootstrap.min.css',
      'fonts/inter/inter-cyrillic-wght-normal.woff2','fonts/inter/inter-latin-wght-normal.woff2',
      'project-folder.svg','project-dropdown.svg'].map(path=>'/aivisiory/assets/'+path));
    page.on('pageerror',e=>errors.push(e.message));
    await page.route('**/*',route=>{
      const url=new URL(route.request().url());
      if(url.href==='https://store.example/' && route.request().isNavigationRequest())
        return route.fulfill({contentType:'text/html; charset=utf-8',body:html});
      if(url.href==='https://store.example/aivisiory/dashboard?project_menu=1&lang='+locale)
        return route.fulfill({json:{projects:[{id:1,hostname:'store.example'}],menu:'',create:false}});
      // During its contrast check axe copies @import rules into the document.
      if(checkingStyles && url.href==='https://store.example/vendor/bootstrap/bootstrap.min.css')
        return route.fulfill({path:'public/assets/vendor/bootstrap/bootstrap.min.css'});
      if(url.origin==='https://store.example' && assets.has(url.pathname))
        return route.fulfill({path:'public'+url.pathname.slice('/aivisiory'.length)});
      errors.push(url.href);
      return route.abort();
    });
    for(const lang of ['ru','uk','en'])for(const id of ['50','73']){
      locale=lang;
      html=execFileSync('php',['-r',String.raw`require "src/Research/Page.php"; AIVisiory\Research\Page::render(1,"store.example",$argv[1],["research"=>$argv[2]]);`,lang,id],{encoding:'utf8'});
      await page.goto('https://store.example/');
      await page.evaluate(()=>document.fonts.ready);
      if(id==='50'){
        await page.fill('#batch','Buy city bike\nBUY  CITY BIKE\nbuy bike helmet\nunknown');
        assert.equal(await page.locator('[data-key]:not([hidden])').count(),2);
        await page.locator('[data-key] summary').first().click();
        await page.locator('.target').first().selectOption({index:3});
        assert.match(await page.innerText('#demand-status'),/⚠ 2/);
        await page.click('#keep-list');
        assert.match(await page.innerText('#versions'),/v1/);
        await page.fill('#min-words','5');
        assert(await page.isDisabled('#export-list'));
        await page.fill('#min-words','1');
        const [file]=await Promise.all([page.waitForEvent('download'),page.click('#export-list')]);
        const csv=require('node:fs').readFileSync(await file.path(),'utf8');
        assert.equal(csv.split('\r\n').length,3);
        assert.equal(csv.match(/store.example\/helmets/g).length,2);
      }else{
        assert.equal(await page.locator('.geo-system').count(),6);
        await page.locator('#geo details').evaluateAll(all=>all.forEach(el=>el.open=true));
        await page.selectOption("#geo-days","14");
        await page.locator(".review-claim").first().check();
        assert.match(await page.innerText("#geo-plan"),/2026-12-12 UTC .* 1$/);
      }
      checkingStyles=true;
      await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
      for(const width of [320,1280]){
        await page.setViewportSize({width,height:820});
        assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
        const issues=await page.evaluate(async()=> (await axe.run({runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}})).violations.map(v=>[v.id,v.nodes.map(n=>n.target)]));
        assert.deepEqual(issues,[]);
      }
      checkingStyles=false;
      assert.deepEqual(errors,[]);
      console.log('PASS',engine,lang,id);
    }
  }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
