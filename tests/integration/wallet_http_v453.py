"""Actual PHP HTTP, session and SQL wallet checks; no payment-provider requests."""
import http.cookiejar,json,os,pathlib,re,socket,subprocess,time,urllib.request,urllib.parse,urllib.error
ROOT=pathlib.Path(__file__).resolve().parents[2]
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or not re.search(r'(?:^|;)dbname=aivisiory_integration_test(?:;|$)',os.getenv('AIVISIORY_DSN','')[6:]):raise SystemExit(77)
def php(code):
 p=subprocess.run(['php'],input='<?php require "src/Db.php"; $db=\\AIVisiory\\Infrastructure\\Db::connect(); '+code,cwd=ROOT,text=True,capture_output=True,check=True);return p.stdout
os.environ['AIVISIORY_PLATFORM_ENCRYPTION_KEY']=os.urandom(32).hex()
password=os.urandom(20).hex();os.environ['AIV_AUDIT_PASSWORD']=password
ids=json.loads(php('''$tag=bin2hex(random_bytes(8));$db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute([$tag]);$t=(int)$db->lastInsertId();$email=$tag.'@example.invalid';$db->prepare('INSERT INTO users(email,password_hash) VALUES(?,?)')->execute([$email,password_hash(getenv('AIV_AUDIT_PASSWORD'),PASSWORD_DEFAULT)]);$u=(int)$db->lastInsertId();$db->prepare('INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,?)')->execute([$t,$u,'owner']);echo json_encode(['tenant'=>$t,'user'=>$u,'email'=>$email]);'''))
class NoRedirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,*args,**kwargs):return None
jar=http.cookiejar.CookieJar();client=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar),NoRedirect());s=socket.socket();s.bind(('127.0.0.1',0));port=s.getsockname()[1];s.close();base=f'http://127.0.0.1:{port}'
log=open(os.devnull,'w');server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(ROOT/'public'),str(ROOT/'scripts/dev_router.php')],cwd=ROOT,stdout=log,stderr=log)
rows=[]
def request(path,data=None,method=None,headers=None):
 body=(json.dumps(data).encode() if headers and headers.get('Content-Type')=='application/json' else urllib.parse.urlencode(data,doseq=True).encode()) if data is not None else None
 try:r=client.open(urllib.request.Request(base+path,data=body,method=method,headers=headers or {}),timeout=10)
 except urllib.error.HTTPError as e:r=e
 return r.status,r.read().decode(),r.headers
def check(name,ok):
 rows.append({'test':name,'status':'PASS' if ok else 'FAIL'})
 if not ok:raise AssertionError(name)
try:
 for _ in range(50):
  try:socket.create_connection(('127.0.0.1',port),.2).close();break
  except OSError:time.sleep(.1)
 for route in ['/dashboard/wallet','/dashboard/transactions']:
  status,_,_=request('/aivisiory'+route);check('guest '+route,status==303)
 status,_,_=request('/aivisiory/api/offline-jobs');check('job status clean route rejects guest',status==401)
 status,_,_=request('/aivisiory/api/job-billing',{});check('billing clean route rejects guest',status==401)
 _,body,_=request('/aivisiory/login');csrf=re.search('name="csrf" value="([a-f0-9]+)"',body).group(1)
 status,_,_=request('/aivisiory/login',{'csrf':csrf,'tenant_id':ids['tenant'],'email':ids['email'],'password':password});check('real login',status==303)
 for lang in ['en','ru','uk','ua']:
  status,body,headers=request('/aivisiory/dashboard/wallet?lang='+lang);check('wallet localized '+lang,status==200 and '<html lang="'+('uk' if lang=='ua' else lang)+'">' in body and '$0.00' in body)
  check('private response '+lang,'no-store' in headers.get('Cache-Control','') and "form-action 'self'" in headers.get('Content-Security-Policy',''));check('payments disabled '+lang,'type="submit" disabled' in body)
 csrf=re.search('name="csrf" value="([a-f0-9]+)"',body).group(1)
 status,_,_=request('/aivisiory/api/job-billing',{'csrf':'bad'},headers={'Content-Type':'application/json'});check('billing API CSRF status',status==403)
 status,_,_=request('/aivisiory/dashboard/wallet',{'amount':'10','csrf':'bad'});check('CSRF rejected',status==403)
 for amount in ['9.99','10.001','-10','1e4','<script>','1000000.01']:
  status,_,_=request('/aivisiory/dashboard/wallet',{'amount':amount,'csrf':csrf});check('invalid amount '+amount,status==422)
 status,body,_=request('/aivisiory/dashboard/wallet',{'amount':'10.00','csrf':csrf,'user_id':'1','wallet_id':'1'});check('valid amount cannot credit without provider',status==503 and 'Payments are not connected' in body)
 check('no wallet or intent from HTTP',php('$q=$db->prepare("SELECT COUNT(*) FROM wallet_accounts WHERE user_id=?");$q->execute(['+str(ids['user'])+']);echo $q->fetchColumn();').strip()=='0')
 php('$db->prepare("INSERT INTO wallet_accounts(user_id) VALUES(?)")->execute(['+str(ids['user'])+']);')
 status,body,_=request('/aivisiory/dashboard/wallet')
 version=re.search('name="version" value="([0-9]+)"',body).group(1)
 form={'csrf':csrf,'action':'limit','monthly_limit':'25,30','version':version,'user_id':'1'}
 status,_,_=request('/aivisiory/dashboard/wallet',dict(form,csrf='bad'));check('limit CSRF',status==403)
 status,_,_=request('/aivisiory/dashboard/wallet',dict(form,monthly_limit='-1'));check('invalid limit',status==422)
 status,body,_=request('/aivisiory/dashboard/wallet',form);check('personal limit saved',status==200 and 'value="25.30"' in body)
 status,_,_=request('/aivisiory/dashboard/wallet',form);check('outdated limit rejected',status==409)
 for cursor in ['1 OR 1=1','-1','99999999999999999999999','<svg>']:
  status,_,_=request('/aivisiory/dashboard/transactions?'+urllib.parse.urlencode({'before':cursor}));check('invalid cursor '+cursor,status==422)
 status,_,_=request('/aivisiory/dashboard/transactions?before[]=1');check('array cursor rejected',status==422)
 status,body,_=request('/aivisiory/dashboard/transactions?user_id=1&wallet_id=1');check('foreign identity query ignored',status==200 and '$0.00' in body)
 status,body,_=request('/aivisiory/dashboard?lang=en');check('wallet reachable from dashboard',status==200 and '/dashboard/wallet?lang=en' in body)
 project=int(php('$db->prepare("INSERT INTO projects(tenant_id,hostname) VALUES(?,?)")->execute(['+str(ids['tenant'])+',"wallet-http.example.invalid"]);$p=(int)$db->lastInsertId();$db->prepare("INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)")->execute(['+str(ids['tenant'])+',$p,'+str(ids['user'])+']);echo $p;'))
 status,body,_=request('/aivisiory/analysis-workspace?project_id='+str(project));check('workspace external job script',status==200 and 'offline-job-status.js' in body and '<script>' not in body)
 for asset in ['offline-job-status.js','offline-billing.js']:
  status,body,h=request('/aivisiory/assets/js/'+asset);check('script served '+asset,status==200 and 'javascript' in h.get('Content-Type',''))
 for asset in ['page-platform-admin-login.css','page-platform-admin-index.css','page-platform-admin-pricing.css','page-platform-admin-providers.css','page-account_security.css','page-seo_reports.css']:
  status,body,h=request('/aivisiory/assets/css/'+asset);check('CSP stylesheet served '+asset,status==200 and 'text/css' in h.get('Content-Type',''))
 status,body,h=request('/aivisiory/admin/login');check('platform login stylesheet compatible with CSP',status==200 and '<style>' not in body and 'page-platform-admin-login.css' in body)
 status,_,_=request('/aivisiory/dashboard/wallet',method='PUT');check('PUT rejected',status==405)
 status,_,_=request('/aivisiory/wallet.php');check('direct handler denied',status in [403,404])
 php('$db->prepare("UPDATE tenant_memberships SET revoked_at=NOW() WHERE tenant_id=? AND user_id=?")->execute(['+str(ids['tenant'])+','+str(ids['user'])+']);')
 status,_,_=request('/aivisiory/dashboard/wallet');check('revoked session denied',status==303)
 status,_,_=request('/aivisiory/api/job-billing',{},headers={'Content-Type':'application/json'});check('billing API revoked session',status==401)
finally:
 server.terminate();server.wait(timeout=5);log.close()
 out=ROOT/os.getenv('AIVISIORY_AUDIT_DIR','verification/v453');out.mkdir(parents=True,exist_ok=True);(out/'wallet_http.json').write_text(json.dumps({'scope':'actual HTTP and SQL; no browser or live payments','cases':rows},indent=2))
print(json.dumps(rows));raise SystemExit(any(r['status']=='FAIL' for r in rows))
