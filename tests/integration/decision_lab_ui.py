"""Exercise the eight project decisions against a disposable database and a loopback web server."""
import json
import os
import subprocess
from pathlib import Path
from playwright.sync_api import sync_playwright

if not __debug__ or os.getenv('AIVISIORY_ENV')!='test' or os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Disposable environment required')
engine=os.getenv('UI_ENGINE','chromium')
assert engine in ('chromium','webkit','firefox')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/customer_routes.php'],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,other),project,report,url_id=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            page=browser.new_page(viewport={'width':360,'height':800})
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda r: r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            errors=[]
            page.on('pageerror',lambda exc:errors.append(str(exc)))
            page.set_default_timeout(7500)
            peer=browser.new_context()
            peer.add_cookies([dict(name='PHPSESSID',value=other,url=base)])
            for study in range(22,30):
                url=f'{base}/aivisiory/analysis-workspace?lang=ru&project_id={project}&study={study}'
                res=page.goto(url)
                print(study,res.status,page.title(),flush=True)
                assert res.ok
                page.set_viewport_size({'width':320,'height':800})
                assert page.evaluate('document.documentElement.scrollWidth<=innerWidth'),study
                page.set_viewport_size({'width':360,'height':800})
                toggle=page.locator('.v-toggle')
                toggle.press('Enter')
                current=page.locator('#vision-menu [aria-current]')
                assert current.count()==1 and current.is_visible()
                assert current.evaluate('a=>document.activeElement===a && a.hash==="#project-decisions"'),current.evaluate('a=>[a.hash, document.activeElement===a,document.activeElement.tagName]')
                page.keyboard.press('Escape')
                assert toggle.evaluate('b=>document.activeElement===b && b.getAttribute("aria-expanded")==="false"')
                assert page.locator('#vision-menu').is_hidden()
                if study==22:
                    page.locator('.v-project-links>summary').press('Enter')
                    assert page.locator('.project-bar .v-project-links > nav').is_visible()
                    page.set_viewport_size({'width':1366,'height':820})
                    page.locator('.project-bar>nav').wait_for()
                    assert current.is_visible() and toggle.is_hidden()
                    page.set_viewport_size({'width':360,'height':800})
                    page.locator('.v-project-links>summary').wait_for()
                    assert page.locator('.project-bar select[name=project_id]').input_value()==str(project)
                page.locator('#edit-input summary').click()
                assert page.locator('#decision-fields input').count()>0
                assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
                with page.expect_navigation():page.locator('#edit-input form button:not([type])').click()
                assert 'version=' in page.url,page.url
                assert page.locator('[data-decision]').count()>0
                assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
                assert page.context.request.get(page.url.replace('study='+str(study),'study='+str(22 if study!=22 else 23))).status==403
                assert page.context.request.get(page.url).ok
                assert peer.request.get(page.url).status in (401,403)
                if study==22:
                    original=page.url
                    page.locator('#edit-input summary').click()
                    with page.expect_navigation():
                        page.locator('#edit-input form button:not([type])').click()
                    assert original==page.url
                    page.locator('#edit-input summary').click()
                    page.locator('#decision-fields input[type=url]').first.fill('https://foreign.invalid/')
                    with page.expect_navigation() as reply:
                        page.locator('#edit-input form button:not([type])').click()
                    assert reply.value.status==422 and page.locator('[role=alert]').count()>0
                    assert page.locator('[data-decision]').count()==0
                    assert page.locator('#decision-fields input[type=url]').first.input_value()=='https://foreign.invalid/'
                    assert page.locator('textarea[name=rows]').is_hidden()
                    assert 'Строка 1' in page.locator('[role=alert]').first.inner_text()
                    page.locator('#decision-fields input[type=url]').first.fill('https://large.example/coffee')
                    page.get_by_text('Импорт JSON',exact=True).click()
                    page.get_by_text('Вернуться к полям',exact=True).click()
                    with page.expect_navigation():page.locator('#edit-input form button:not([type])').click()
                    assert original==page.url
            print('PASS decisions')
            assert not errors,errors
            browser.close()
    finally:
        proc.stdin.close()
        if proc.wait(timeout=10): raise RuntimeError('Route fixture failed')
