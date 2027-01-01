"""Authenticated loopback form checks. Real uploads, no production data or providers."""
import json
import os
import subprocess
import sys
from urllib.parse import parse_qs, urlsplit
from playwright.sync_api import sync_playwright, expect
from local_browser_fixture import fixture

if not __debug__ or os.environ.get('AIVISIORY_ENV') != 'test' or os.environ.get('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('Isolated test required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
admin=r"""
require_once 'tests/support/LargeDatasetFixture.php';
require_once 'src/Security.php';
$f=new LargeDatasetFixture();
$db=$f->db;
try{
 $tag='archive'.bin2hex(random_bytes(6));
 $db->prepare("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role) VALUES(?,'unused','unused','owner')")->execute([$tag.'@example.invalid']);
 $id=(int)$db->lastInsertId();
 session_name('AIVISIORY_PLATFORM');
 $options=array_replace(AIVisiory\Security\Security::sessionOptions(false),['use_cookies'=>0,'cache_limiter'=>'']);
 if(!session_start($options))throw new RuntimeException('START_SESSION');
 $_SESSION=['platform_2fa'=>true,'platform_admin_id'=>$id,'platform_role'=>'owner','platform_authenticated_at'=>time()];
 $sid=session_id();session_write_close();
 $ticket=$db->prepare("INSERT INTO support_tickets(tenant_id,user_id,subject) VALUES(?,?,?)");
 $event=$db->prepare("INSERT INTO platform_admin_audit(admin_id,event) VALUES(?,?)");
 for($i=1;$i<=103;$i++){
  $ticket->execute([$f->tenant,$f->user,$tag.'-'.$i]);
  $event->execute([$id,$tag.'-'.$i]);
 }
 // Disposable read-model rows only. No operator action or provider dispatch.
 $db->prepare('UPDATE users SET email=? WHERE id=?')->execute([$tag.'-billing@example.invalid',$f->other]);
 $db->prepare("INSERT INTO wallet_accounts(user_id,currency) VALUES(?,'USD')")->execute([$f->other]);
 $wallet=(int)$db->lastInsertId();
 $op=$db->prepare("INSERT INTO billable_operations(wallet_id,service_id,idempotency_key,quote_snapshot_json,quote_cents,charged_cents,state) VALUES(?,'DEMO_READ_FIXTURE',?,'{}',200,?,'CHARGED')");
 $audit=$db->prepare("INSERT INTO operator_wallet_actions(admin_id,operation_id,request_key,action,amount_cents,reason,result_json) VALUES(?,?,?,'DEMO_READ_FIXTURE',?,?,'{}')");
 for($i=1;$i<=23;$i++){
  $op->execute([$wallet,$tag.'-'.$i,100+$i]);
  $selected??=(int)$db->lastInsertId();
  $audit->execute([$id,$selected,hash('sha256',$tag.'-'.$i),$i,'Audit entry #'.$i]);
 }
 echo json_encode([$sid,$tag,$selected]).PHP_EOL;
 fgets(STDIN);
}finally{
 if(isset($sid)){
  session_id($sid);
  if(!session_start()||session_id()!==$sid||!session_destroy())throw new RuntimeException('SESSION_CLEANUP');
 }
 if(isset($wallet)){
  $db->prepare('DELETE FROM operator_wallet_actions WHERE admin_id=?')->execute([$id]);
  $db->prepare('DELETE FROM billable_operations WHERE wallet_id=?')->execute([$wallet]);
  $db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$wallet]);
 }
 $db->prepare('DELETE FROM support_tickets WHERE tenant_id=?')->execute([$f->tenant]);
 if(isset($id)){
  $db->prepare('DELETE FROM platform_admin_audit WHERE admin_id=?')->execute([$id]);
  $db->prepare('DELETE FROM platform_administrators WHERE id=?')->execute([$id]);
 }
 $f->cleanup();
}
"""
def run_fixture(script):
    return subprocess.Popen([os.environ['PHP_BIN'],'-r',script],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True)

def csv_sample():
    header=b'date,query,url,clicks,impressions,position\n'
    remaining=2**24-len(header)
    rows=[]
    for i in range(10000):
        prefix=f'2026-10-20,probe,https://large.example/{i}/'.encode()
        suffix=b',1,2,3\n'
        size=remaining//10000+int(i<remaining%10000)
        rows.append(prefix+b'a'*(size-len(prefix)-len(suffix))+suffix)
    return header+b''.join(rows)

with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
    page=browser.new_page()
    page.set_default_timeout(7500)
    page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
    errors=[]
    page.on('pageerror',lambda e:errors.append(str(e)))
    page.on('response',lambda r:errors.append((r.url,r.status)) if r.status>=400 and r.status!=401 else None)
    with run_fixture(admin) as proc:
        sid,tag,selected=json.loads(proc.stdout.readline())
        root=base+'/aivisiory/admin/'
        assert page.goto(root+'audit').status==401
        for route in ('support','refunds'):
            assert page.request.get(root+route+'?operator_fragment='+route).status==401
        page.context.add_cookies([dict(name='AIVISIORY_PLATFORM',value=sid,url=base)])
        assert page.request.get(root+'refunds?operator_fragment=audit').status==400
        for route in ('support','refunds'):
            endpoint=root+route+'?operator_fragment='+route
            assert page.request.post(endpoint).status==405
            assert page.request.get(endpoint+'&sort[]=x').status in (400,422)
            response=page.request.get(endpoint)
            assert response.status==200 and 'no-store' in response.headers['cache-control']
            assert '<form' not in response.text() and 'name="csrf"' not in response.text()
        for lang in ['en','ru','ua']:
            for route in ['support','audit','refunds']:
                url=root+route+'?lang='+lang
                res=page.goto(url)
                assert res.ok,(url,res.status)
                assert page.locator('html').get_attribute('lang')==('uk' if lang=='ua' else lang)
                if route=='audit':
                    # Platform audit uses a separate namespaced grid. Keep checking
                    # the older GET links and also exercise the current AJAX controls.
                    audit=page.locator('[data-grid="ops_audit_events_"]')
                    search=audit.locator('input[name=ops_audit_events_q]')
                    def audit_update(trigger, count):
                        before=page.evaluate('performance.timeOrigin')
                        with page.expect_response(lambda r:'ops_audit_events_fragment=1' in r.url) as response:
                            trigger()
                        reply=response.value
                        assert reply.ok and reply.request.method=='GET'
                        expect(audit).not_to_have_attribute('aria-busy','true')
                        expect(audit.locator('tbody tr')).to_have_count(count)
                        assert page.evaluate('performance.timeOrigin')==before
                        query=parse_qs(urlsplit(reply.url).query)
                        assert query['ops_audit_events_q']==[tag]
                        return query,reply.text()
                    audit_update(lambda:search.fill(tag),100)
                    sort=audit.locator('[data-grid-sort=occurred_at]')
                    query,_=audit_update(sort.click,100)
                    assert query['ops_audit_events_dir']==['asc']
                    expect(audit.locator('th[aria-sort=ascending]')).to_have_count(1)
                    query,fragment=audit_update(audit.locator('button[data-grid-more]').click,103)
                    assert query['ops_audit_events_page']==['2'] and fragment.partition('<tbody>')[2].partition('</tbody>')[0].count('<tr>')==3
                    expect(audit.locator('tbody tr').last).to_contain_text(tag+'-103')
                    expect(search).to_have_value(tag)
                    assert page.goto(url+'&q='+tag+'&order=asc&page=2').ok
                    expect(audit.locator('tbody tr')).to_have_count(3)
                    expect(audit.locator('tbody')).to_contain_text(tag+'-103')
                    expect(search).to_have_value(tag)
                    audit_update(audit.locator('a[rel=prev]').click,100)
                    expect(audit.locator('tbody tr').first).to_contain_text(tag+'-1')
                    print(lang,route,'PASS',flush=True)
                    continue
                page.fill('input[name=q]',tag)
                page.locator('select[name=order]').first.select_option('asc')
                page.press('input[name=q]','Enter')
                page.wait_for_url('**/*order=asc*')
                if route=='refunds':
                    assert page.locator('.refund-pagination').count()==1
                    assert page.locator('select[name=order]').first.input_value()=='asc'
                else:
                    assert page.locator('tbody tr').count()==100
                    page.click('a[rel=next]')
                    page.wait_for_url('**/*page=2*')
                    assert page.locator('tbody tr').count()==3
                    assert tag+'-103' in page.locator('tbody').inner_text()
                    assert page.locator('input[name=q]').input_value()==tag
                    assert page.locator('a[rel=prev]').count()==1
                if route=='support':
                    page.select_option('select[name=order]','stable')
                    page.press('input[name=q]','Enter')
                    page.wait_for_url('**/*order=stable*')
                    assert page.locator('tbody tr').count()==100
                    page.click('a[rel=next]')
                    page.wait_for_url('**/*page=2*')
                    assert page.locator('tbody tr').count()==3
                    assert tag+'-3' in page.locator('tbody').inner_text()
                    page.locator('tbody th a').first.click()
                    page.wait_for_url('**/*ticket_id=*')
                    for locale in ['ru','uk','en']:
                        page.locator('.locale-switch a[lang='+locale+']').click()
                        expect(page.locator('html')).to_have_attribute('lang',locale)
                        assert page.locator('select[name=order]').first.input_value()=='stable'
                        assert page.locator('input[name=q]').input_value()==tag
                        assert page.locator('tbody tr').count()==3
                        assert 'ticket_id=' in page.url and 'page=2' in page.url
                    page.click('a[rel=prev]')
                    page.wait_for_url('**/*page=1*')
                    assert page.locator('tbody tr').count()==100
                    # Keep the selected ticket and unsubmitted reply while browsing the queue.
                    draft=page.locator('textarea[name=message]')
                    draft.fill('Unsubmitted support response')
                    queue=page.locator('[data-operator-list=support]')
                    queue.locator('[data-grid-more] span').click()
                    expect(queue.locator('tbody tr')).to_have_count(103)
                    assert queue.locator('tbody tr').evaluate_all('rows=>new Set(rows.map(r=>r.dataset.rowId)).size')==103
                    queue.locator('[data-grid-sort=subject]').click()
                    expect(queue.locator('th[aria-sort=ascending]')).to_have_count(1)
                    queue.locator('input[type=search]').fill(tag+'-102')
                    expect(queue.locator('tbody tr')).to_have_count(1)
                    assert tag+'-102' in queue.locator('tbody').inner_text()
                    expect(draft).to_have_value('Unsubmitted support response')
                if route=='refunds':
                    page.goto(url+'&operation_id='+str(selected)+'&q='+tag)
                    operations=page.locator('[data-operator-list=refunds]')
                    audit=page.locator('[data-operator-list=audit]')
                    post=page.locator('#operator-refund-form')
                    key=post.locator('[name=request_key]').input_value()
                    post.locator('[name=reason]').fill('Pending operator draft')
                    post.locator('[name=amount]').fill('0.25')
                    operations.locator('[data-grid-more]').click()
                    expect(operations.locator('tbody tr')).to_have_count(23)
                    operations.locator('[data-grid-sort=charged]').click()
                    expect(operations.locator('th[aria-sort=ascending]')).to_have_count(1)
                    assert '1.01 USD' in operations.locator('tbody tr').first.inner_text()
                    audit.locator('[data-grid-more]').click()
                    expect(audit.locator('tbody tr')).to_have_count(23)
                    audit.locator('[data-grid-sort=amount]').click()
                    expect(audit.locator('th[aria-sort=ascending]')).to_have_count(1)
                    assert '0.01 USD' in audit.locator('tbody tr').first.inner_text()
                    audit.locator('input[type=search]').fill('entry #19')
                    operations.locator('input[type=search]').fill('#'+str(selected))
                    expect(audit.locator('tbody tr')).to_have_count(1)
                    expect(operations.locator('tbody tr')).to_have_count(1)
                    assert 'entry #19' in audit.locator('tbody').inner_text()
                    expect(post.locator('[name=reason]')).to_have_value('Pending operator draft')
                    expect(post.locator('[name=amount]')).to_have_value('0.25')
                    expect(post.locator('[name=request_key]')).to_have_value(key)
                    assert 'audit_sort=amount' in page.url and 'sort=charged' in page.url
                print(lang,route,'PASS',flush=True)
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
    assert not errors,errors
    if sys.argv[1:]==['--archives-only']:
        browser.close()
        sys.exit(0)
    with run_fixture(fixture) as proc:
        sid,_,project=json.loads(proc.stdout.readline())
        page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
        data=csv_sample()
        assert len(data)==2**24
        for route,prefix,button in [('batch-imports','import','import-new'),('large-datasets','upload','upload-begin')]:
            res=page.goto(f'{base}/aivisiory/{route}?project_id={project}&lang=ua')
            assert res.ok,(route,res.status)
            page.select_option('#'+prefix+'-service','gsc')
            page.fill('#'+prefix+'-start','2026-10-01')
            page.fill('#'+prefix+'-end','2026-10-31')
            page.set_input_files('#'+prefix+'-file',dict(name='sample.csv',mimeType='text/csv',buffer=data))
            with page.expect_response(lambda r:r.request.method=='POST' and '/api/'+route in r.url,timeout=90000) as result:
                page.click('#'+button)
            reply=result.value
            assert reply.ok and reply.json()['result']['state']=='COMPLETED',reply.status
            if prefix=='upload':
                expect(page.locator('#upload-progress')).to_have_attribute('value','100')
                expect(page.locator('#upload-controls')).to_be_enabled()
                assert not page.locator('#upload-error').inner_text()
            else:
                expect(page.locator('#import-progress')).to_contain_text('10000')
            print(route,'file input PASS',flush=True)
        proc.stdin.close()
        assert proc.wait(timeout=20)==0
    assert not errors,errors
    browser.close()
