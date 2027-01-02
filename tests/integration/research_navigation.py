"""Mobile and desktop menus on real research routes with isolated test membership."""
import json
import os
import subprocess
from playwright.sync_api import sync_playwright, expect
from local_browser_fixture import fixture

assert __debug__ and os.environ['AIVISIORY_ENV']=='test' and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES'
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
                url=f'{base}/aivisiory/analysis-workspace?project_id={project}&lang={lang}'
                for view,numbers in [('history',[50,73]),('demo',range(44,93))]:
                    for number in numbers:
                        page.set_viewport_size({'width':320,'height':700})
                        res=page.goto(f'{url}&research={number}&view={view}')
                        case=engine,lang,view,number
                        assert res.ok,(case,res.status)
                        menu=page.locator('#research-menu')
                        toggle=menu.locator(':scope > summary')
                        current=menu.locator('a[aria-current="page"]')
                        expect(menu.locator('nav a')).to_have_count(49)
                        assert not menu.evaluate('el=>el.open'),(case,'menu open',page.locator('h1').first.bounding_box())
                        expect(toggle).to_be_visible()
                        assert current.locator('small').text_content()==str(number)
                        if view=='history':
                            expect(page.locator('#private-history')).to_be_visible()
                            toggle.press('Enter')
                            expect(current).to_be_visible()
                            current.focus()
                            page.keyboard.press('Escape')
                            expect(toggle).to_be_focused()
                            expect(menu).to_have_js_property("open",False)
                            expect(current).to_be_hidden()
                            heading=page.locator('h1').first
                            expect(current).to_contain_text(heading.inner_text())
                            expect(heading).to_be_in_viewport()
                            page.locator('#private-history > details > summary').first.click()
                            upload=page.locator('#private-history [name=snapshot]')
                            picker=page.locator('#history-file-label')
                            choose={'ru':'Выбрать файл','uk':'Вибрати файл','en':'Choose file'}[lang]
                            expect(picker).to_have_text(choose)
                            upload.focus()
                            with page.expect_file_chooser() as dialog:
                                upload.press('Enter')
                            filename='long-name-'*10+'<draft>.json'
                            dialog.value.set_files(dict(name=filename,mimeType='application/json',buffer=b'[]'))
                            expect(picker).to_have_text(filename)
                            assert not picker.locator('*').count()
                            assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                            upload.set_input_files([])
                            expect(picker).to_have_text(choose)
                            page.locator('#private-history > details > summary').first.click()
                        for width in (320,390,820,821,1280):
                            page.set_viewport_size({'width':width,'height':700})
                            if width==821:
                                expect(current).to_be_visible()
                            issues=page.evaluate("""()=>{
                                const list=[];
                                if(document.documentElement.scrollWidth>innerWidth+1)list.push('document');
                                for(const el of document.querySelectorAll('main :is(input,select,button,h1,h2,summary,.scroll)')){
                                    const r=el.getBoundingClientRect();
                                    if(!r.width || el.parentElement.closest('.scroll'))continue;
                                    if(r.left < -2 || r.right>innerWidth+2)list.push([el.id||el.className||el.tagName,r.left,r.right]);
                                }
                                return list;
                            }""")
                            assert not issues,(case,width,issues)
                        assert not errors,errors
                    print('PASS',engine,lang,view,len(numbers),'reports, menu and five widths',flush=True)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
