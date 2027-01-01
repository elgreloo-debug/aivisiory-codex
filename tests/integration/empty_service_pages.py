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
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
