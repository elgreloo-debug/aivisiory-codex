"""Keyboard focus through service input-type changes on an isolated local site."""
from pathlib import Path
import json
import os
import subprocess
from playwright.sync_api import expect, sync_playwright

assert __debug__ and os.environ['AIVISIORY_ENV']=='test' and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES'
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/customer_routes.php'],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,_),project,_,page_id=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            services=[s['id'] for s in json.loads(Path('config/services.json').read_text())]
            assert len(set(services))==len(services)==35
            print('BROWSER',engine,browser.version,flush=True)
            for lang in ['ru','ua','en']:
                ctx=browser.new_context(viewport={'width':1366,'height':768})
                ctx.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
                page=ctx.new_page()
                errors=[]
                page.on('pageerror',lambda e: errors.append(str(e)))
                page.set_default_timeout(6000)
                page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
                assert page.goto(f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}&focus_service=schema').ok
                main=page.locator('#service-select')
                expect(main).to_be_visible()
                branch=page.locator('#service-input-branch')
                changed=set()
                for service in services:
                    main.select_option(service)
                    main.focus()
                    page.keyboard.press('Tab')
                    assert page.evaluate('''() => {
                        const el=document.activeElement;
                        return el!==document.body && el.id!=='service-select' && !!el.getClientRects().length;
                    }'''),(lang,service,'Tab')
                    page.keyboard.press('Shift+Tab')
                    expect(main).to_be_focused()
                    if not branch.count():
                        continue
                    changed.add(service)
                    expect(branch).to_have_accessible_name({
                        'ru':'Тип входных данных','ua':'Тип вхідних даних','en':'Input type'
                    }[lang])
                    before=int(branch.input_value())
                    choices=branch.locator('option').count()
                    branch.focus()
                    target=1 if before==0 else before-1
                    if engine=='webkit':
                        branch.select_option(str(target))
                    else:
                        page.keyboard.press('ArrowDown' if target>before else 'ArrowUp')
                    expect(branch).to_have_value(str(target))
                    expect(branch).to_be_focused()
                    page.keyboard.press('Tab')
                    assert page.evaluate("!['service-input-branch','BODY'].includes(document.activeElement.id || document.activeElement.tagName)"),(lang,service)
                    page.keyboard.press('Shift+Tab')
                    expect(branch).to_be_focused()
                    # Keep the picker focused when a draft changes the branch indirectly.
                    main.focus()
                    branch.select_option(str(before))
                    expect(main).to_be_focused()
                    assert choices>=2 and branch.input_value()==str(before)
                assert {'technical_seo','search_intent','keyword_recommendations','mobile','decline_detection','monitoring'}<=changed
                # Moving back to the service picker before the next paint
                # must cancel scrolling scheduled by the previous form error.
                page.set_viewport_size({'width':375,'height':667})
                main.select_option('page_seo')
                page.locator('#service-html').fill('<html><title>Test</title></html>')
                field=page.locator('#service-data')
                field.evaluate("el=>el.closest('details').open=true")
                field.fill('{broken')
                expect(field).to_have_value('{broken')
                stable=main.evaluate("""async picker=>{
                    const field=document.getElementById('service-data');
                    document.getElementById('service-run').click();
                    if(document.activeElement!==field || field.getAttribute('aria-invalid')!=='true')return ['validation',document.activeElement.id,document.getElementById('service-message').textContent];
                    picker.focus();
                    picker.scrollIntoView({block:'center',behavior:'instant'});
                    const before=scrollY;
                    await new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)));
                    return document.activeElement===picker && Math.abs(scrollY-before)<=1 || [document.activeElement.id,before,scrollY];
                }""")
                assert stable is True,(engine,lang,'stale error scroll',stable)
                expect(main).to_be_in_viewport()
                print('STABLE',engine,lang,'service picker after validation error',flush=True)
                assert not errors, (engine,lang,errors)
                print('PASS',engine,lang,len(services),'services',len(changed),'branch pickers',flush=True)
                ctx.close()
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
