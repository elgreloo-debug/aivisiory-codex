"""Check the project page prompt before any URLs are added."""
import json
import re
from pathlib import Path
from playwright.sync_api import expect
import os
import subprocess
from urllib.parse import urlsplit, parse_qs
from playwright.sync_api import sync_playwright

assert __debug__ and os.environ['AIVISIORY_ENV']=='test' and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES'
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/history_links.php'],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,_),project,_=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            page=browser.new_context(viewport={'width':375,'height':667}).new_page()
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            page.set_default_timeout(7000)
            services=[x['id'] for x in json.loads(Path('config/services.json').read_text())]
            assert len(services)==35
            def counts():
                code="""require 'src/Db.php';$db=AIVisiory\\Infrastructure\\Db::connect();
                foreach(['service_runs','seo_jobs','local_page_reports','groq_execution_jobs','page_set_reports','wallet_ledger','seo_page_checks'] as $table)
                    echo $db->query("SELECT COUNT(*) FROM $table")->fetchColumn().';';"""
                return subprocess.check_output([os.environ['PHP_BIN'],'-r',code])
            before=counts()
            for lang,caption in [('ru','Добавить страницу'),('uk','Додати сторінку'),('en','Add a page')]:
                assert page.goto(f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}&focus_service=page_seo').ok
                panel=page.locator('#service-pages-shared')
                expect(panel).to_have_attribute('open','')
                guide=panel.locator('.av-first-page')
                copies=page.evaluate("JSON.parse(document.querySelector('#workspace-config').textContent).service_page_copy")
                for service in services:
                    if page.input_value('#service-select')!=service:
                        page.select_option('#service-select',service)
                    expect(guide).to_be_visible()
                    assert copies[service]['purpose'].strip()
                    expect(guide.locator('p')).to_have_text(copies[service]['purpose'])
                    expect(guide.locator('button')).to_have_text(caption)
                    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),(lang,service)
                guide.locator('button').click()
                expect(panel.locator('form input')).to_be_focused()
                panel.locator('input[type=search]').fill('absent')
                expect(guide).to_be_hidden()
                assert counts()==before
                print('PASS',engine,lang,'35 empty service hints, input focus, no automatic jobs or charges',flush=True)
            # A new owner starts without accessible projects. Submit the real dashboard form.
            from local_browser_fixture import fixture
            setup="""
                $f->db->prepare('UPDATE projects SET archived_at=NOW() WHERE id=?')->execute([$f->projects[0]]);
                $f->db->prepare('UPDATE project_memberships SET revoked_at=NOW() WHERE project_id=? AND user_id=?')
                    ->execute([$f->projects[1],$f->user]);
            """
            cleanup="""
                $f->db->prepare('DELETE FROM project_urls WHERE tenant_id=?')->execute([$f->tenant]);
                $all=$f->db->prepare('SELECT id FROM projects WHERE tenant_id=?');
                $all->execute([$f->tenant]);
                $f->projects=$all->fetchAll(PDO::FETCH_COLUMN);
            """
            script=fixture.replace('// CLI_FIXTURE_SETUP',setup).replace('$f->cleanup();',cleanup+'$f->cleanup();')
            for lang in ('ru','uk','en'):
                with subprocess.Popen([os.environ['PHP_BIN'],'-r',script],stdin=subprocess.PIPE,
                                      stdout=subprocess.PIPE,text=True) as owner:
                    try:
                        sid,csrf,_=json.loads(owner.stdout.readline())
                        page.context.clear_cookies()
                        page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
                        assert page.goto(f'{base}/aivisiory/dashboard?lang={lang}').ok
                        host=f'first-{lang}.example'
                        form=page.locator('#create-site .create-project')
                        form.locator('#hostname').fill(host)
                        with page.expect_navigation(wait_until='domcontentloaded') as result:
                            form.locator('button[type=submit]').first.click()
                        assert result.value.ok
                        created=parse_qs(urlsplit(page.url).query)['project_id'][0]
                        home='https://'+host+'/'
                        expect(page.locator('#selected-url')).to_have_text(home)
                        inventory=page.locator('#service-pages-shared')
                        details=page.locator('#service-workbench > details').first
                        if not details.evaluate('e=>e.open'):
                            details.locator(':scope > summary').click()
                        inventory.locator('summary').click()
                        expect(inventory.locator('li button')).to_have_text(home)
                        inventory.locator('form input').fill('/catalog')
                        inventory.locator('form button').click()
                        expect(inventory.locator('li button')).to_have_text([home+'catalog',home])
                        expect(page.locator('#selected-url')).to_have_text(home)
                        for service in services:
                            response=page.request.post(base+'/aivisiory/url-intake',form=dict(
                                project_id=created,csrf=csrf,service=service,mode='service_pages'))
                            assert response.ok
                            items=response.json()['rows']
                            assert [row['url'] for row in items]==[home+'catalog',home]
                            assert all(row['report_id'] is None for row in items)
                        assert counts()==before
                        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                        print('PASS',engine,lang,'new project, home and catalog pending in all 35 services, no charges',flush=True)
                        endpoint=base+'/aivisiory/project-create'
                        def submit(address,status):
                            field=page.locator('#hostname')
                            field.fill(address)
                            with page.expect_navigation(wait_until='domcontentloaded') as result:
                                field.press('Enter')
                            assert result.value.status==status
                            expect(page.locator('html')).to_have_attribute('lang',lang)
                            expect(field).to_have_value(host)
                            assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                        assert page.goto(f'{base}/aivisiory/dashboard?lang={lang}#create-site').ok
                        submit(home+'catalog',422)
                        expect(page.locator('#open-project')).to_have_count(0)
                        submit(host.upper(),409)
                        link=page.locator('#open-project')
                        expect(link).to_have_text({'ru':'Открыть проект','uk':'Відкрити проєкт','en':'Open project'}[lang])
                        link.click()
                        page.wait_for_url('**/dashboard?*')
                        assert parse_qs(urlsplit(page.url).query)==dict(lang=[lang],project_id=[created])
                        for inaccessible in ('large.example','second.example'):
                            blocked=page.request.post(endpoint,form=dict(csrf=csrf,lang=lang,hostname=inaccessible))
                            assert blocked.status==409 and 'project_id=' not in blocked.text()
                        denied=page.request.post(endpoint,form=dict(lang=lang,hostname=host))
                        assert denied.status==403 and 'project_id=' not in denied.text() and csrf not in denied.text()
                        invalid=page.request.post(endpoint,form=dict(csrf=csrf,lang=lang,hostname='https://test-login:secret@'+host+'/?private=xyz'))
                        assert invalid.status==422 and 'test-login' not in invalid.text() and 'private=xyz' not in invalid.text()
                        assert counts()==before
                        print('PASS',engine,lang,'domain correction, existing project link, archive isolation',flush=True)
                    finally:
                        owner.stdin.close()
                        assert owner.wait(timeout=10)==0
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
