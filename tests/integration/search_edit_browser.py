"""Synthetic URL-scoped ZIP, real loopback upload and server-rendered edit comparison."""
import io
import json
import os
import subprocess
import zipfile
from playwright.sync_api import sync_playwright, expect
from local_browser_fixture import fixture

if not __debug__ or os.getenv('AIVISIORY_ENV')!='test' or os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Disposable database required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))

def export(exact):
    zipdata=io.BytesIO()
    with zipfile.ZipFile(zipdata,'w',zipfile.ZIP_DEFLATED) as z:
        url='https://large.example/info/'
        z.writestr('Filters.csv','Filter,Value\nSearch type,Web\n'+('Page,'+url+'\n' if exact else ''))
        days=''.join(f'2024-03-{i:02d},{1 if i<8 else 3},100,{1 if i<8 else 3}%,4\n' for i in range(1,16))
        for col,rows in [('Date',days),('Top pages',url+',31,1500,2.07%,4'),('Top queries','sample,1,100,1%,4')]:
            z.writestr(col+'.csv',col+',Clicks,Impressions,CTR,Position\n'+rows)
    return dict(name='gsc.zip',mimeType='application/zip',buffer=zipdata.getvalue())

with subprocess.Popen([os.environ['PHP_BIN'],'-r',fixture],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        sid,_,project=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            if os.getenv('UI_ENGINE')=='webkit':
                browser=pw.webkit.launch(executable_path=pw.webkit.executable_path)
            else:
                browser=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            for lang,width in [('ru',375),('uk',390),('en',1280)]:
                tab=browser.new_page(viewport={'width':width,'height':844})
                ctx=tab.context
                ctx.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
                ctx.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
                ctx.set_default_timeout(9000)
                assert tab.goto(f'{base}/aivisiory/analysis-workspace?project_id={project}&lang={lang}#standard-google-export').ok
                panel=tab.locator('#standard-google-export')
                panel.locator('.av-edit-window summary').click()
                period=panel.locator('[name=search_window]')
                period.select_option('7')
                for state,date in [('ready','2024-03-08'),('incomplete','2024-03-12'),('scope','2024-03-08')]:
                    panel.locator('[name=gsc]').set_input_files(export(state!='scope'))
                    panel.locator('[name=search_edit]').fill(date)
                    with ctx.expect_page() as result:
                        panel.locator('button').click()
                    report=result.value
                    report.set_viewport_size(dict(width=width,height=844))
                    area=report.locator(f'[data-search-change="{state}"]')
                    expect(area).to_be_visible()
                    expect(area.locator('h3')).to_contain_text({'ru':'До и после','uk':'До та після','en':'Before and after'}[lang])
                    if state=='ready':
                        assert area.locator('tbody tr').first.locator('td').all_text_contents()==['7','21','+14']
                    else:
                        expect(area.locator('table')).to_have_count(0)
                        if state=='incomplete':
                            expect(area.locator('[role=status]')).to_be_visible()
                            expect(area).to_contain_text('3 / 7')
                    assert report.evaluate('document.documentElement.scrollWidth<=innerWidth')
                    report.close()
                tab.close()
                print('PASS',browser.version,lang,width,'before/after, incomplete, ambiguous scope',flush=True)
            browser.close()
        proc.stdin.write('count\n')
        proc.stdin.flush()
        assert json.loads(proc.stdout.readline())[2]==0
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=20)==0
