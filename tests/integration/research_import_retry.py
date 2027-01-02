"""An invalid file must leave the history form ready for a corrected private upload."""
import json
import os
import subprocess
from urllib.parse import parse_qs, urlsplit
from playwright.sync_api import sync_playwright, expect
from local_browser_fixture import fixture

assert __debug__ and os.environ['AIVISIORY_ENV']=='test' and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES'
def version(url):
    return int(parse_qs(urlsplit(url).query)["version"][0])

base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']
with subprocess.Popen([os.environ['PHP_BIN'],'-r',fixture],stdin=subprocess.PIPE,
                      stdout=subprocess.PIPE,text=True) as proc:
    try:
        sid,_,project=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            page=browser.new_page(viewport={'width':320,'height':780})
            page.set_default_timeout(9000)
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            errors=[]
            page.on('pageerror',lambda e:errors.append(str(e)))
            for lang in ('ru','uk','en'):
                for number in (50,73):
                    url=f'{base}/aivisiory/analysis-workspace?project_id={project}&lang={lang}&research={number}&view=history'
                    assert page.goto(url).ok
                    panel=page.locator('#private-history')
                    panel.locator('summary').first.click()
                    form=panel.locator('form').first
                    name=form.locator('[name=label]')
                    upload=form.locator('[name=snapshot]')
                    submit=form.locator('button')
                    label=f'Test "A" & B {lang} {number}'
                    label+=dict(ru='я',uk='ї',en='q')[lang]*(80-len(label))
                    name.fill(label)
                    upload.set_input_files(dict(name='invalid.json',mimeType='application/json',buffer=b'{'))
                    with page.expect_navigation() as bad:
                        submit.click()
                    assert bad.value.status==422
                    expect(panel.locator('[role=alert]')).to_be_visible()
                    expect(name).to_be_visible()
                    expect(name).to_have_value(label)
                    assert not upload.input_value()
                    assert label not in panel.locator('h3').all_text_contents()
                    body=(b'keyword,target,volume\nbike,https://large.example/guide,350' if number==50 else
                          json.dumps([dict(system='Manual',mode='search',market='US',language='en',model='test',
                              date='2026-01-01',prompt='Bike?',version=1,text='Sample',commercial=True,
                              recommended=False,entities=[],links=None)]).encode())
                    body=body.replace(b'bike',b'bike-'+lang.encode()).replace(b'Sample',b'Sample-'+lang.encode())
                    file=dict(name='data.txt',mimeType='text/plain',buffer=body)
                    fields={key:form.locator(f'[name={key}]').input_value() for key in ('csrf','nonce')}
                    upload.set_input_files(file)
                    form.evaluate('''f=>f.addEventListener('submit',()=>{
                        window.busy=f.getAttribute('aria-busy')==='true' && f.querySelector('button').disabled;
                        console.log('history-busy-'+window.busy);
                    },{once:true})''')
                    with page.expect_console_message(predicate=lambda m:m.text=='history-busy-true'), page.expect_navigation() as sent:
                        submit.click()
                    assert sent.value.ok and 'view=history' in page.url and 'version=' in page.url
                    expect(panel.locator('h3').first).to_have_text(label)
                    expect(panel.locator('.history-lines')).to_contain_text('bike' if number==50 else 'Sample')
                    first=version(page.url)
                    previous=panel.locator('.history-match a')
                    expect(previous).to_have_count(0)
                    retry=page.request.post(url,multipart=dict(**fields,label=label,snapshot=file),max_redirects=0)
                    assert retry.status==303 and version(retry.headers['location'])==first
                    panel.locator('summary').first.click()
                    name.fill('Second')
                    upload.set_input_files(file)
                    with page.expect_navigation():
                        submit.click()
                    assert version(page.url)>first
                    expect(previous).to_be_visible(timeout=2000)
                    assert version(previous.get_attribute('href'))==first
                    with page.expect_navigation():
                        previous.click()
                    assert version(page.url)==first and f'lang={lang}' in page.url and 'view=history' in page.url
                    expect(panel.locator('h3').first).to_have_text(label)
                    expect(previous).to_have_count(0)
                    picker=page.locator('header.project-bar select[name=project_id]')
                    other=picker.locator('option',has_text='second.example').get_attribute('value')
                    with page.expect_navigation() as switched:
                        picker.select_option(other)
                    assert switched.value.ok and f'project_id={other}' in page.url
                    assert 'view=history' in page.url and 'version=' not in page.url
                    expect(panel).to_be_visible()
                    assert label not in panel.text_content() and not panel.locator('.history-lines').count()
                print('PASS',engine,lang,'invalid and corrected keyword and GEO uploads, project isolation',flush=True)
            assert not errors,errors
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
