#!/usr/bin/env python3
"""Bounded real-HTTP project archive/restore acceptance on a disposable DB."""
from pathlib import Path
import os,subprocess,json,secrets,socket,time,urllib.request,urllib.error,urllib.parse,http.cookiejar,re,tempfile
root=Path(__file__).resolve().parents[2];out=root/'verification/audit-2026-11-03';checks=[];ids=None;server=None
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or 'dbname=aivisiory_integration_test;' not in os.getenv('AIVISIORY_DSN',''):raise SystemExit(77)
env=os.environ.copy();env['ARCHIVE_TEST_PASSWORD']=secrets.token_hex(24)
def php(code):
 p=subprocess.run(['php'],input='<?php require "src/Db.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();'+code,cwd=root,env=env,text=True,capture_output=True)
 if p.returncode:raise RuntimeError('PHP_FIXTURE_FAILED')
 return json.loads(p.stdout or 'null')
class NoRedirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,*args,**kwargs):return None
def client():return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),NoRedirect())
def request(c,path,data=None):
 body=urllib.parse.urlencode(data).encode() if data is not None else None
 try:r=c.open(urllib.request.Request(base+path,data=body),timeout=10)
 except urllib.error.HTTPError as e:r=e
 return r.status,r.read().decode(),r.headers
def check(name,ok):
 checks.append({'name':name,'status':'PASS' if ok else 'FAIL'})
 if not ok:raise AssertionError(name)
def token(body):return re.search(r'name="csrf" value="([a-f0-9]{64})"',body).group(1)
try:
 ids=php(r'''$tag=bin2hex(random_bytes(8));$db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['Archive HTTP '.$tag]);$t=(int)$db->lastInsertId();$users=[];foreach(['owner','member'] as $role){$email=$role.'-'.$tag.'@example.invalid';$db->prepare('INSERT INTO users(email,password_hash) VALUES(?,?)')->execute([$email,password_hash(getenv('ARCHIVE_TEST_PASSWORD'),PASSWORD_DEFAULT)]);$u=(int)$db->lastInsertId();$db->prepare('INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,?)')->execute([$t,$u,$role]);$users[$role]=['id'=>$u,'email'=>$email];}$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,'example.org']);$p=(int)$db->lastInsertId();foreach($users as $user)$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p,$user['id']]);echo json_encode(['tenant'=>$t,'project'=>$p,'users'=>$users]);''')
 with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
 base=f'http://127.0.0.1:{port}/aivisiory';server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(root/'public'),str(root/'scripts/dev_router.php')],cwd=root,env=env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
 for _ in range(50):
  try:socket.create_connection(('127.0.0.1',port),.2).close();break
  except OSError:time.sleep(.1)
 owner,member,guest=client(),client(),client()
 check('guest archive list denied',request(guest,'/project-archives')[0]==401)
 for role,c in [('owner',owner),('member',member)]:
  _,body,_=request(c,'/login');check(role+' login',request(c,'/login',{'csrf':token(body),'email':ids['users'][role]['email'],'password':env['ARCHIVE_TEST_PASSWORD']})[0]==303)
 _,body,headers=request(owner,'/dashboard?lang=ru');csrf=token(body)
 check('CSP and external confirmation',"script-src 'self'" in headers.get('Content-Security-Policy','') and 'data-project-confirm=' in body and 'onsubmit=' not in body)
 check('GET archive cannot mutate',request(owner,'/project-archive')[0]==405)
 check('CSRF archive rejected',request(owner,'/project-archive',{'project_id':ids['project'],'csrf':'bad','lang':'ru'})[0]==403)
 _,mbody,_=request(member,'/dashboard');check('member archive rejected',request(member,'/project-archive',{'project_id':ids['project'],'csrf':token(mbody)})[0]==403)
 check('member list rejected',request(member,'/project-archives')[0]==403)
 status,_,headers=request(owner,'/project-archive',{'project_id':ids['project'],'csrf':csrf,'lang':'ru'});check('owner archives with locale redirect',status==303 and headers.get('Location')=='/aivisiory/dashboard?lang=ru')
 for lang,title in [('en','Archived projects'),('ru','Архив проектов'),('uk','Архів проєктів')]:
  status,body,_=request(owner,'/project-archives?lang='+lang);check('localized archive '+lang,status==200 and title in body and f'<html lang="{lang}">' in body and 'data-project-confirm=' in body)
 status,_,headers=request(owner,'/project-restore',{'project_id':ids['project'],'csrf':csrf,'lang':'uk'});check('owner restores with locale redirect',status==303 and headers.get('Location')=='/aivisiory/dashboard?lang=uk')
 status,body,_=request(owner,'/project-archives?lang=en');check('empty archive after restore',status==200 and 'No archived projects.' in body)
 check('GET restore cannot mutate',request(owner,'/project-restore')[0]==405)
 check('manager lifecycle history visible',request(owner,'/project-history?project_id='+str(ids['project'])+'&lang=ru')[0]==200 and 'Восстановление' in request(owner,'/project-history?project_id='+str(ids['project'])+'&lang=ru')[1])
 check('member history forbidden',request(member,'/project-history?project_id='+str(ids['project']))[0]==403)
 check('guest history denied',request(guest,'/project-history?project_id='+str(ids['project']))[0]==401)
 check('history invalid cursor rejected',request(owner,'/project-history?project_id='+str(ids['project'])+'&before_id=0')[0]==422)
 check('history mutation method denied',request(owner,'/project-history',{})[0]==405)
 print('PASS',len(checks),'archive HTTP checks')
finally:
 if server:server.terminate();server.wait(timeout=10)
 if ids:
  t=ids['tenant'];u=[x['id'] for x in ids['users'].values()]
  php(f"$t={t};$db->prepare('DELETE FROM project_lifecycle_events WHERE tenant_id=?')->execute([$t]);$db->prepare('DELETE FROM project_memberships WHERE tenant_id=?')->execute([$t]);$db->prepare('DELETE FROM projects WHERE tenant_id=?')->execute([$t]);$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$t]);$db->exec('DELETE FROM users WHERE id IN ({','.join(map(str,u))})');$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$t]);echo 'null';")
 out.mkdir(parents=True,exist_ok=True);(out/'archive-http.json').write_text(json.dumps(checks,ensure_ascii=False,indent=2)+'\n')
