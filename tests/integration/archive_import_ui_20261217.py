"""Authenticated loopback form checks. Real uploads, no production data or providers."""
import json
import os
import subprocess
import sys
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
 session_start(AIVisiory\Security\Security::sessionOptions(false));
 $_SESSION=['platform_2fa'=>true,'platform_admin_id'=>$id,'platform_role'=>'owner','platform_authenticated_at'=>time()];
 $sid=session_id();session_write_close();
 $ticket=$db->prepare("INSERT INTO support_tickets(tenant_id,user_id,subject) VALUES(?,?,?)");
 $event=$db->prepare("INSERT INTO platform_admin_audit(admin_id,event) VALUES(?,?)");
 for($i=1;$i<=103;$i++){
  $ticket->execute([$f->tenant,$f->user,$tag.'-'.$i]);
  $event->execute([$id,$tag.'-'.$i]);
 }
 echo json_encode([$sid,$tag]).PHP_EOL;
 fgets(STDIN);
}finally{
 if(isset($sid)){session_id($sid);session_start();session_destroy();}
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
        sid,tag=json.loads(proc.stdout.readline())
        root=base+'/aivisiory/admin/'
        assert page.goto(root+'audit').status==401
        page.context.add_cookies([dict(name='AIVISIORY_PLATFORM',value=sid,url=base)])
        for lang in ['en','ru','ua']:
            for route in ['support','audit','refunds']:
                url=root+route+'?lang='+lang
                res=page.goto(url)
                assert res.ok,(url,res.status)
                assert page.locator('html').get_attribute('lang')==('uk' if lang=='ua' else lang)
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
