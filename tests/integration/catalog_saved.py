"""Check real saved demo report pages in a loopback workspace, without providers."""
import csv
import io
import json
import os
import subprocess
from urllib.parse import urlsplit, parse_qs

from playwright.sync_api import sync_playwright

if not __debug__ or os.getenv('AIVISIORY_ENV')!='test' or os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Disposable environment required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']
desktop=os.environ.get('CATALOG_DESKTOP')=='1'
viewport={'width':1366,'height':768} if desktop else {'width':360,'height':800}
assert engine in ('chromium','webkit','firefox')


def inspect_report(page, peer, project, service, record, lang):
    rid=str(record['id'])
    url=f'{base}/aivisiory/analysis-workspace?project_id={project}&lang={lang}&service_report_id={rid}'
    response=page.goto(url)
    assert response.status==200 and 'no-store' in response.headers['cache-control'],(service,response.status)
    assert page.locator('html').get_attribute('lang')==('uk' if lang=='ua' else lang)
    block=page.locator('#service-content')
    title=block.locator('h3').first
    assert title.is_visible() and f'#{rid} · '+record[lang] in title.inner_text(),(service,lang,title.text_content())
    assert block.locator(':scope > p').first.inner_text()==record['status'][lang],(service,lang,'status')
    assert page.locator('#project-selector').input_value()==str(project)
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth'),(service,lang,'overflow')
    if desktop:
        assert page.evaluate('innerWidth')==1366
        cuts=block.evaluate('''el=>Array.from(el.querySelectorAll('h2,h3,h4,a,button,summary'))
            .filter(n=>n.clientWidth>0 && n.scrollWidth>n.clientWidth+1 && ['hidden','clip'].includes(getComputedStyle(n).overflowX))
            .map(n=>[n.tagName,n.scrollWidth,n.clientWidth])''')
        assert not cuts,(service,lang,'clipped controls',cuts)
    checks=page.evaluate("""async () => {
        const results=await axe.run('#service-content',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}});
        return results.violations.map(v=>[v.id,v.nodes.map(n=>n.target)]);
    }""")
    assert not checks,(service,lang,checks)
    for kind in ('permalink','csv','pdf'):
        link=page.locator('#service-'+kind).evaluate('a=>a.href')
        assert link.startswith(base+'/aivisiory/')
        q=parse_qs(urlsplit(link).query)
        assert q['project_id']==[str(project)]
        if kind=='permalink':
            assert q['service_report_id']==[rid] and q['lang'][0] in (lang,'uk' if lang=='ua' else lang)
            continue
        assert q['report_id']==[rid] and q['format']==[kind]
        if desktop or engine!='chromium':
            continue
        if lang=='en':
            assert peer.request.get(link,max_redirects=0).status==404,(service,kind,'peer')
        export=page.request.get(link,max_redirects=0)
        assert export.ok and 'no-store' in export.headers.get('cache-control',''),(service,kind,export.status)
        assert 'report-'+rid+'.'+kind in export.headers['content-disposition']
        body=export.body()
        if kind=='csv':
            rows=dict(csv.reader(io.StringIO(body.decode('utf-8-sig'))))
            assert rows['result.service']==service and rows['id']==rid,(service,rid)
        else:
            assert body.startswith(b'%PDF-') and body.endswith(b'%%EOF\n') and b'/ToUnicode' in body
        export.dispose()


for scenario in ('demo','empty'):
    with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/catalog_saved.php',scenario],
                          stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as fixture:
        try:
            (sid,other),project,reports=json.loads(fixture.stdout.readline())
            assert len(reports)==35
            with sync_playwright() as pw:
                browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
                page=browser.new_page(viewport=viewport)
                peer=browser.new_context()
                page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
                peer.add_cookies([dict(name='PHPSESSID',value=other,url=base)])
                page.context.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
                page.add_init_script(path=os.environ['AXE_SCRIPT'])
                page.set_default_timeout(8000)
                errors=[]
                page.on('pageerror',lambda err:errors.append(str(err)))
                for lang in ('en','ru','ua'):
                    for service,record in reports.items():
                        inspect_report(page,peer,project,service,record,lang)
                    assert not errors,errors
                    print('PASS',engine,scenario,lang,'1366x768' if desktop else '360x800','35 stored reports, project, title, links, axe and width',flush=True)
                browser.close()
        finally:
            fixture.stdin.close()
            if fixture.wait(timeout=15):
                raise RuntimeError('Catalog fixture failed')
