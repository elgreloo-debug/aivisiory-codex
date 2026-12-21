#!/usr/bin/env python3
"""Exercise isolated platform-owner login, 2FA, session and readiness page over HTTP."""
import http.cookiejar, json, os, pathlib, re, socket, subprocess, tempfile, time, urllib.error, urllib.parse, urllib.request

ROOT=pathlib.Path(__file__).resolve().parents[2]
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or 'dbname=aivisiory_integration_test' not in os.getenv('AIVISIORY_DSN',''):
    print('SKIP: exact disposable MySQL database required');raise SystemExit(77)
secret='GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'
password='Platform-owner-'+os.urandom(10).hex()
tag=os.urandom(8).hex(); email='platform-owner-'+tag+'@example.invalid';customer_email='support-customer-'+tag+'@example.invalid';customer_password='support-test-password'
env=os.environ.copy();env.update(AIVISIORY_ENV='test',AIVISIORY_RATE_SECRET=os.urandom(32).hex(),AIVISIORY_PLATFORM_ENCRYPTION_KEY='ab'*32,AIVISIORY_TEST_PLATFORM_PASSWORD=password,AIV_TEST_PLATFORM_EMAIL=email,AIV_TEST_PLATFORM_SECRET=secret,AIV_TEST_SUPPORT_EMAIL=customer_email,AIV_TEST_SUPPORT_PASSWORD=customer_password)
seed=r'''<?php
require 'src/Db.php';require 'src/Platform/PlatformAuth.php';
$db=\AIVisiory\Infrastructure\Db::connect();
$q=$db->prepare("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role) VALUES(?,?,?,'owner')");
$q->execute([getenv('AIV_TEST_PLATFORM_EMAIL'),password_hash(getenv('AIVISIORY_TEST_PLATFORM_PASSWORD'),PASSWORD_DEFAULT),\AIVisiory\Platform\PlatformAuth::encryptSecret(getenv('AIV_TEST_PLATFORM_SECRET'))]);
$db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['admin-support-'.bin2hex(random_bytes(6))]);$tenant=(int)$db->lastInsertId();
$db->prepare('INSERT INTO users(email,password_hash) VALUES(?,?)')->execute([getenv('AIV_TEST_SUPPORT_EMAIL'),password_hash(getenv('AIV_TEST_SUPPORT_PASSWORD'),PASSWORD_DEFAULT)]);$user=(int)$db->lastInsertId();$db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$tenant,$user]);
$db->prepare("INSERT INTO support_tickets(tenant_id,user_id,subject,status) VALUES(?,?,?,'open')")->execute([$tenant,$user,'Synthetic support request']);$ticket=(int)$db->lastInsertId();$db->prepare("INSERT INTO support_ticket_messages(ticket_id,tenant_id,customer_user_id,author_type,body) VALUES(?,?,?,'customer',?)")->execute([$ticket,$tenant,$user,'Please help with this synthetic customer support request.']);
echo json_encode(['tenant_id'=>$tenant,'user_id'=>$user,'ticket_id'=>$ticket],JSON_THROW_ON_ERROR);
'''
p=subprocess.run(['php'],input=seed,cwd=ROOT,env=env,text=True,capture_output=True,timeout=30)
if p.returncode: print(p.stdout,p.stderr);raise SystemExit(p.returncode)
ids=json.loads(p.stdout)
env['AIV_TEST_SUPPORT_TICKET']=str(ids['ticket_id']);env['AIV_TEST_SUPPORT_TENANT']=str(ids['tenant_id']);
sock=socket.socket();sock.bind(('127.0.0.1',0));port=sock.getsockname()[1];sock.close();base=f'http://127.0.0.1:{port}'
jar=http.cookiejar.CookieJar();client=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs): return None
strict=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar),NoRedirect())
serverlog=tempfile.TemporaryFile(mode='w+')
server=subprocess.Popen(['php','-d','output_buffering=4096','-d','display_errors=0','-S',f'127.0.0.1:{port}','-t',str(ROOT/'public'),str(ROOT/'scripts/dev_router.php')],cwd=ROOT,env=env,stdout=serverlog,stderr=serverlog)
cases=[]
def check(name,ok):
    cases.append({'test':name,'status':'PASS' if ok else 'FAIL'})
    if not ok: raise AssertionError(name)
def request(path,data=None,strict_redirect=False):
    body=urllib.parse.urlencode(data).encode() if data is not None else None
    opener=strict if strict_redirect else client
    try:r=opener.open(urllib.request.Request(base+path,data=body),timeout=10)
    except urllib.error.HTTPError as e:r=e
    return r.status,r.read().decode('utf-8','replace'),r.headers
try:
    for _ in range(60):
        try: socket.create_connection(('127.0.0.1',port),.2).close();break
        except OSError: time.sleep(.1)
    status,body,_=request('/aivisiory/admin/login')
    token=re.search(r'name="csrf" value="([a-f0-9]+)"',body)
    check('platform admin login page served with CSRF',status==200 and token is not None and 'one-time-code' in body)
    before=next((c.value for c in jar if c.name=='AIVISIORY_PLATFORM'),None)
    code=subprocess.check_output(['php','-r','require "src/Platform/PlatformAuth.php"; echo \\AIVisiory\\Platform\\PlatformAuth::totp($argv[1], intdiv(time(),30));',secret],cwd=ROOT,text=True).strip()
    status,_,headers=request('/aivisiory/admin/login',{'csrf':token.group(1),'email':email,'password':password,'totp':code},True)
    after=next((c.value for c in jar if c.name=='AIVISIORY_PLATFORM'),None)
    check('owner password and TOTP authenticate with rotated session',status==303 and headers.get('Location')=='/aivisiory/admin?lang=ru' and before!=after)
    status,home,_=request('/aivisiory/admin?lang=en')
    check('owner admin overview links readiness and support',status==200 and 'Platform Administration' in home and '/aivisiory/admin/readiness' in home and '/aivisiory/admin/support' in home)
    status,readiness,_=request('/aivisiory/admin/readiness?lang=en')
    check('authenticated readiness route loads current 349/35 snapshot',status==200 and re.search(r'v[0-9]+',readiness) is not None and '349' in readiness and '35' in readiness and '<strong>0</strong>' in readiness)
    check('readiness page offers EN/RU/UA',all(f'?lang={x}' in readiness for x in ('en','ru','uk')))
    status,ua,_=request('/aivisiory/admin/readiness?lang=uk')
    check('readiness page localizes Ukrainian content',status==200 and '<html lang="uk">' in ua and 'Готовність сервісів' in ua)
    status,_,headers=request('/aivisiory/admin/readiness',{'lang':'en'})
    check('readiness rejects non-GET methods',status==405 and headers.get('Allow')=='GET')
    status,support,_=request(f'/aivisiory/admin/support?ticket_id={ids["ticket_id"]}')
    check('owner support queue opens a customer request',status==200 and 'Synthetic support request' in support and 'Please help with this synthetic' in support)
    support_csrf=re.search(r'name="csrf" value="([a-f0-9]+)"',support)
    status,reply,_=request('/aivisiory/admin/support',{'csrf':support_csrf.group(1),'action':'reply','ticket_id':ids['ticket_id'],'message':'The team reviewed your report and can help with the next step.'})
    check('owner can reply to a customer support request',status==200 and 'The team reviewed your report' in reply and 'Ожидает клиента' in reply)
    support_csrf=re.search(r'name="csrf" value="([a-f0-9]+)"',reply)
    status,updated,_=request('/aivisiory/admin/support',{'csrf':support_csrf.group(1),'action':'status','ticket_id':ids['ticket_id'],'status':'resolved'})
    check('owner can update support ticket status',status==200 and 'Решено' in updated)
    customer_jar=http.cookiejar.CookieJar();customer_client=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(customer_jar))
    def customer_request(path,data=None):
        body=urllib.parse.urlencode(data).encode() if data is not None else None
        try:r=customer_client.open(urllib.request.Request(base+path,data=body),timeout=10)
        except urllib.error.HTTPError as e:r=e
        return r.status,r.read().decode('utf-8','replace'),r.headers
    status,customer_login,_=customer_request('/aivisiory/login?lang=en');customer_csrf=re.search(r'name="csrf" value="([a-f0-9]+)"',customer_login)
    status,_,_=customer_request('/aivisiory/login',{'csrf':customer_csrf.group(1),'tenant_id':ids['tenant_id'],'email':customer_email,'password':customer_password,'lang':'en'})
    status,customer_notices,_=customer_request('/aivisiory/dashboard/notifications?lang=en');notice_id=re.search(r'name="notification_id" value="([0-9]+)"',customer_notices)
    check('support reply creates a private in-app notification',status==200 and notice_id is not None and 'Support replied' in customer_notices)
    customer_csrf=re.search(r'name="csrf" value="([a-f0-9]+)"',customer_notices)
    status,customer_notices,_=customer_request('/aivisiory/dashboard/notifications',{'csrf':customer_csrf.group(1),'action':'read','notification_id':notice_id.group(1),'lang':'en'})
    check('customer can mark support notification as read',status==200 and 'Unread: <strong>0' in customer_notices)
    sections = {
        'users': {'owner'},
        'projects': {'owner', 'operator', 'auditor'},
        'services': {'owner', 'operator', 'auditor'},
        'costs': {'owner', 'auditor'},
        'billing': {'owner', 'auditor'},
        'jobs': {'owner', 'operator', 'auditor'},
        'security': {'owner', 'auditor'},
        'audit': {'owner', 'auditor'},
        'reports': {'owner', 'operator', 'auditor'},
        'pricing': {'owner'},
        'providers': {'owner'},
        'paypal': {'owner', 'auditor'},
        'groq-review': {'owner', 'operator'},
    }

    def change_role(role, enabled=True):
        statement = r'''require 'src/Db.php'; $db=\AIVisiory\Infrastructure\Db::connect();
        $db->prepare('UPDATE platform_administrators SET role=?, enabled=? WHERE email=?')
            ->execute([$argv[1], (int)$argv[2], getenv('AIV_TEST_PLATFORM_EMAIL')]);'''
        subprocess.run(['php', '-r', statement, role, str(int(enabled))],
                       cwd=ROOT, env=env, check=True, timeout=30)

    for role in ('owner', 'operator', 'auditor'):
        if role == 'owner':
            for lang, label in [('ru','Язык'),('uk','Мова'),('en','Language')]:
                status, page, _ = request('/aivisiory/admin/providers?lang='+lang)
                check(f'provider settings complete {lang} HTTP {status}',
                      status==200 and f'aria-label="{label}"' in page
                      and page.count('name="action" value="save"')==5
                      and page.count('name="action" value="diagnose"')==5
                      and page.rstrip().endswith('</body></html>'))
        if role != 'owner':
            change_role(role)
            check('access revoked after role change to '+role, request('/aivisiory/admin/projects')[0]==403)
            for section in ('support', 'data-holds'):
                check(f'{section} rejects previous session after role change to {role}',
                      request('/aivisiory/admin/'+section)[0]==403)
            for section, expected in {'pricing': 403, 'providers': 403, 'paypal': 303, 'groq-review': 403}.items():
                status, _, _ = request('/aivisiory/admin/'+section, strict_redirect=True)
                check(f'{section} rejects previous session after role change to {role}', status==expected)
            jar.clear()
            status, login, _ = request('/aivisiory/admin/login')
            login_csrf = re.search(r'name="csrf" value="([a-f0-9]+)"', login)
            code = subprocess.check_output(['php','-r',r'require "src/Platform/PlatformAuth.php"; echo \AIVisiory\Platform\PlatformAuth::totp($argv[1], intdiv(time(),30));',secret],cwd=ROOT,text=True).strip()
            status, _, _ = request('/aivisiory/admin/login', {
                'csrf': login_csrf.group(1), 'email': email, 'password': password, 'totp': code,
            }, True)
            check(role+' can authenticate', status==303)
        for section in ('support', 'data-holds'):
            check(f'{role} can read {section} after authentication',
                  request('/aivisiory/admin/'+section)[0]==200)
        for section, allowed in sections.items():
            expected = 200 if role in allowed else 403
            status, _, _ = request('/aivisiory/admin/'+section)
            check(f'{role} {section} returns {expected}, got {status}', status==expected)

    change_role('auditor', enabled=False)
    check('disabled platform account rejected', request('/aivisiory/admin/projects')[0]==403)
    jar.clear()
    check('signed-out platform account rejected', request('/aivisiory/admin/projects')[0]==401)

finally:
    server.terminate();server.wait(timeout=5);serverlog.close()
out=ROOT/os.getenv('AIVISIORY_AUDIT_DIR','verification/v486');out.mkdir(parents=True,exist_ok=True)
(out/'platform_admin_http.json').write_text(json.dumps({'scope':'actual local PHP HTTP + isolated MySQL; synthetic platform roles, TOTP and no external APIs','cases':cases},ensure_ascii=False,indent=2)+'\n')
cleanup=r'''<?php require 'src/Db.php';$db=\AIVisiory\Infrastructure\Db::connect();$ticket=(int)getenv('AIV_TEST_SUPPORT_TICKET');$tenant=(int)getenv('AIV_TEST_SUPPORT_TENANT');$db->prepare('DELETE FROM support_ticket_messages WHERE ticket_id=?')->execute([$ticket]);$db->prepare('DELETE FROM support_tickets WHERE id=?')->execute([$ticket]);$q=$db->prepare('SELECT id FROM users WHERE email=?');$q->execute([getenv('AIV_TEST_SUPPORT_EMAIL')]);$user=(int)$q->fetchColumn();if($user){$db->prepare('DELETE FROM user_notifications WHERE tenant_id=? AND user_id=?')->execute([$tenant,$user]);$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=? AND user_id=?')->execute([$tenant,$user]);$db->prepare('DELETE FROM users WHERE id=?')->execute([$user]);}$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$tenant]);$q=$db->prepare('SELECT id FROM platform_administrators WHERE email=?');$q->execute([getenv('AIV_TEST_PLATFORM_EMAIL')]);$id=(int)$q->fetchColumn();if($id){$db->prepare('DELETE FROM platform_admin_audit WHERE admin_id=?')->execute([$id]);$db->prepare('DELETE FROM platform_administrators WHERE id=?')->execute([$id]);}'''
subprocess.run(['php'],input=cleanup,cwd=ROOT,env=env,text=True,capture_output=True,timeout=30,check=True)
print(json.dumps({'cases':cases},ensure_ascii=False));raise SystemExit(any(x['status']!='PASS' for x in cases))
