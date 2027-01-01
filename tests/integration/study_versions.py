"""Version lists stay independent of the open report, including forecast comparison."""
import json
import os
import subprocess
from urllib.parse import parse_qs,urlsplit
from playwright.sync_api import sync_playwright,expect
from local_browser_fixture import fixture

if not __debug__ or os.getenv('AIVISIORY_ENV')!='test' or os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Requires a disposable test database')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
setup=r"""
 require_once 'src/Research/History.php';
 $host='large.example';
 $h=new AIVisiory\Research\History($f->db,$f->tenant,$f->user,$f->projects[0],$host);
 $study=new AIVisiory\Research\Study($host);
 $rows=$study->examples(16);
 for($i=1;$i<=43;$i++){
    $h->saveStudy(16,sprintf('Budget-%03d',$i),$i%2?[$rows[1]]:$rows);
 }
 $h->saveDecision(22,AIVisiory\Research\DecisionLab::sample(22,$host));
"""
cleanup=r"""
 $f->db->prepare('DELETE FROM research_history WHERE tenant_id=? AND user_id=? AND project_id=?')
     ->execute([$f->tenant,$f->user,$f->projects[0]]);
"""
script=fixture.replace('// CLI_FIXTURE_SETUP',setup).replace(' $f->cleanup();',cleanup+' $f->cleanup();')
with subprocess.Popen([os.environ['PHP_BIN'],'-r',script],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        sid,_,project=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            p=browser.new_page()
            p.set_default_timeout(7500)
            errors=[]
            p.on('pageerror',lambda e:errors.append(str(e)))
            p.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            p.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            for lang,width in [('ru',1366),('uk',390),('en',320)]:
                p.set_viewport_size({'width':width,'height':860})
                url=f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}&study='
                assert p.goto(url+'22').status==200
                expect(p.locator('[data-grid="versions_"] tbody tr')).to_have_count(1)
                assert p.goto(url+'16').status==200
                p.locator('#versions > summary').click()
                root=p.locator('#versions [data-grid="versions_"]')
                rows=root.locator('tbody tr')
                expect(rows).to_have_count(20)
                assert 'Budget-043' in rows.first.inner_text()
                assert 'Budget-001' not in root.inner_text()
                target=rows.first.locator('a').first.get_attribute('href')
                latest=int(parse_qs(urlsplit(target).query)['version'][0])
                for n in [40,43]:
                    root.locator('[data-grid-more]').click()
                    expect(rows).to_have_count(n)
                assert len(set(rows.all_inner_texts()))==43
                assert not root.locator('[data-grid-more]').count()
                for key in ['label','created_at','size','id']:
                    for direction in ['ascending','descending']:
                        root.locator(f'a[data-grid-sort="{key}"]').click()
                        expect(root.locator('th[aria-sort] a')).to_have_attribute('data-grid-sort',key)
                        expect(root.locator('th[aria-sort]')).to_have_attribute('aria-sort',direction)
                root.locator('input[type=search]').fill('Budget-001')
                expect(rows).to_have_count(1)
                assert 'Budget-001' in rows.first.inner_text()
                assert p.evaluate('document.documentElement.scrollWidth<=innerWidth')
                assert p.goto(url+'16&version='+str(latest)).status==200
                p.locator('#versions > summary').click()
                root.locator('input[type=search]').fill('Budget-001')
                expect(rows).to_have_count(1)
                comparison=rows.first.locator('a[href*="forecast_version="]')
                assert parse_qs(urlsplit(comparison.get_attribute('href')).query)['version']==[str(latest)]
                comparison.click()
                expect(p.locator('#traffic-check[open]')).to_have_count(1)
                assert not errors,errors
                print('PASS study versions',lang,width,'43 versions, sort, search, comparison')
            for q in ['versions_q[]=1','versions_sort=bad','versions_dir=bad','versions_page=100001']:
                assert p.request.get(url+'16&versions_fragment=1&'+q).status==422
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=20)==0
