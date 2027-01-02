"""Keep an empty plan out of the clipboard. Use only a private length recorder."""
import json
import os
import subprocess
from playwright.sync_api import sync_playwright

assert __debug__ and os.environ['AIVISIORY_ENV']=='test' and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES'
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']
with sync_playwright() as pw, subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/export_scope.php'],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (a,_),project,*_=json.loads(proc.stdout.readline())
        browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
        context=browser.new_context(viewport={'width':375,'height':667})
        context.add_cookies([dict(name='PHPSESSID',value=a['sid'],url=base)])
        context.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
        p=context.new_page()
        p.add_init_script("""window.copied=[];Object.defineProperty(navigator,'clipboard',{value:{writeText:async text=>window.copied.push(text.length)}});""")
        for lang in ('ru','uk','en'):
            for name,key in [('network','network_report_id'),('local','report_id')]:
                assert p.goto(f"{base}/aivisiory/analysis-workspace?project_id={project}&lang={lang}&{key}={a[name]}",wait_until='networkidle').ok
                button=p.locator('#copy-saved-plan')
                plan=p.evaluate("JSON.parse(document.querySelector('#workspace-config').textContent).initialPlan || ''")
                empty=name=='network'
                assert bool(plan.strip())!=empty
                assert button.evaluate('el=>el.hidden')==empty
                # Even a forced activation of the hidden button must not clear the clipboard.
                button.evaluate('el=>el.click()')
                assert p.evaluate('window.copied')==([] if empty else [len(plan.encode('utf-16-le'))//2])
                print('PASS',engine,lang,name,'clipboard guard',flush=True)
        browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=12)==0
