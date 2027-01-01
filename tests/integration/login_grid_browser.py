"""Disposable, synthetic event history. Intended for the existing live-grid loopback server."""
import json
import os
import subprocess
from urllib.parse import parse_qs, urlsplit
from playwright.sync_api import expect, sync_playwright
from local_browser_fixture import fixture

if not __debug__ or os.getenv('AIVISIORY_ENV')!='test' or os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Test environment required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
setup=r"""
 $insert=$f->db->prepare('INSERT INTO login_events(tenant_id,user_id,method,event_type,created_at) VALUES(?,?,?,?,?)');
 for($n=0;$n<107;$n++){
  $insert->execute([$f->tenant,$n%2?$f->user:$f->other,$n%3?'password':'google',
   $n===0?'registered':'login',$n===1?'2026-03-01 00:00:00':'2026-02-01 00:00:00']);
 }
"""
cleanup=r"""$f->db->prepare("DELETE FROM login_events WHERE tenant_id=?")->execute([$f->tenant]);"""
script=fixture.replace('// CLI_FIXTURE_SETUP',setup).replace('$f->cleanup();',cleanup+'$f->cleanup();')
with subprocess.Popen([os.environ['PHP_BIN'],'-r',script],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    sid,_,_=json.loads(proc.stdout.readline())
    with sync_playwright() as pw:
        browser=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
        p=browser.new_page()
        p.set_default_timeout(6000)
        p.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
        p.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
        errors=[]
        p.on('pageerror',lambda e:errors.append(e.name))
        for lang,width,term in [('ru',1366,'Регистрация'),('ua',390,'Реєстрація'),('en',320,'Registration')]:
            url=f'{base}/aivisiory/admin-logins?lang={lang}'
            response=p.goto(url)
            assert response.status==200 and 'no-store' in response.headers['cache-control']
            assert response.headers['referrer-policy']=='no-referrer'
            root=p.locator('[data-grid="login_"]')
            expect(root).to_have_attribute('data-ready','1')
            rows=root.locator('tbody tr')
            expect(rows).to_have_count(50)
            expect(rows.first.locator('td').last).to_have_text('2026-03-01 00:00:00')
            def refresh(trigger,expected):
                with p.expect_response(lambda r:'login_fragment=1' in r.url) as response:
                    trigger()
                res=response.value
                assert res.status==200 and 'no-store' in res.headers['cache-control']
                assert '<!doctype' not in res.text().lower()
                assert res.text().count('data-row-id=')==expected
                expect(root).not_to_have_attribute('aria-busy','true')
                return parse_qs(urlsplit(res.url).query)
            more=root.locator('button[data-grid-more]')
            for number,size in [(2,50),(3,7)]:
                assert refresh(more.click,size)['login_page']==[str(number)]
                expect(rows).to_have_count(50*(number-1)+size)
            assert len(set(rows.evaluate_all('rows=>rows.map(row=>row.dataset.rowId)')))==107
            expect(more).to_have_count(0)
            for column in ('email','method','event','date'):
                sort=root.locator('[data-grid-sort="'+column+'"]')
                for direction in ('asc','desc'):
                    params=refresh(sort.click,50)
                    assert params['login_sort']==[column] and params['login_dir']==[direction]
                    header=sort.locator('..')
                    expect(header).to_have_attribute('aria-sort','ascending' if direction=='asc' else 'descending')
                    values=rows.evaluate_all('(rows,i)=>rows.map(row=>row.cells[i].textContent)',header.evaluate('th=>th.cellIndex'))
                    assert values==sorted(values,reverse=direction=='desc')
            search=root.locator('input[type=search]')
            for query,count in [(term,1),('2026-03-01',1),('large-owner-',50),('Google',36),('%_',0),('',50)]:
                refresh(lambda:search.fill(query),count)
                expect(rows).to_have_count(count)
            assert p.url==url and p.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
            assert not errors,errors
            print('PASS',lang,'login grid search, sorting, append, localized labels and mobile width',flush=True)
        browser.close()
    proc.stdin.close()
    assert proc.wait(timeout=30)==0
