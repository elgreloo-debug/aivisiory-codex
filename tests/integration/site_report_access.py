"""A failed read may be retried. Expired and revoked reports must disappear."""
import json
import os
import re
import subprocess
from playwright.sync_api import expect, sync_playwright

assert __debug__ and os.environ['AIVISIORY_ENV']=='test' and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES'
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']
with sync_playwright() as pw:
    browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
    for lang,label in [('ru','Повторить'),('uk','Повторити'),('en','Retry')]:
        with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/history_links.php'],
                              stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
            try:
                sessions,project,_=json.loads(proc.stdout.readline())
                def command(value):
                    proc.stdin.write(value+'\n')
                    proc.stdin.flush()
                    assert proc.stdout.readline().strip()=='ok'
                command('seed-reports')
                url=f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}&research=90&view=site'
                def open_report(sid):
                    page=browser.new_page(viewport={'width':375,'height':812})
                    page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
                    page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
                    page.set_default_timeout(7000)
                    assert page.goto(url).ok
                    expect(page.locator('#site-filters')).to_have_attribute('data-live','1')
                    return page
                owner,reader=map(open_report,sessions)
                def query(page,term):
                    page.locator('#site-filters [name=find]').fill(term)
                def fragment(r):
                    return 'site_fragment=1' in r.url and 'find=parts' in r.url
                def denied(action,code,target):
                    command(action)
                    with owner.expect_response(fragment) as response:
                        query(owner,'parts')
                    assert response.value.status==code,(response.value.status,'workspace-sign-in' in response.value.text(),'site-results' in response.value.text())
                    expect(owner).to_have_url(re.compile('/aivisiory/'+target+r'\?lang='+lang+r'($|&)'))
                    assert 'large.example' not in owner.locator('body').inner_text()
                    expect(owner.locator('#site-results')).to_have_count(0)
                    owner.close()
                denied('expire',401,'login')
                # Restore the test session only in the isolated PHP fixture.
                command('renew')
                owner=open_report(sessions[0])
                denied('revoke',403,'dashboard')
                original=reader.locator('#site-results').inner_text()
                reader.evaluate("""()=>{
                    const original=window.fetch;
                    window.fetch=(url,options)=>{
                        if(!String(url).includes('site_fragment=1'))return original(url,options);
                        window.fetch=original;
                        return Promise.resolve(new Response(null,{status:503}));
                    };
                }""")
                query(reader,'parts/03/')
                retry=reader.locator('#site-status button')
                expect(retry).to_have_text(label)
                assert reader.url==url and reader.locator('#site-results').inner_text()==original
                with reader.expect_response(fragment) as response:
                    retry.press('Enter')
                assert response.value.ok
                expect(retry).to_have_count(0)
                expect(reader.locator('#site-filters [name=find]')).to_be_focused()
                expect(reader.locator('#site-results')).to_have_attribute('aria-busy','false')
                assert 'find=parts%2F03%2F' in reader.url
                reader.close()
                print('PASS',engine,lang,'expired, revoked, reader retry',flush=True)
            finally:
                proc.stdin.close()
                assert proc.wait(timeout=10)==0
    browser.close()
