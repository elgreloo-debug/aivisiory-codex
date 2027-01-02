"""Lose a committed response, retry, then explicitly start another identical analysis."""
import json
import os
import subprocess
from playwright.sync_api import sync_playwright, expect

assert __debug__ and os.environ['AIVISIORY_ENV']=='test' and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES'
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/customer_routes.php'],
                      env=dict(os.environ,AIV_GALLERY='1'),stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,_),project,_,page_id=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            page=browser.new_page(viewport={'width':375,'height':667})
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            errors=[]
            page.on('pageerror',lambda error:errors.append(str(error)))
            page.set_default_timeout(8000)
            for lang,timeout in [('ru','Ответ не получен'),('ua','Відповідь не надійшла'),('en','No response received')]:
                for trigger,status,param in [('analyze-save','workflow-message','report_id'),
                                             ('set-run','set-message','set_report_id'),
                                             ('service-run','service-message','service_report_id')]:
                    url=f'{base}/aivisiory/analysis-workspace?project_id={project}&url_id={page_id}&lang={lang}'
                    assert page.goto(url).ok
                    button=page.locator('#'+trigger)
                    button.evaluate("e=>{for(let p=e;p;p=p.parentElement)if(p.tagName==='DETAILS')p.open=true}")
                    html=f'<html><head><title>Tea {lang}</title></head><body><h1>Tea and coffee</h1></body></html>'
                    if trigger=='analyze-save':
                        page.fill('#analysis-html',html)
                    elif trigger=='set-run':
                        second=page.locator(f'#url-list .select-url:not([data-url-id="{page_id}"])').first.get_attribute('data-url-id')
                        pages=[dict(url_id=int(uid),html=html) for uid in [page_id,second]]
                        page.set_input_files('#set-csv-file',dict(name='review.json',mimeType='application/json',
                                                                buffer=json.dumps(dict(pages=pages)).encode()))
                    else:
                        page.select_option('#service-select','decline_detection')
                        raw=page.locator('#service-data')
                        if not raw.is_visible():
                            page.locator('#service-data-label').press('Enter')
                        raw.fill(json.dumps({'history':[{'date':'2026-01-01','value':100},{'date':'2026-01-02','value':80}]}))
                        raw.blur()
                    expect(button).to_be_enabled()
                    # Advance only the write timer, after the real server committed to MySQL.
                    page.evaluate("""()=>{
                      const original=window.fetch, schedule=window.setTimeout;
                      let expire;
                      window.attempts=[];
                      window.setTimeout=(fn,ms,...args)=>{
                        if(ms===65000)expire=fn;
                        return schedule(fn,ms,...args);
                      };
                      window.fetch=async(url,opts)=>{
                        if(!String(url).endsWith('/api/local-reports')||opts?.method!=='POST')return original(url,opts);
                        const response=await original(url,opts);
                        const data=await response.clone().json();
                        attempts.push({key:JSON.parse(opts.body).request_key,id:data.report_id,status:response.status});
                        if(attempts.length!==1)return response;
                        return {ok:true,status:response.status,json(){
                          return new Promise((resolve,reject)=>{
                            opts.signal.addEventListener('abort',()=>reject(new DOMException('timeout','AbortError')),{once:true});
                            expire();
                          });
                        }};
                      };
                    }""")
                    button.press('Enter')
                    expect(page.locator('#'+status)).to_contain_text(timeout)
                    expect(button).to_be_enabled()
                    assert page.evaluate('attempts.length===1 && attempts[0].status===201')
                    for count in [2,3]:
                        button.press('Enter')
                        expect(button).to_be_enabled()
                        assert page.evaluate("""([count,param])=>{
                          const a=attempts[0], b=attempts[count-1];
                          return attempts.length===count && b?.status===(count===2?200:201)
                            && (a.key===b.key)===(count===2) && (a.id===b.id)===(count===2)
                            && Number(new URL(location.href).searchParams.get(param))===b.id;
                        }""",[count,param]),page.evaluate('attempts.map(a=>a.status)')
                    # The two most recent rows must correspond to the two distinct writes,
                    # even if MySQL recorded both in the same second.
                    history={'analyze-save':'report-list','set-run':'set-report-list','service-run':'service-report-list'}[trigger]
                    row_ids=page.locator('#'+history+' [data-row]').evaluate_all('rows=>rows.map(r=>Number(r.dataset.row))')
                    assert row_ids[:2]==page.evaluate('[attempts[2].id,attempts[0].id]'),(lang,trigger,row_ids)
                    assert len(row_ids)==len(set(row_ids))
                    assert not errors,errors
                    print('PASS',engine,lang,trigger,'201 committed, 200 replay, 201 new report',flush=True)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
