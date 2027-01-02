"""No provider, no submission: examine invalid input and error focus in each client service."""
import json
import os
import subprocess
from urllib.parse import urlsplit, parse_qs
from pathlib import Path
from playwright.sync_api import sync_playwright, expect
from local_browser_fixture import fixture

if not __debug__ or os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or os.getenv('AIVISIORY_ENV')!='test':
    raise RuntimeError('Disposable environment required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']
services=json.loads(Path('config/services.json').read_text())
assert len(services)==35

def examine(p,sid,project):
    p.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
    writes=[]
    def local(r):
        if (r.request.url==base+'/aivisiory/url-intake' and r.request.method=='POST'
                and parse_qs(r.request.post_data or '').get('mode')==['service_pages']):
            r.continue_()
        elif r.request.method!='GET':
            writes.append(urlsplit(r.request.url).path)
            r.abort()
        elif r.request.url.startswith(base+'/'):
            r.continue_()
        else:
            r.abort()
    p.route('**/*',local)
    p.set_default_timeout(4500)
    for lang in ['ru','uk','en']:
        assert p.goto(f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}&focus_service=page_seo').ok
        guide=p.locator('#service-pages-shared .av-first-page')
        expected={'en':'Could not parse JSON. Check quotes, commas and brackets.',
                  'ru':'Не удалось разобрать JSON. Проверьте кавычки, запятые и скобки.',
                  'uk':'Не вдалося розібрати JSON. Перевірте лапки, коми та дужки.'}[lang]
        for service in services:
            name=service['id']
            p.select_option('#service-select',name)
            if name=='search_intent':
                p.locator('#service-query').fill('brake pads')
            field=p.locator('#service-data')
            field.evaluate("e=>{for(let n=e;n;n=n.parentElement)if(n.tagName==='DETAILS')n.open=true;}")
            field.fill('{broken')
            p.locator('#service-run').press('Enter')
            msg=p.locator('#service-message').inner_text()
            active=p.evaluate('document.activeElement.id')
            assert active=='service-data' and msg==expected,(lang,name,active,msg[:80])
            expect(field).to_have_attribute('aria-invalid','true')
            assert 'service-message' in field.get_attribute('aria-describedby').split()
            assert p.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),(lang,name)
            expect(guide).to_be_visible()
            t={'ru':'Добавить страницу','uk':'Додати сторінку','en':'Add a page'}[lang]
            expect(guide).to_contain_text(t)
            field.fill('')
        print('PASS',engine,lang,len(services),'invalid JSON, focus, descriptions, mobile width',flush=True)
    assert not writes,set(writes)

with subprocess.Popen([os.environ['PHP_BIN'],'-r',fixture],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        sid,_,project=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            b=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            examine(b.new_page(viewport={'width':320,'height':690}),sid,project)
            b.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=20)==0
