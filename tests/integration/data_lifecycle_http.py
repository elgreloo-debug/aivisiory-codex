#!/usr/bin/env python3
"""Real local HTTP, including password and platform TOTP authentication; no external APIs."""
from pathlib import Path
import os,subprocess,json,secrets,socket,time,re,urllib.request,urllib.parse,urllib.error,http.cookiejar
root=Path(__file__).resolve().parents[2]
relative=os.getenv('AIVISIORY_LIFECYCLE_HTTP_OUT','verification/offline-lifecycle-2026-11-03')
if not re.fullmatch(r'verification/[A-Za-z0-9_/-]+',relative) or '..' in relative:raise RuntimeError('INVALID_PROOF_OUTPUT')
out=root/relative
for parent in [out,*out.parents]:
 if parent==root:break
 if parent.is_symlink() or (parent/'receipt.json').exists():raise RuntimeError('SEALED_PROOF_OUTPUT')
if (out/'http.json').exists():raise RuntimeError('NEW_PROOF_OUTPUT_REQUIRED')
checks=[];ids=None;server=None
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or 'dbname=aivisiory_integration_test;' not in os.getenv('AIVISIORY_DSN',''):raise SystemExit(77)
env=os.environ.copy();env['PRIVACY_TEST_PASSWORD']=secrets.token_hex(24)
def php(code):
 p=subprocess.run(['php'],input='<?php require "src/Db.php";require "src/Platform/PlatformAuth.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();'+code,cwd=root,env=env,text=True,capture_output=True)
 if p.returncode:raise RuntimeError('PHP_FIXTURE_FAILED')
 return json.loads(p.stdout or 'null')
class NoRedirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,*a,**kw):return None
def client():return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),NoRedirect())
def request(c,path,data=None):
 body=urllib.parse.urlencode(data).encode() if data is not None else None
 try:r=c.open(urllib.request.Request(base+path,data=body),timeout=15)
 except urllib.error.HTTPError as e:r=e
 return r.status,r.read().decode(),r.headers
def hidden(body,name):
 m=re.search(r'name="'+re.escape(name)+r'" value="([^"]*)"',body)
 if not m:raise AssertionError('missing '+name)
 return m.group(1)
def check(name,value):
 checks.append({'name':name,'status':'PASS' if value else 'FAIL'})
 if not value:raise AssertionError(name)
try:
 ids=php(r'''$tag=bin2hex(random_bytes(8));$db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['Privacy HTTP '.$tag]);$t=(int)$db->lastInsertId();$users=[];foreach(['owner','member'] as $role){$email=$role.'-'.$tag.'@example.invalid';$db->prepare('INSERT INTO users(email,password_hash) VALUES(?,?)')->execute([$email,password_hash(getenv('PRIVACY_TEST_PASSWORD'),PASSWORD_DEFAULT)]);$u=(int)$db->lastInsertId();$db->prepare('INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,?)')->execute([$t,$u,$role]);$users[$role]=['id'=>$u,'email'=>$email];}$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,'example.org']);$p=(int)$db->lastInsertId();foreach($users as $user)$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p,$user['id']]);$admins=[];foreach(['operator','auditor'] as $role){$email=$role.'-'.$tag.'@example.invalid';$db->prepare('INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role) VALUES(?,?,?,?)')->execute([$email,password_hash(getenv('PRIVACY_TEST_PASSWORD'),PASSWORD_DEFAULT),\AIVisiory\Platform\PlatformAuth::encryptSecret('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'),'operator'===$role?'operator':'auditor']);$admins[$role]=['id'=>(int)$db->lastInsertId(),'email'=>$email];}echo json_encode(['tenant'=>$t,'project'=>$p,'users'=>$users,'admins'=>$admins]);''')
 with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
 base=f'http://127.0.0.1:{port}/aivisiory';server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(root/'public'),str(root/'scripts/dev_router.php')],cwd=root,env=env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
 for _ in range(50):
  try:socket.create_connection(('127.0.0.1',port),.2).close();break
  except OSError:time.sleep(.1)
 owner,member,operator,auditor,guest=client(),client(),client(),client(),client();pid=ids['project'];tid=ids['tenant'];uid=ids['users']['owner']['id']
 check('guest preview denied',request(guest,f'/project-delete?project_id={pid}')[0]==401)
 for role,c in [('owner',owner),('member',member)]:
  _,body,_=request(c,'/login');check(role+' authenticates',request(c,'/login',{'csrf':hidden(body,'csrf'),'email':ids['users'][role]['email'],'password':env['PRIVACY_TEST_PASSWORD']})[0]==303)
 check('member cannot preview project purge',request(member,f'/project-delete?project_id={pid}')[0]==403)
 status,body,_=request(owner,f'/project-delete?project_id={pid}&lang=en');check('active project has no removal form',status==200 and 'Archive this project first.' in body and 'name="request_key"' not in body)
 _,body,_=request(owner,'/dashboard');csrf=hidden(body,'csrf');check('owner archives',request(owner,'/project-archive',{'project_id':pid,'csrf':csrf})[0]==303)
 for lang,title in [('en','Permanently delete project'),('ru','Удалить проект'),('uk','Видалити проєкт')]:
  status,body,headers=request(owner,f'/project-delete?project_id={pid}&lang={lang}');check('localized deletion preview '+lang,status==200 and title in body and f'<html lang="{lang}">' in body and 'no-store' in headers.get('Cache-Control',''))
 def project_form():
  status,body,_=request(owner,f'/project-delete?project_id={pid}&lang=en');assert status==200
  return {'csrf':hidden(body,'csrf'),'project_id':pid,'confirmation':'example.org','confirm':'yes','plan_sha256':hidden(body,'plan_sha256'),'request_key':hidden(body,'request_key'),'lang':'en'}
 form=project_form();check('purge CSRF required',request(owner,'/project-delete',{**form,'csrf':'bad'})[0]==403);check('typed hostname required',request(owner,'/project-delete',{**form,'confirmation':'wrong'})[0]==422);check('checkbox required',request(owner,'/project-delete',{**form,'confirm':'no'})[0]==422)
 for role,c in [('operator',operator),('auditor',auditor)]:
  _,body,_=request(c,'/admin/login');totp=php("echo json_encode(\\AIVisiory\\Platform\\PlatformAuth::totp('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP',intdiv(time(),30)));");check(role+' TOTP authenticates',request(c,'/admin/login',{'csrf':hidden(body,'csrf'),'email':ids['admins'][role]['email'],'password':env['PRIVACY_TEST_PASSWORD'],'totp':totp,'lang':'en'})[0]==303)
 _,body,_=request(operator,f'/admin/data-holds?scope=PROJECT&subject_id={pid}&lang=en');oc=hidden(body,'csrf');check('operator sets hold',request(operator,'/admin/data-holds',{'scope':'PROJECT','subject_id':pid,'reason':'DISPUTE','action':'set','confirm':'yes','csrf':oc})[0]==303)
 status,body,_=request(owner,f'/project-delete?project_id={pid}&lang=en');check('held project no destructive form',status==200 and 'A retention hold prevents erasure.' in body and 'name="request_key"' not in body);check('stale unheld plan cannot purge',request(owner,'/project-delete',form)[0]==409)
 _,body,_=request(auditor,'/admin');ac=hidden(body,'csrf')
 # A valid auditor CSRF token still cannot authorize a write.
 check('auditor cannot mutate holds',request(auditor,'/admin/data-holds',{'scope':'PROJECT','subject_id':pid,'reason':'DISPUTE','action':'set','confirm':'yes','csrf':ac})[0]==403)
 hold=php(f"echo json_encode((int)$db->query(\"SELECT id FROM data_legal_holds WHERE scope='PROJECT' AND subject_id={pid} AND released_at IS NULL\")->fetchColumn());");check('operator releases hold',request(operator,'/admin/data-holds',{'scope':'PROJECT','subject_id':pid,'hold_id':hold,'action':'release','confirm':'yes','csrf':oc})[0]==303)
 form=project_form();status,body,_=request(owner,'/project-delete',form);check('confirmed project purge',status==200 and 'Removal completed' in body);check('purge repeat idempotent',request(owner,'/project-delete',form)[0]==200)
 php(f"$db->prepare(\"UPDATE tenant_memberships SET role='owner' WHERE tenant_id=? AND user_id=?\")->execute([{tid},{ids['users']['member']['id']}]);echo 'null';")
 for lang,title in [('en','Close and erase account access'),('ru','Закрыть аккаунт'),('uk','Закрити акаунт')]:
  status,body,_=request(owner,'/account-delete?lang='+lang);check('localized account preview '+lang,status==200 and title in body and 'autocomplete="current-password"' in body)
 _,body,_=request(owner,'/account-delete?lang=en');account={'csrf':hidden(body,'csrf'),'confirmation':ids['users']['owner']['email'],'password':env['PRIVACY_TEST_PASSWORD'],'confirm':'yes','plan_sha256':hidden(body,'plan_sha256'),'request_key':hidden(body,'request_key'),'lang':'en'}
 check('account CSRF required',request(owner,'/account-delete',{**account,'csrf':'bad'})[0]==403);check('account password required',request(owner,'/account-delete',{**account,'password':'wrong'})[0]==403)
 status,body,_=request(owner,'/account-delete',account);check('account closure completes with disclosure',status==200 and 'Shared workspace content' in body and 'Removal completed' in body);check('closed session cannot reenter dashboard',request(owner,'/dashboard')[0]==303)
 check('closed identifier anonymized',php(f"echo json_encode((int)$db->query('SELECT deleted_at IS NOT NULL AND password_hash IS NULL FROM users WHERE id={uid}')->fetchColumn());")==1)
 check('member still accesses dashboard',request(member,'/dashboard')[0]==200)
 print('PASS',len(checks),'lifecycle HTTP checks')
finally:
 if server:server.terminate();server.wait(timeout=10)
 if ids:
  t=ids['tenant'];p=ids['project'];userids=','.join(str(x['id']) for x in ids['users'].values());adminids=','.join(str(x['id']) for x in ids['admins'].values())
  php(f"$db->exec('DELETE FROM data_deletion_events WHERE tenant_id={t} OR (scope=\"ACCOUNT\" AND subject_id IN ({userids}))');$db->exec('DELETE FROM data_legal_holds WHERE tenant_id={t} OR (scope=\"ACCOUNT\" AND subject_id IN ({userids}))');$db->exec('DELETE FROM project_lifecycle_events WHERE tenant_id={t}');$db->exec('DELETE FROM project_memberships WHERE tenant_id={t}');$db->exec('DELETE FROM projects WHERE tenant_id={t}');$db->exec('DELETE FROM tenant_memberships WHERE tenant_id={t}');$db->exec('DELETE FROM users WHERE id IN ({userids})');$db->exec('DELETE FROM tenants WHERE id={t}');$db->exec('DELETE FROM platform_admin_audit WHERE admin_id IN ({adminids})');$db->exec('DELETE FROM platform_administrators WHERE id IN ({adminids})');echo 'null';")
 out.mkdir(exist_ok=True,parents=True);(out/'http.json').write_text(json.dumps(checks,ensure_ascii=False,indent=2)+'\n')
