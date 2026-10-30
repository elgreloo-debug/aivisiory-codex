#!/usr/bin/env python3
"""Exercise saved-language settings and short report URLs with cross-user denial."""
import http.cookiejar,json,os,pathlib,re,socket,subprocess,tempfile,time,urllib.error,urllib.parse,urllib.request

ROOT=pathlib.Path(__file__).resolve().parents[2]
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or 'dbname=aivisiory_integration_test' not in os.getenv('AIVISIORY_DSN',''):
 print('SKIP: exact disposable MySQL database required');raise SystemExit(77)
tag=os.urandom(8).hex();password='Customer-settings-'+os.urandom(10).hex();outside='Other-settings-'+os.urandom(10).hex()
env=os.environ.copy();env.setdefault('AIVISIORY_RATE_SECRET','integration-test-'+os.urandom(32).hex());env.update(AIVISIORY_TEST_PASSWORD=password,AIVISIORY_TEST_OUTSIDER_PASSWORD=outside,AIV_TEST_SETTINGS_TAG=tag)
seed=r'''<?php
require 'src/Db.php';require 'src/LocalAnalysis/LocalReportStore.php';
$db=\AIVisiory\Infrastructure\Db::connect();$tag=getenv('AIV_TEST_SETTINGS_TAG');
$db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['settings-report-'.$tag]);$tenant=(int)$db->lastInsertId();
$email='settings-'.$tag.'@example.invalid';$q=$db->prepare('INSERT INTO users(email,password_hash,email_verification_required,email_verified_at) VALUES(?,?,0,UTC_TIMESTAMP())');$q->execute([$email,password_hash(getenv('AIVISIORY_TEST_PASSWORD'),PASSWORD_DEFAULT)]);$user=(int)$db->lastInsertId();
$other='other-settings-'.$tag.'@example.invalid';$q->execute([$other,password_hash(getenv('AIVISIORY_TEST_OUTSIDER_PASSWORD'),PASSWORD_DEFAULT)]);$otherUser=(int)$db->lastInsertId();
$db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner'),(?,?,'customer')")->execute([$tenant,$user,$tenant,$otherUser]);
$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$tenant,'settings-'.$tag.'.example.invalid']);$project=(int)$db->lastInsertId();$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$tenant,$project,$user]);
$url='https://settings-'.$tag.'.example.invalid/page';$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$tenant,$project,$url,hash('sha256',$url,true)]);$urlId=(int)$db->lastInsertId();
$report=\AIVisiory\LocalAnalysis\LocalReportStore::save($db,$tenant,$user,$project,$urlId,'<!doctype html><html><head><title>Test</title></head><body><h1>Test</h1><p>Useful test content for customer report routing.</p></body></html>',bin2hex(random_bytes(16)),'en');
echo json_encode(['tenant'=>$tenant,'user'=>$user,'other_user'=>$otherUser,'project'=>$project,'email'=>$email,'other_email'=>$other,'report_id'=>$report['report_id']],JSON_THROW_ON_ERROR);
'''
p=subprocess.run(['php'],input=seed,cwd=ROOT,env=env,text=True,capture_output=True,timeout=60)
if p.returncode: print(p.stdout,p.stderr);raise SystemExit(p.returncode)
ids=json.loads(p.stdout)
sock=socket.socket();sock.bind(('127.0.0.1',0));port=sock.getsockname()[1];sock.close();base=f'http://127.0.0.1:{port}'
def build():
 jar=http.cookiejar.CookieJar();opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar));strict=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar),NoRedirect());return jar,opener,strict
class NoRedirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,*args,**kwargs):return None
serverlog=tempfile.TemporaryFile(mode='w+');server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(ROOT/'public'),str(ROOT/'scripts/dev_router.php')],cwd=ROOT,env=env,stdout=serverlog,stderr=serverlog)
cases=[]
def check(name,ok,detail=''):
 cases.append({'test':name,'status':'PASS' if ok else 'FAIL'})
 if not ok:raise AssertionError(name+' '+detail)
def request(opener,path,data=None):
 body=urllib.parse.urlencode(data).encode() if data is not None else None
 try:r=opener.open(urllib.request.Request(base+path,data=body),timeout=10)
 except urllib.error.HTTPError as e:r=e
 return r.status,r.read().decode('utf-8','replace'),r.headers
try:
 for _ in range(60):
  try:socket.create_connection(('127.0.0.1',port),.2).close();break
  except OSError:time.sleep(.1)
 jar,client,strict=build();status,body,_=request(client,'/aivisiory/login?lang=en');m=re.search(r'name="csrf" value="([a-f0-9]+)"',body);check('customer login form loads',status==200 and m is not None)
 status,body,_=request(client,'/aivisiory/login',{'csrf':m.group(1),'tenant_id':ids['tenant'],'email':ids['email'],'password':password,'lang':'en'});check('customer login succeeds',status==200 and 'Your projects' in body,f'status={status} body={body[:400]!r}')
 status,settings,_=request(client,'/aivisiory/dashboard/settings?lang=en');m=re.search(r'name="csrf" value="([a-f0-9]+)"',settings);check('localized settings page loads with CSRF',status==200 and m is not None and 'Account settings' in settings)
 bad,_,_=request(client,'/aivisiory/dashboard/settings',{'csrf':'invalid','locale':'ru'});check('invalid settings CSRF is rejected',bad==403)
 saved,body,_=request(client,'/aivisiory/dashboard/settings',{'csrf':m.group(1),'locale':'uk'});check('valid language preference saves',saved==200 and 'Налаштування збережено' in body and '<html lang="uk">' in body)
 status,body,_=request(client,'/aivisiory/dashboard/settings');check('saved language preference persists on next request',status==200 and '<html lang="uk">' in body and 'value="uk" selected' in body)
 status,notifications,_=request(client,'/aivisiory/dashboard/notifications?lang=en');notice=re.search(r'name="notification_id" value="([0-9]+)"',notifications);token=re.search(r'name="csrf" value="([a-f0-9]+)"',notifications);check('in-app report notification appears for its owner',status==200 and notice is not None and 'Analysis report ready' in notifications and 'Unread: <strong>1' in notifications)
 status,_,_=request(strict,'/aivisiory/dashboard/notifications',{'csrf':'invalid','action':'read','notification_id':notice.group(1),'lang':'en'});check('notification read action enforces CSRF',status==403)
 status,notifications,_=request(client,'/aivisiory/dashboard/notifications',{'csrf':token.group(1),'action':'read','notification_id':notice.group(1),'lang':'en'});check('owner can mark notification as read',status==200 and 'Unread: <strong>0' in notifications and 'Read' in notifications)
 token=re.search(r'name="csrf" value="([a-f0-9]+)"',body);status,_,_=request(client,'/aivisiory/logout',{'csrf':token.group(1)});check('customer logout ends the current session',status==200)
 jar,client,strict=build();status,login,_=request(client,'/aivisiory/login?lang=en');token=re.search(r'name="csrf" value="([a-f0-9]+)"',login);status,dashboard,_=request(client,'/aivisiory/login',{'csrf':token.group(1),'tenant_id':ids['tenant'],'email':ids['email'],'password':password,'lang':'en'});check('stored language preference is restored on next login',status==200 and '<html lang="uk">' in dashboard)
 status,support,_=request(client,'/aivisiory/dashboard/support?lang=en');token=re.search(r'name="csrf" value="([a-f0-9]+)"',support);check('localized customer support form loads',status==200 and token is not None and 'Create request' in support)
 status,_,headers=request(strict,'/aivisiory/dashboard/support',{'csrf':token.group(1),'action':'open','lang':'en','subject':'Need help <script>alert(1)</script>','message':'Please help me understand this project report.'});location=headers.get('Location','');query=urllib.parse.parse_qs(urllib.parse.urlsplit(location).query);ticket_id=(query.get('ticket_id') or [''])[0];check('customer request is saved and opened',status==303 and ticket_id.isdigit())
 status,thread,_=request(client,location);check('customer thread renders escaped subject and first message',status==200 and 'Please help me understand this project report.' in thread and '&lt;script&gt;alert(1)&lt;/script&gt;' in thread and '<script>alert(1)</script>' not in thread)
 token=re.search(r'name="csrf" value="([a-f0-9]+)"',thread);status,_,headers=request(strict,'/aivisiory/dashboard/support',{'csrf':token.group(1),'action':'reply','ticket_id':ticket_id,'lang':'en','message':'Here is the requested extra information for support.'});check('customer can reply to own open request',status==303)
 status,thread,_=request(client,location);check('customer reply is persisted in the thread',status==200 and 'requested extra information' in thread)
 status,_,headers=request(strict,f'/aivisiory/dashboard/pages/{ids["report_id"]}?lang=en');location=headers.get('Location','');check('owned report short URL redirects to scoped report',status==303 and f'project_id={ids["project"]}' in location and f'report_id={ids["report_id"]}' in location)
 status,report,_=request(client,location);check('redirected saved report reopens in workspace',status==200 and 'Test' in report and '<h1' in report,f'status={status} body={report[:500]!r}')
 jar2,client2,_=build();status,login,_=request(client2,'/aivisiory/login?lang=en');m2=re.search(r'name="csrf" value="([a-f0-9]+)"',login);status,body,_=request(client2,'/aivisiory/login',{'csrf':m2.group(1),'tenant_id':ids['tenant'],'email':ids['other_email'],'password':outside,'lang':'en'});check('second tenant member logs in',status==200 and 'Your projects' in body)
 status,body,_=request(client2,f'/aivisiory/dashboard/pages/{ids["report_id"]}');check('other user cannot open report short URL',status==404 and 'Report not found' in body)
 status,body,_=request(client2,f'/aivisiory/dashboard/support?lang=en&ticket_id={ticket_id}');check('other user cannot view support conversation',status==404 and 'Request not found' in body)
finally:
 server.terminate();server.wait(timeout=5);serverlog.close()
cleanup=r'''<?php require 'src/Db.php';$db=\AIVisiory\Infrastructure\Db::connect();$tag=getenv('AIV_TEST_SETTINGS_TAG');$q=$db->prepare('SELECT id FROM tenants WHERE name=?');$q->execute(['settings-report-'.$tag]);$t=(int)$q->fetchColumn();if($t){$emails=['settings-'.$tag.'@example.invalid','other-settings-'.$tag.'@example.invalid'];$ph=implode(',',array_fill(0,count($emails),'?'));$u=$db->prepare("SELECT id FROM users WHERE email IN ($ph)");$u->execute($emails);$users=array_map('intval',$u->fetchAll(PDO::FETCH_COLUMN));if($users){$up=implode(',',array_fill(0,count($users),'?'));$db->prepare("DELETE FROM support_ticket_messages WHERE customer_user_id IN ($up)")->execute($users);$db->prepare("DELETE FROM support_tickets WHERE user_id IN ($up)")->execute($users);$db->prepare("DELETE FROM user_preferences WHERE user_id IN ($up)")->execute($users);}$q=$db->prepare('SELECT id FROM projects WHERE tenant_id=?');$q->execute([$t]);$p=(int)$q->fetchColumn();if($p){foreach(['local_page_reports','project_urls','project_memberships'] as $table)$db->prepare("DELETE FROM $table WHERE tenant_id=? AND project_id=?")->execute([$t,$p]);$db->prepare('DELETE FROM projects WHERE id=? AND tenant_id=?')->execute([$p,$t]);}$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$t]);$db->prepare("DELETE FROM users WHERE email IN ($ph)")->execute($emails);$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$t]);}'''
subprocess.run(['php'],input=cleanup,cwd=ROOT,env=env,text=True,capture_output=True,timeout=30,check=True)
out=ROOT/os.getenv('AIVISIORY_AUDIT_DIR','verification/v486');out.mkdir(parents=True,exist_ok=True);(out/'customer_settings_report_http.json').write_text(json.dumps({'scope':'PHP HTTP + isolated MySQL; synthetic accounts; no external integrations','cases':cases},ensure_ascii=False,indent=2)+'\n')
print(json.dumps({'cases':cases},ensure_ascii=False));raise SystemExit(any(x['status']!='PASS' for x in cases))
