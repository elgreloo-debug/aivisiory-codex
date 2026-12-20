"""Local Chromium download checks, with a disposable account and no provider calls."""
import csv
import io
import json
import os
import subprocess
import time
from playwright.sync_api import sync_playwright
from local_browser_fixture import fixture

if not __debug__ or os.environ.get('AIVISIORY_ENV')!='test' or os.environ.get('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Isolated test required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
script=fixture.replace(r'echo json_encode([$sid,$csrf,$f->projects[0]])."\n";',
                       'fwrite(STDOUT,json_encode([$sid,$csrf,$f->projects[0]]).PHP_EOL);')
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','-r',script],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        sid,csrf,p=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            page=browser.new_page(accept_downloads=True,viewport={'width':375,'height':812})
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda route: route.continue_() if route.request.url.startswith((base+'/','blob:'+base+'/')) else route.abort())
            errors=[]
            page.on('pageerror',lambda error: errors.append(str(error)))
            page.on('console',lambda msg: print('browser error:',msg.text[:120],flush=True) if msg.type=='error' else None)
            # Avoid burst throttling when CI downloads the entire catalog in one session.
            last_download=0
            for lang in ['ru','ua','en']:
                for n in range(44,93):
                    response=page.goto(f'{base}/aivisiory/analysis-workspace?project_id={p}&lang={lang}&research={n}&market=1&depth=100')
                    assert response.ok,(n,response.status)
                    if n==85:
                        page.fill('#draft','PRIVATE_DRAFT')
                        page.fill('#headline','PRIVATE_TITLE')
                    if n==90:
                        page.fill('#question','PRIVATE_QUESTION')
                        page.click('#ask')
                    if n==44:
                        page.select_option('[name=market]','0')
                        page.evaluate('''document.querySelector('#report-results td').textContent=' =1+2';''')
                    data=page.evaluate("""() => ({
                        help:document.querySelector('#report-about p').textContent,
                        advice:[...document.querySelectorAll('main > .remedy p')].map(p=>p.textContent),
                        rows:[...document.querySelectorAll('#report-results tr')].map(r=>[...r.cells].map(c=>c.textContent))
                    })""")
                    assert not errors,errors
                    time.sleep(max(0,1.1-(time.monotonic()-last_download)))
                    last_download=time.monotonic()
                    try:
                        with page.expect_download(timeout=12000) as event:
                            page.locator('#download').click()
                    except Exception:
                        print('CSV failure',lang,n,errors,flush=True)
                        raise
                    download=event.value
                    assert download.suggested_filename==f'demo-{n}.csv'
                    raw=download.path().read_text(encoding='utf-8-sig')
                    download.delete()
                    rows=list(csv.reader(io.StringIO(raw),strict=True))
                    assert rows[0][0]=='DEMO' and rows[0][2]=='2026-11-28'
                    assert rows[1][1:3]==[str(p),'large.example']
                    assert len({len(r) for r in rows})==1
                    assert 'PRIVATE_' not in raw and csrf not in raw and sid not in raw
                    assert any(r[1]==data['help'] for r in rows)
                    assert all(any(r[1]==a for r in rows) for a in data['advice'])
                    if n==44:
                        assert any(r[1]=='Portland' for r in rows)
                        assert not any(r[1]=='Seattle' for r in rows)
                    start=next(i for i,r in enumerate(rows) if not any(r))+1
                    for i,original in enumerate(data['rows']):
                        expected=["'"+c if c.lstrip().startswith(('=','+','@','-')) else c for c in original]
                        assert rows[start+i][:len(original)]==expected,(lang,n,i)
                print('PASS 49 CSV exports',lang,flush=True)
            assert not errors,errors
            browser.close()
    finally:
        proc.stdin.close()
        if proc.wait(timeout=12)!=0:
            raise RuntimeError('Fixture cleanup failed')
