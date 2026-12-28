"""Render synthetic PHP report fragments in a disposable authenticated workspace. No real services."""
import json
import os
import subprocess
from pathlib import Path

from playwright.sync_api import sync_playwright

if not __debug__ or os.getenv('AIVISIORY_ENV')!='test' or os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Disposable environment required')
engine=os.getenv('UI_ENGINE','chromium')
assert engine in ('chromium','webkit','firefox')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/customer_routes.php'],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,other),project,report,url_id=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            mobile=os.getenv('REPORT_MOBILE')=='1'
            if mobile:
                assert engine in ('webkit','chromium'),engine
            profile=pw.devices['iPhone 14'] if mobile else {'viewport':{'width':360,'height':800}}
            page=browser.new_page(**profile)
            sizes=[(844,390),(390,844)] if mobile else [(320,850),(1366,850)]
            axe=Path(os.environ['AXE_SCRIPT'])
            assert axe.is_file()

            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda r: r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            page.set_default_timeout(6000)
            page.add_init_script(path=axe)
            errors=[]
            page.on('pageerror',lambda error:errors.append(str(error)))
            reports=subprocess.check_output([os.environ['PHP_BIN'],'tests/service_render_matrix.php','--html-fixtures'])
            current=None
            seen=set()
            for line in reports.splitlines():
                lang,mode,html=json.loads(line)
                if current!=lang:
                    current=lang
                    route='ua' if lang=='uk' else lang
                    res=page.goto(f'{base}/aivisiory/analysis-workspace?project_id={project}&lang={route}')
                    assert res.ok and page.locator('html').get_attribute('lang')==lang
                    page.evaluate("document.fonts.ready")
                root=page.locator('#service-content')
                root.evaluate("""(root,html)=>{
                    root.innerHTML=html;
                    for(let el=root;el;el=el.parentElement)if(el.tagName==='DETAILS')el.open=true;
                    for(const detail of root.querySelectorAll('details'))detail.open=true;
                }""",html)
                assert root.locator('h3').first.is_visible(),mode
                guide=root.locator('.service-next')
                assert guide.count()==1,(lang,mode)
                assert guide.locator('h4').inner_text()=={'ru':'Следующий шаг','uk':'Наступний крок','en':'Next step'}[lang]
                if root.locator(':scope > dl.metrics dt').count():
                    jump=guide.locator('a[href="#service-measures"]')
                    assert jump.count()==1,(lang,mode)
                    if mobile:
                        jump.tap()
                    else:
                        jump.click()
                    assert page.evaluate("document.activeElement.id==='service-measures'"),(lang,mode)
                assert not root.locator('dl.metrics dt').evaluate_all(
                    r"els=>els.some(el=>/^[a-z]+(_[a-z]+)+$/.test(el.textContent.trim()))"),(lang,mode)

                for width,height in sizes:
                    page.set_viewport_size({'width':width,'height':height})
                    page.evaluate('new Promise(done=>requestAnimationFrame(()=>requestAnimationFrame(()=>done(true))))')
                    assert page.evaluate('innerWidth')==width,(lang,mode,width)
                    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth'),(lang,mode,width)
                    assert root.evaluate('''el=>[...el.querySelectorAll('.service-evidence pre')].every(n=>
                        n.scrollHeight<=n.clientHeight+1 || (n.tabIndex===0 && n.getAttribute('aria-label')))'''),(lang,mode,width)
                violations=root.evaluate("""async el=>(await axe.run(el,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}})).violations.map(v=>[v.id,v.nodes[0].target])""")
                assert not violations,(lang,mode,violations)
                seen.add((lang,mode))
            assert len(seen)==117 and not errors,errors
            print('PASS',engine,'117 HTML reports', '844/390 and mobile axe' if mobile else '320/1366 and desktop axe')
            browser.close()
    finally:
        proc.stdin.close()
        if proc.wait(timeout=10):
            raise RuntimeError('Route fixture failed')
