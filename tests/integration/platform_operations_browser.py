"""Loopback-only synthetic platform administrators, scoped lists and owner assignment forms."""
import json
import os
import subprocess
from urllib.parse import urlsplit, parse_qs
from playwright.sync_api import expect, sync_playwright

if not __debug__ or os.environ.get('AIVISIORY_ENV')!='test' or os.environ.get('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Disposable integration database required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
root=base+'/aivisiory/admin/'
fixture=r"""
use AIVisiory\Security\Security;
require 'tests/support/LargeDatasetFixture.php';
require_once 'src/Security.php';
$f=new LargeDatasetFixture();
$db=$f->db;$tag=bin2hex(random_bytes(6));$staff=[];$sessions=[];
session_name('AIVISIORY_PLATFORM');
$options=array_replace(Security::sessionOptions(false),['use_cookies'=>0,'cache_limiter'=>'']);
try{
 $add=$db->prepare("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role) VALUES(?,'unused','unused',?)");
 foreach(['owner','operator','auditor'] as $role){
  $add->execute(["$role-$tag@example.invalid",$role]);
  $staff[$role]=(int)$db->lastInsertId();
  session_id('');
  if(!session_start($options))throw new RuntimeException('START_SESSION');
  $sessions[$role]=session_id();
  $_SESSION=['platform_2fa'=>true,'platform_admin_id'=>$staff[$role],'platform_role'=>$role,'platform_authenticated_at'=>time()];
  session_write_close();
 }
 $project=$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)');
 $grant=$db->prepare('INSERT INTO operator_project_access(operator_id,project_id,tenant_id) VALUES(?,?,?)');
 for($i=1;$i<=102;$i++){
  $project->execute([$f->tenant,sprintf('screen-%03d.example',$i)]);
  $pid=(int)$db->lastInsertId();$f->projects[]=$pid;
  $grant->execute([$staff['operator'],$pid,$f->tenant]);
 }
 $target=$f->projects[0];
 $event=$db->prepare("INSERT INTO operator_project_events(actor_id,operator_id,project_id,tenant_id,action) VALUES(?,?,?,?,'GRANT')");
 for($i=1;$i<=23;$i++){
  $add->execute([sprintf("review-%03d-%s@example.invalid",$i,$tag),'operator']);
  $staff['extra'.$i]=$id=(int)$db->lastInsertId();
  $grant->execute([$id,$target,$f->tenant]);
  $event->execute([$staff['owner'],$id,$target,$f->tenant]);
 }
 // A direct pipe write keeps session headers mutable for the three cleanup calls.
 fwrite(STDOUT,json_encode([$sessions,$target],JSON_THROW_ON_ERROR).PHP_EOL);
 fgets(STDIN);
}finally{
 try{
  foreach($sessions as $sid){
   session_id($sid);
   if(!session_start()||session_id()!==$sid||!session_destroy())throw new RuntimeException('PLATFORM_SESSION_CLEANUP');
  }
 }finally{
  if($staff){
   $db->prepare('DELETE FROM operator_project_events WHERE tenant_id=?')->execute([$f->tenant]);
   foreach($staff as $id){
    $db->prepare('DELETE FROM platform_admin_audit WHERE admin_id=?')->execute([$id]);
    $db->prepare('DELETE FROM platform_administrators WHERE id=?')->execute([$id]);
   }
  }
  $f->cleanup();
 }
}
"""
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','-r',fixture],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        sessions,project=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            page=browser.new_page(viewport={'width':390,'height':820})
            page.set_default_timeout(8000)
            page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            errors=[]
            page.on('pageerror',lambda error:errors.append(str(error)))
            def login(role):
                page.context.clear_cookies()
                page.context.add_cookies([dict(name='AIVISIORY_PLATFORM',value=sessions[role],url=base)])
            projects=root+'projects?lang=ru'
            selection=projects+'&access_project='+str(project)
            def grid(key):
                return page.locator('[data-grid="ops_'+key+'_"]')
            def update(target,trigger,count):
                prefix=target.get_attribute('data-grid')
                original=page.evaluate('performance.timeOrigin')
                with page.expect_response(lambda r:prefix+'fragment=1' in r.url) as res:
                    trigger()
                reply=res.value
                assert reply.ok and reply.request.method=='GET',reply.status
                text=reply.text()
                assert '<html' not in text and text.count('data-grid-result=')==1
                assert 'platform-tabs' not in text and 'access_updated' not in text
                expect(target).not_to_have_attribute('aria-busy','true')
                expect(target.locator('tbody tr')).to_have_count(count)
                assert page.evaluate('performance.timeOrigin')==original
                return text,parse_qs(urlsplit(reply.url).query)
            assert page.request.get(projects+'&ops_projects_fragment=1').status==401
            login('operator')
            assert page.request.get(selection+'&ops_assigned_fragment=1').status==403
            assert page.request.get(root+'users?ops_users_fragment=1').status==403
            assert page.request.get(projects+'&ops_users_fragment=1').status==400
            assert page.request.get(projects+'&ops_projects_fragment=1&ops_projects_blocks=2').status==400
            assert page.request.get(projects+'&ops_projects_fragment=1&ops_context=stale').status==409
            assert page.goto(projects+'&q=large.example&order=asc').ok
            assert not page.locator('tbody tr').count()
            assert page.goto(projects).ok
            listing=grid('projects')
            expect(listing.locator('tbody tr')).to_have_count(100)
            assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
            text,query=update(listing,listing.locator('button.grid-more').click,102)
            assert query['ops_projects_page']==['2'] and text.count('<tr>')==3
            assert 'csrf' not in text and '@example' not in text and 'access_project=' not in text
            update(listing,listing.locator('[data-grid-sort=hostname]').click,100)
            assert 'screen-001.example' in listing.locator('tbody tr').first.inner_text()
            search=listing.locator('input[type=search]')
            update(listing,lambda:search.fill('screen-102'),1)
            update(listing,lambda:search.fill('large.example'),0)
            login('auditor')
            assert page.request.get(selection+'&ops_changes_fragment=1').status==403
            assert page.goto(root+'billing?lang=uk').ok
            assert page.locator('[data-grid]').count()==2
            text,_=update(grid('topups'),lambda:grid('topups').locator('input[type=search]').fill('absent_%'),0)
            assert 'ops_wallets' not in text
            login('owner')
            page.set_viewport_size({'width':1280,'height':860})
            assert page.goto(selection).ok
            events=grid('changes')
            assigned=grid('assigned')
            text,_=update(events,events.locator('button.grid-more').click,23)
            assert 'csrf' not in text and 'operator_email' not in text and '@example' not in text
            text,_=update(assigned,assigned.locator('button.grid-more').click,23)
            assert 'csrf' in text and 'value="GRANT"' not in text
            revoke=assigned.locator('form[method=post]').last
            revoke.locator('input[name=confirm]').check()
            before=revoke.evaluate('el=>Object.fromEntries(new FormData(el))')
            assert page.request.post(selection,form={**before,'csrf':'bad'}).status==403
            with page.expect_navigation():
                revoke.locator('button').click()
            expect(assigned.locator('[data-grid-count]')).to_have_text('1–20 / 22')
            assert page.request.post(selection,form=before).status==409
            assert not errors,errors
            print('PASS platform grids, independent sections, scoped fragments, assignment controls and stale requests')
            browser.close()
    finally:
        proc.stdin.close()
        if proc.wait(timeout=30)!=0:
            raise RuntimeError('Platform fixture cleanup failed')
