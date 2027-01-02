#!/usr/bin/env python3
"""Real local account lifecycle against migrated disposable MySQL/MariaDB. PHP mail() to a private file sink only, no external APIs."""
import contextlib,hashlib,http.cookiejar,json,os,pathlib,re,socket,subprocess,tempfile,time,urllib.request,urllib.parse,urllib.error
from email import policy
from email.parser import BytesParser
ROOT=pathlib.Path(__file__).resolve().parents[2]
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or not re.search(r'(?:^|;)dbname=aivisiory_integration_test(?:;|$)',os.getenv('AIVISIORY_DSN','')[6:]):
 print('SKIP: exact disposable database required');raise SystemExit(77)
rows=[]
def check(name,ok):
 rows.append({'test':name,'status':'PASS' if ok else 'FAIL'})
 if not ok:raise AssertionError(name)
def php(code):
 p=subprocess.run(['php'],cwd=ROOT,input='<?php require "src/Db.php";require "src/Account/AccountLifecycle.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();'+code,text=True,capture_output=True)
 if p.returncode:raise RuntimeError(p.stderr or p.stdout)
 return json.loads(p.stdout)
class NoRedirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,*args,**kwargs):return None
def client():return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),NoRedirect())
a=client();b=client();sock=socket.socket();sock.bind(('127.0.0.1',0));port=sock.getsockname()[1];sock.close();base=f'http://127.0.0.1:{port}'
os.environ.update(AIVISIORY_RATE_SECRET=os.urandom(32).hex(),AIVISIORY_ENV='test',AIVISIORY_PUBLIC_URL=base+'/aivisiory',AIVISIORY_MAIL_ENCRYPTION_KEY=os.urandom(32).hex(),AIVISIORY_ALLOW_LOCAL_MAIL='YES')
tag=os.urandom(8).hex();email=tag+'@example.invalid';email2='second-'+email;password='Initial-password-'+os.urandom(8).hex();newpass='Changed-password-'+os.urandom(8).hex();created=[]
private=tempfile.TemporaryDirectory(prefix='aiv-mail-v269-');serverlog=tempfile.TemporaryFile(mode='w+')
# Examine the redirect locally. NoRedirect prevents contact with the identity provider.
os.environ.update(AIVISIORY_GOOGLE_SIGNIN_APPROVED='YES',AIVISIORY_GOOGLE_CLIENT_ID='offline.apps.googleusercontent.com',
 AIVISIORY_GOOGLE_CLIENT_SECRET='synthetic',AIVISIORY_GOOGLE_LOGIN_REDIRECT_URI='https://app.example.test/aivisiory/oauth/google/login-callback')
server=subprocess.Popen(['php','-d','session.save_path='+private.name,'-d','log_errors=1','-S',f'127.0.0.1:{port}','-t',str(ROOT/'public'),str(ROOT/'scripts/dev_router.php')],cwd=ROOT,stdout=serverlog,stderr=serverlog)
def request(c,path,data=None,method=None):
 body=urllib.parse.urlencode(data).encode() if data is not None else None
 try:r=c.open(urllib.request.Request(base+'/aivisiory'+path,data=body,method=method),timeout=10)
 except urllib.error.HTTPError as e:r=e
 return r.status,r.read().decode(),r.headers
def form(c,path,data):
 status,body,_=request(c,path);assert status==200,(path,status)
 csrf=re.search(r'name="csrf" value="([a-f0-9]+)"',body).group(1)
 return request(c,path,{'csrf':csrf,**data})
def user(address=email):
 return php('$q=$db->prepare("SELECT id,email_verification_required,email_verified_at,credentials_version,password_hash FROM users WHERE email=?");$q->execute(['+json.dumps(address)+']);echo json_encode($q->fetch());')
binary=subprocess.check_output(['php','-r','echo PHP_BINARY;'],text=True)
worker=['php','-d','sendmail_path='+binary+' '+str(ROOT/'tests/fixtures/php_mail_sink.php'),'scripts/mail_outbox.php','--send']
mail_env=dict(os.environ,AIVISIORY_MAIL_TRANSPORT='php',AIVISIORY_MAIL_FROM='no-reply@example.invalid',PHP_MAIL_CAPTURE_DIR=private.name)
def mail_order(paths):
 # hrtime(true) filenames change length across powers of ten on young CI hosts.
 return sorted(paths,key=lambda f:int(f.stem))
assert [p.stem for p in mail_order(map(pathlib.Path,['10.eml','9.eml']))]==['9','10']
def export_links():
 p=subprocess.run(worker,cwd=ROOT,env=mail_env,text=True,capture_output=True)
 assert p.returncode==0,p.stderr
 links=[]
 for file in mail_order(pathlib.Path(private.name).glob('*.eml')):
  message=BytesParser(policy=policy.default).parsebytes(file.read_bytes())
  assert message['From'].addresses[0].addr_spec=='no-reply@example.invalid' and message['Subject']
  assert message.get_content_charset()=='utf-8'
  url=re.search(r'https?://\S+',message.get_content()).group(0)
  links.append((str(message['To']),urllib.parse.urlsplit(url).path.replace('/aivisiory','',1)+'?'+urllib.parse.urlsplit(url).query))
 return links
try:
 for _ in range(50):
  try:socket.create_connection(('127.0.0.1',port),.2).close();break
  except OSError:time.sleep(.1)
 status,login,_=request(a,'/login')
 csrf=re.search(r'name="csrf" value="([a-f0-9]+)"',login).group(1)
 status,_,headers=request(a,'/google-login-start',{'csrf':csrf})
 destination=urllib.parse.urlsplit(headers.get('Location',''))
 params=urllib.parse.parse_qs(destination.query)
 check('login only, separate from analytics grants',status==303 and destination.netloc=='accounts.google.com' and params['scope']==['openid email'] and params['prompt']==['select_account'] and params['code_challenge_method']==['S256'])
 status,_,_=request(a,'/oauth/google/login-callback?error=access_denied&state='+params['state'][0])
 check('consent denial blocked',status==403)
 check('exact Google login redirect and S256 format',params['redirect_uri']==[os.environ['AIVISIORY_GOOGLE_LOGIN_REDIRECT_URI']] and bool(re.fullmatch('[a-zA-Z0-9_-]{43}',params['code_challenge'][0])) and 'client_secret' not in params)
 status,_,_=request(a,'/oauth/google/login-callback?state='+params['state'][0]+'&code=expired-test-code')
 check('denied state cannot be replayed',status==403)
 for lang in ['en','ru','ua']:
  for route in ['/login','/register','/forgot-password','/resend-verification','/verify-email','/reset-password']:
   status,body,headers=request(a,route+'?lang='+lang);check('localized '+route+' '+lang,status==200 and '<html lang="'+('uk' if lang=='ua' else lang)+'"' in body and 'Warning' not in body)
  status,body,_=request(a,'/'+lang+'/register');check('public registration alias '+lang,status==200 and 'name="password_confirm"' in body)
 status,body,headers=request(a,'/register');check('private form headers',headers.get('Referrer-Policy')=='no-referrer' and 'no-store' in headers.get('Cache-Control','') and "style-src 'self'" in headers.get('Content-Security-Policy',''))
 status,_,_=request(a,'/register',{'padding':'x'*17000});check('oversized registration rejected',status==413)
 status,_,_=request(a,'/register',{'csrf':'bad','email':email,'password':password});check('registration CSRF',status==403)
 status,_,_=form(a,'/register',{'email[]':'not-a-string','password':password,'password_confirm':password});check('array email rejected',status==422)
 status,_,_=form(a,'/register',{'email':email,'password':'short','password_confirm':'short'});check('weak signup rejected without account',status==422 and user() is False)
 status,first,_=form(a,'/register',{'email':email,'password':password,'password_confirm':password});check('signup accepted',status==200);u=user();created.append((u['id'],email));check('verification required',int(u['email_verification_required'])==1 and u['email_verified_at'] is None)
 state=php('echo json_encode($db->query("SELECT COUNT(*) AS wallets,MIN(available_cents) AS balance FROM wallet_accounts WHERE user_id='+str(u['id'])+'")->fetch());');check('zero-funded wallet created',int(state['wallets'])==1 and int(state['balance'])==0)
 status,dup,_=form(a,'/register',{'email':email,'password':'Other-password-12345','password_confirm':'Other-password-12345'});check('duplicate signup generic and unchanged',status==200 and dup==first and user()['password_hash']==u['password_hash'])
 status,body,_=form(a,'/login',{'email':email,'password':password});check('unverified login blocked',status==200 and 'role="alert"' in body)
 links=export_links();verify=next(p for to,p in links if to==email and p.startswith('/verify-email'));token=urllib.parse.parse_qs(urllib.parse.urlsplit(verify).query)['token'][0]
 state=php('$q=$db->prepare("SELECT HEX(token_hash) AS hash FROM account_tokens WHERE user_id=?");$q->execute(['+str(u['id'])+']);$v=$q->fetch();$q=$db->prepare("SELECT payload_ciphertext FROM account_mail_outbox WHERE user_id=?");$q->execute(['+str(u['id'])+']);$v["encrypted"]=strpos($q->fetchColumn(),'+json.dumps(token)+')===false;echo json_encode($v);');check('token hashed and mail encrypted',state['hash'].lower()==hashlib.sha256(token.encode()).hexdigest() and state['encrypted'])
 status,_,_=request(a,verify);check('GET does not consume verification',status==200 and user()['email_verified_at'] is None)
 status,_,_=form(a,'/reset-password?token='+token,{'token':token,'password':newpass,'password_confirm':newpass});check('wrong-purpose token rejected',status==422)
 status,_,_=form(a,verify,{'token':token});check('email verification succeeds',status==200 and user()['email_verified_at'] is not None)
 status,_,_=form(a,verify,{'token':token});check('verification replay rejected',status==422)
 status,_,_=request(a,'/dashboard');check('verification does not log in',status==303)
 for c,label in [(a,'A'),(b,'B')]:
  status,_,_=form(c,'/login',{'email':email,'password':password});check('verified email login without tenant ID '+label,status==303)
 status,_,_=request(a,'/dashboard');check('new account real dashboard',status==200)
 status,unknown,_=form(a,'/forgot-password',{'email':'unknown-'+email});status,known,_=form(a,'/forgot-password',{'email':email});check('recovery response does not enumerate accounts',status==200 and unknown==known)
 reset=next(p for to,p in reversed(export_links()) if to==email and p.startswith('/reset-password'));rt=urllib.parse.parse_qs(urllib.parse.urlsplit(reset).query)['token'][0]
 status,_,_=form(a,reset,{'token':rt,'password':'short','password_confirm':'short'});check('weak reset does not consume token',status==422)
 status,_,_=form(a,reset,{'token':rt,'password':newpass,'password_confirm':newpass});check('password reset succeeds',status==200 and int(user()['credentials_version'])==2)
 status,_,_=request(a,'/dashboard');check('old session A revoked',status==303)
 status,_,_=request(b,'/account-security');check('old security session B revoked',status==401)
 status,_,_=request(b,'/api/local-analyze',{},'POST');check('old API session B revoked',status==401)
 status,body,_=form(a,'/login',{'email':email,'password':password});check('old password rejected',status==200 and 'role="alert"' in body)
 status,_,_=form(a,'/login',{'email':email,'password':newpass});check('new password accepted',status==303)
 status,_,_=form(a,reset,{'token':rt,'password':password,'password_confirm':password});check('reset replay rejected',status==422)
 form(a,'/forgot-password',{'email':email});expired=next(p for to,p in reversed(export_links()) if to==email and p.startswith('/reset-password'));et=urllib.parse.parse_qs(urllib.parse.urlsplit(expired).query)['token'][0]
 php('$db->prepare("UPDATE account_tokens SET expires_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 SECOND) WHERE user_id=? AND consumed_at IS NULL")->execute(['+str(u['id'])+']);echo "null";')
 status,_,_=form(a,expired,{'token':et,'password':password,'password_confirm':password});check('expired reset rejected',status==422)
 form(a,'/register',{'email':email2,'password':password,'password_confirm':password});u2=user(email2);created.append((u2['id'],email2));v1=next(p for to,p in export_links() if to==email2);vt1=urllib.parse.parse_qs(urllib.parse.urlsplit(v1).query)['token'][0]
 form(a,'/resend-verification',{'email':email2});v2=next(p for to,p in reversed(export_links()) if to==email2);vt2=urllib.parse.parse_qs(urllib.parse.urlsplit(v2).query)['token'][0]
 status,_,_=form(a,v1,{'token':vt1});check('resend revokes earlier verification link',status==422)
 status,_,_=form(a,v2,{'token':vt2});check('resent verification works',status==200)
 form(a,'/forgot-password',{'email':email});race_url=next(p for to,p in reversed(export_links()) if to==email and p.startswith('/reset-password'));race_token=urllib.parse.parse_qs(urllib.parse.urlsplit(race_url).query)['token'][0]
 code='require "src/Db.php";require "src/Account/AccountLifecycle.php";try{\\AIVisiory\\Account\\AccountLifecycle::consume(\\AIVisiory\\Infrastructure\\Db::connect(),"reset",getenv("AIV_RACE_TOKEN"),"Race-password-12345");echo "OK";}catch(Throwable $e){echo $e->getMessage();}'
 env=os.environ.copy();env['AIV_RACE_TOKEN']=race_token;ps=[subprocess.Popen(['php','-r',code],cwd=ROOT,env=env,text=True,stdout=subprocess.PIPE,stderr=subprocess.PIPE) for _ in range(2)];race=[p.communicate(timeout=15)[0] for p in ps]
 check('concurrent reset: exactly one consumer',sorted(race)==['INVALID_ACCOUNT_TOKEN','OK']);check('concurrent reset increments version once',int(user()['credentials_version'])==3)
 state=php('for($i=0;$i<8;$i++)\\AIVisiory\\Account\\AccountLifecycle::request($db,'+json.dumps(email)+',"reset","en");$q=$db->prepare("SELECT COUNT(*) FROM account_tokens WHERE user_id=? AND purpose=\'reset\' AND created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 15 MINUTE)");$q->execute(['+str(u['id'])+']);echo json_encode((int)$q->fetchColumn());');check('mail cap applies across client IPs',state==5)
 state=php('$db->exec("SET time_zone=\'+03:00\'");$q=$db->prepare("SELECT MAX(ABS(TIMESTAMPDIFF(SECOND,UTC_TIMESTAMP(),created_at))) FROM account_tokens WHERE user_id=?");$q->execute(['+str(u['id'])+']);echo json_encode((int)$q->fetchColumn());');check('token creation times use UTC',state<120)
 for _ in range(4):form(a,'/resend-verification',{'email':'unknown-'+email})
 status,_,headers=form(a,'/resend-verification',{'email':email2});check('mail request rate limit',status==429 and headers.get('Retry-After')=='900')
 status,_,headers=request(a,'/register',method='DELETE');check('account method allowlist',status==405 and headers.get('Allow')=='GET, POST')
 p=subprocess.run(['php','scripts/mail_outbox.php','--export-local',str(ROOT/'public')],cwd=ROOT,text=True,capture_output=True);check('mail export forbidden inside public directory',p.returncode!=0)
 before=len(list(pathlib.Path(private.name).glob('*.eml')))
 rejected=subprocess.run(worker,cwd=ROOT,env=dict(mail_env,PHP_MAIL_REJECT='YES'),text=True,capture_output=True)
 check('temporary rejection and stale token',rejected.returncode==1 and json.loads(rejected.stdout)['retry']==1 and json.loads(rejected.stdout)['obsolete']>=1)
 check('delayed retry',len(export_links())==before)
 php('$db->exec("UPDATE account_mail_outbox SET mail_next_at=UTC_TIMESTAMP() WHERE user_id='+str(u['id'])+' AND mail_state=0");echo "true";')
 workers=[subprocess.Popen(worker,cwd=ROOT,env=mail_env,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True) for _ in range(2)]
 stats=[json.loads(w.communicate(timeout=15)[0]) for w in workers]
 check('parallel PHP workers hand off once',sum(s['accepted'] for s in stats)==1 and len(export_links())==before+1)
 for language,subject in [('ru','восстановление пароля'),('uk','відновлення пароля')]:
  php('$address='+json.dumps(email2)+';\\AIVisiory\\Account\\AccountLifecycle::request($db,$address,"reset","'+language+'");echo "true";')
  links=export_links()
  captured=mail_order(pathlib.Path(private.name).glob('*.eml'))[-1]
  decoded=BytesParser(policy=policy.default).parsebytes(captured.read_bytes())
  check('localized PHP mail '+language,str(decoded['Subject'])=='AIVisiory — '+subject and links[-1][0]==email2 and links[-1][1].endswith('lang='+language))
 # A message from a previous key must not block the next customer's reset.
 before=len(export_links())
 bad_id=php('$db->prepare("INSERT INTO account_mail_outbox(user_id,payload_ciphertext,created_at) VALUES(?,?,UTC_TIMESTAMP())")->execute(['+str(u['id'])+',random_bytes(64)]);echo $db->lastInsertId();')
 php('\\AIVisiory\\Account\\AccountLifecycle::request($db,'+json.dumps(email2)+',"reset","en");echo "true";')
 isolated=subprocess.run(worker,cwd=ROOT,env=mail_env,text=True,capture_output=True)
 check('unreadable payload reported, later reset delivered',isolated.returncode==1 and isolated.stdout and json.loads(isolated.stdout)['accepted']==1 and json.loads(isolated.stdout)['retry']==1)
 deferred=php('echo json_encode($db->query("SELECT COUNT(*) FROM account_mail_outbox WHERE id='+str(bad_id)+' AND mail_state=0 AND mail_attempts=0 AND mail_next_at>UTC_TIMESTAMP() AND mail_accepted_at IS NULL")->fetchColumn());')
 check('unreadable message retained and deferred without sending',int(deferred)==1)
 links=export_links()
 check('deferred mail does not duplicate a valid reset',len(links)==before+1 and links[-1][0]==email2 and links[-1][1].startswith('/reset-password'))
 for env in [dict(mail_env,AIVISIORY_MAIL_FROM='user@example.invalid\nBcc: hidden@example.invalid'),dict(mail_env,AIVISIORY_MAIL_TRANSPORT='off')]:
  check('unsafe configuration blocked',subprocess.run(worker,cwd=ROOT,env=env,capture_output=True).returncode==1)
 check('private mail directory',pathlib.Path(private.name).stat().st_mode&0o777==0o700)
 check('captured mail has private permissions',all(f.stat().st_mode&0o777==0o600 for f in pathlib.Path(private.name).glob('*.eml')))
finally:
 server.terminate();server.wait(timeout=5);serverlog.seek(0);log=serverlog.read();serverlog.close();private.cleanup()
 for uid,address in created:
  php('$u='+str(uid)+';$db->beginTransaction();$q=$db->prepare("SELECT tenant_id FROM tenant_memberships WHERE user_id=?");$q->execute([$u]);$tenants=$q->fetchAll(PDO::FETCH_COLUMN);foreach(["account_mail_outbox","account_tokens","wallet_accounts","tenant_memberships"] as $t)$db->prepare("DELETE FROM $t WHERE user_id=?")->execute([$u]);$db->prepare("DELETE FROM users WHERE id=?")->execute([$u]);foreach($tenants as $t)$db->prepare("DELETE FROM tenants WHERE id=?")->execute([$t]);$db->commit();echo "null";')
 out=ROOT/os.getenv('AIVISIORY_AUDIT_DIR','audit/v269');out.mkdir(parents=True,exist_ok=True);(out/'account_http.json').write_text(json.dumps({'scope':'real PHP + DB + encrypted mail queue + PHP mail() with local process capture, no external APIs','cases':rows},indent=2)+'\n')
 if 'PHP Warning' in log or 'PHP Fatal' in log:
  # Do not expose token URLs, mail payloads, passwords or cookies in CI.
  locations=set(re.findall(r'PHP (?:Warning|Fatal).*? in (?:.*/)?([A-Za-z0-9_.-]+) on line ([0-9]+)',log))
  raise RuntimeError('PHP runtime warning/error at '+str(sorted(locations)))
print(json.dumps({'passed':sum(x['status']=='PASS' for x in rows),'cases':rows}));raise SystemExit(any(x['status']=='FAIL' for x in rows))
