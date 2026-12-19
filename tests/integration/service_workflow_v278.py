#!/usr/bin/env python3
"""Real project -> URL import -> local HTML analysis -> MySQL snapshot -> SSR reopen."""
import hashlib,http.cookiejar,io,json,os,pathlib,re,secrets,socket,subprocess,tempfile,time,urllib.request,urllib.parse,urllib.error,zipfile
ROOT=pathlib.Path(__file__).resolve().parents[2]
OUT=ROOT/os.getenv('AIVISIORY_AUDIT_DIR','audit/v278');OUT.mkdir(parents=True,exist_ok=True)
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or not re.search(r'(?:^|;)dbname=aivisiory_integration_test(?:;|$)',os.getenv('AIVISIORY_DSN','')[6:]):
 print('SKIP: disposable database required');raise SystemExit(77)
rows=[];created=[]
import http.server,threading
class CaptureHandler274(http.server.BaseHTTPRequestHandler):
 mode='blocked';calls=[]
 def log_message(self,*args):pass
 def do_GET(self):
  type(self).calls.append(self.path)
  if self.path=='/robots.txt':status=200;mime='text/plain';body=b'User-agent: *\nDisallow: /' if self.mode=='blocked' else b'User-agent: *\nDisallow:'
  elif self.path=='/sitemap.xml':status=404;mime='text/plain';body=b'not found'
  elif self.path in ['/loop','/start']:status=302;mime='text/html';body=b''
  elif self.path=='/binary':status=200;mime='application/octet-stream';body=b'not html'
  else:status=404 if self.path=='/404' else 500 if self.path=='/500' else 200;mime='text/html';body=b'<html lang="en"><head><title>Fetched real fixture</title><meta name="description" content="Accurate summary"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><h1>Fixture</h1><p>private-network-body-marker</p></body></html>'
  self.send_response(status);self.send_header('Content-Type',mime)
  if self.path in ['/loop','/start']:self.send_header('Location','/loop' if self.path=='/loop' else '/end')
  self.end_headers();self.wfile.write(body)
fixture=http.server.ThreadingHTTPServer(('127.0.0.1',0),CaptureHandler274);threading.Thread(target=fixture.serve_forever,daemon=True).start()
os.environ['AIV_CAPTURE_TEST_PORT']=str(fixture.server_port)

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
 result=data['saved']['result'];diag=result['diagnostics']
 fields={'recommendation_id','project_id','url','service','category','factor','problem','evidence','data_source','severity','priority','business_impact','recommended_fix','implementation_steps','suggested_code_or_content','estimated_effort','expected_outcome','confidence','verification_method','current_status','created_at','updated_at','analysis_version'}
 check('39 explicit checks persisted and returned',len(diag['checks'])==39 and diag['version']=='diagnostic-report-20261103-metadata')
 check('23 recommendation fields persisted with real project scope',all(fields<=set(x) and x['project_id']==pid and x['url']==url for x in result['recommendations']))
 check('recommendation summary and stored issue filter agree',result['summary']['findings']==len(result['findings'])==len(result['recommendations'])==diag['summary']['issues'])
 check('no fabricated business impact or diagnostic score',all(x['score'] is None for x in diag['dimensions']) and all(x['business_impact']['revenue'] is None for x in result['recommendations']))
 check('first snapshot reports no baseline',diag['comparison']['status']=='NO_BASELINE')
 status,body,_=request(a,'/api/local-reports',payload,True);check('new format preserves HTTP idempotency',status==200 and json.loads(body)['replayed'] and int(json.loads(body)['report_id'])==rid)
 for lang,label in [('en','Extended diagnostics'),('ru','Расширенная диагностика'),('ua','Розширена діагностика')]:
  _,body=cfg(a,f'/analysis-workspace?project_id={pid}&report_id={rid}&lang={lang}');visible=re.sub(r'<script\b[^>]*>.*?</script>','',body,flags=re.S)
  check('new diagnostics localized in actual SSR content '+lang,label in visible)
 clean='<html lang="en"><head><title>Fixed real page</title><meta name="description" content="Accurate description"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><h1>Primary</h1><img src="x" alt="" width="10" height="10"></body></html>'
 fixed=dict(payload,html=clean,request_key=secrets.token_hex(16),lang='ua');status,body,_=request(a,'/api/local-reports',fixed,True);fixed_result=json.loads(body);check('corrected snapshot persisted through HTTP',status==201)
 fr=fixed_result['saved']['result'];delta=fr['diagnostics']['comparison'];check('baseline points to actual previous snapshot',delta['status']=='COMPARABLE' and delta['baseline_report_id']==rid)
 check('actual resolved issues recorded',{'HTML_LANGUAGE','MISSING_DESCRIPTION','MISSING_VIEWPORT','MISSING_ALT_ATTRIBUTE','IMAGE_DIMENSIONS'}<=set(delta['resolved_issues']) and len(delta['new_issues'])==0)
 check('decorative alt is not incorrectly flagged',fr['summary']['findings']==0 and fr['metrics']['images_missing_alt']==0)
 check('UA alias normalized without losing schema version',fr['diagnostics']['language']=='uk' and fr['diagnostics']['version']=='diagnostic-report-20261103-metadata')
 malicious=clean.replace('</head>','<link rel="canonical" href="https://a.invalid/"><link rel="canonical" href="https://b.invalid/"><meta name="robots" content="index"><meta name="googlebot" content="noindex"></head>').replace('lang="en"','lang="&lt;script&gt;alert(1)&lt;/script&gt;"')
 status,body,_=request(a,'/api/local-reports',dict(payload,html=malicious,request_key=secrets.token_hex(16)),True);bad=json.loads(body);br=bad['saved']['result'];check('canonical and restrictive robots findings survive persistence',{'CANONICAL_CONFLICT','ROBOTS_CONFLICT','NOINDEX_META'}<=set(x['code'] for x in br['findings']))
 check('index restrictions outrank cosmetic findings',br['recommendations'][0]['priority']=='P0')
 _,body=cfg(a,f'/analysis-workspace?project_id={pid}&report_id={bad["report_id"]}&lang=ru');visible=re.sub(r'<script\b[^>]*>.*?</script>','',body,flags=re.S);check('malicious evidence rendered as text, never active markup','<script>alert(1)</script>' not in visible and '&lt;script&gt;' in visible)
 # Persist a real old-format bundle, then ensure read and version-comparison remain compatible.
 legacy=php('require "src/Services/LocalPageBundle.php";$p='+str(pid)+';$u='+str(created[0]['user'])+';$t='+str(created[0]['tenant'])+';$uid='+str(uid)+';$result=\\AIVisiory\\Services\\LocalPageBundle::run(["url"=>"'+url+'","html"=>"<html><body><h1>Legacy</h1></body></html>"]);$db->prepare("INSERT INTO local_page_reports(tenant_id,project_id,url_id,user_id,request_key,input_sha256,analyzer_version,issues,report_json,created_at) VALUES(?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())")->execute([$t,$p,$uid,$u,bin2hex(random_bytes(16)),random_bytes(32),"local-bundle-v270",count($result["findings"]),json_encode($result)]);echo json_encode((int)$db->lastInsertId());')
 status,body,_=request(a,f'/api/local-reports?project_id={pid}&report_id={legacy}');check('legacy report readable after new analyzer release',status==200 and 'diagnostics' not in json.loads(body)['result'])
 status,body,_=request(a,'/api/local-reports',dict(fixed,request_key=secrets.token_hex(16)),True);last=json.loads(body);check('legacy to new version never fabricates score delta',status==201 and last['saved']['result']['diagnostics']['comparison']['status']=='NOT_COMPARABLE')
 status,_,_=request(b,f'/api/local-reports?project_id={pid}&report_id={last["report_id"]}');check('new-format report cannot cross tenant boundary',status==403)
 state=php('$p='+str(pid)+';$u='+str(created[0]['user'])+';echo json_encode(["balance"=>(int)$db->query("SELECT available_cents FROM wallet_accounts WHERE user_id=$u")->fetchColumn(),"live"=>(int)$db->query("SELECT COUNT(*) FROM seo_page_checks WHERE project_id=$p")->fetchColumn(),"ledger"=>(int)$db->query("SELECT COUNT(*) FROM wallet_ledger l JOIN wallet_accounts w ON w.id=l.wallet_id WHERE w.user_id=$u")->fetchColumn()]);')
 check('new diagnostic workflow creates neither fake live results nor charges',state=={'balance':1000,'live':0,'ledger':0})

 capture={'status':404,'observed_at':'2026-10-23T12:00:00Z','headers':{'X-Robots-Tag':'noindex'},'ttfb_ms':101,'response_ms':202}
 captured=dict(fixed,request_key=secrets.token_hex(16),http_evidence=capture)
 status,body,_=request(a,'/api/local-reports',captured,True);cr=json.loads(body);check('supplied HTTP capture persisted as unverified source',status==201 and len(cr['saved']['result']['diagnostics']['checks'])==43 and cr['saved']['result']['diagnostics']['http_metric_provenance']['ttfb_ms']['unit']=='milliseconds')
 check('HTTP status recommendation retains original capture source/date',any(x['evidence']['rule']=='HTTP_STATUS' and x['data_source']=='USER_SUPPLIED_HTTP_CAPTURE' and x['evidence']['observed_at']==capture['observed_at'] for x in cr['saved']['result']['recommendations']))
 status,body,_=request(a,'/api/local-reports',captured,True);check('identical capture retry idempotent',status==200 and json.loads(body)['replayed'])
 status,_,_=request(a,'/api/local-reports',dict(captured,http_evidence=dict(capture,status=500)),True);check('changed HTTP capture cannot reuse key',status==409)
 status,_,_=request(a,'/api/local-reports',dict(captured,request_key=secrets.token_hex(16),http_evidence=dict(capture,headers={'Authorization':'must-not-persist'})),True);check('sensitive HTTP headers rejected before persistence',status==422)
 _,body=cfg(a,f'/analysis-workspace?project_id={pid}&report_id={cr["report_id"]}&lang=ru');visible=re.sub(r'<script\b[^>]*>.*?</script>','',body,flags=re.S);check('capture units and source visible in SSR', 'milliseconds' in visible and 'USER_SUPPLIED_HTTP_CAPTURE' in visible)
 status,body,_=request(a,'/api/local-analyze',{'csrf':csrf,'project_id':pid,'service':'page_bundle','input':{'url':url,'html':malicious,'diagnostic_version':'v272','project_id':pid+9999,'lang':'ru'}},True);compat=json.loads(body);check('legacy API diagnostic opt-in binds scope on the server',status==200 and all(x['project_id']==pid for x in compat['result']['recommendations']))
 status,_,_=request(a,'/api/local-analyze',{'csrf':csrf,'project_id':pid,'service':'page_bundle','input':{'url':'https://foreign.invalid/','html':clean,'diagnostic_version':'v272'}},True);check('legacy API diagnostic opt-in rejects unrelated project host',status==422)
 status,_,headers=request(a,'/project-create',{'csrf':csrf,'hostname':'ui-'+host,'return_to':'analysis-workspace','lang':'en'});assert status==303
 ui_path=headers['Location'].removeprefix('/aivisiory');ui_config,ui_html=cfg(a,ui_path)
 if os.getenv('AIV_TEST_JSDOM')=='YES':
  cookie='; '.join(cookie.name+'='+cookie.value for handler in a.handlers if isinstance(handler,urllib.request.HTTPCookieProcessor) for cookie in handler.cookiejar)
  node=subprocess.run(['node','tests/integration/workspace_dom_v273.cjs'],cwd=ROOT,input=json.dumps({'html':ui_html,'url':base+ui_path,'cookie':cookie,'source':str(ROOT/'public/assets/js/analysis-workspace.js')}),text=True,capture_output=True,timeout=40)
  parsed=json.loads(node.stdout);(ROOT/'audit/v278/diagnostic_dom.json').write_text(json.dumps(parsed,indent=2))
  check('new frontend branches execute against real HTTP and MySQL',node.returncode==0 and all(x['status']=='PASS' for x in parsed['cases']))
  foreign_id=php('echo json_encode((int)$db->query("SELECT id FROM project_urls WHERE project_id='+str(ui_config['project'])+' ORDER BY id LIMIT 1")->fetchColumn());')
  status,_,_=request(a,'/api/local-reports',dict(payload,url_id=foreign_id,request_key=secrets.token_hex(16)),True);check('same owner cannot save another project URL under current project',status==403)
  status,_,_=request(a,f'/api/local-reports?project_id={ui_config["project"]}&report_id={rid}');check('same owner cannot read another project report with mismatched scope',status==404)
 # Supplemental crawl captures travel through actual authenticated HTTP and MySQL.
 crawl={'robots':{'status':200,'observed_at':'2026-10-23T12:00:00Z','body':'# crawl-secret-marker\nUser-agent: *\nDisallow: /'},'sitemap':{'status':200,'observed_at':'2026-10-23T12:00:00Z','body':'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>'+url+'</loc></url></urlset>'},'redirects':{'observed_at':'2026-10-23T12:00:00Z','hops':[{'url':url,'status':302,'location':url}]}}
 cp=dict(fixed,request_key=secrets.token_hex(16),crawl_evidence=crawl)
 status,body,_=request(a,'/api/local-reports',cp,True);saved_crawl=json.loads(body);check('crawl capture saved with v273 and 46 checks',status==201 and saved_crawl['saved']['result']['diagnostics']['version']=='diagnostic-report-20261103-metadata-crawl' and len(saved_crawl['saved']['result']['diagnostics']['checks'])==46)
 crawl_rid=int(saved_crawl['report_id']);recs=saved_crawl['saved']['result']['recommendations']
 check('blocking robots and redirect loop yield P0 recommendations',{'ROBOTS_ACCESS','REDIRECT_LOOP'}<=set(x['evidence']['rule'] for x in recs if x['priority']=='P0'))
 check('new recommendations preserve required fields and supplied source',all(fields<=set(x) for x in recs) and all(x['data_source']=='USER_SUPPLIED_CRAWL_CAPTURE' for x in recs if x['evidence']['rule'] in ['ROBOTS_ACCESS','REDIRECT_LOOP']))
 stored=php('$s=$db->prepare("SELECT report_json FROM local_page_reports WHERE id=?");$s->execute(['+str(crawl_rid)+']);echo json_encode($s->fetchColumn());')
 check('raw crawl bodies never persisted in MySQL','crawl-secret-marker' not in stored and '<urlset' not in stored and 'USER_SUPPLIED_CRAWL_CAPTURE' in stored)
 status,body,_=request(a,'/api/local-reports',cp,True);check('crawl retry idempotent',status==200 and json.loads(body)['replayed'])
 changed=json.loads(json.dumps(crawl));changed['robots']['body']='User-agent: *\nDisallow:'
 status,_,_=request(a,'/api/local-reports',dict(cp,crawl_evidence=changed),True);check('changed crawl cannot reuse key',status==409)
 wrong=json.loads(json.dumps(crawl));wrong['robots']['url']='https://foreign.invalid/robots.txt'
 status,_,_=request(a,'/api/local-reports',dict(cp,request_key=secrets.token_hex(16),crawl_evidence=wrong),True);check('foreign robots capture rejected',status==422)
 status,_,_=request(a,'/api/local-reports',dict(cp,request_key=secrets.token_hex(16),crawl_evidence='bad'),True);check('scalar crawl capture rejected',status==422)
 for lang in ['en','ru','ua']:
  _,body=cfg(a,f'/analysis-workspace?project_id={pid}&report_id={crawl_rid}&lang={lang}');check('crawl evidence visible in SSR '+lang,'USER_SUPPLIED_CRAWL_CAPTURE' in body and 'crawl-secret-marker' not in body and 'Warning' not in body)
 changed['redirects']['hops']=[{'url':url,'status':200}]
 status,body,_=request(a,'/api/local-reports',dict(cp,request_key=secrets.token_hex(16),crawl_evidence=changed),True);rechecked=json.loads(body);check('corrected captures resolve robots and loop using real baseline',status==201 and {'ROBOTS_ACCESS','REDIRECT_LOOP'}<=set(rechecked['saved']['result']['diagnostics']['comparison']['resolved_issues']))
 status,_,_=request(b,f'/api/local-reports?project_id={pid}&report_id={crawl_rid}');check('crawl reports enforce tenant ACL',status==403)
 status,_,_=request(a,'/api/local-analyze',{'csrf':csrf,'project_id':pid,'service':'page_bundle','input':{'url':url,'html':clean,'diagnostic_version':'v272','crawl_evidence':'bad'}},True);check('legacy endpoint invalid crawl returns 422 not 503',status==422)

 # Real local HTTP capture -> server builder -> dedicated MySQL -> authenticated workspace.
 os.environ['AIV_CAPTURE_TEST_HOST']=host
 def network_run(url_id,key=None,project_id=None):
  php('$db->exec("DELETE FROM seo_check_limits");echo "null";') # fresh test window, disposable database only
  code='require "src/NetworkAnalysis/NetworkReportStore.php";require "tests/support/loopback_transport_v273.php";echo json_encode(\\AIVisiory\\NetworkAnalysis\\NetworkReportStore::run($db,'+str(created[0]['tenant'])+','+str(created[0]['user'])+','+str(project_id or pid)+','+str(url_id)+',"'+(key or secrets.token_hex(16))+'","ru",new LoopbackTransport273((int)getenv("AIV_CAPTURE_TEST_PORT"),getenv("AIV_CAPTURE_TEST_HOST"))));'
  return php(code)
 network_key=secrets.token_hex(16);nr=network_run(uid,network_key);check('network capture actually completed',nr['state']=='COMPLETE');nid=nr['run_id']
 status,body,_=request(a,f'/api/local-reports?project_id={pid}&report_kind=network&report_id={nid}');net=json.loads(body);check('separate network report readable through authenticated HTTP',status==200 and net['result']['source']=='CONTROLLED_HTTP_TEST' and net['result']['diagnostics']['version']=='controlled-diag-20261103-meta')
 check('capture is not mislabeled as user HTML or live public site','USER_SUPPLIED_HTML' not in body and 'NETWORK_HTTP' not in body)
 check('captured robots actually produces P0',any(x['evidence']['rule']=='ROBOTS_ACCESS' and x['priority']=='P0' for x in net['result']['recommendations']))
 count_before=len(CaptureHandler274.calls);replay=network_run(uid,network_key);check('replay performs no additional HTTP requests',replay['replayed'] and replay['run_id']==nid and len(CaptureHandler274.calls)==count_before)
 raw=php('$s=$db->prepare("SELECT report_json FROM network_analysis_runs WHERE id=?");$s->execute(['+str(nid)+']);echo json_encode($s->fetchColumn());');check('fetched HTML body not retained in MySQL','private-network-body-marker' not in raw and '<html' not in raw)
 for lang in ['en','ru','ua']:
  status,body,_=request(a,f'/analysis-workspace?project_id={pid}&network_report_id={nid}&lang={lang}');check('network result SSR and language link '+lang,status==200 and 'CONTROLLED_HTTP_TEST' in body and 'network_report_id='+str(nid) in body and 'private-network-body-marker' not in body)
 status,_,_=request(b,f'/api/local-reports?project_id={pid}&report_kind=network&report_id={nid}');check('network result cross-tenant denied',status==403)
 status,_,_=request(a,f'/api/local-reports?project_id={ui_config["project"]}&report_kind=network&report_id={nid}');check('network result wrong project denied',status==404)
 status,_,_=request(a,'/api/local-reports',dict(payload,report_kind='network',request_key=secrets.token_hex(16)),True);check('customer cannot dispatch network capture via local POST',status==422)
 CaptureHandler274.mode='fixed';nr2=network_run(uid);status,body,_=request(a,f'/api/local-reports?project_id={pid}&report_kind=network&report_id={nr2["run_id"]}');net2=json.loads(body);check('actual changed robots response resolves previous finding',status==200 and 'ROBOTS_ACCESS' in net2['result']['diagnostics']['comparison']['resolved_issues'])
 for path,status_code in [('/404',404),('/500',500),('/loop',302),('/binary',200),('/start',200)]:
  intake(path,'save');target=php('$s=$db->prepare("SELECT id FROM project_urls WHERE project_id=? AND url=?");$s->execute(['+str(pid)+',"https://'+host+path+'"]);echo json_encode((int)$s->fetchColumn());')
  captured_run=network_run(target);status,body,_=request(a,f'/api/local-reports?project_id={pid}&report_kind=network&report_id={captured_run["run_id"]}');result=json.loads(body)['result'];cs={x['code']:x for x in result['diagnostics']['checks']}
  check('actual captured '+path+' status persisted',status==200 and result['diagnostics']['http_evidence']['status']==status_code)
  if path=='/loop':check('actual loop detected without fake markup results',cs['REDIRECT_LOOP']['status']=='ISSUE' and 'MISSING_TITLE' not in cs)
  if path=='/start':check('redirect report retains requested URL and final document URL',result['requested_url'].endswith('/start') and result['url'].endswith('/end'))
  if path=='/binary':check('actual binary response never diagnosed as missing title','MISSING_TITLE' not in cs and result['metrics']==[])

 # Pagination fixtures explicitly clone a CONTROLLED_HTTP_TEST report, never pretend21 independent observations.
 php('$s=$db->prepare("INSERT INTO network_analysis_runs(tenant_id,project_id,url_id,user_id,request_key,input_sha256,state,source,analyzer_version,issues,report_json,completed_at) SELECT tenant_id,project_id,url_id,user_id,?,input_sha256,state,source,analyzer_version,issues,report_json,completed_at FROM network_analysis_runs WHERE id=? AND source=\'CONTROLLED_HTTP_TEST\'");for($i=0;$i<21;$i++)$s->execute([bin2hex(random_bytes(16)),'+str(nr2['run_id'])+']);echo "null";')
 status,body,_=request(a,f'/api/local-reports?project_id={pid}&report_kind=network');np=json.loads(body);status,body,_=request(a,f'/api/local-reports?project_id={pid}&report_kind=network&page=2');np2=json.loads(body);check('network server pagination limited and disjoint',len(np['items'])==20 and len(np2['items'])==np['total']-20 and not ({x['id'] for x in np['items']} & {x['id'] for x in np2['items']}))
 if os.getenv('AIV_TEST_JSDOM')=='YES':
  status,network_html,_=request(a,f'/analysis-workspace?project_id={pid}&lang=en');cookie='; '.join(cookie.name+'='+cookie.value for handler in a.handlers if isinstance(handler,urllib.request.HTTPCookieProcessor) for cookie in handler.cookiejar)
  node=subprocess.run(['node','tests/integration/network_history_dom_v274.cjs'],cwd=ROOT,input=json.dumps({'html':network_html,'url':base+f'/analysis-workspace?project_id={pid}&lang=en','cookie':cookie,'source':str(ROOT/'public/assets/js/network-history.js'),'project':pid,'total':np['total']}),text=True,capture_output=True,timeout=40)
  dom_result=json.loads(node.stdout);(ROOT/'audit/v278/network_history_dom.json').write_text(json.dumps(dom_result,indent=2));check('network history JS executes real paged HTTP requests',node.returncode==0 and all(x['status']=='PASS' for x in dom_result['cases']))



 status,body,_=request(a,f'/api/local-reports?project_id={pid}&report_kind=network&q=%25_');check('network search escapes SQL wildcard characters',status==200 and json.loads(body)['total']==0)
 status,body,_=request(a,f'/api/local-reports?project_id={pid}&report_kind=network&state=clear&sort=oldest');filtered=json.loads(body);check('network issue filter and sorting executed in SQL',status==200 and all(x['issues']==0 for x in filtered['items']) and [x['id'] for x in filtered['items']]==sorted(x['id'] for x in filtered['items']))
 status,_,_=request(a,f'/api/local-reports?project_id={pid}&report_kind=network&sort=bad');check('network sort allowlist rejects invalid value',status==422)

 # Server rechecks membership after the network wait, before publishing any observations.
 revoke_key=secrets.token_hex(16)
 code='require "src/NetworkAnalysis/NetworkReportStore.php";require "tests/support/loopback_transport_v273.php";$transport=new class($db,'+str(pid)+','+str(created[0]['user'])+') implements \\AIVisiory\\Crawl\\HttpTransport {private $first=true;public function __construct(private $db,private $pid,private $uid){}public function get(string $url,int $maxBytes,int $timeoutMs):array {if($this->db->inTransaction())throw new LogicException("NETWORK_INSIDE_TRANSACTION");if($this->first){$this->first=false;$this->db->prepare("UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?")->execute([$this->pid,$this->uid]);}return (new LoopbackTransport273((int)getenv("AIV_CAPTURE_TEST_PORT"),getenv("AIV_CAPTURE_TEST_HOST")))->get($url,$maxBytes,$timeoutMs);}};echo json_encode(\\AIVisiory\\NetworkAnalysis\\NetworkReportStore::run($db,'+str(created[0]['tenant'])+','+str(created[0]['user'])+','+str(pid)+','+str(uid)+',"'+revoke_key+'","ru",$transport));'
 php('$db->exec("DELETE FROM seo_check_limits");echo "null";');revoked=php(code)
 php('$db->prepare("UPDATE project_memberships SET revoked_at=NULL WHERE project_id=? AND user_id=?")->execute(['+str(pid)+','+str(created[0]['user'])+']);echo "null";')
 check('membership revoked during actual HTTP never publishes report',revoked['state']=='FAILED' and revoked['error_code']=='FORBIDDEN')
 count_before=len(CaptureHandler274.calls);failed_retry=network_run(uid,revoke_key);check('failed run replay never redispatches',failed_retry['state']=='FAILED' and failed_retry['replayed'] and len(CaptureHandler274.calls)==count_before)
 conflict=php('require "src/NetworkAnalysis/NetworkReportStore.php";require "tests/support/loopback_transport_v273.php";try{\\AIVisiory\\NetworkAnalysis\\NetworkReportStore::run($db,'+str(created[0]['tenant'])+','+str(created[0]['user'])+','+str(pid)+','+str(uid)+',"'+revoke_key+'","en",new LoopbackTransport273((int)getenv("AIV_CAPTURE_TEST_PORT"),getenv("AIV_CAPTURE_TEST_HOST")));echo "null";}catch(DomainException $e){echo json_encode($e->getMessage());}')
 check('changed language cannot reuse network request key',conflict=='IDEMPOTENCY_CONFLICT')

 # A failed or interrupted request never auto-retries its transport.
 q=php('$db->prepare("UPDATE network_analysis_runs SET state=\'CAPTURING\',report_json=NULL,issues=NULL WHERE id=?")->execute(['+str(nid)+']);echo "null";')
 count_before=len(CaptureHandler274.calls);pending=network_run(uid,network_key);check('interrupted capture replay remains pending without redispatch',pending['state']=='CAPTURING' and pending['replayed'] and len(CaptureHandler274.calls)==count_before)
 check('operator diagnostic does not touch customer wallet',php('echo json_encode((int)$db->query("SELECT available_cents FROM wallet_accounts WHERE user_id='+str(created[0]['user'])+'")->fetchColumn());')==1000)

 # New page-set API uses supplied HTML, actual HTTP/PDO persistence and existing owned URL intake.
 page_set_network_calls=len(CaptureHandler274.calls)
 intake('/set-en\n/set-de','save')
 ids=php('$s=$db->prepare("SELECT id,url FROM project_urls WHERE project_id=? AND url IN (?,?) ORDER BY id");$s->execute(['+str(pid)+',"https://'+host+'/set-en","https://'+host+'/set-de"]);echo json_encode($s->fetchAll(PDO::FETCH_ASSOC));')
 en=next(x for x in ids if x['url'].endswith('/set-en'));de=next(x for x in ids if x['url'].endswith('/set-de'))
 main_text='Private primary content marker with enough useful detailed text for deterministic exact matching across the supplied pages.'
 def alternate(code,url):return '<link rel="alternate" hreflang="'+code+'" href="'+url+'">'
 links=alternate('en',en['url'])+alternate('de',de['url'])
 def set_html(text,annotations):return '<html><head>'+annotations+'</head><body><header>Shared template</header><main><p>'+text+'</p></main><script>private-set-script-marker</script></body></html>'
 pages=[{'url_id':en['id'],'html':set_html(main_text,links)},{'url_id':de['id'],'html':set_html(main_text,alternate('de',de['url']))}]
 sp={'csrf':csrf,'project_id':pid,'report_kind':'page_set','request_key':secrets.token_hex(16),'lang':'ru','pages':pages}
 status,body,_=request(a,'/api/local-reports',sp,True);sd=json.loads(body);check('page set saved by real authenticated HTTP',status==201 and sd['saved']['result']['summary']['duplicate_groups']==1);sid=sd['report_id'];sr=sd['saved']['result']
 check('missing hreflang return detected with exact target evidence',sr['pages'][0]['checks'][1]['evidence']['missing_return_urls']==[de['url']])
 check('page-set recommendations keep23 fields and source',all(fields<=set(x) and x['project_id']==pid and x['data_source']=='USER_SUPPLIED_PAGE_SET' for x in sr['recommendations']))
 check('hreflang recommendation includes reviewable return tag',any(x['evidence']['rule']=='HREFLANG_RECIPROCITY' and x['suggested_code_or_content'] and en['url'] in x['suggested_code_or_content'] for x in sr['recommendations']))
 raw=php('$s=$db->prepare("SELECT report_json FROM page_set_reports WHERE id=?");$s->execute(['+str(sid)+']);echo json_encode($s->fetchColumn());');check('normalized text and raw bodies not persisted',main_text not in raw and 'private-set-script-marker' not in raw and 'content_sha256' in raw)
 status,body,_=request(a,'/api/local-reports',sp,True);check('page-set retry idempotent',status==200 and json.loads(body)['report_id']==sid and json.loads(body)['replayed'])
 reordered=dict(sp,pages=list(reversed(pages)));status,body,_=request(a,'/api/local-reports',reordered,True);check('page ordering does not change retry identity',status==200 and json.loads(body)['report_id']==sid)
 changed=json.loads(json.dumps(pages));changed[1]['html']=set_html('A distinct translated article with genuinely different useful wording and enough detail for the reader.',links)
 status,_,_=request(a,'/api/local-reports',dict(sp,pages=changed),True);check('changed HTML cannot reuse page-set key',status==409)
 status,body,_=request(a,'/api/local-reports',dict(sp,request_key=secrets.token_hex(16),pages=changed,lang='ua'),True);fixedset=json.loads(body);check('corrected page set resolves known checks',status==201 and len(fixedset['saved']['result']['comparison']['resolved_issues'])==4 and fixedset['saved']['result']['language']=='uk')
 status,_,_=request(b,f'/api/local-reports?project_id={pid}&report_kind=page_set&report_id={sid}');check('page-set read cross-tenant forbidden',status==403)
 status,_,_=request(a,f'/api/local-reports?project_id={ui_config["project"]}&report_kind=page_set&report_id={sid}');check('page-set wrong own project returns404',status==404)
 status,body,_=request(a,'/url-intake',{'csrf':csrf,'project_id':ui_config['project'],'urls':'/scope-check','mode':'save'});assert status==200
 foreign_id=php('echo json_encode((int)$db->query("SELECT id FROM project_urls WHERE project_id='+str(ui_config['project'])+' ORDER BY id DESC LIMIT 1")->fetchColumn());')
 badpages=json.loads(json.dumps(pages));badpages[1]['url_id']=foreign_id
 status,_,_=request(a,'/api/local-reports',dict(sp,request_key=secrets.token_hex(16),pages=badpages),True);check('page-set cannot mix owned projects',status==403)
 for lang,title in [('en','Compare supplied pages'),('ru','Сравнение предоставленных страниц'),('ua','Порівняння наданих сторінок')]:
  status,body,_=request(a,f'/analysis-workspace?project_id={pid}&set_report_id={sid}&lang={lang}');check('page-set actual SSR localization '+lang,status==200 and title in body and 'USER_SUPPLIED_PAGE_SET' in body and 'set_report_id='+str(sid) in body and main_text not in body and '<link rel="alternate" hreflang="en" href="'+en['url']+'">' not in body)
 for invalid in [[pages[0]],[pages[0],pages[0]],[dict(pages[0],source='NETWORK_HTTP'),pages[1]],[dict(pages[0],url='https://foreign.invalid/'),pages[1]]]:
  status,_,_=request(a,'/api/local-reports',dict(sp,request_key=secrets.token_hex(16),pages=invalid),True);check('page-set malformed/forged inputs rejected',status==422)
 status,_,_=request(a,f'/api/local-reports?project_id={pid}&report_kind=page_set&sort=bad');check('page-set sorting allowlist',status==422)
 status,body,_=request(a,f'/api/local-reports?project_id={pid}&report_kind=page_set&q={sid}');check('page-set history server search',status==200 and len(json.loads(body)['items'])==1)
 check('page-set processing performs no fixture HTTP requests',len(CaptureHandler274.calls)==page_set_network_calls)
 check('supplied page set causes no wallet charge',php('echo json_encode((int)$db->query("SELECT available_cents FROM wallet_accounts WHERE user_id='+str(created[0]['user'])+'")->fetchColumn());')==1000)
 if os.getenv('AIV_TEST_JSDOM')=='YES':
  status,_,headers=request(a,'/project-create',{'csrf':csrf,'hostname':'set-ui-'+host,'return_to':'analysis-workspace','lang':'en'});assert status==303
  set_path=headers['Location'].removeprefix('/aivisiory');set_config,set_markup=cfg(a,set_path);cookie='; '.join(cookie.name+'='+cookie.value for handler in a.handlers if isinstance(handler,urllib.request.HTTPCookieProcessor) for cookie in handler.cookiejar)
  node=subprocess.run(['node','tests/integration/page_set_dom_v275.cjs'],cwd=ROOT,input=json.dumps({'html':set_markup,'url':base+set_path,'cookie':cookie,'source':str(ROOT/'public/assets/js/analysis-workspace.js')}),text=True,capture_output=True,timeout=50)
  dom_set=json.loads(node.stdout);(ROOT/'audit/v278/page_set_dom.json').write_text(json.dumps(dom_set,indent=2));check('page-set UI executes real saves and comparisons',node.returncode==0 and all(x['status']=='PASS' for x in dom_set['cases']))

 # Explicit history fixtures copied from one real supplied-input report for pagination coverage.
 php('$s=$db->prepare("INSERT INTO page_set_reports(tenant_id,project_id,user_id,request_key,input_sha256,scope_sha256,source,analyzer_version,issues,report_json,created_at) SELECT tenant_id,project_id,user_id,?,input_sha256,scope_sha256,source,analyzer_version,issues,report_json,UTC_TIMESTAMP() FROM page_set_reports WHERE id=?");for($i=0;$i<21;$i++)$s->execute([bin2hex(random_bytes(16)),'+str(sid)+']);echo "null";')
 status,body,_=request(a,f'/api/local-reports?project_id={pid}&report_kind=page_set');set_page=json.loads(body);status,body,_=request(a,f'/api/local-reports?project_id={pid}&report_kind=page_set&page=2');set_page2=json.loads(body);check('set history real SQL pagination bounded and disjoint',len(set_page['items'])==20 and len(set_page2['items'])==set_page['total']-20 and not ({x['id'] for x in set_page['items']} & {x['id'] for x in set_page2['items']}))
 status,body,_=request(a,f'/api/local-reports?project_id={pid}&report_kind=page_set&state=clear&sort=oldest');clearset=json.loads(body);check('set history filters and sorts on server',status==200 and all(x['issues']==0 for x in clearset['items']) and [x['id'] for x in clearset['items']]==sorted(x['id'] for x in clearset['items']))
 status,body,_=request(a,'/api/local-reports',dict(sp,request_key=secrets.token_hex(16)),True);check('page set rate limit enforced before new analysis (HTTP '+str(status)+', '+body[:160]+')',status==429)
 status,body,_=request(a,'/api/local-reports',sp,True);check('existing page-set retry still works at limit',status==200 and json.loads(body)['replayed'])
 if os.getenv('AIV_TEST_JSDOM')=='YES':
  status,hist_html,_=request(a,f'/analysis-workspace?project_id={pid}&lang=en');cookie='; '.join(cookie.name+'='+cookie.value for handler in a.handlers if isinstance(handler,urllib.request.HTTPCookieProcessor) for cookie in handler.cookiejar)
  node=subprocess.run(['node','tests/integration/page_set_history_dom_v275.cjs'],cwd=ROOT,input=json.dumps({'html':hist_html,'url':base+f'/analysis-workspace?project_id={pid}&lang=en','cookie':cookie,'source':str(ROOT/'public/assets/js/analysis-workspace.js'),'total':set_page['total']}),text=True,capture_output=True,timeout=40);hist_result=json.loads(node.stdout);(ROOT/'audit/v278/page_set_history_dom.json').write_text(json.dumps(hist_result,indent=2));check('page-set history JS executes against real HTTP',node.returncode==0 and all(x['status']=='PASS' for x in hist_result['cases']))

 # Every core registry service and all4 feature modes: actual HTTP/PDO save/read, imported input algorithms.
 service_fixture=json.loads((ROOT/'tests/fixtures/service_inputs_v276.json').read_text());service_inputs=json.loads(json.dumps(service_fixture['inputs']).replace(service_fixture['url'],url).replace('https://example.org/', 'https://'+host+'/'))
 runs={};service_cases=[]
 for service,input_data in service_inputs.items():
  if service in ['reports','fix_verification','seo_copilot']:input_data=dict(input_data,report_id=runs['page_seo'])
  spayload={'csrf':csrf,'project_id':pid,'report_kind':'service','service':service,'url_id':uid,'request_key':secrets.token_hex(16),'lang':'ru','data':input_data}
  status,body,_=request(a,'/api/local-reports',spayload,True);saved_service=json.loads(body);check('service execution persisted '+service,status==201 and saved_service['saved']['result']['status']=='PARTIAL');service_id=saved_service['report_id'];runs[service]=service_id
  status,body,_=request(a,f'/api/local-reports?project_id={pid}&report_kind=service&report_id={service_id}');stored_service=json.loads(body);check('service output reopened '+service,status==200 and stored_service['result']['service']==service and stored_service['source']!='MOCK_FIXTURE')
  check('service recommendations valid '+service,all(fields<=set(rec) and rec['project_id']==pid for rec in stored_service['result']['recommendations']))
  service_cases.append({'service':service,'status':'PASS','scope':'provided data algorithms + actual HTTP/PDO; live provider/commercial/full factor certification excluded'})
  if service=='page_seo':first_payload=spayload
 (OUT/'service_cases.json').write_text(json.dumps(service_cases,indent=2))
 status,body,_=request(a,'/api/local-reports',first_payload,True);check('service replay no duplicate run',status==200 and json.loads(body)['replayed'] and json.loads(body)['report_id']==runs['page_seo'])
 status,_,_=request(a,'/api/local-reports',dict(first_payload,data={'html':'<html><body>changed</body></html>'}),True);check('changed service input conflicts with old key',status==409)
 status,_,_=request(b,f'/api/local-reports?project_id={pid}&report_kind=service&report_id={runs["page_seo"]}');check('service report cross-tenant denied',status==403)
 status,_,_=request(a,f'/api/local-reports?project_id={ui_config["project"]}&report_kind=service&report_id={runs["page_seo"]}');check('service report wrong project denied',status==404)
 status,_,_=request(a,'/api/local-reports',dict(first_payload,request_key=secrets.token_hex(16),url_id=foreign_id),True);check('service URL ownership enforced',status==403)
 status,_,_=request(a,'/api/local-reports',dict(first_payload,request_key=secrets.token_hex(16),data={'api_key':'must-not-be-stored'}),True);check('service secret fields rejected',status==422)
 status,_,_=request(a,'/api/local-reports',dict(first_payload,request_key=secrets.token_hex(16),service='reports',data={'report_id':runs['page_seo']},project_id=ui_config['project'],url_id=foreign_id),True);check('report export cannot bind foreign project data',status==404)
 status,body,_=request(a,'/api/local-reports',dict(first_payload,request_key=secrets.token_hex(16),service='gsc',data={}),True);check('missing provider has no invented metrics',status==201 and json.loads(body)['saved']['result']['status']=='NEEDS_CONNECTION' and not json.loads(body)['saved']['result']['metrics'])
 for lang in ['en','ru','ua']:
  status,body,_=request(a,f'/analysis-workspace?project_id={pid}&service_report_id={runs["page_seo"]}&lang={lang}');check('service report localized SSR '+lang,status==200 and 'USER_SUPPLIED_HTML' in body and 'service_report_id='+str(runs['page_seo']) in body)
 status,body,_=request(a,f'/api/local-reports?project_id={pid}&report_kind=service');s1=json.loads(body);status,body,_=request(a,f'/api/local-reports?project_id={pid}&report_kind=service&page=2');s2=json.loads(body);check('all service history pagination bounded',len(s1['items'])==20 and len(s2['items'])==s1['total']-20 and not ({x['id'] for x in s1['items']} & {x['id'] for x in s2['items']}))
 status,body,_=request(a,f'/api/local-reports?project_id={pid}&report_kind=service&service=gsc');check('service history filters in SQL',status==200 and all(x['service_id']=='gsc' for x in json.loads(body)['items']))
 status,body,_=request(a,f'/api/local-reports?project_id={pid}&report_kind=service&q=%27%20OR%201%3D1--');injected=json.loads(body);check('service history SQL injection string cannot widen results',status==200 and injected['total']==0 and injected['items']==[])
 status,body,_=request(a,f'/api/local-reports?project_id={pid}&report_kind=page_set&q=%27%20OR%201%3D1--');injected_set=json.loads(body);check('page-set history SQL injection string cannot widen results',status==200 and injected_set['total']==0 and injected_set['items']==[])
 status,_,_=request(a,f'/api/local-reports?project_id={pid}&report_kind=service&sort=id%3BDROP%20TABLE%20users');check('report sort SQL injection rejected by allowlist',status==422)
 if os.getenv('AIV_TEST_JSDOM')=='YES':
  status,service_html,_=request(a,f'/analysis-workspace?project_id={pid}&lang=en');cookie='; '.join(cookie.name+'='+cookie.value for handler in a.handlers if isinstance(handler,urllib.request.HTTPCookieProcessor) for cookie in handler.cookiejar)
  node=subprocess.run(['node','tests/integration/service_dom_v276.cjs'],cwd=ROOT,input=json.dumps({'html':service_html,'url':base+f'/analysis-workspace?project_id={pid}&lang=en','cookie':cookie,'source':str(ROOT/'public/assets/js/service-workbench.js'),'total':s1['total']}),text=True,capture_output=True,timeout=40)
  dom_service=json.loads(node.stdout);(ROOT/'audit/v278/service_dom.json').write_text(json.dumps(dom_service,indent=2));check('new service JavaScript operates real HTTP and SQL',node.returncode==0 and all(x['status']=='PASS' for x in dom_service['cases']))
 # PDF endpoint bytes are validated without decoding as UTF-8.
 pdf_url=base+f'/api/local-reports?project_id={pid}&report_kind=service&report_id={runs["page_seo"]}&format=pdf&lang=ru'
 pdf_response=a.open(pdf_url);pdf_bytes=pdf_response.read();check('authenticated PHP PDF endpoint returns real document',pdf_response.status==200 and pdf_response.headers.get_content_type()=='application/pdf' and pdf_bytes.startswith(b'%PDF-1.4') and pdf_bytes.endswith(b'%%EOF\n'))
 (ROOT/'audit/v278/service_export_test.pdf').write_bytes(pdf_bytes)
 duplicate_alert={'csrf':csrf,'project_id':pid,'report_kind':'service','service':'monitoring','url_id':uid,'request_key':secrets.token_hex(16),'data':service_inputs['monitoring']};status,body,_=request(a,'/api/local-reports',duplicate_alert,True);check('monitor alert persisted with deduplication',status==201 and php('echo json_encode((int)$db->query("SELECT COUNT(*) FROM service_alerts WHERE project_id='+str(pid)+'")->fetchColumn());')==1)
 scheduled={'csrf':csrf,'project_id':pid,'report_kind':'service','service':'monitoring','url_id':uid,'request_key':secrets.token_hex(16),'data':{'schedule':{'rule_key':'gsc-low','source_service':'gsc','interval_seconds':60},'rules':[{'id':'low','metric':'clicks','operator':'lt','threshold':1000}]}}
 status,body,_=request(a,'/api/local-reports',scheduled,True);check('monitor schedule persisted',status==201)
 # Latest gsc is intentionally missing: unknown metrics must not generate alerts.
 worker=php('require "src/ServiceWorkbench/MonitorWorker.php";echo json_encode(\\AIVisiory\\ServiceWorkbench\\MonitorWorker::tick($db));')
 check('worker evaluates saved reports without invented readings',worker['state']=='EVALUATED' and worker['new_alerts']==0 and worker['not_measured_rules']==['low'])
 check('worker respects due time',php('require "src/ServiceWorkbench/MonitorWorker.php";echo json_encode(\\AIVisiory\\ServiceWorkbench\\MonitorWorker::tick($db));')['state']=='IDLE')
 php('$db->exec("UPDATE service_monitor_rules SET next_due_at=UTC_TIMESTAMP() WHERE project_id='+str(pid)+'");echo "null";')
 check('worker skips unchanged source',php('require "src/ServiceWorkbench/MonitorWorker.php";echo json_encode(\\AIVisiory\\ServiceWorkbench\\MonitorWorker::tick($db));')['state']=='NO_NEW_SOURCE')
 status,body,_=request(a,f'/api/local-reports?project_id={pid}&report_kind=service&monitor_action=rules');monitor_rules=json.loads(body);check('monitor owner reads saved rules',status==200 and len(monitor_rules['items'])==1);mid=monitor_rules['items'][0]['id']
 toggle={'csrf':csrf,'project_id':pid,'report_kind':'service','monitor_action':'toggle','monitor_id':mid,'enabled':False}
 status,body,_=request(a,'/api/local-reports',toggle,True);check('monitor can be paused',status==200 and not json.loads(body)['enabled'])
 check('paused monitor worker idle',php('require "src/ServiceWorkbench/MonitorWorker.php";echo json_encode(\\AIVisiory\\ServiceWorkbench\\MonitorWorker::tick($db));')['state']=='IDLE')
 status,body,_=request(a,'/api/local-reports',dict(toggle,enabled=True),True);check('monitor can be resumed',status==200 and json.loads(body)['enabled'])
 status,_,_=request(b,f'/api/local-reports?project_id={pid}&report_kind=service&monitor_action=alerts');check('monitor alerts cross tenant denied',status==403)
 status,_,_=request(a,'/api/local-reports',dict(toggle,project_id=ui_config['project']),True);check('monitor toggle wrong project denied',status==404)
 status,_,_=request(a,'/api/local-reports',dict(toggle,enabled='true'),True);check('monitor toggle boolean enforced',status==422)
 status,_,_=request(a,'/api/local-reports',dict(first_payload,service='gsc',data=service_inputs['gsc'],request_key=secrets.token_hex(16)),True);check('fresh measured GSC saved for worker',status==201)
 worker=php('require "src/ServiceWorkbench/MonitorWorker.php";echo json_encode(\\AIVisiory\\ServiceWorkbench\\MonitorWorker::tick($db));');check('worker creates real local alert from measured source',worker['state']=='EVALUATED' and worker['new_alerts']==1)
 status,body,_=request(a,f'/api/local-reports?project_id={pid}&report_kind=service&monitor_action=alerts');alerts=json.loads(body);check('project reads source-bound local alerts',status==200 and alerts['items'][0]['evidence']['source_run_id'] and alerts['items'][0]['delivery_state']=='LOCAL_ONLY_NOT_DELIVERED')
 php('$db->exec("UPDATE service_monitor_rules SET next_due_at=UTC_TIMESTAMP() WHERE project_id='+str(pid)+'");echo "null";')
 worker=php('require "src/ServiceWorkbench/MonitorWorker.php";echo json_encode(\\AIVisiory\\ServiceWorkbench\\MonitorWorker::tick($db));');check('worker does not repeat alert for unchanged source',worker['state']=='NO_NEW_SOURCE' and worker['new_alerts']==0)
 if os.getenv('AIV_TEST_JSDOM')=='YES':
  status,monitor_html,_=request(a,f'/analysis-workspace?project_id={pid}&lang=en');cookie='; '.join(cookie.name+'='+cookie.value for handler in a.handlers if isinstance(handler,urllib.request.HTTPCookieProcessor) for cookie in handler.cookiejar)
  node=subprocess.run(['node','tests/integration/monitoring_dom_v278.cjs'],cwd=ROOT,input=json.dumps({'html':monitor_html,'url':base+f'/analysis-workspace?project_id={pid}&lang=en','cookie':cookie,'source':str(ROOT/'public/assets/js/monitoring.js')}),text=True,capture_output=True,timeout=40)
  dom_monitor=json.loads(node.stdout);(ROOT/'audit/v278/monitoring_dom.json').write_text(json.dumps(dom_monitor,indent=2));check('monitoring UI real HTTP save retry pause resume and alerts',node.returncode==0 and all(x['status']=='PASS' for x in dom_monitor['cases']))
 check('service operations do not mutate wallets',php('echo json_encode((int)$db->query("SELECT available_cents FROM wallet_accounts WHERE user_id='+str(created[0]['user'])+'")->fetchColumn());')==1000)

finally:
 fixture.shutdown();fixture.server_close();server.terminate();server.wait(timeout=5);log.seek(0);logs=log.read();log.close()
 for identity in created:
  php('$t='+str(identity['tenant'])+';$u='+str(identity['user'])+';$db->beginTransaction();$db->exec("DELETE FROM service_monitor_rules WHERE tenant_id=$t");$db->exec("DELETE FROM service_alerts WHERE tenant_id=$t");$db->exec("DELETE FROM service_runs WHERE tenant_id=$t");$db->exec("DELETE FROM page_set_reports WHERE tenant_id=$t");$db->exec("DELETE FROM network_analysis_runs WHERE tenant_id=$t");$db->exec("DELETE FROM local_page_reports WHERE tenant_id=$t");$db->exec("DELETE FROM project_urls WHERE tenant_id=$t");$db->exec("DELETE FROM project_memberships WHERE tenant_id=$t");$db->exec("DELETE FROM projects WHERE tenant_id=$t");$db->exec("DELETE FROM wallet_accounts WHERE user_id=$u");$db->exec("DELETE FROM tenant_memberships WHERE tenant_id=$t");$db->exec("DELETE FROM users WHERE id=$u");$db->exec("DELETE FROM tenants WHERE id=$t");$db->commit();echo "null";')
 out=OUT;out.mkdir(parents=True,exist_ok=True);(out/'diagnostic_workflow.json').write_text(json.dumps({'scope':'actual PHP HTTP, uploaded files and MySQL; local supplied HTML only; no live fetch, provider, payment or browser','cases':rows},indent=2)+'\n')
 if 'PHP Warning' in logs or 'PHP Fatal' in logs:raise RuntimeError('PHP runtime warnings/errors')
print(json.dumps({'passed':sum(x['status']=='PASS' for x in rows),'cases':rows}));raise SystemExit(any(x['status']=='FAIL' for x in rows))
