"""Private history, scheduled alerts and navigation in an isolated project."""
import json
import os
import subprocess
from pathlib import Path
from playwright.sync_api import sync_playwright, expect
from local_browser_fixture import fixture

if not __debug__ or os.getenv('AIVISIORY_ENV') != 'test' or os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('Disposable database required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
setup=fixture.replace('// CLI_FIXTURE_SETUP', "require 'tests/support/ScheduledReportFixture.php';scheduledFixture($f);")
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','-r',setup],stdin=subprocess.PIPE,
                      stdout=subprocess.PIPE,text=True) as proc:
    try:
        sid,csrf,project=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            p=browser.new_page()
            p.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            p.context.route('**/*',lambda route: route.continue_() if route.request.url.startswith(base+'/') else route.abort())
            p.add_init_script(path=os.environ['AXE_SCRIPT'])
            p.set_default_timeout(8000)
            errors=[]
            p.on('pageerror',lambda err:errors.append(str(err)))

            def exercise(key,needle,sort):
                grid=p.locator('#'+key+'_rows')
                expect(grid).to_have_attribute('data-ready','1')
                expect(grid.locator('tbody tr')).to_have_count(20)
                search=grid.locator('input[type=search]')
                with p.expect_response(lambda r:key+'_fragment=1' in r.url) as event:
                    search.fill(needle)
                assert event.value.ok,event.value.status
                expect(grid.locator('tbody tr')).to_have_count(1)
                expect(grid.locator('tbody tr')).to_contain_text(needle)
                search.fill('')
                expect(grid.locator('tbody tr')).to_have_count(20)
                grid.locator(f'[data-grid-sort="{sort}"]').click()
                expect(grid.locator('[data-grid-result]')).to_have_attribute('data-sort',sort)
                more=grid.locator('button[data-grid-more]')
                for count in (40,43):
                    more.click()
                    expect(grid.locator('tbody tr')).to_have_count(count)
                expect(more).to_have_count(0)
                assert len(set(grid.locator('tbody tr').evaluate_all('rows=>rows.map(r=>r.dataset.rowId)')))==43
                assert p.evaluate('document.documentElement.scrollWidth<=innerWidth')
                return grid

            for lang,width,invalid in [('ru',1440,'Ошибка формата'),('uk',390,'Помилка формату'),('en',320,'Invalid format')]:
                p.set_viewport_size(dict(width=width,height=900))
                root=f'{base}/aivisiory/analysis-workspace?project_id={project}&lang={lang}'
                path=root+'&research=73&view=history'
                assert p.goto(path).ok
                assert 'DEMO' not in p.locator('main').inner_text()
                expect(p.locator('#geo-history')).to_have_attribute('open','')
                assert 'source-sample-' not in p.content()
                p.select_option('[name=interval]','14')
                with p.expect_navigation() as event:
                    p.locator('#geo-history form[method=post] button').click()
                assert event.value.ok and 'view=history' in p.url
                expect(p.locator('[name=interval]')).to_have_value('14')
                runs=exercise('geo','2026-11-02','id')
                runs.locator('tbody tr').first.locator('a').first.click()
                grid=p.locator('#geo_rows')
                expect(grid.locator('tbody tr')).to_have_count(1)
                grid.locator('tbody a').click()
                expect(p.locator('#saved_rows tbody')).to_contain_text('Answer sample-')
                assert 'view=history' in p.url
                p.locator('.schedule-tabs a').nth(1).click()
                expect(grid.locator('tbody tr')).to_have_count(20)
                if width>=1440:
                    assert grid.locator('.table-scroll').evaluate('el=>el.scrollWidth<=el.clientWidth+1')
                if os.getenv('AIV_GRID_SCREENSHOTS'):
                    folder=Path(os.environ['AIV_GRID_SCREENSHOTS'])
                    folder.mkdir(exist_ok=True,parents=True)
                    grid.evaluate('el=>scrollTo({top:el.getBoundingClientRect().top+scrollY-75,behavior:"instant"})')
                    p.mouse.move(1,1)
                    p.screenshot(path=str(folder/f'{lang}-schedule.png'),animations='disabled')
                issues=p.evaluate("""async()=> (await axe.run('#private-history',{runOnly:{type:'tag',
                    values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}})).violations.map(v=>[v.id,v.nodes.map(n=>n.target)])""")
                assert not issues,issues
                exercise('geo','sample-01','recommendations')
                p.locator('.schedule-tabs a').nth(2).click()
                exercise('geo','source-sample-01','keyword')
                for case in ['&geo_fragment=1&geo_run=xyz','&geo_fragment=1&saved_fragment=1',
                             '&geo_fragment=1&geo_view[]=runs','&alerts_fragment=1']:
                    assert p.request.get(path+case).status==422,case
                assert p.request.post(path+'&geo_fragment=1',form=dict(csrf=csrf,interval='7')).status in [405,422]
                for kind in (11,13,14):
                    assert p.goto(root+'&study='+str(kind)).ok
                    grid=exercise('alerts',invalid,'review')
                    grid.locator('tbody a').first.click()
                    assert 'version=' in p.url
                    expect(p.locator('#results')).to_be_visible()
                assert p.goto(root+'&research=50&view=history').ok
                assert 'DEMO' not in p.locator('main').inner_text()
                expect(p.locator('#private-history')).to_be_visible()
                assert p.goto(root+'&research=73&view=site').ok
                expect(p.locator('#report-context a[href*="view=history"]')).to_be_visible()
                assert not errors,errors
                print('PASS schedule UI',lang,width,'four grids, 20+20+3, source version, private page, interval, axe',flush=True)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=30)==0
