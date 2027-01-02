"""Check delayed page-set files against later changes and interrupted requests."""
import json
import os
import subprocess
from playwright.sync_api import sync_playwright, expect

assert __debug__ and os.environ['AIVISIORY_ENV']=='test' and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES'
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']


def upload(page,name,content):
    page.locator('#set-csv-file').set_input_files(dict(name=name,mimeType='text/plain',buffer=content.encode()))


def exercise(page,lang,project):
    assert page.goto(f'{base}/aivisiory/analysis-workspace?project_id={project}&lang={lang}',wait_until='networkidle').ok
    page.locator('#page-set-panel details').first.evaluate('el=>el.open=true')
    page.evaluate("""()=>{
        const read=File.prototype.text;
        File.prototype.text=async function(){
            const result=read.call(this);
            if(this.name.startsWith('slow')){
                await new Promise(resolve=>window.finish=()=>{resolve();return result});
            }
            return result;
        }
    }""")
    fields=page.locator('#page-set-inputs textarea')
    def finish():
        page.evaluate('window.finish()')
        page.evaluate('new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)))')
    old='url_id,html\n1,old\n2,older'
    new=json.dumps({'pages':[{'url_id':1,'html':'first'},{'url_id':2,'html':'second'}]})
    upload(page,'slow.csv',old)
    upload(page,'current.json',new)
    expect(fields.first).to_have_value('first')
    finish()
    assert fields.first.input_value()=='first','Older CSV overwrote newer JSON'
    print('PASS',engine,lang,'newer file',flush=True)
    upload(page,'slow.json','{')
    upload(page,'other.csv',old)
    expect(fields.first).to_have_value('old')
    finish()
    assert page.locator('#set-message').get_attribute('role')=='status'
    print('PASS',engine,lang,'obsolete error',flush=True)
    upload(page,'slow.json',new)
    fields.first.fill('Новый текст · Ґанок')
    finish()
    assert fields.first.input_value()=='Новый текст · Ґанок','File overwrote manual changes'
    print('PASS',engine,lang,'edited text',flush=True)
    upload(page,'slow.csv',old)
    page.locator('#page-set-inputs button').last.click()
    finish()
    assert fields.count()==1,'Deleted row restored by older file'
    print('PASS',engine,lang,'removed row',flush=True)
    upload(page,'current.csv',old)
    expect(fields.first).to_have_value('old')
    upload(page,'slow.json',new)
    page.route('**/api/local-reports',lambda route:route.abort() if route.request.method=='POST' else route.fallback())
    with page.expect_event('requestfailed',predicate=lambda r:r.method=='POST' and r.url.endswith('/api/local-reports')):
        page.locator('#set-run').click()
    expect(page.locator('#set-run')).to_be_enabled()
    expect(page.locator('#set-csv-file')).to_be_enabled()
    finish()
    assert fields.first.input_value()=='old','File changed retry payload'
    assert page.locator('#set-message').get_attribute('role')=='alert'
    print('PASS',engine,lang,'interrupted submit',flush=True)
    page.unroute('**/api/local-reports')
    ids=page.locator('button.select-url[data-url-id]').evaluate_all('els=>[...new Set(els.map(el=>Number(el.dataset.urlId)))]')
    assert len(ids)==2
    pages=[dict(url_id=i,html=f'<main>Детали {i} · Запчастини · {lang}</main>') for i in ids]
    upload(page,'source.json',json.dumps({'pages':pages}))
    expect(fields.first).to_have_value(pages[0]['html'])
    api=base+'/aivisiory/api/local-reports'
    def count():
        response=page.request.get(api+f'?project_id={project}&report_kind=page_set')
        assert response.ok
        return response.json()['total']
    initial=count()
    results=[]
    def intercept(route):
        if route.request.method!='POST':
            route.fallback()
            return
        reply=route.fetch(max_redirects=0)
        assert reply.status in (200,201),reply.status
        data=reply.json()
        assert data['billing_status']=='NOT_BILLABLE' and data['charged_cents']==0
        results.append((reply.status,data['report_id'],data['replayed']))
        if len(results)==1:
            route.abort()
        else:
            route.fulfill(response=reply)
        reply.dispose()
    page.route('**/api/local-reports',intercept)
    run=page.locator('#set-run')
    with page.expect_event('requestfailed',predicate=lambda r:r.method=='POST' and r.url==api):
        run.click()
    expect(run).to_be_enabled()
    assert len(results)==1 and count()==initial+1
    rid=results[0][1]
    assert results[0]==(201,rid,False)
    assert fields.evaluate_all('els=>els.map(el=>el.value)')==[p['html'] for p in pages]
    print('PASS',engine,lang,'lost response after commit',flush=True)
    for step in (2,3):
        with page.expect_response(lambda r:r.request.method=='POST' and r.url==api):
            run.click()
        expect(run).to_be_enabled()
        assert len(results)==step
        if step==2:
            assert results[-1]==(200,rid,True) and count()==initial+1
            print('PASS',engine,lang,'retried without duplicate',flush=True)
        else:
            assert results[-1][0]==201 and results[-1][1]!=rid and not results[-1][2]
            assert count()==initial+2
            print('PASS',engine,lang,'new analysis',flush=True)
        assert page.locator('#set-permalink').get_attribute('href').endswith('set_report_id='+str(results[-1][1]))


with sync_playwright() as pw, subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/catalog_saved.php','switch'],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,_),project,_=json.loads(proc.stdout.readline())
        browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
        for lang in ['ru','uk','en']:
            context=browser.new_context(viewport={'width':375,'height':667})
            context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            context.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            page=context.new_page()
            errors=[]
            page.on('pageerror',lambda err:errors.append(str(err)))
            page.set_default_timeout(9000)
            exercise(page,lang,project)
            assert not errors,errors
            context.close()
        browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=12)==0
