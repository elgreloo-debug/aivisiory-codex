"""Project-local non-store view. Requires a loopback server with the disposable MySQL fixture."""
import json
import os
import subprocess
from playwright.sync_api import sync_playwright, expect
from local_browser_fixture import fixture

if not __debug__ or os.getenv('AIVISIORY_ENV') != 'test' or os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('Disposable database required')
base = 'http://127.0.0.1:' + str(int(os.environ['PUBLIC_TEST_PORT']))
setup = r"""
require_once 'src/Seo/PageAnalyzer.php';
require_once 'src/Seo/PageCheckHistory.php';
require_once 'src/Seo/PageReportPipeline.php';
$url='https://large.example/saved';
$db=$f->db;
$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
    ->execute([$f->tenant,$f->projects[0],$url,hash('sha256',$url,true)]);
$id=(int)$db->lastInsertId();
$sample=AIVisiory\Seo\PageReportPipeline::analyze('<html><head><title>Example title</title></head><body>Example</body></html>',$url);
$check=AIVisiory\Seo\PageCheckHistory::save($db,$f->tenant,$f->projects[0],$id,$f->user,$sample);
"""
script = fixture.replace('// CLI_FIXTURE_SETUP',setup).replace(
    '$csrf,$f->projects[0]', '$id,$f->projects[0],$f->projects[1],$check').replace(
    "foreach(['service_import_sessions','service_runs']", "foreach(['service_import_sessions','service_runs','seo_page_checks','project_urls']")
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','-r',script],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        sid, url, project, other, check = json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            if os.getenv('UI_ENGINE')=='webkit':
                browser=pw.webkit.launch(executable_path=pw.webkit.executable_path)
            else:
                browser=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            for lang,width in [('ru',375),('uk',390),('en',430)]:
                p=browser.new_page(viewport={'width':width,'height':800},is_mobile=True)
                p.set_default_timeout(9000)
                p.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
                p.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
                errors=[]
                p.on('pageerror',lambda e:errors.append(str(e)))
                args=f'lang={lang}&project_id={project}&url_id={url}'
                root=base+'/aivisiory/'
                workspace=root+'analysis-workspace?'
                assert p.goto(workspace+args+'#page-factor-index').ok
                count=p.locator('#factor-matches')
                expect(count).to_have_attribute('data-total','349')
                toggle=p.locator('#factor-lookup-non-store')
                toggle.check()
                expect(count).to_have_attribute('data-total','346')
                expect(p.locator('.av-factor-note')).to_contain_text('M11, M18, M22')
                p.locator('#factor-lookup-more').click()
                expect(p.locator('#factor-index-rows li')).to_have_count(50)
                p.locator('#factor-lookup').fill('M11')
                expect(count).to_have_attribute('data-total','0')
                assert p.evaluate('document.documentElement.scrollWidth<=innerWidth')
                detail=root+'seo-action-workspace?'+args+'&check_id='+str(check)
                assert p.goto(detail+'#factor-catalog').ok
                expect(p.locator('#factor-filter-count')).to_have_attribute('data-total','346')
                expect(p.locator('#factor-search-non-store')).to_be_checked()
                p.goto(detail+'#factor-M11')
                expect(p.locator('#factor-M11[open]')).to_be_visible()
                assert p.goto(workspace+f'lang={lang}&project_id={other}#page-factor-index').ok
                expect(toggle).not_to_be_checked()
                expect(count).to_have_attribute('data-total','349')
                assert not errors,errors
                p.close()
                print('PASS',browser.version,lang,width,'non-store, archive, direct link, other project',flush=True)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=15)==0
