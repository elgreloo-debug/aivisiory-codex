#!/usr/bin/env python3
"""Real project -> URL import -> local HTML analysis -> MySQL snapshot -> SSR reopen."""
import hashlib,http.cookiejar,io,json,os,pathlib,re,secrets,socket,subprocess,tempfile,time,urllib.request,urllib.parse,urllib.error,zipfile
ROOT=pathlib.Path(__file__).resolve().parents[2]
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or not re.search(r'(?:^|;)dbname=aivisiory_integration_test(?:;|$)',os.getenv('AIVISIORY_DSN','')[6:]):
 print('SKIP: disposable database required');raise SystemExit(77)
rows=[];created=[]
def check(name,ok):
 rows.append({'test':name,'status':'PASS' if ok else 'FAIL'})
 if not ok:raise AssertionError(name)
def php(code):
 p=subprocess.run(['php'],cwd=ROOT,input='<?php require "src/Db.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();'+code,text=True,capture_output=True)
 if p.returncode:raise RuntimeError(p.stderr or p.stdout)
 return json.loads(p.stdout)
class NoRedirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,*args,**kwargs):return None
def client():return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),NoRedirect())
a=client();b=client();guest=client();sock=socket.socket();sock.bind(('127.0.0.1',0));port=sock.getsockname()[1];sock.close();base=f'http://127.0.0.1:{port}/aivisiory'
log=tempfile.TemporaryFile(mode='w+');server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(ROOT/'public'),str(ROOT/'scripts/dev_router.php')],cwd=ROOT,stdout=log,stderr=log)
def request(c,path,data=None,json_body=False,method=None,headers=None):
 headers=headers or {}
 if json_body:body=json.dumps(data).encode();headers['Content-Type']='application/json'
 elif isinstance(data,bytes):body=data
 else:body=urllib.parse.urlencode(data).encode() if data is not None else None
 try:r=c.open(urllib.request.Request(base+path,data=body,method=method,headers=headers),timeout=15)
 except urllib.error.HTTPError as e:r=e
 return r.status,r.read().decode(),r.headers
def cfg(c,path='/analysis-workspace'):
 status,body,_=request(c,path);assert status==200,(status,body[:200]);return json.loads(re.search(r'<script type="application/json" id="workspace-config">(.*?)</script>',body,re.S).group(1)),body
password='Workflow-'+secrets.token_hex(12);os.environ['AIV_WORKFLOW_PASSWORD']=password
for label in ['a','b']:
 seed=php('$tag="'+label+'-".bin2hex(random_bytes(8));$db->prepare("INSERT INTO tenants(name) VALUES(?)")->execute([$tag]);$t=(int)$db->lastInsertId();$email=$tag."@example.invalid";$db->prepare("INSERT INTO users(email,password_hash) VALUES(?,?)")->execute([$email,password_hash(getenv("AIV_WORKFLOW_PASSWORD"),PASSWORD_DEFAULT)]);$u=(int)$db->lastInsertId();$db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,?)")->execute([$t,$u,"owner"]);$db->prepare("INSERT INTO wallet_accounts(user_id,currency,available_cents) VALUES(?,?,1000)")->execute([$u,"USD"]);echo json_encode(["tenant"=>$t,"user"=>$u,"email"=>$email]);');created.append(seed)
try:
 for _ in range(50):
  try:socket.create_connection(('127.0.0.1',port),.2).close();break
  except OSError:time.sleep(.1)
 for path in ['/analysis-workspace','/api/local-reports?project_id=1','/api/project-urls?project_id=1']:
  status,_,_=request(guest,path);check('guest denied '+path,status==401)
 for c,identity in [(a,created[0]),(b,created[1])]:
  status,body,_=request(c,'/login');csrf=re.search(r'name="csrf" value="([a-f0-9]+)"',body).group(1);status,_,_=request(c,'/login',{'csrf':csrf,'email':identity['email'],'password':password});check('real login '+str(identity['user']),status==303)
 config,body=cfg(a);check('empty workspace gives project creation',config['project']==0 and 'name="hostname"' in body)
 host='workflow-'+secrets.token_hex(6)+'.example.invalid'
 status,_,headers=request(a,'/project-create',{'csrf':config['csrf'],'hostname':host,'return_to':'analysis-workspace','lang':'ru'});check('project created with allowed workflow return',status==303 and '/analysis-workspace?' in headers.get('Location',''))
 location=headers['Location'].removeprefix('/aivisiory');config,body=cfg(a,location);pid=int(config['project']);csrf=config['csrf'];check('created project selected',pid>0 and host in body)
 for lang in ['en','ru','ua']:
  cf,body=cfg(a,f'/analysis-workspace?project_id={pid}&lang={lang}');check('workspace SSR localization '+lang,'<html lang="'+('uk' if lang=='ua' else lang)+'"' in body and 'Warning' not in body)
 def intake(text,mode='preview'):
  status,body,_=request(a,'/url-intake',{'csrf':csrf,'project_id':pid,'urls':text,'mode':mode});assert status==200,(status,body);return json.loads(body)
 preview=intake('/one\n/two\n/one\nhttps://foreign.invalid/x');check('URL preview normalizes deduplicates and rejects foreign host',preview['valid_count']==2 and preview['duplicate_count']==1 and preview['invalid_count']==1)
 count=php('echo json_encode((int)$db->query("SELECT COUNT(*) FROM project_urls WHERE project_id='+str(pid)+'")->fetchColumn());');check('preview does not persist URLs',count==0)
 saved=intake('/one\n/two','save');check('confirmed URL list saved',saved['saved_count']==2 and saved['charged'] is False)
 check('duplicate URL save creates no duplicate rows',intake('/one\n/two','save')['saved_count']==0)
 def upload(name,content):
  boundary='----aiv'+secrets.token_hex(8);body=b''
  for key,value in {'csrf':csrf,'project_id':str(pid),'mode':'save','urls':''}.items():body+=f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'.encode()
  body+=f'--{boundary}\r\nContent-Disposition: form-data; name="file"; filename="{name}"\r\nContent-Type: application/octet-stream\r\n\r\n'.encode()+content+f'\r\n--{boundary}--\r\n'.encode()
  status,payload,_=request(a,'/url-intake',body,headers={'Content-Type':'multipart/form-data; boundary='+boundary});assert status==200,(status,payload);return json.loads(payload)
 check('real CSV upload',upload('pages.csv',f'url,note\nhttps://{host}/from-csv,hello\n'.encode())['saved_count']==1)
 check('real TXT upload',upload('pages.txt',f'https://{host}/from-txt\n'.encode())['saved_count']==1)
 buf=io.BytesIO()
 with zipfile.ZipFile(buf,'w',zipfile.ZIP_DEFLATED) as z:z.writestr('xl/worksheets/sheet1.xml',f'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>https://{host}/from-xlsx</t></is></c></row></sheetData></worksheet>')
 check('real XLSX upload',upload('pages.xlsx',buf.getvalue())['saved_count']==1)
 intake('\n'.join('/bulk-'+str(i) for i in range(45)),'save')
 status,body,_=request(a,f'/api/project-urls?project_id={pid}');page=json.loads(body);check('URL server pagination first slice',status==200 and len(page['items'])==20 and page['total']==50 and page['pages']==3)
 status,body,_=request(a,f'/api/project-urls?project_id={pid}&page=2');page2=json.loads(body);check('URL second slice has no overlap',len(page2['items'])==20 and not ({x['id'] for x in page['items']} & {x['id'] for x in page2['items']}))
 uid=int(page['items'][0]['id']);url=page['items'][0]['url'];key=secrets.token_hex(16);html='<html><head><title>Real supplied page</title></head><body><h1>Hello</h1><p>private-body-marker-'+secrets.token_hex(8)+'</p><img src="x"><script>never execute this</script></body></html>'
 payload={'csrf':csrf,'project_id':pid,'url_id':uid,'html':html,'request_key':key}
 status,body,_=request(a,'/api/local-reports',payload,True);data=json.loads(body);check('analysis persisted via real HTTP',status==201 and data['saved']['result']['metrics']['title']=='Real supplied page');rid=int(data['report_id'])
 check('real findings and recommendations together',data['saved']['result']['summary']['findings']>0 and len(data['saved']['result']['recommendations'])>0)
 check('source and billing remain honest',data['saved']['source']=='USER_SUPPLIED_HTML' and data['saved']['result']['status']=='LOCAL_ANALYSIS_NOT_LIVE' and data['charged_cents']==0 and data['billing_status']=='NOT_BILLABLE')
 status,body,_=request(a,'/api/local-reports',payload,True);repeat=json.loads(body);check('retry returns same saved report',status==200 and repeat['replayed'] is True and int(repeat['report_id'])==rid)
 bad=dict(payload,html=html+'<p>changed</p>');status,_,_=request(a,'/api/local-reports',bad,True);check('conflicting retry rejected',status==409)
 bad=dict(payload,request_key=secrets.token_hex(16),csrf='bad');status,_,_=request(a,'/api/local-reports',bad,True);check('save CSRF rejected',status==403)
 bad=dict(payload,request_key=secrets.token_hex(16),html='');status,_,_=request(a,'/api/local-reports',bad,True);check('empty HTML rejected',status==422)
 bad=dict(payload,request_key=secrets.token_hex(16),url_id=uid+999999);status,_,_=request(a,'/api/local-reports',bad,True);check('foreign URL denied',status==403)
 status,body,_=request(a,f'/api/local-reports?project_id={pid}&report_id={rid}');check('stored JSON report reopened',status==200 and json.loads(body)['result']==data['saved']['result'])
 _,body=cfg(a,f'/analysis-workspace?project_id={pid}&report_id={rid}&lang=ru');check('SSR reload contains stored evidence and action plan','Real supplied page' in body and 'Добавьте релевантное meta description' in body and f'Локальный отчёт #{rid}' in body)
 for path in [f'/analysis-workspace?project_id={pid}&report_id={rid}',f'/api/local-reports?project_id={pid}&report_id={rid}',f'/api/project-urls?project_id={pid}']:
  status,_,_=request(b,path);check('other tenant denied '+path.split('?')[0],status==403)
 status,_,_=request(a,f'/api/local-reports?project_id={pid}&report_id={rid+999999}');check('missing report is 404',status==404)
 for suffix in ['sort=id%20DESC%3BDROP%20TABLE%20users','q[]=bad','page=-1']:
  status,_,_=request(a,f'/api/local-reports?project_id={pid}&'+suffix);check('invalid report filter '+suffix,status==422)
 state=php('$q=$db->prepare("SELECT HEX(input_sha256) AS digest,report_json FROM local_page_reports WHERE id=?");$q->execute(['+str(rid)+']);echo json_encode($q->fetch());')
 check('raw HTML is not stored in report',html not in state['report_json'] and 'private-body-marker-' not in state['report_json']);check('stored input fingerprint matches original',state['digest'].lower()==hashlib.sha256((url+'\0'+html).encode()).hexdigest())
 # Two real independent PDO workers contend for the same request, not a serial HTTP server simulation.
 race_key=secrets.token_hex(16);code='require "src/Db.php";require "src/LocalAnalysis/LocalReportStore.php";$a=json_decode(getenv("AIV_LOCAL_RACE"),true);try{$r=\\AIVisiory\\LocalAnalysis\\LocalReportStore::save(\\AIVisiory\\Infrastructure\\Db::connect(),...$a);echo json_encode($r);}catch(Throwable $e){echo json_encode(["error"=>$e->getMessage()]);}'
 env=os.environ.copy();env['AIV_LOCAL_RACE']=json.dumps([created[0]['tenant'],created[0]['user'],pid,uid,html,race_key]);ps=[subprocess.Popen(['php','-r',code],cwd=ROOT,env=env,text=True,stdout=subprocess.PIPE,stderr=subprocess.PIPE) for _ in range(2)];race=[json.loads(p.communicate(timeout=20)[0]) for p in ps]
 check('concurrent save creates exactly one report',all('report_id' in x for x in race) and len({x['report_id'] for x in race})==1 and sum(x['replayed'] is False for x in race)==1)
 for i in range(21):
  sample=dict(payload,request_key=secrets.token_hex(16),html='<html><head><title>Report '+str(i)+'</title></head><body><h1>One</h1></body></html>');status,_,_=request(a,'/api/local-reports',sample,True);assert status==201
 status,body,_=request(a,f'/api/local-reports?project_id={pid}');history=json.loads(body);check('report history is server paginated without report payloads',len(history['items'])==20 and history['total']==23 and all('result' not in x and 'report_json' not in x for x in history['items']))
 status,body,_=request(a,f'/api/local-reports?project_id={pid}&page=2');history2=json.loads(body);check('report second page exact remainder',len(history2['items'])==3 and not({x['id'] for x in history['items']} & {x['id'] for x in history2['items']}))
 status,body,_=request(a,f'/api/local-reports?project_id={pid}&q=nonexistent-url');check('history search applies server-side',json.loads(body)['total']==0)
 _,body=cfg(a,f'/analysis-workspace?project_id={pid}');check('first page is SSR and includes numeric and append controls',body.count('data-list="reports"')>=2 and 'data-append="1"' in body and body.count('data-row=')==40)
 # Rate test reaches the actual configured bound; replay does not consume another slot.
 for _ in range(37):
  status,_,_=request(a,'/api/local-reports',dict(payload,request_key=secrets.token_hex(16)),True);assert status==201
 status,body,headers=request(a,'/api/local-reports',dict(payload,request_key=secrets.token_hex(16)),True);check('61st local snapshot rate limited',status==429 and headers.get('Retry-After')=='600')
 status,body,_=request(a,'/api/local-reports',payload,True);check('idempotent retry still works at rate cap',status==200 and json.loads(body)['replayed'] is True)
 state=php('$t='+str(created[0]['tenant'])+';$p='+str(pid)+';$u='+str(created[0]['user'])+';echo json_encode(["local"=>(int)$db->query("SELECT COUNT(*) FROM local_page_reports WHERE project_id=$p")->fetchColumn(),"live"=>(int)$db->query("SELECT COUNT(*) FROM seo_page_checks WHERE project_id=$p")->fetchColumn(),"balance"=>(int)$db->query("SELECT available_cents FROM wallet_accounts WHERE user_id=$u")->fetchColumn(),"ledger"=>(int)$db->query("SELECT COUNT(*) FROM wallet_ledger l JOIN wallet_accounts w ON w.id=l.wallet_id WHERE w.user_id=$u")->fetchColumn()]);')
 check('no fabricated live observations or financial mutation',state=={'local':60,'live':0,'balance':1000,'ledger':0})
 if os.getenv('AIV_TEST_JSDOM')=='YES':
  status,_,headers=request(a,'/project-create',{'csrf':csrf,'hostname':'ui-'+host,'return_to':'analysis-workspace','lang':'en'});assert status==303
  ui_path=headers['Location'].removeprefix('/aivisiory');ui_config,ui_html=cfg(a,ui_path)
  cookie='; '.join(cookie.name+'='+cookie.value for handler in a.handlers if isinstance(handler,urllib.request.HTTPCookieProcessor) for cookie in handler.cookiejar)
  node=subprocess.run(['node','tests/integration/workspace_dom_v270.cjs'],cwd=ROOT,input=json.dumps({'html':ui_html,'url':base+ui_path,'cookie':cookie,'source':str(ROOT/'public/assets/js/analysis-workspace.js')}),text=True,capture_output=True,timeout=40)
  parsed=json.loads(node.stdout);(ROOT/'audit/v270/workspace_dom.json').write_text(json.dumps(parsed,indent=2)+'\n')
  if node.returncode:print(node.stderr)
  check('actual frontend JS passes DOM + real HTTP tests',node.returncode==0 and all(x['status']=='PASS' for x in parsed['cases']))
  local_count=php('echo json_encode((int)$db->query("SELECT COUNT(*) FROM local_page_reports WHERE project_id='+str(ui_config['project'])+' ")->fetchColumn());');check('lost frontend response/retry created one DB snapshot',local_count==1)
 else:
  (ROOT/'audit/v270/workspace_dom.json').write_text(json.dumps({'status':'SKIP','scope':'optional jsdom DOM tests; not a browser','cases':[],'reason':'Set AIV_TEST_JSDOM=YES and install jsdom as a test-only dependency'},indent=2)+'\n')
 php('$db->prepare("UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE tenant_id=? AND project_id=? AND user_id=?")->execute(['+str(created[0]['tenant'])+','+str(pid)+','+str(created[0]['user'])+']);echo "null";')
 status,_,_=request(a,f'/api/local-reports?project_id={pid}&report_id={rid}');check('revoked membership cannot reopen saved reports',status==403)
 status,_,_=request(a,'/api/local-reports',payload,True);check('revoked membership cannot replay/save',status==403)
finally:
 server.terminate();server.wait(timeout=5);log.seek(0);logs=log.read();log.close()
 for identity in created:
  php('$t='+str(identity['tenant'])+';$u='+str(identity['user'])+';$db->beginTransaction();$db->exec("DELETE FROM local_page_reports WHERE tenant_id=$t");$db->exec("DELETE FROM project_urls WHERE tenant_id=$t");$db->exec("DELETE FROM project_memberships WHERE tenant_id=$t");$db->exec("DELETE FROM projects WHERE tenant_id=$t");$db->exec("DELETE FROM wallet_accounts WHERE user_id=$u");$db->exec("DELETE FROM tenant_memberships WHERE tenant_id=$t");$db->exec("DELETE FROM users WHERE id=$u");$db->exec("DELETE FROM tenants WHERE id=$t");$db->commit();echo "null";')
 out=ROOT/'audit/v270';out.mkdir(parents=True,exist_ok=True);(out/'local_workflow.json').write_text(json.dumps({'scope':'actual PHP HTTP, uploaded files and MySQL; local supplied HTML only; no live fetch, provider, payment or browser','cases':rows},indent=2)+'\n')
 if 'PHP Warning' in logs or 'PHP Fatal' in logs:raise RuntimeError('PHP runtime warnings/errors')
print(json.dumps({'passed':sum(x['status']=='PASS' for x in rows),'cases':rows}));raise SystemExit(any(x['status']=='FAIL' for x in rows))
