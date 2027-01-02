"""Wrapping and native picker geometry at 320 CSS pixels on an isolated local site."""
from pathlib import Path
import json
import os
import subprocess
from playwright.sync_api import expect, sync_playwright

INSPECT_FORM='''() => {
  const base=document.querySelector('#service-form'),issues=[];
  if(document.documentElement.scrollWidth>innerWidth+1)issues.push(['page', document.documentElement.scrollWidth]);
  for(const el of base.querySelectorAll('button,summary,h3,h4,label,a,select,small,p,legend')) {
    if(!el.getClientRects().length || !el.offsetWidth)continue;
    const cs=getComputedStyle(el),r=el.getBoundingClientRect();
    const name=el.id||el.className||el.tagName;
    if(r.right>innerWidth+1||r.left<-1)issues.push(['outside',name,Math.round(r.right)]);
    if(el.tagName==='SELECT'){
      const t=el.selectedOptions[0]?.textContent;
      if(!t)continue;
      if(!['service-input-branch','service-select'].includes(name))continue;
      if(name==='service-input-branch' && document.documentElement.lang!=='en' && /keyword|viewport/i.test(t))
            issues.push(['translation',name,t]);
          const face=el.nextElementSibling, box=face?.getBoundingClientRect();
      if(!face || face.getAttribute('aria-hidden')!=='true' ||
        face.textContent!==t.trim() || face.scrollWidth>face.clientWidth+1 ||
        face.scrollHeight>face.clientHeight+1 || getComputedStyle(face).pointerEvents!=='none' ||
        ['top','bottom','left','right'].some(k=>Math.abs(box[k]-r[k])>1))
          issues.push(['picker',name,r.height,box?.height,t]);
    } else if(el.clientWidth && el.scrollWidth>el.clientWidth+2 && /hidden|clip/.test(cs.overflowX))issues.push(['clip',name,el.scrollWidth,el.clientWidth]);
  }
  return issues;
}'''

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
                ctx=browser.new_context(viewport={'width':320,'height':680})
                ctx.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
                page=ctx.new_page()
                errors=[]
                page.on('pageerror',lambda e: errors.append(str(e)))
                page.set_default_timeout(6000)
                page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
                assert page.goto(f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}&focus_service=schema').ok
                main=page.locator('#service-select')
                expect(main).to_be_visible()

                page.evaluate('document.fonts.ready')
                for spaced in (0,1):
                    if spaced:
                        page.evaluate('''() => {
                          const sheet=new CSSStyleSheet();
                          sheet.replaceSync('* {letter-spacing:.12em !important;word-spacing:.16em !important;line-height:1.5 !important} p{margin-bottom:2em !important}');
                          document.adoptedStyleSheets=[...document.adoptedStyleSheets,sheet];
                        }''')
                    for service in services:
                        main.select_option(service)
                        branch=page.locator('#service-input-branch')
                        count=branch.locator('option').count()
                        for index in range(max(1,count)):
                            if count:
                                branch.select_option(str(index))
                            issues=page.evaluate(INSPECT_FORM)
                            assert not issues,(lang,spaced,service,index,issues)
                        print(json.dumps([lang,spaced,service,count]),flush=True)
                assert not errors,errors
                ctx.close()
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
