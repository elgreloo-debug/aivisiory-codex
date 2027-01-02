"""No provider, no submission: examine invalid input and error focus in each client service."""
import json
import os
import subprocess
from urllib.parse import urlsplit, parse_qs
from pathlib import Path
from playwright.sync_api import sync_playwright, expect
from local_browser_fixture import fixture

if not __debug__ or os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or os.getenv('AIVISIORY_ENV')!='test':
    raise RuntimeError('Disposable environment required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']
services=json.loads(Path('config/services.json').read_text())
assert len(services)==35

def check_visible(field):
    return field.evaluate("""async el=>{
        await new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)));
        const msg=document.getElementById('service-message');
        const visible=node=>{
            const r=node.getBoundingClientRect();
            return r.left>=0 && r.right<=innerWidth+1 && r.top>=0 && r.bottom<=innerHeight+1 &&
                [r.top+3,r.bottom-3].every(y=>node.contains(document.elementFromPoint(r.left+r.width/2,y)));
        };
        const css=getComputedStyle(el);
        return [visible(el),visible(msg),el.matches(':focus-visible') &&
            css.outlineStyle!=='none' && parseFloat(css.outlineWidth)>=2];
    }""")


def placeholder_contrast(page, lang, name):
    # Canvas resolves both rgba() and Firefox's color(srgb ... / alpha).
    values=page.locator('#service-workbench').evaluate("""root=>{
        const canvas=document.createElement('canvas');
        canvas.width=canvas.height=1;
        const ctx=canvas.getContext('2d',{willReadFrequently:true});
        const luminance=()=>{
            const rgb=Array.from(ctx.getImageData(0,0,1,1).data).slice(0,3);
            return rgb.reduce((sum,c,i)=>{
                const s=c/255;
                const linear=s<=0.04045?s/12.92:((s+0.055)/1.055)**2.4;
                return sum+linear*[0.2126,0.7152,0.0722][i];
            },0);
        };
        return Array.from(root.querySelectorAll('input[placeholder],textarea[placeholder]'))
          .filter(el=>el.placeholder && !el.disabled && el.checkVisibility())
          .map(el=>{
              const field=getComputedStyle(el),hint=getComputedStyle(el,'::placeholder');
              // These controls are on solid white. Reject unknown backgrounds.
              if(field.backgroundColor!=='rgb(255, 255, 255)' || field.backgroundImage!=='none'
                  || field.opacity!=='1')return [el.id,'unknown background',0];
              ctx.globalAlpha=1;
              ctx.fillStyle=field.backgroundColor;
              ctx.fillRect(0,0,1,1);
              ctx.globalAlpha=Number(hint.opacity);
              ctx.fillStyle=hint.color;
              ctx.fillRect(0,0,1,1);
              return [el.id,hint.color,1.05/(luminance()+0.05)];
          });
    }""")
    assert values,(engine,lang,name,'no visible hints')
    for key,color,ratio in values:
        assert ratio>=4.5,(engine,lang,name,key,color,ratio)
    return len(values),min(v[2] for v in values)


def examine(p,sid,project):
    p.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
    writes=[]
    def local(r):
        if (r.request.url==base+'/aivisiory/url-intake' and r.request.method=='POST'
                and parse_qs(r.request.post_data or '').get('mode')==['service_pages']):
            r.continue_()
        elif r.request.method!='GET':
            writes.append(urlsplit(r.request.url).path)
            r.abort()
        elif r.request.url.startswith(base+'/'):
            r.continue_()
        else:
            r.abort()
    p.route('**/*',local)
    p.set_default_timeout(4500)
    for lang in ['ru','uk','en']:
        assert p.goto(f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}&focus_service=page_seo').ok
        guide=p.locator('#service-pages-shared .av-first-page')
        expected={'en':'Could not parse JSON. Check quotes, commas and brackets.',
                  'ru':'Не удалось разобрать JSON. Проверьте кавычки, запятые и скобки.',
                  'uk':'Не вдалося розібрати JSON. Перевірте лапки, коми та дужки.'}[lang]
        hints=[]
        for service in services:
            name=service['id']
            p.select_option('#service-select',name)
            if name=='search_intent':
                p.locator('#service-query').fill('brake pads')
            field=p.locator('#service-data')
            field.evaluate("e=>{for(let n=e;n;n=n.parentElement)if(n.tagName==='DETAILS')n.open=true;}")
            hints.append(placeholder_contrast(p,lang,name))
            field.fill('{broken')
            p.locator('#service-run').press('Enter')
            msg=p.locator('#service-message').inner_text()
            active=p.evaluate('document.activeElement.id')
            assert active=='service-data' and msg==expected,(lang,name,active,msg[:80])
            expect(field).to_have_attribute('aria-invalid','true')
            assert 'service-message' in field.get_attribute('aria-describedby').split()
            assert p.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),(lang,name)
            visible=check_visible(field)
            if not all(visible):
                bounds=p.locator('#service-data,#service-message').evaluate_all('''nodes=>nodes.map(el=>{
                    const r=el.getBoundingClientRect(),at=y=>document.elementFromPoint(r.left+r.width/2,y)?.tagName;
                    return [r.top,r.bottom,at(r.top+3),at(r.bottom-3)];
                })''')
                raise AssertionError((engine,lang,name,p.viewport_size,visible,bounds))
            expect(guide).to_be_visible()
            t={'ru':'Добавить страницу','uk':'Додати сторінку','en':'Add a page'}[lang]
            expect(guide).to_contain_text(t)
            field.fill('')
            expect(field).not_to_have_attribute('aria-invalid','true')
            expect(p.locator('#service-message')).to_be_empty()
        print('HINTS',engine,lang,p.viewport_size['width'],sum(n for n,_ in hints),min(ratio for _,ratio in hints),flush=True)
        print('PASS',engine,lang,p.viewport_size['width'],len(services),'invalid JSON, focus, descriptions, mobile width',flush=True)
    assert not writes,set(writes)

with subprocess.Popen([os.environ['PHP_BIN'],'-r',fixture],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        sid,_,project=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            b=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            for width,height in [(320,690),(375,667)]:
                page=b.new_page(viewport={'width':width,'height':height})
                examine(page,sid,project)
                page.context.close()
            b.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=20)==0
