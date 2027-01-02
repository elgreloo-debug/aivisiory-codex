"""Round-trip page comparisons using only isolated PHP, MySQL and a desktop browser."""
import json
import os
import re
from urllib.parse import parse_qs,urlsplit
import subprocess
from playwright.sync_api import sync_playwright

if not __debug__ or os.getenv('AIVISIORY_ENV')!='test' or os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Disposable environment required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/page_history.php','--browser'],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        sid,project=json.loads(proc.stdout.readline())
        seen=set()
        with sync_playwright() as pw:
            engine=os.environ.get('HISTORY_BROWSER','chromium')
            if engine not in ('chromium','firefox','webkit'):
                raise ValueError('Unsupported history browser')
            options={'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}
            browser=getattr(pw,engine).launch(**options)
            print('BROWSER',engine,browser.version,flush=True)
            page=browser.new_page(viewport={'width':375,'height':812})
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            page.set_default_timeout(8000)
            for _ in range(24):
                service,left,right,metric,bound=json.loads(proc.stdout.readline())
                assert service not in seen
                seen.add(service)
                for lang in ['ru','ua','en']:
                    assert page.goto(f'{base}/aivisiory/analysis-workspace?project_id={project}&lang={lang}').ok
                    panel=page.locator('#service-workbench > details').first
                    if not panel.evaluate('e=>e.open'):
                        panel.locator('summary').first.press('Enter')
                    form=page.locator('#dataset-comparison-form')
                    for i,rid in enumerate([left,right]):
                        page.locator(f'#service-report-list [data-row="{rid}"] button').nth(i).press('Enter')
                    assert form.locator('[name=group_by]').input_value()=='__metrics'
                    field=form.locator('[name=filter_metric]')
                    assert field.is_enabled()
                    result=page.locator('#dataset-comparison-result')
                    # Observe the focus event itself. A later snapshot misses aria-busy races.
                    result.evaluate('''e=>{
                        window.comparisonFocus=[];
                        e.addEventListener('focus',()=>{
                            const first=document.getElementById(e.getAttribute('aria-describedby'));
                            window.comparisonFocus.push([e.hasAttribute('aria-busy'),
                                e.contains(first) ? first.textContent : null]);
                        });
                    }''')
                    form.locator('button').first.press('Enter')
                    link=page.locator('#dataset-comparison-pdf')
                    link.wait_for(state='visible')
                    href=link.evaluate('e=>e.href')
                    assert href.startswith(base+'/aivisiory/api/local-reports?')
                    response=page.context.request.get(href,max_redirects=0)
                    assert response.ok and response.body().startswith(b'%PDF-')
                    text=subprocess.run(['pdftotext','-layout','-','-'],input=response.body(),capture_output=True,check=True).stdout.decode()
                    flat=''.join(text.split())
                    assert result.evaluate('e=>e.scrollWidth<=e.clientWidth'),(service,lang,'overflow')
                    assert ('https://large.example/page' if bound else service) in flat and f'[{metric}]' in flat
                    rows=result.locator('p').all_inner_texts()
                    assert page.evaluate('comparisonFocus')==[[False,rows[1]]],(service,lang,rows[:2])
                    if service=='cannibalization':
                        assert any('[overlap_contexts]' in row and '1 → 0' in row for row in rows)
                    if service=='rank_tracking':
                        assert any('8 → 4' in row for row in rows)
                    assert any(f'[{metric}]' in row and ' → ' in row for row in rows)
                    for row in rows:
                        row=re.sub(r'\]: (?=(?:-?\d+(?:\.\d+)?|true|false) → )','] · ',row)
                        assert ''.join(row.split()) in flat,(service,lang,row)
                    field.fill('missing')
                    assert not link.is_visible()
                    assert not result.get_attribute('aria-describedby')
                    assert not result.get_attribute('aria-labelledby')
                    form.locator('button').first.press('Enter')
                    link.wait_for(state='visible')
                    assert parse_qs(urlsplit(link.evaluate('e=>e.href')).query)['comparison_filters[metric]']==['missing']
                    assert page.evaluate('comparisonFocus[1]')==[False,None],(service,lang)
                    assert f'[{metric}]' not in result.inner_text() and 'missing' in result.inner_text()
                proc.stdin.write('next\n')
                proc.stdin.flush()
            browser.close()
        assert proc.stdout.readline().startswith('PASS 11 page services')
    finally:
        proc.stdin.close()
        proc.wait(timeout=20)
assert proc.returncode==0
print('PASS 72 comparisons at 375px, 72 PDF exports, 72 empty filters')
