'use strict';
// Standalone regression for the shared menu. No network, account or database.
const {execFileSync} = require('node:child_process');
const assert = require('node:assert/strict');
const pw = require('playwright-core');
const catalog = require('../../config/services.json');
const render = String.raw`
require 'src/Research/Menu.php';
require 'src/Research/ProjectAudit.php';
require 'src/ServiceWorkbench/Catalog.php';
AIVisiory\Research\Menu::display(431,$argv[1],AIVisiory\ServiceWorkbench\Catalog::all());
AIVisiory\Research\ProjectAudit::render(431,'test.example',$argv[1]);
`;
async function check(engine) {
  const browser = await pw[engine].launch(engine === 'chromium' ? {executablePath:process.env.CHROME_BIN} : {});
  try {
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    await page.route('**/*', route => route.abort());
    for (const lang of ['ru','uk','en']) {
      for (const width of [390,1280]) {
        await page.setViewportSize({width,height:840});
        const body = execFileSync('php',['-r',render,lang],{encoding:'utf8'});
        await page.setContent(`<!doctype html><html lang="${lang}"><main>${body}</main></html>`);
        await page.addStyleTag({path:'public/assets/css/project-audit.css'});
        await page.locator('#seo-menu summary').click();
        const links = page.locator('#seo-menu a');
        const before = await links.evaluateAll(items => items.map(a=>a.getAttribute('href')));
        assert.equal(new Set(before).size,88);
        assert.equal(before.length,88);
        for (const href of before) {
          const u = new URL(href,'https://test.example');
          assert.equal(u.origin+u.pathname,'https://test.example/aivisiory/analysis-workspace');
          assert.equal(u.searchParams.get('lang'),lang);
          assert.equal(u.searchParams.get('project_id'),'431');
        }
        await page.addScriptTag({path:'public/assets/js/project-audit.js'});
        const expected=before.map(href=>href.includes('&research=')?href+'&view=site':href);
        assert.equal(expected.filter(href=>href.endsWith('&view=site')).length,49);
        const input = page.locator('#service-search');
        assert(await input.isVisible());
        for (const {id} of catalog) {
          await input.fill(id.toUpperCase());
          const match = page.locator(`#seo-menu [data-service="${id}"]`);
          assert(await match.isVisible(),id);
          assert.equal(new URL(await match.getAttribute('href'),'https://test.example').searchParams.get('focus_service'),id);
        }
        await input.fill('absent-000000');
        assert.equal(await page.locator('#seo-menu a:visible').count(),0);
        await input.press('Escape');
        assert.equal(await page.locator('#seo-menu a:visible').count(),88);
        assert.deepEqual(await links.evaluateAll(items => items.map(a=>a.getAttribute('href'))),expected);
        assert.deepEqual(errors,[]);
        console.log('PASS',engine,lang,width,catalog.length,'services, 88 links');
      }
    }
  } finally { await browser.close(); }
}
check(process.argv[2] || 'chromium').catch(e=>{console.error(e);process.exitCode=1;});
