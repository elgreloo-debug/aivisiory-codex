"""Compare concurrent keyword edits against the real MySQL revision before saving."""
import json
import re
from playwright.sync_api import expect
import os
import subprocess
from playwright.sync_api import sync_playwright

assert __debug__ and os.environ['AIVISIORY_ENV']=='test' and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES'
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/customer_routes.php'],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,_),project,_,page_id=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            ctx=browser.new_context(viewport={'width':375,'height':667})
            ctx.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            ctx.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            a,b=ctx.new_page(),ctx.new_page()
            def opened(page,lang):
                page.set_default_timeout(7000)
                url=f'{base}/aivisiory/analysis-workspace?project_id={project}&url_id={page_id}&lang={lang}#page-keywords'
                assert page.goto(url).ok
                expect(page.locator('#pk-terms')).to_be_enabled()
            def save(page,terms,status=200):
                page.fill('#pk-terms',terms)
                with page.expect_response(lambda r:'page_keywords=1' in r.url and r.request.method=='POST') as res:
                    page.click('#pk-save')
                assert res.value.status==status
                expect(page.locator('#pk-form')).to_have_attribute('aria-busy','false')
                return res.value
            for lang,caption in [('ru','Сравнить версии'),('ua','Порівняти версії'),('en','Compare versions')]:
                opened(a,lang)
                terms=a.locator('#pk-terms')
                upload=a.locator('#pk-file')
                # Return an earlier valid compact view for this same URL instead of a save receipt.
                pattern='**/analysis-workspace?*page_keywords=1*'
                def old_view(route):
                    assert route.request.method=='POST'
                    reply=a.request.get(route.request.url,headers={'X-AIV-Keyword-View':'compact'})
                    assert reply.ok
                    route.fulfill(response=reply)
                a.route(pattern,old_view,times=1)
                unsent='Filter '+lang
                save(a,unsent)
                retained=terms.input_value()==unsent
                invalid='\nFuel filter\n\n<bad>\nBrake pads'
                save(a,invalid,422)
                marked=terms.get_attribute('aria-invalid')=='true'
                focused=terms.evaluate('e=>e===document.activeElement')
                assert retained and marked and focused,(engine,lang,retained,marked,focused)
                for text,number in [(invalid,4),('\n'.join('part '+str(i) for i in range(51)),51)]:
                    if text!=invalid:
                        save(a,text,422)
                    label={'ru':'Строка','ua':'Рядок','en':'Line'}[lang]+' '+str(number)
                    expect(a.locator('#pk-status')).to_contain_text(label)
                    expect(terms).to_have_accessible_description(re.compile(label))
                    expect(terms).to_have_value(text)
                    expect(terms).to_be_focused()
                    assert terms.evaluate('e=>e.value.slice(e.selectionStart,e.selectionEnd)')==text.splitlines()[number-1]
                    terms.press('Backspace')
                    expect(terms).not_to_have_attribute('aria-invalid','true')
                    expect(terms).to_have_attribute('aria-describedby','pk-limit')
                print('PASS',engine,lang,'stale save rejected, accessible keyword errors at lines 4 and 51',flush=True)
                terms.fill('Fuel filter')
                sample=dict(name='parts.txt',mimeType='text/plain',buffer=b'Brake pads\nAir filter')
                a.route('**/analysis-workspace?*page_keywords=1*',lambda route:route.fulfill(status=503,body=''),times=1)
                upload.set_input_files(sample)
                expect(a.locator('#pk-file-status')).to_have_attribute('data-state','error')
                expect(terms).to_have_value('Fuel filter')
                expect(terms).to_be_enabled()
                for status in (401,403):
                    if status==403 and lang=='ru':
                        # Delay a successful refresh until the upload has denied access.
                        a.evaluate("""() => {
                          const original = window.fetch;
                          window.fetch = async (url, options) => {
                            if (!String(url).includes('page_keywords=1')) return original(url, options);
                            if (options.method === 'POST') return new Promise(resolve => {
                              window.denyPreview = () => resolve(new Response(null, {status:403}));
                            });
                            window.fetch = original;
                            const response = await original(url, options);
                            return new Promise(resolve => {window.finishRefresh = () => resolve(response); window.denyPreview()});
                          };
                        }""")
                        upload.set_input_files(sample)
                        expect(upload).to_have_attribute('aria-busy','true')
                        a.locator('#pk-save').click()
                        expect(upload).to_be_focused()
                        a.evaluate("document.dispatchEvent(new Event('aiv:page-check-saved'))")
                        expect(terms).to_have_value('')
                        a.evaluate('window.finishRefresh()')
                        expect(a.locator('#pk-form')).to_have_attribute('aria-busy','false')
                    else:
                        a.route('**/analysis-workspace?*page_keywords=1*',lambda route:route.fulfill(status=status,body=''),times=1)
                        upload.set_input_files(sample)
                    expect(terms).to_have_value('')
                    expect(terms).to_be_disabled()
                    expect(a.locator('#pk-preview')).to_be_hidden()
                    expect(upload).to_have_value('')
                    a.locator('#pk-reload').click()
                    expect(terms).to_be_enabled()
                    terms.fill('Fuel filter')
                upload.set_input_files(sample)
                # While parsing, the hidden append button can already be enabled.
                # Saving then correctly focuses the file input (covered above).
                expect(a.locator('#pk-preview')).to_be_visible()
                expect(upload).not_to_have_attribute('aria-busy','true')
                expect(a.locator('#pk-append')).to_be_enabled()
                writes=[]
                def watch(req):
                    if req.method=='POST' and 'page_keywords=1' in req.url:
                        writes.append(req.method)
                a.on('request',watch)
                a.locator('#pk-save').click()
                expect(a.locator('#pk-append')).to_be_focused()
                expect(terms).to_have_value('Fuel filter')
                a.locator('#pk-cancel').click()
                a.remove_listener('request',watch)
                assert not writes,writes
                print('PASS',engine,lang,'preview access denied and explicit choice before save',flush=True)
                # Drop only the response after a real MySQL commit. Recovery may read, never write.
                pending='\n'.join(f'{lang} part {i}' for i in range(40))
                a.evaluate("""() => {
                  const original=window.fetch;
                  window.keywordCalls=[];
                  window.fetch=async (url,options)=>{
                    if(!String(url).includes('page_keywords=1'))return original(url,options);
                    window.keywordCalls.push(options.method||'GET');
                    const response=await original(url,options);
                    if(options.method==='POST'){
                      window.committed=(await response.json()).revision;
                      throw new TypeError('response lost');
                    }
                    window.fetch=original;
                    window.confirmed=(await response.clone().json()).revision;
                    return response;
                  };
                }""")
                terms.fill(pending)
                a.click('#pk-save')
                expect(a.locator('#pk-status')).to_have_attribute('data-state','success',timeout=3500)
                assert a.evaluate("keywordCalls.join(',')==='POST,GET' && committed===confirmed && confirmed>0")
                expect(terms).to_have_value(pending)
                # Reject a repeated phrase in the second SQL window before appending.
                rows=a.locator('#pk-review tbody th')
                more=a.locator('#pk-more')
                search=a.locator('#pk-search')
                expect(rows).to_have_count(20)
                first=rows.all_text_contents()
                def repeat(route):
                    reply=route.fetch()
                    batch=reply.json()
                    assert batch['review']['page']==2
                    batch['keywords'][1]['term']=first[0]
                    route.fulfill(response=reply,json=batch)
                a.route(pattern,repeat,times=1)
                more.press('Enter')
                expect(a.locator('#pk-results')).to_have_attribute('aria-busy','false')
                assert rows.all_text_contents()==first,(engine,lang,rows.count())
                expect(more).to_be_visible()
                expect(a.locator('#pk-review-note')).not_to_be_empty()
                def moved(route):
                    reply=route.fetch()
                    search.focus()
                    route.fulfill(response=reply)
                a.route(pattern,moved,times=1)
                more.press('Enter')
                expect(rows).to_have_count(40)
                expect(search).to_be_focused()
                assert rows.all_text_contents()==pending.splitlines()
                print('PASS',engine,lang,'40 distinct phrases after retry, search focus retained',flush=True)
                # A request that never reached the server leaves an editable draft.
                a.evaluate("""() => {
                  const original=window.fetch;
                  window.fetch=async(url,options)=>{
                    if(!String(url).includes('page_keywords=1'))return original(url,options);
                    if(options.method==='POST')throw new TypeError('offline');
                    window.fetch=original;
                    const response=await original(url,options);
                    window.afterFailure=(await response.clone().json()).revision;
                    return response;
                  };
                }""")
                terms.fill('Unsent parts')
                a.click('#pk-save')
                expect(a.locator('#pk-status')).to_have_attribute('data-state','error')
                assert a.evaluate('afterFailure===confirmed')
                expect(terms).to_have_value('Unsent parts')
                expect(a.locator('#pk-save')).to_be_enabled()
                # Returning to the old text is also a deliberate edit during verification.
                a.evaluate("""() => {
                  const original=window.fetch;
                  window.fetch=async(url,options)=>{
                    if(!String(url).includes('page_keywords=1'))return original(url,options);
                    const response=await original(url,options);
                    if(options.method==='POST'){await response.json();throw new TypeError('lost');}
                    window.fetch=original;
                    return new Promise(resolve=>{window.releaseKeywords=()=>resolve(response);document.body.dataset.verifying='yes'});
                  };
                }""")
                terms.fill('Commit pending '+lang)
                a.click('#pk-save')
                expect(a.locator('body')).to_have_attribute('data-verifying','yes')
                expect(terms).to_be_enabled()
                changed=pending if lang!='ua' else pending+'\nNew addition'
                terms.fill(changed)
                a.evaluate('window.releaseKeywords()')
                expect(a.locator('#pk-form')).to_have_attribute('aria-busy','false')
                expect(terms).to_have_value(changed)
                expect(a.locator('#pk-save')).to_be_disabled()
                a.get_by_role('button',name=caption).click()
                expect(a.locator('#pk-saved-copy')).to_have_value('Commit pending '+lang)
                a.goto('about:blank')
                opened(a,lang)
                print('PASS',engine,lang,'lost save response, one read, no extra revision, unsent draft',flush=True)
                save(a,'Oil filter\nBrake pads')
                opened(b,lang)
                saved=save(a,'Oil filter\nAir filter')
                draft='Oil filter\nBrake pads\nAIR FILTER\nSpark plug'
                save(b,draft,409)
                expect(b.locator('#pk-save')).to_be_disabled()
                b.get_by_role('button',name=caption).click()
                expect(b.locator('#pk-saved-copy')).to_have_value('Oil filter\nAir filter')
                expect(b.locator('#pk-terms')).to_have_value(draft)
                expect(b.locator('#pk-additions li')).to_have_text(['Spark plug'])
                assert b.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                b.locator('#pk-merge').press('Enter')
                merged='Oil filter\nAir filter\nSpark plug'
                expect(b.locator('#pk-terms')).to_have_value(merged)
                expect(b.locator('#pk-terms')).to_be_focused()
                assert ctx.request.get(saved.url).json()['revision']==saved.json()['revision']
                # A third writer wins until the user explicitly compares again.
                save(a,'Oil filter\nAir filter\nFuel pump')
                save(b,merged,409)
                b.get_by_role('button',name=caption).click()
                b.locator('#pk-merge').click()
                final='Oil filter\nAir filter\nFuel pump\nSpark plug'
                expect(b.locator('#pk-terms')).to_have_value(final)
                assert [x['term'] for x in save(b,final).json()['keywords']]==final.splitlines()
                assert b.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                print('PASS',engine,lang,'merge without rollback, duplicates or automatic writes',flush=True)
            opened(a,'ru')
            full='\n'.join('Part '+str(i) for i in range(50))
            save(a,full)
            save(b,final+'\nnew',409)
            b.locator('#pk-compare').click()
            expect(b.locator('#pk-saved-copy')).to_have_value(full)
            expect(b.locator('#pk-merge')).to_be_disabled()
            expect(b.locator('#pk-terms')).to_have_value(final+'\nnew')
            # Rejecting the next comparison must clear all private text.
            b.route('**/analysis-workspace?*',lambda route:route.fulfill(status=403,body='{}'))
            b.locator('#pk-compare').click()
            expect(b.locator('#pk-comparison')).to_be_hidden()
            expect(b.locator('#pk-saved-copy')).to_have_value('')
            expect(b.locator('#pk-additions li')).to_have_count(0)
            expect(b.locator('#pk-terms')).to_have_value('')
            print('PASS 50-phrase cap, full editor and draft preserved',flush=True)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
