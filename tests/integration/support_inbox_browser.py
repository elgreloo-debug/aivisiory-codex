"""Two independent, private support tables. Requires the live-grid loopback fixture."""
import json
import os
import subprocess
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from local_browser_fixture import fixture
from pathlib import Path

if not __debug__ or os.getenv('AIVISIORY_ENV')!='test' or os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Disposable test environment required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
url=base+'/aivisiory/dashboard/support'
setup=r"""
 $tickets=$f->db->prepare('INSERT INTO support_tickets(tenant_id,user_id,subject,status,created_at,updated_at)
   VALUES(?,?,?,?,?,?)');
 $messages=$f->db->prepare('INSERT INTO support_ticket_messages(ticket_id,tenant_id,customer_user_id,author_type,body,created_at)
   VALUES(?,?,?,?,?,?)');
 for($i=0;$i<53;$i++){
  $date=sprintf('2026-02-01 12:00:%02d',$i);
  $tickets->execute([$f->tenant,$f->user,$i===0?'Subject <test>%_':sprintf('Request %02d',$i),
   $i===0?'waiting_customer':($i===1?'closed':'open'),$date,$date]);
  $id=(int)$f->db->lastInsertId();
  if(!$i)$selected=$id;
  if($i===1)$closed=$id;
  $messages->execute([$selected,$f->tenant,$f->user,$i===0?'platform':'customer',
   $i===0?'Reply <test>%_':sprintf('Body %02d',$i).($i===52?str_repeat('я',1500):''),$date]);
 }
 $tickets->execute([$f->tenant,$f->other,'Invisible peer','open',$date,$date]);
 $foreign=(int)$f->db->lastInsertId();
 $messages->execute([$foreign,$f->tenant,$f->other,'customer','Invisible peer secret',$date]);
"""
cleanup=r"""
 foreach(['support_ticket_messages','support_tickets'] as $table)
  $f->db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$f->tenant]);
"""
script=fixture.replace('// CLI_FIXTURE_SETUP',setup).replace('$f->cleanup();',cleanup+'$f->cleanup();')
script=script.replace('[$sid,$csrf,$f->projects[0]]','[$sid,$csrf,$selected,$closed,$foreign]')
with subprocess.Popen([os.environ['PHP_BIN'],'-r',script],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    sid,csrf,selected,closed,foreign=json.loads(proc.stdout.readline())
    with sync_playwright() as pw:
        browser=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
        p=browser.new_page()
        p.set_default_timeout(7000)
        p.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
        p.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
        errors=[]
        p.on('pageerror',lambda e:errors.append(e.name))
        for lang,width,status,author in [('en',1366,'Waiting for you','AIVisiory Support'),
                                         ('ru',390,'Ожидает вас','Поддержка AIVisiory'),
                                         ('ua',320,'Очікує на вас','Підтримка AIVisiory')]:
            p.set_viewport_size(dict(width=width,height=844))
            start=f'{url}?lang={lang}&ticket_id={selected}'
            response=p.goto(start)
            assert response.status==200 and 'no-store' in response.headers['cache-control']
            assert response.headers['referrer-policy']=='no-referrer' and 'Invisible peer' not in response.text()
            reply=p.locator('#support-thread form[method=post] textarea')
            draft=p.locator('#support-open form[method=post] input[name=subject]')
            output=os.getenv('AIV_GRID_SCREENSHOTS')
            if output:
                folder=Path(output)
                folder.mkdir(mode=0o700,parents=True,exist_ok=True)
                p.locator('[data-grid="tickets_"]').evaluate("e=>window.scrollTo({top:e.getBoundingClientRect().top+scrollY-130,behavior:'instant'})")
                p.screenshot(path=str(folder / f'{lang}-support.png'),animations='disabled')
            reply.fill('Unsent reply text')
            draft.fill('Unsent subject')
            for prefix,columns,term in [('tickets',('id','subject','status','created','updated'),status),
                                        ('thread',('author','message','created'),author)]:
                root=p.locator('[data-grid="'+prefix+'_"]')
                expect(root).to_have_attribute('data-ready','1')
                rows=root.locator('tbody tr')
                expect(rows).to_have_count(20)

                def refresh(trigger,n):
                    with p.expect_response(lambda r:prefix+'_fragment=1' in r.url) as observed:
                        trigger()
                    res=observed.value
                    assert res.status==200 and 'no-store' in res.headers['cache-control']
                    html=res.text()
                    assert html.startswith('<div data-grid-result="'+prefix+'_"')
                    assert html.count('data-row-id=')==n and 'Invisible peer' not in html
                    assert '<script' not in html and '<test>' not in html and csrf not in html
                    expect(root).not_to_have_attribute('aria-busy','true')
                    return parse_qs(urlsplit(res.url).query)

                more=root.locator('button[data-grid-more]')
                for number,size in [(2,20),(3,13)]:
                    assert refresh(more.click,size)[prefix+'_page']==[str(number)]
                    expect(rows).to_have_count(20*(number-1)+size)
                assert len(set(rows.evaluate_all('a=>a.map(row=>row.dataset.rowId)')))==53
                expect(more).to_have_count(0)
                expect(root.locator('[data-grid-count]')).to_have_text('1–53 / 53')
                for column in columns:
                    sort=root.locator('[data-grid-sort="'+column+'"]')
                    for direction in ('asc','desc'):
                        params=refresh(sort.click,20)
                        assert params[prefix+'_sort']==[column] and params[prefix+'_dir']==[direction]
                        header=sort.locator('..')
                        expect(header).to_have_attribute('aria-sort','ascending' if direction=='asc' else 'descending')
                        if column in ('created','updated','id'):
                            values=rows.evaluate_all('(r,i)=>r.map(row=>row.cells[i].textContent)',header.evaluate('th=>th.cellIndex'))
                            if column=='id':
                                values=[int(v.lstrip('#')) for v in values]
                            assert values==sorted(values,reverse=direction=='desc')
                search=root.locator('input[type=search]')
                for query,count in [(term,1),('Invisible peer',0),('12:00:00',1),('%_',1),('',20)]:
                    refresh(lambda:search.fill(query),count)
                    expect(rows).to_have_count(count)
                    if query=='%_':
                        expect(rows.first).to_contain_text('<test>%_')
                        if prefix=='tickets':
                            href=rows.first.locator('a').get_attribute('href')
                            assert parse_qs(urlsplit(href).query)['ticket_id']==[str(selected)]
                            assert 'thread_q' not in href and href.endswith('#support-thread')
                expect(reply).to_have_value('Unsent reply text')
                expect(draft).to_have_value('Unsent subject')
                assert p.url==start and p.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                assert not errors,errors
            print('PASS',lang,'support live tickets and messages, sort, append, search and drafts',flush=True)

        request=p.context.request
        for suffix,code in [(f'ticket_id={foreign}',404),(f'ticket_id={foreign}&thread_fragment=1',404),
                            ('tickets_fragment=1&thread_fragment=1',422),('thread_fragment=1',422),
                            ('tickets_q[]=test',422),('tickets_sort=bad',422),('tickets_blocks=2',422),
                            (f'ticket_id={selected}&thread_fragment=1&thread_dir=x',422)]:
            res=request.get(url+'?'+suffix)
            assert res.status==code and 'Invisible peer' not in res.text() and 'Body 52' not in res.text()
        assert 'value="reply"' not in request.get(f'{url}?ticket_id={closed}').text()
        data=dict(action='reply',csrf=csrf,ticket_id=str(selected),message='Additional private message',lang='en')
        for change,code in [({'csrf':'bad'},403),({'ticket_id':str(foreign)},404),({'ticket_id':str(closed)},409),({},303)]:
            res=request.post(url,form=data|change,max_redirects=0)
            assert res.status==code
        assert data['message'] in request.get(f'{url}?ticket_id={selected}').text()
        create=request.post(url,form=data|dict(action='open',subject='New ticket'),max_redirects=0)
        assert create.status==303 and parse_qs(urlsplit(create.headers['location']).query)['ticket_id']!=[str(selected)]
        p.context.clear_cookies()
        assert request.get(f'{url}?ticket_id={selected}&thread_fragment=1').status==401
        browser.close()
    proc.stdin.close()
    assert proc.wait(timeout=30)==0
print('PASS independent support scopes, fragments, ownership, closed tickets, POST and CSRF')
