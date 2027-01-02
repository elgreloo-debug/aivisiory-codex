"""Desktop browser, production workspace, test MySQL and two synthetic sessions."""
import json
import os
import re
import subprocess
from urllib.parse import urlsplit, parse_qs
from playwright.sync_api import sync_playwright

if not __debug__ or os.getenv('AIVISIORY_ENV')!='test' or os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Disposable environment required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))


def change(command):
    proc.stdin.write(command+'\n')
    proc.stdin.flush()
    assert proc.stdout.readline()=='ok\n'


def fetch(context, link, status):
    assert link.startswith(base+'/aivisiory/api/local-reports?')
    response=context.request.get(link,max_redirects=0)
    assert response.status==status, (response.status,status)
    assert 'no-store' in response.headers['cache-control']
    if status!=200:
        assert 'content-disposition' not in response.headers and set(response.json())=={'error'}
        return
    assert response.body().startswith(b'%PDF-')
    text=subprocess.run(['pdftotext','-','-'],input=response.body(),capture_output=True,
                                  check=True).stdout.decode()
    # Only the generated-at header changes on replay. Keep all source dates intact.
    clean,count=re.subn(r'(?m)^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$','',text,count=1)
    assert count==1,repr(text[:120])
    return ''.join(clean.split())


with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/history_links.php'],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,other),project,ids=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            engine=os.environ.get('HISTORY_BROWSER','chromium')
            if engine not in ('chromium','firefox','webkit'):
                raise ValueError('Unsupported history browser')
            options={'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}
            browser=getattr(pw,engine).launch(**options)
            print('BROWSER',engine,browser.version,flush=True)
            page=browser.new_page(viewport={'width':375,'height':812})
            peer=browser.new_context()
            for context,key in [(page.context,sid),(peer,other)]:
                context.add_cookies([dict(name='PHPSESSID',value=key,url=base)])
            page.route('**/*',lambda r: r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            page.set_default_timeout(6000)
            links={}
            errors=[]
            page.on('pageerror',lambda error: errors.append(str(error)))
            for lang in ['en','ru','ua']:
                assert page.goto(f'{base}/aivisiory/analysis-workspace?project_id={project}&lang={lang}').ok
                panel=page.locator('#service-workbench > details').first
                if not panel.evaluate('e=>e.open'):
                    panel.locator('summary').first.press('Enter')
                form=page.locator('#dataset-comparison-form')
                group=form.locator('[name=group_by]')
                pdf=page.locator('#dataset-comparison-pdf')
                for service,mode,hidden in [('ga4','channel','query'),('gsc','query','channel'),('ga4','url','query')]:
                    if mode=='url':
                        group.select_option('url')
                    form.locator('[name=filter_'+hidden+']').fill('unused-filter')
                    for i,rid in enumerate(ids[service]):
                        page.locator(f'#service-report-list [data-row="{rid}"] button').nth(i).press('Enter')
                    assert group.input_value()==mode
                    assert not pdf.is_visible()
                    assert form.locator('[name=filter_'+hidden+']').is_disabled()
                    form.locator('[name=filter_'+('channel' if service=='ga4' else 'query')+']').fill('')
                    form.locator('button').first.press('Enter')
                    pdf.wait_for(state='visible')
                    link=pdf.evaluate('a=>a.href')
                    query=parse_qs(urlsplit(link).query)
                    assert query['group_by']==[mode] and 'unused-filter' not in link
                    assert [int(query[k][0]) for k in ('compare_baseline','compare_current')]==ids[service]
                    text=fetch(page.context,link,200)
                    screen=''.join(page.locator('#dataset-comparison-result').inner_text().split())
                    for token in ['Europe/Kyiv','2026-11-01',{'url':'example.org/a','channel':'OrganicSearch','query':'alpha'}[mode]]:
                        assert token in text and token in screen,(lang,mode,token)
                    block=page.locator('#dataset-comparison-result')
                    assert block.evaluate('e=>e.scrollWidth<=e.clientWidth && e.scrollHeight<=e.clientHeight'),(lang,mode)
                    for marker in ('SUPPLIED_DATE_RANGE','"timezone":','"start":','"sampled":'):
                        assert marker not in text and marker not in screen,(lang,mode,marker)
                    for token in ('2026-11-07','2026-11-08','2026-11-14',
                                  'GoogleSearchConsole' if mode=='query' else 'GoogleAnalytics4'):
                        assert token in text and token in screen,(lang,mode,token)
                    # Verify every displayed change, reason, unit, source and limitation against its download.
                    prefix={'url':'URL','query':{'ru':'Запрос','ua':'Запит','en':'Query'}[lang],
                            'channel':{'ru':'Канал','ua':'Канал','en':'Channel'}[lang]}[mode]+' — '
                    assert block.get_attribute('role')=='region'
                    assert block.get_attribute('aria-labelledby')=='dataset-comparison-heading dataset-comparison-state'
                    assert '{"' not in screen and '{"' not in text
                    paragraphs=block.locator('p').all_inner_texts()
                    assert any(line.startswith(prefix) for line in paragraphs)
                    assert len(paragraphs)>=12,(lang,mode,len(paragraphs))
                    for paragraph in paragraphs:
                        # PDF separates a metric from the numeric pair with a middle dot.
                        if paragraph.startswith(prefix) and " → " in paragraph:
                            paragraph=" · ".join(paragraph.rsplit(": ",1))
                        assert ''.join(paragraph.split()) in text,(lang,mode,paragraph)
                    links[link]=text
                # A stale export must disappear immediately, including during a failed retry.
                current=form.locator('[name=compare_current]')
                submit=form.locator('button').first
                message=page.locator('#dataset-comparison-message')
                result=page.locator('#dataset-comparison-result')
                current.fill(str(ids['ga4'][0]))
                assert pdf.get_attribute('href') is None and not result.inner_text()
                submit.press('Enter')
                assert current.get_attribute('aria-invalid')=='true' and current.evaluate('e=>e===document.activeElement')
                assert {'en':'different','ru':'разных','ua':'різні'}[lang] in message.inner_text()
                current.fill(str(ids['ga4'][1]))
                assert current.get_attribute('aria-invalid') is None
                # Keep one real browser request outstanding until AbortController cancels it.
                held=[]
                pattern='**/api/local-reports?*compare_baseline=*'
                page.route(pattern,lambda route: held.append(route),times=1)
                submit.press('Enter')
                page.wait_for_function("document.querySelector('#dataset-comparison-result').getAttribute('aria-busy')==='true'")
                assert submit.is_disabled() and not pdf.is_visible()
                message.get_by_text({'en':'No response','ru':'Сервер не ответил','ua':'Сервер не відповів'}[lang]).wait_for(timeout=21000)
                assert len(held)==1 and submit.is_enabled() and not result.get_attribute('aria-busy')
                held[0].abort()  # Release the intercepted route after the browser cancels fetch.
                assert message.get_attribute('role')=='alert' and message.evaluate('e=>e===document.activeElement')
                assert pdf.get_attribute('href') is None
                page.context.set_offline(True)
                try:
                    submit.press('Enter')
                    page.wait_for_function('''() => document.activeElement.id==='dataset-comparison-message'
                        && document.activeElement.getAttribute('role')==='alert' ''')
                    assert not result.inner_text() and pdf.get_attribute('href') is None
                    assert submit.is_enabled() and not result.get_attribute('aria-busy')
                finally:
                    page.context.set_offline(False)
                submit.press('Enter')
                pdf.wait_for(state='visible')
                assert pdf.evaluate('a=>a.href')==link and result.evaluate('e=>e===document.activeElement')
                assert ''.join(result.inner_text().split())==screen
            assert len(links)==9 and not errors
            change('add')
            for link,text in links.items():
                assert fetch(page.context,link,200)==text
                fetch(peer,link,404)
            change('revoke')
            for link in links:
                fetch(page.context,link,403)
            browser.close()
    finally:
        proc.stdin.close()
        if proc.wait(timeout=10):
            raise RuntimeError('History fixture failed')
print('PASS 9 mobile comparisons, 36 PDF requests, 3 locales with duplicate, timeout, offline and retry')
