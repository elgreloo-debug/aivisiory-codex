'use strict';
// Offline render of the public demo template. Only the four local assets are served.
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const engines = require('playwright-core');
const engine = process.env.UI_ENGINE || 'chromium';
assert(['chromium','webkit','firefox'].includes(engine));
const assets = new Set(['css/research.css','js/research-page.js', 'js/report-csv.js', 'js/research.js']);
const render = String.raw`require 'src/Research/Page.php';
AIVisiory\Research\Page::render(1, 'velo.example', $argv[1], ['research'=>$argv[2], 'market'=>$argv[3], 'device'=>$argv[4], 'depth'=>$argv[5]??'10']);`;

(async () => {
  const browser = await engines[engine].launch(engine==='chromium'?{executablePath: process.env.CHROME_BIN}:{});
  try {
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    let html;
    let requests=0;
    await page.route('**/*', route => {
      requests++;
      const {origin, pathname} = new URL(route.request().url());
      if (origin !== 'https://velo.example') return route.abort();
      if (pathname === '/') return route.fulfill({contentType: 'text/html; charset=utf-8', body: html});
      if (pathname === '/aivisiory/analysis-workspace') {
        const params = new URL(route.request().url()).searchParams;
        const args = ['lang','research','market','device','depth'].map(k=>params.get(k));
        const body = execFileSync('php',['-d','allow_url_fopen=0','-r',render,...args], {encoding:'utf8'});
        return route.fulfill({contentType:'text/html; charset=utf-8',body});
      }
      const asset = pathname.replace(/^\/aivisiory\/assets\//, '');
      return assets.has(asset) ? route.fulfill({path: 'public/assets/'+asset}) : route.abort();
    });
    for (const lang of ['ru','uk','en']) {
      html = execFileSync('php',['-d','allow_url_fopen=0','-r',render,lang,'44','0','0'], {encoding:'utf8'});
      await page.goto('https://velo.example/');
      for (const [field,value] of [['research','46'],['depth','100']]) {
        await page.selectOption('select[name='+field+']',value);
        assert(await page.locator('#undo-filters').isVisible());
        const before=page.url();
        const table=await page.locator('tbody').first().innerText();
        await page.context().setOffline(true);
        await page.waitForFunction(()=>!navigator.onLine);
        await page.locator('#report-filters button[type=submit]').click();
        const offline={ru:'Нет сети',uk:'Немає мережі',en:'Offline'}[lang];
        assert((await page.locator('#filter-status').innerText()).startsWith(offline));
        assert.equal(await page.locator('tbody').first().innerText(),table);
        assert.equal(await page.locator('select[name='+field+']').inputValue(),value);
        await page.context().setOffline(false);
        await page.waitForFunction(text=>navigator.onLine && !document.querySelector('#filter-status').textContent.startsWith(text),offline);
        assert.equal(page.url(),before);
        const [response]=await Promise.all([page.waitForNavigation(),page.locator('#report-filters button[type=submit]').click()]);
        assert.equal(response.status(),200);
        assert(await page.locator('#undo-filters').isHidden());
        assert.equal(await page.locator('select[name='+field+']').inputValue(),value);
      }
      assert.equal(await page.locator('tbody tr').count(),100);
      const contexts=[];
      for(let service=44;service<=92;service++){
        const cities=[72,73,75,76,77,78,79,80,91].includes(service)?['0','1']:['0'];
        const devices=[72,73,75,76,77,91].includes(service)?['0','1']:['0'];
        for(const market of cities)for(const device of devices)contexts.push([String(service),market,device]);
      }
      assert.equal(new Set(contexts.map(([id])=>id)).size,49);
      let brief;
      for (const [id,market,device] of contexts) {
        html = execFileSync('php', ['-d','allow_url_fopen=0','-r',render,lang,id,market,device], {encoding:'utf8'});
        await page.goto('https://velo.example/');
        assert(await page.evaluate(()=>document.styleSheets.length>0 && typeof window.downloadReportCsv==='function'));
        await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
        if(id==='84') brief=await page.locator('#report-results tbody').innerText();
        else if(id==='85'){
          const beforeEdit=requests;
          assert.equal(await page.locator('#report-results tbody').innerText(),brief);
          await page.fill('#headline','Buy city bikes');
          await page.fill('#draft','## Demo\n## demo\nBuy city bike. buy city bikes');
          const result=await page.locator('#feedback').innerText();
          assert(result.includes('H1') && result.includes('0/2') && result.includes('buy city bike × 1'),result);
          assert(result.includes({ru:'повторяющиеся',uk:'повтори',en:'duplicate'}[lang]));
          assert.equal(requests,beforeEdit,'editing must stay local');
        }else assert.equal(await page.locator('[name=market]').inputValue(),market);
        if(['54','55'].includes(id))assert.equal(await page.locator('select[name=market]').count(),0);
        if(id==='72'){
          const note=await page.locator('#report-results > p').first().innerText();
          assert(note.includes('9/9') && note.includes(device==='1'?'mobile':'desktop') && note.includes(market==='1'?'Portland':'Seattle'));
        }
        if(id==='87'){
          for(const field of ['term','market','device'])
            assert(await page.locator('select[name='+field+']').isVisible());
          const source=new URL(await page.locator('main > .remedy > a').getAttribute('href'),page.url());
          assert.equal(source.searchParams.get('research'),'56');
          assert.equal(source.searchParams.get('term'),'0');
        }
        if (id==='91') {
          assert.equal(await page.locator('select[name=device]').inputValue(),device);
          const gap = new URL(await page.locator('main > .remedy > a').getAttribute('href'),page.url());
          assert.equal(gap.searchParams.get('research'),'51');
          assert.equal(gap.searchParams.get('market'),market);
          assert.equal(gap.searchParams.get('device'),device);
          assert.equal(await page.locator('thead th').count(),9);
        }
        if (['73','75','76','77'].includes(id)) {
          assert.equal(await page.locator('select[name=device]').inputValue(),device);
          const note=await page.locator('#report-results > p').first().innerText();
          assert(note.includes(device==='1'?'mobile':'desktop') && note.includes(market==='1'?'Portland':'Seattle'));
          await page.selectOption('select[name=device]',device==='1'?'0':'1');
          assert(await page.locator('#filter-status').isVisible());
          assert.equal(await page.locator('#report-results > p').first().innerText(),note);
          await page.selectOption('select[name=device]',device);
        }
        for (const width of [320,1280]) {
          await page.setViewportSize({width,height:800});
          const context = [lang, market, id, device, width].join('/');
          assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),context);
          await page.locator('#download').press('Tab');
          assert(await page.locator('#report-results [role="region"]').evaluate(el=>el===document.activeElement),context);
          const violations = await page.evaluate(async () => (await axe.run({
            runOnly:{type:'tag', values:['wcag2a','wcag2aa','wcag21a','wcag21aa']},
            resultTypes:['violations']
          })).violations.map(v=>[v.id,v.nodes.map(n=>n.target)]));
          assert.deepEqual(violations,[],context);
        }
      }
      assert.deepEqual(errors,[]);
      console.log('PASS 49 services, '+(contexts.length*2)+' views, 320/1280 px, overflow, focus and axe WCAG 2.1 A/AA',lang);
    }
  } finally {
    await browser.close();
  }
})().catch(error=>{console.error(error);process.exitCode=1;});
