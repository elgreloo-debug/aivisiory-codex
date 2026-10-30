#!/usr/bin/env python3
"""Real login/cookies/CSRF/project scopes on a disposable migrated MySQL-compatible DB."""
import http.cookiejar,json,os,pathlib,re,socket,subprocess,time,urllib.request,urllib.parse,urllib.error
ROOT=pathlib.Path(__file__).resolve().parents[2]
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or not re.search(r'(?:^|;)dbname=aivisiory_integration_test(?:;|$)',os.getenv('AIVISIORY_DSN','')[6:]):
 print('SKIP: exact disposable database required');raise SystemExit(77)
def php(code):
 p=subprocess.run(['php'],input='<?php\nrequire "src/Db.php"; $db=\\AIVisiory\\Infrastructure\\Db::connect();\n'+code,cwd=ROOT,text=True,capture_output=True)
 if p.returncode:raise RuntimeError(p.stderr)
 return p.stdout
password=os.urandom(20).hex();env=os.environ.copy();env['AIV_AUDIT_PASSWORD']=password
seed='''$db->beginTransaction();$tag=bin2hex(random_bytes(8));$db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['http-'.$tag]);$t=(int)$db->lastInsertId();$email=$tag.'@example.invalid';$db->prepare('INSERT INTO users(email,password_hash) VALUES(?,?)')->execute([$email,password_hash(getenv('AIV_AUDIT_PASSWORD'),PASSWORD_DEFAULT)]);$u=(int)$db->lastInsertId();$db->prepare('INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,?)')->execute([$t,$u,'owner']);$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,$tag.'.example.invalid']);$p=(int)$db->lastInsertId();$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p,$u]);$db->commit();echo json_encode(['tenant'=>$t,'user'=>$u,'project'=>$p,'email'=>$email]);'''
os.environ['AIV_AUDIT_PASSWORD']=password
ids=json.loads(php(seed));rows=[]
class NoRedirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,*args,**kwargs):return None
jar=http.cookiejar.CookieJar();client=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar),NoRedirect())
sock=socket.socket();sock.bind(('127.0.0.1',0));port=sock.getsockname()[1];sock.close();base=f'http://127.0.0.1:{port}'
log=open(os.devnull,'w');server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(ROOT/'public'),str(ROOT/'scripts/dev_router.php')],cwd=ROOT,stdout=log,stderr=log)
def request(path,data=None,json_body=False):
 headers={}
 if json_body:body=json.dumps(data).encode();headers['Content-Type']='application/json'
 else:body=urllib.parse.urlencode(data).encode() if data is not None else None
 try:r=client.open(urllib.request.Request(base+path,data=body,headers=headers),timeout=5)
 except urllib.error.HTTPError as e:r=e
 return r.status,r.read().decode(),r.headers
def check(name,ok):
 rows.append({'test':name,'status':'PASS' if ok else 'FAIL'})
 if not ok:print('FAIL',name)
try:
 for _ in range(50):
  try:socket.create_connection(('127.0.0.1',port),.2).close();break
  except OSError:time.sleep(.1)
 status,body,_=request('/aivisiory/dashboard');check('guest dashboard redirect',status==303)
 status,body,_=request('/aivisiory/api/local-analyze',{},True);check('guest API rejected',status==401)
 status,body,_=request('/aivisiory/login');csrf=re.search('name="csrf" value="([a-f0-9]+)"',body).group(1);old=[c.value for c in jar]
 status,body,_=request('/aivisiory/login',{'csrf':csrf,'tenant_id':ids['tenant'],'email':ids['email'],'password':password});check('actual password login',status==303);check('session ID rotated',old!=[c.value for c in jar])
 status,body,_=request('/aivisiory/seo-reports?project_id='+str(ids['project']));check('authenticated reports clean route',status==200)
 status,body,_=request('/aivisiory/seo-reports?project_id='+str(ids['project']+999999));check('foreign reports project denied',status==403)
 for lang in ['en','ru','uk']:
  status,body,_=request('/aivisiory/dashboard?lang='+lang);check('authenticated dashboard '+lang,status==200 and 'example.invalid' in body and 'Warning' not in body and 'Fatal error' not in body)
  if status!=200 or 'example.invalid' not in body:print('dashboard response',status,repr(body[:350]),'length',len(body))
 status,body,_=request('/aivisiory/local-page-workspace');check('workspace route accessible',status==200);csrf=re.search(r'csrf:"([a-f0-9]+)"',body)
 if csrf is None:csrf=re.search(r'csrf\s*=\s*"([a-f0-9]+)"',body)
 if csrf is None:raise RuntimeError('workspace csrf not found')
 csrf=csrf.group(1)
 payload={'csrf':csrf,'project_id':ids['project'],'service':'page_bundle','input':{'url':'https://example.org','html':'<html><head><title>Audit</title></head><body><h1>Hello</h1><p>real input words</p></body></html>'}}
 status,body,_=request('/aivisiory/api/local-analyze',payload,True);result=json.loads(body);check('authenticated HTML processing',status==200 and result.get('result',{}).get('metrics',{}).get('title')=='Audit');check('local processing is not billable',result.get('billing_status')=='NOT_BILLABLE' and result.get('charged_cents')==0)
 payload['csrf']='invalid';status,_,_=request('/aivisiory/api/local-analyze',payload,True);check('CSRF rejection',status==403)
 payload['csrf']=csrf;payload['project_id']=ids['project']+999999;status,_,_=request('/aivisiory/api/local-analyze',payload,True);check('foreign project denied',status==403)
 for path in ['/aivisiory/src/Db.php','/aivisiory/.env','/aivisiory/api/local_analyze.php']:
  status,_,_=request(path);check('internal/direct path denied '+path,status in (403,404))
 status,_,_=request('/aivisiory/admin/providers');check('customer cannot enter platform admin',status in (303,401,403))
 php('$db->prepare("UPDATE project_memberships SET revoked_at=NOW() WHERE tenant_id=? AND user_id=?")->execute(['+str(ids['tenant'])+','+str(ids['user'])+']);')
 payload['project_id']=ids['project'];status,_,_=request('/aivisiory/api/local-analyze',payload,True);check('revoked project denied with existing session',status==403)
 jar.clear()
 status,body,_=request('/aivisiory/login');login_csrf=re.search('name="csrf" value="([a-f0-9]+)"',body).group(1)
 for _ in range(5):
  status,body,_=request('/aivisiory/login',{'csrf':login_csrf,'tenant_id':ids['tenant'],'email':ids['email'],'password':'wrong-password'})
 check('invalid passwords never establish a session',status==200 and 'role="alert"' in body)
 status,body,_=request('/aivisiory/login',{'csrf':login_csrf,'tenant_id':ids['tenant'],'email':ids['email'],'password':password});check('login throttle blocks sixth attempt',status==200 and 'role="alert"' in body)
 status,_,_=request('/aivisiory/dashboard');check('throttled login remains guest',status==303)
finally:
 server.terminate();server.wait(timeout=5);log.close()
 php('$db->beginTransaction();$db->prepare("DELETE FROM project_memberships WHERE tenant_id=?")->execute(['+str(ids['tenant'])+']);$db->prepare("DELETE FROM projects WHERE tenant_id=?")->execute(['+str(ids['tenant'])+']);$db->prepare("DELETE FROM tenant_memberships WHERE tenant_id=?")->execute(['+str(ids['tenant'])+']);$db->prepare("DELETE FROM users WHERE id=?")->execute(['+str(ids['user'])+']);$db->prepare("DELETE FROM tenants WHERE id=?")->execute(['+str(ids['tenant'])+']);$db->commit();')
report={'scope':'actual PHP HTTP + migrated MySQL compatible DB; no browser; no external APIs','cases':rows}
p=ROOT/os.getenv('AIVISIORY_AUDIT_DIR','audit/v268');p.mkdir(parents=True,exist_ok=True);(p/'http_auth.json').write_text(json.dumps(report,indent=2)+'\n');print(json.dumps(report));raise SystemExit(any(r['status']=='FAIL' for r in rows))
