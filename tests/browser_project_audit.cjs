'use strict';
// Render the actual project audit with its three workspace styles, without Google or a web server.
const {execFileSync} = require('node:child_process');
const assert = require('node:assert/strict');
const playwright = require('playwright-core');
const engine = process.env.UI_ENGINE || 'chromium';
assert(['chromium','firefox','webkit'].includes(engine));
// Use a real membership only in the disposable MySQL profile. Offline we
// exercise the empty-session state and must never use ambient DB credentials.
const signedIn=process.env.AIVISIORY_DISPOSABLE_DB==='YES';
const render = String.raw`require 'src/Research/ProjectAudit.php';
$_SESSION=[];
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'){
    AIVisiory\Research\ProjectAudit::render(42,'demo.example',$argv[1]);
    exit;
}
ob_start();
require 'scripts/assert_disposable_mysql_v228.php';
ob_end_clean();
require 'tests/support/LargeDatasetFixture.php';
$f=new LargeDatasetFixture();
try{
    $db=$f->db;
    $_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$f->user];
    AIVisiory\Research\ProjectAudit::render($f->projects[0],'large.example',$argv[1]);
}finally{
    $f->cleanup();
}`;

(async()=>{
  const browser=await playwright[engine].launch(engine==='chromium'?{executablePath:process.env.CHROME_BIN}:{});
  try{
    for(const lang of ['ru','uk','en']){
      const page=await browser.newPage();
      const failures=[];
      page.on('pageerror',e=>failures.push(e.message));
      await page.route('**/*',route=>route.abort());
      const html=execFileSync('php',['-d','display_errors=1','-d','error_reporting=-1','-r',render,lang],{
        env:{...process.env,AIVISIORY_SERP_REPORTS:'0'},encoding:'utf8'
      });
      assert.doesNotMatch(html,/Warning:|Fatal error:|Deprecated:|Notice:/);
      const host=signedIn?'large.example':'demo.example';
      await page.setContent(`<!doctype html><html lang="${lang}"><title>AIVisiory</title><body>
        <main><h1>${host}</h1>${html}</main></body></html>`);
      for(const name of ['analysis-workspace','project-audit','approved-workspace-v813']){
        await page.addStyleTag({path:'public/assets/css/'+name+'.css'});
      }
      for(const name of ['report-csv','project-audit'])await page.addScriptTag({path:'public/assets/js/'+name+'.js'});
      await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
      const summary=page.locator('#report-overview');
      assert.equal(await summary.count(),1);
      assert.equal(await summary.getAttribute('data-state'),signedIn?null:'unavailable');
      const project=await page.locator('#project-audit').getAttribute('data-project');
      assert.match(project,/^[1-9][0-9]*$/);
      assert.equal(await page.locator('#project-audit').getAttribute('data-host'),host);
      const input=page.locator('#audit-file');
      const button=page.locator('#audit-csv');
      const check=async phase=>{
        for(const width of [320,1280]){
          await page.setViewportSize({width,height:812});
          const errors=await page.evaluate(async()=>{
            const results=await axe.run(document.getElementById('project-audit'),{
              runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}
            });
            return results.violations.map(v=>[v.id,v.nodes.map(n=>n.target)]);
          });
          assert.deepEqual(errors,[],JSON.stringify([phase,lang,width,errors]));
          assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),phase+' '+lang+' '+width);
        }
      };
      for(const summary of await page.locator('#project-audit summary').all())await summary.press('Enter');
      assert(await input.isVisible());
      await check('demo');
      const upload=async events=>{
        const data={project,domain:host,date:'2026-10-26',days:26,market:'Test',
          demo:false,sessions:8,keyEvents:events,convertedSessions:2};
        await input.setInputFiles({name:'audit.json',mimeType:'application/json',buffer:Buffer.from(JSON.stringify(data))});
      };
      await upload('12.345678');
      await page.waitForFunction(()=>document.querySelector('#audit-source').textContent.includes('2026-10-26'));
      assert(await button.isEnabled());
      assert((await page.locator('#audit-content').innerText()).includes('25%'));
      await check('import');
      await upload('-1');
      await page.waitForFunction(()=>document.querySelector('#audit-error').textContent.length>0);
      assert(await button.isDisabled());
      assert.equal(await page.locator('#audit-content').textContent(),'');
      await check('error');
      await page.locator('#audit-reset').press('Enter');
      assert(await button.isEnabled());
      assert.equal(await page.locator('#audit-error').textContent(),'');
      assert(await page.locator('#audit-reset').evaluate(b=>document.activeElement===b));
      await check('reset');
      assert.deepEqual(failures,[]);
      await page.close();
      console.log('PASS audit template, demo, import, error, reset, 320/1280, axe WCAG 2.1 A/AA',engine,lang,signedIn?'MySQL':'offline');
    }
  }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
