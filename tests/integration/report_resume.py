"""Return to an open report only after the original member signs in."""
import json
import os
import subprocess
from urllib.parse import urlsplit, parse_qs
from playwright.sync_api import sync_playwright, expect

assert __debug__ and os.environ['AIVISIORY_ENV']=='test' and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES'
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']


def exercise(browser, lang, who, key='service_report_id'):
    extended=key!='service_report_id'
    permalink='#set-permalink' if key=='set_report_id' else '#report-permalink'
    with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/catalog_saved.php','resume-extended' if extended else 'resume'],
                          stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
        def command(action):
            proc.stdin.write(action+'\n')
            proc.stdin.flush()
            return proc.stdout.readline().strip()
        context=browser.new_context(viewport={'width':375,'height':667})
        try:
            (sid,_),project,reports=json.loads(proc.stdout.readline())
            rid=str(reports[key] if extended else reports['page_seo']['id'])
            context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            context.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            p=context.new_page()
            p.set_default_timeout(9000)
            errors=[]
            writes=[]
            p.on('pageerror',lambda err:errors.append(str(err)))
            p.on('request',lambda req:writes.append(req.method) if req.method=='POST' and req.url.endswith('/api/local-reports') else None)
            address=f'{base}/aivisiory/analysis-workspace?project_id={project}&lang={lang}&{key}={rid}'
            assert p.goto(address,wait_until='networkidle').ok
            if extended:
                assert parse_qs(urlsplit(p.locator(permalink).get_attribute('href')).query).get(key)==[rid]
            else:
                expect(p.locator('#service-content')).to_contain_text('#'+rid)
            needle='Фильтр-ї-2027'
            search=p.locator('#service-filter [name=q]')
            p.locator('#service-filter').evaluate("""el=>{
                for(let p=el;p;p=p.parentElement)if(p.tagName==='DETAILS')p.open=true;
            }""")
            with p.expect_response(lambda r:'/api/local-reports?' in r.url and parse_qs(urlsplit(r.url).query).get('q')==[needle]):
                search.fill(needle)
            p.locator('#service-filter select[name=sort]').select_option('oldest')
            # Use the actual filter events. Neither search field may enter the login URL.
            p.locator('#url-filter [name=q]').fill('example.org')
            p.locator('#url-filter [name=sort]').select_option('url_desc')
            if extended:
                for form in ('network','set','report'):
                    p.locator('#'+form+'-filter [name=q]').evaluate('(el,value)=>el.value=value',needle+form)
            credentials=json.loads(command('expire'))
            if who=='revoked':
                command('control')
                assert command('revoke')=='revoked'
            p.evaluate("window.dispatchEvent(new Event('focus'))")
            link=p.locator('#workspace-sign-in')
            expect(link).to_be_visible()
            link.click()
            p.wait_for_url('**/login?*')
            assert key not in p.url and 'resume=' in p.url
            assert p.evaluate('''needle=>sessionStorage.getItem('aivisiory:workspace-view:v1') &&
                !JSON.stringify(sessionStorage).includes(needle)''',needle)
            if who=='corrupted':
                p.evaluate("sessionStorage.setItem('aivisiory:workspace-view:v1','invalid')")
            checks=[]
            p.on('request',lambda req:checks.append(key+'=' in p.url)
                 if '/url-intake' in req.url and 'check_availability' in (req.post_data or '') else None)
            email,password,tenant=credentials[int(who=='peer')]
            p.fill('input[name=email]',email)
            p.fill('input[name=password]',password)
            p.fill('input[name=tenant_id]',str(tenant))
            p.locator('form:has(input[name=password]) button').first.click()
            if who=='owner':
                p.wait_for_url(lambda u:parse_qs(urlsplit(u).query).get(key)==[rid],wait_until='networkidle')
                assert False not in checks,checks
                if extended:
                    for form in ('network','set','report'):
                        expect(p.locator('#'+form+'-filter [name=q]')).to_have_value(needle+form)
                if extended:
                    assert parse_qs(urlsplit(p.locator(permalink).get_attribute('href')).query).get(key)==[rid]
                else:
                    expect(p.locator('#service-content')).to_contain_text('#'+rid)
                expect(search).to_have_value(needle)
                expect(p.locator('#service-filter select[name=sort]')).to_have_value('oldest')
                expect(p.locator('#url-filter [name=q]')).to_have_value('example.org')
                expect(p.locator('#url-filter [name=sort]')).to_have_value('url_desc')
                query=parse_qs(urlsplit(p.url).query)
                assert query['project_id']==[str(project)] and query[key]==[rid]
                assert 'example.org' not in p.url and 'service_search' not in query
            elif who=='corrupted':
                p.wait_for_url('**/analysis-workspace?*',wait_until='networkidle')
                assert key not in p.url
                expect(search).to_have_value('')
            else:
                p.wait_for_url('**/dashboard?*',wait_until='networkidle')
                assert not p.locator('#service-content').count()
                assert needle not in p.content() and 'service_report_id' not in p.url
            assert p.evaluate('''()=> !Object.keys(sessionStorage).some(k=>k.startsWith('aivisiory:workspace-view:'))''')
            assert not writes and not errors,(writes,errors)
            print('PASS',engine,lang,who,'report resume',key,flush=True)
        finally:
            context.close()
            proc.stdin.close()
            assert proc.wait(timeout=12)==0


with sync_playwright() as pw:
    browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
    for locale in ('ru','uk','en'):
        for key in ('network_report_id','report_id','set_report_id'):
            exercise(browser,locale,'owner',key)
        for user in ('owner','peer','revoked','corrupted'):
            exercise(browser,locale,user)
    browser.close()
