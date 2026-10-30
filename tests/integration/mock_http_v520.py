#!/usr/bin/env python3
"""Real HTTP customer quote/consent/expiry/run/refund/review and privileged operator UI."""
import os,pathlib,json,secrets,subprocess,tempfile,socket,time,re,urllib.request,urllib.parse,urllib.error,http.cookiejar
r=pathlib.Path(__file__).resolve().parents[2];out=r/'verification/v520';checks=[];ids=None
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or 'dbname=aivisiory_integration_test;' not in os.getenv('AIVISIORY_DSN',''):raise SystemExit(77)
env=os.environ.copy();env.update(AIVISIORY_ENABLE_MOCK_WORKFLOW='YES',AIVISIORY_MOCK_QUOTE_TTL='2',AIV517_PASSWORD=secrets.token_hex(20),AIVISIORY_PLATFORM_ENCRYPTION_KEY=secrets.token_hex(32),AIVISIORY_RATE_SECRET=secrets.token_hex(32));secret='JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'
def php(code):
 p=subprocess.run(['php'],input='<?php require "src/Db.php";require "src/Platform/PlatformAuth.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();'+code,cwd=r,env=env,capture_output=True,text=True,timeout=30)
 if p.returncode:raise RuntimeError('PHP_HELPER_FAILED '+str(re.findall(r'(?:Exception|Error): ([A-Z_]+)',p.stdout+p.stderr)))
 return json.loads(p.stdout)
def check(name,value):
 checks.append({'name':name,'status':'PASS' if value else 'FAIL'})
 if not value:raise AssertionError(name)
class NoRedirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,*a,**kw):return None
def client():return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),NoRedirect())
c=client();auditor=client();operator=client();guest=client();sock=socket.socket();sock.bind(('127.0.0.1',0));port=sock.getsockname()[1];sock.close();base=f'http://127.0.0.1:{port}/aivisiory';log=tempfile.TemporaryFile(mode='w+');server=None
seed=r'''$tag=bin2hex(random_bytes(8));$db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['DEMO HTTP '.$tag]);$t=(int)$db->lastInsertId();$email='customer-'.$tag.'@example.invalid';$db->prepare('INSERT INTO users(email,password_hash) VALUES(?,?)')->execute([$email,password_hash(getenv('AIV517_PASSWORD'),PASSWORD_DEFAULT)]);$u=(int)$db->lastInsertId();$db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$t,$u]);$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,'example.org']);$p=(int)$db->lastInsertId();$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p,$u]);$admins=[];foreach(['operator','auditor'] as $role){$mail=$role.'-'.$tag.'@example.invalid';$db->prepare('INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role) VALUES(?,?,?,?)')->execute([$mail,password_hash(getenv('AIV517_PASSWORD'),PASSWORD_DEFAULT),\AIVisiory\Platform\PlatformAuth::encryptSecret('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'),$role]);$admins[$role]=['id'=>(int)$db->lastInsertId(),'email'=>$mail];}echo json_encode(['tenant'=>$t,'user'=>$u,'project'=>$p,'email'=>$email,'admins'=>$admins]);'''
def request(who,path,data=None,isjson=False):
 body=json.dumps(data).encode() if isjson else urllib.parse.urlencode(data).encode() if data is not None else None;headers={'Content-Type':'application/json'} if isjson else {}
 try:resp=who.open(urllib.request.Request(base+path,data=body,headers=headers),timeout=25)
 except urllib.error.HTTPError as e:resp=e
 return resp.status,resp.read().decode(),resp.headers
def csrf(body):return re.search(r'name="csrf" value="([a-f0-9]+)"',body).group(1)
def api(action,job=None,**extra):
 payload={'action':action,'csrf':token,'project_id':ids['project'],**extra}
 if job:payload['job_id']=job
 status,body,_=request(c,'/api/offline-jobs',payload,True);return status,json.loads(body)
def new_job():
 status,body,_=request(c,'/api/local-reports',{'csrf':token,'project_id':ids['project'],'report_kind':'service','service':'keyword_research','data':fixture,'request_key':secrets.token_hex(16),'lang':'en'},True);assert status==201,(status,body)
 status,job=api('from_report',report_id=json.loads(body)['report_id'],data=fixture,lang='en');assert status==200;return job['job']['job_id']
def quote(job):
 status,body,_=request(c,'/api/job-billing',{'action':'quote','csrf':token,'project_id':ids['project'],'job_id':job,'client_price_cents':1},True);assert status==200,(status,body);return json.loads(body)
def confirm(job,q):return request(c,'/api/job-billing',{'action':'confirm','csrf':token,'project_id':ids['project'],'job_id':job,'confirmation_token':q['confirmation_token']},True)
def status_job(job):
 status,body,_=request(c,'/api/offline-jobs?'+urllib.parse.urlencode({'project_id':ids['project'],'job_id':job,'include_result':'1'}));assert status==200;return json.loads(body)
try:
 ids=php(seed);fixture=json.loads((r/'tests/fixtures/service_inputs_v276.json').read_text())['inputs']['keyword_research'];server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(r/'public'),str(r/'scripts/dev_router.php')],cwd=r,env=env,stdout=log,stderr=log)
 for _ in range(50):
  try:socket.create_connection(('127.0.0.1',port),.2).close();break
  except OSError:time.sleep(.1)
 check('guest cannot view operator refunds',request(guest,'/admin/refunds')[0]==401)
 status,body,_=request(c,'/login');check('customer login',request(c,'/login',{'csrf':csrf(body),'email':ids['email'],'password':env['AIV517_PASSWORD']})[0]==303)
 status,body,_=request(c,'/analysis-workspace?project_id='+str(ids['project']));cfg=json.loads(re.search(r'id="workspace-config">(.*?)</script>',body,re.S).group(1));token=cfg['csrf'];check('test mode explicitly disclosed by server',cfg['mock_enabled'])
 check('customer cannot enter operator UI',request(c,'/admin/refunds')[0]==401)
 check('fund mock wallet',api('fund_mock_wallet')[1]['credited_cents']==5000);check('fund mock wallet replay',api('fund_mock_wallet')[1]['replayed'])
 job=new_job();q=quote(job);check('mock server price cannot be replaced by client',q['mock'] and q['quote']['client_price_cents']==125)
 check('missing explicit signed confirmation rejected',request(c,'/api/job-billing',{'action':'confirm','csrf':token,'project_id':ids['project'],'job_id':job},True)[0]==422)
 time.sleep(2.1);check('expired signed quote rejected',confirm(job,q)[0]==409)
 q=quote(job);check('signed consent reserves',confirm(job,q)[0]==200);check('confirm replay',json.loads(confirm(job,q)[1])['reservation']['replayed'])
 check('real mock HTTP execution',api('run_mock',job)[1]['status']=='SUCCEEDED');data=status_job(job);check('persisted result and actual charge shown',data['charged_cents']==125 and bool(data['result']))
 op=php('$q=$db->prepare("SELECT operation_id FROM offline_job_billing_links WHERE user_id=? AND project_id=? AND job_id=?");$q->execute(['+str(ids['user'])+','+str(ids['project'])+','+json.dumps(job)+']);echo json_encode((int)$q->fetchColumn());')
 for role,who in [('auditor',auditor),('operator',operator)]:
  status,body,_=request(who,'/admin/login');code=php(r'echo json_encode(\AIVisiory\Platform\PlatformAuth::totp("'+secret+'",intdiv(time(),30)));');check(role+' authenticates using password and TOTP',request(who,'/admin/login',{'csrf':csrf(body),'email':ids['admins'][role]['email'],'password':env['AIV517_PASSWORD'],'totp':code,'lang':'en'})[0]==303)
 status,body,_=request(auditor,'/admin/refunds?operation_id='+str(op)+'&lang=en');check('auditor reads but has no refund form',status==200 and 'id="operator-refund-form"' not in body);check('auditor forged write denied',request(auditor,'/admin/refunds',{'csrf':'bad','operation_id':op,'action':'refund'})[0]==403)
 status,body,_=request(operator,'/admin/refunds?operation_id='+str(op)+'&lang=en');formtoken=csrf(body);key=re.search(r'name="request_key" value="([a-f0-9]+)"',body).group(1);payload={'csrf':formtoken,'request_key':key,'operation_id':op,'amount':'0.50','reason':'Synthetic customer refund reason','confirm':'yes','action':'refund','lang':'en'}
 bad={**payload,'confirm':''};check('operator confirmation required',request(operator,'/admin/refunds',bad)[0]==422);check('operator amount is exact cents',request(operator,'/admin/refunds',payload)[0]==303);check('double submit is idempotent',request(operator,'/admin/refunds',payload)[0]==303)
 data=status_job(job);check('partial refund scoped to customer job',data['refunded_cents']==50 and data['net_charged_cents']==75 and len(data['refund_history'])==1)
 request(operator,'/admin/refunds',{**payload,'request_key':secrets.token_hex(16),'amount':'0.75','reason':'Synthetic remaining refund reason'});data=status_job(job);check('full refund visible in history',data['refunded_cents']==125 and data['net_charged_cents']==0)
 status,body,_=request(c,'/api/offline-jobs?'+urllib.parse.urlencode({'action':'list','project_id':ids['project'],'status':'REFUNDED'}));check('refunded job list filter',status==200 and json.loads(body)['items'][0]['job_id']==job)
 review=new_job();check('review quote consent',confirm(review,quote(review))[0]==200);check('mock uncertain result requires review',api('review_mock',review)[1]['billing_status']=='REVIEW_REQUIRED')
 op2=php('$q=$db->prepare("SELECT operation_id FROM offline_job_billing_links WHERE user_id=? AND project_id=? AND job_id=?");$q->execute(['+str(ids['user'])+','+str(ids['project'])+','+json.dumps(review)+']);echo json_encode((int)$q->fetchColumn());')
 status,body,_=request(operator,'/admin/refunds?operation_id='+str(op2)+'&lang=en');p={'csrf':csrf(body),'request_key':secrets.token_hex(16),'operation_id':op2,'reason':'Verified terminal simulated failure','confirm':'yes','action':'reconcile','lang':'en'};check('operator terminal review resolution',request(operator,'/admin/refunds',p)[0]==303);check('review reserve released',status_job(review)['billing_status']=='CANCELLED')
 status,body,_=request(operator,'/admin/refunds?operation_id='+str(op)+'&lang=en');check('audit reasons and actions persisted','Synthetic customer refund reason' in body and 'Synthetic remaining refund reason' in body)
 status,body,_=request(operator,'/admin/refunds?operation_id='+str(op)+'&lang=en');check('fully refunded operation has no actionable form','id="operator-refund-form"' not in body)
 status,body,_=request(operator,'/admin/refunds?operation_id='+str(op2)+'&lang=en');check('cancelled operation has no reconcile form','id="operator-refund-form"' not in body)
 status,body,_=request(auditor,'/admin/refunds?'+urllib.parse.urlencode({'q':ids['email'],'lang':'en','page':999999}));check('filtered operator list clamps oversized page',status==200 and ids['email'] in body and 'aria-label="Operations navigation"' in body)
 check('array search filter is rejected',request(operator,'/admin/refunds?q%5B%5D=x')[0]==400)
 check('invalid state filter is rejected',request(operator,'/admin/refunds?state=UNKNOWN')[0]==400)
 check('invalid page filter is rejected',request(operator,'/admin/refunds?page=-1')[0]==400)
 status,body,_=request(operator,'/admin/refunds?'+urllib.parse.urlencode({'operation_id':op,'audit_q':'remaining','lang':'en'}));check('audit reason search narrows entries',status==200 and 'Synthetic remaining refund reason' in body and 'Synthetic customer refund reason' not in body)
 status,body,_=request(operator,'/admin/refunds?'+urllib.parse.urlencode({'q':"%_\\' OR 1=1 --",'lang':'en'}));check('search metacharacters stay literal',status==200 and 'No charged or review operations.' in body)

 def imp(action,**data):
  status,body,_=request(c,'/api/batch-imports',{'project_id':ids['project'],'csrf':token,'action':action,**data},True);return status,json.loads(body)
 check('guest cannot read batch imports',request(guest,'/api/batch-imports?project_id='+str(ids['project'])+'&action=list')[0]==401)
 check('batch importer page is authenticated',request(c,'/batch-imports?project_id='+str(ids['project'])+'&lang=ru')[0]==200)
 meta={'start':'2026-10-01','end':'2026-10-31'};key=secrets.token_hex(16)
 check('batch CSRF enforced',request(c,'/api/batch-imports',{'project_id':ids['project'],'csrf':'bad','action':'create','service':'gsc','metadata':meta,'request_key':key},True)[0]==403)
 status,session=imp('create',service='gsc',metadata=meta,request_key=key);check('create import through real HTTP',status==200 and session['state']=='OPEN');bid=session['id']
 check('create replay through HTTP',imp('create',service='gsc',metadata=meta,request_key=key)[1]['replayed'])
 check('changed manifest through HTTP rejected',imp('create',service='gsc',metadata={**meta,'end':'2026-10-30'},request_key=key)[0]==409)
 def rows(start,n):return [{'date':'2026-10-20','query':'query'+str(i),'url':'https://example.org/p'+str(i),'clicks':1,'impressions':2,'position':3} for i in range(start,start+n)]
 check('append first500 rows',imp('append',id=bid,sequence=0,payload={'rows':rows(0,500)})[1]['rows']==500)
 check('lost append response safely retried',imp('append',id=bid,sequence=0,payload={'rows':rows(0,500)})[1]['replayed'])
 check('cross batch duplicate HTTP409',imp('append',id=bid,sequence=1,payload={'rows':rows(0,1)})[0]==409)
 check('sequence gap HTTP409',imp('append',id=bid,sequence=2,payload={'rows':rows(500,1)})[0]==409)
 check('append second500 rows',imp('append',id=bid,sequence=1,payload={'rows':rows(500,500)})[1]['rows']==1000)
 check('append beyond legacy1000 limit',imp('append',id=bid,sequence=2,payload={'rows':rows(1000,201)})[1]['rows']==1201)
 check('finish requires explicit completion counts',imp('finish',id=bid)[0]==422)
 check('stale finish counters rejected',imp('finish',id=bid,expected_rows=1000,expected_sequence=2)[0]==409)
 status,done=imp('finish',id=bid,expected_rows=1201,expected_sequence=3);check('HTTP finalize persists report',status==200 and done['report_id']>0)
 check('HTTP finalize replay same report',imp('finish',id=bid,expected_rows=1201,expected_sequence=3)[1]['report_id']==done['report_id'])
 status,body,_=request(c,'/api/local-reports?'+urllib.parse.urlencode({'report_kind':'service','project_id':ids['project'],'report_id':done['report_id']}));report=json.loads(body);check('HTTP bulk report independent totals',status==200 and report['result']['metrics']['clicks']==1201 and report['result']['metrics']['impressions']==2402)
 check('HTTP report discloses20row preview',len(report['result']['detail']['preview_rows'])==20 and report['result']['detail']['import']['rows']==1201)
 check('large request HTTP413',imp('append',id=bid,sequence=4,payload={'csv':'x'*600001})[0]==413)
 status,body,_=request(c,'/api/batch-imports?'+urllib.parse.urlencode({'action':'list','project_id':ids['project']}));check('import list restores selected session',status==200 and any(s['id']==bid for s in json.loads(body)['items']))
 status,temp=imp('create',service='gsc',metadata=meta,request_key=secrets.token_hex(16));check('cancel incomplete import',imp('cancel',id=temp['id'])[1]['state']=='CANCELLED');check('cancel prevents append',imp('append',id=temp['id'],sequence=0,payload={'rows':rows(0,1)})[0]==409)

 header={'provider':'google_gsc','period':meta,'request_context':{'property':'sc-domain:example.org','timezone':'Europe/Kyiv','dimensions':['date','query','page'],'sampled':False,'complete':True},'response':{'rowCount':1201,'rows':[]}}
 status,probe=imp('inspect',service='gsc',native={'header':header,'rows':1201});check('native inspect authenticates and preserves global completeness',status==200 and probe['metadata']['_source_context']['complete'] is True)
 nmeta={**meta,'_source_context':probe['metadata']['_source_context'],'native':{'header':header,'rows':1201}};status,native=imp('create',service='gsc',metadata=nmeta,request_key=secrets.token_hex(16));check('native import creates through HTTP',status==200);nid=native['id']
 def native_rows(start,n):return [{'keys':['2026-10-20','query'+str(i),'https://example.org/n'+str(i)],'clicks':1,'impressions':2,'position':3} for i in range(start,start+n)]
 check('native first500 HTTP',imp('append',id=nid,sequence=0,payload={'native':{'header':header,'rows':native_rows(0,500),'file_rows':1201}})[1]['rows']==500)
 check('native premature finish is refused',imp('finish',id=nid,expected_rows=500,expected_sequence=1)[1].get('error')=='NATIVE_FILE_INCOMPLETE')
 changed={**header,'request_context':{**header['request_context'],'filters':{'device':'desktop'}}};check('native context change HTTP409',imp('append',id=nid,sequence=0,payload={'native':{'header':changed,'rows':native_rows(0,500),'file_rows':1201}})[0]==409)
 check('native canonical substitution HTTP422',imp('append',id=nid,sequence=1,payload={'rows':rows(500,1)})[0]==422)
 imp('append',id=nid,sequence=1,payload={'native':{'header':header,'rows':native_rows(500,500),'file_rows':1201}});imp('append',id=nid,sequence=2,payload={'native':{'header':header,'rows':native_rows(1000,201),'file_rows':1201}});status,ndone=imp('finish',id=nid,expected_rows=1201,expected_sequence=3);check('native full file HTTP report',status==200 and ndone['report_id']>0)
 status,body,_=request(c,'/api/local-reports?'+urllib.parse.urlencode({'report_kind':'service','project_id':ids['project'],'report_id':ndone['report_id']}));native_report=json.loads(body)['result'];check('native full file totals and context HTTP',native_report['metrics']['clicks']==1201 and native_report['metric_provenance']['clicks']['sample_scope']['source_context']['complete'] is True)
 bad={**header,'response':{'rowCount':1200,'rows':[]}};check('native file larger than declared total HTTP422',imp('inspect',service='gsc',native={'header':bad,'rows':1201})[0]==422)
 partial={**header,'response':{'rowCount':2000,'rows':[]}};check('native partial export remains incomplete',imp('inspect',service='gsc',native={'header':partial,'rows':1201})[1]['metadata']['_source_context']['complete'] is False)
 check('native inspect does not bypass project access',request(c,'/api/batch-imports',{'project_id':ids['project']+999999,'csrf':token,'action':'inspect','service':'gsc','native':{'header':header,'rows':1201}},True)[0]==403)

 paged={**header,'request_context':{**header['request_context'],'startRow':1}};check('native pagination offset stays incomplete',imp('inspect',service='gsc',native={'header':paged,'rows':1201})[1]['metadata']['_source_context']['complete'] is False)

finally:
 if server:server.terminate();server.wait(timeout=5)
 if ids:
  env['AIV517_IDS']=json.dumps(ids)
  php('''$x=json_decode(getenv('AIV517_IDS'),true);$q=$db->prepare('SELECT id FROM wallet_accounts WHERE user_id=?');$q->execute([$x['user']]);$wid=$q->fetchColumn();if($wid){$db->prepare('DELETE a FROM operator_wallet_actions a JOIN billable_operations o ON o.id=a.operation_id WHERE o.wallet_id=?')->execute([$wid]);$db->prepare('DELETE FROM offline_job_billing_links WHERE user_id=?')->execute([$x['user']]);foreach(['wallet_reconciliation_audit','wallet_ledger','billable_operations','wallet_topups'] as $t)$db->prepare('DELETE FROM '.$t.' WHERE wallet_id=?')->execute([$wid]);$db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$wid]);}foreach(['service_import_sessions','offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_jobs','service_runs','project_memberships'] as $t)$db->prepare('DELETE FROM '.$t.' WHERE project_id=?')->execute([$x['project']]);$db->prepare('DELETE FROM projects WHERE id=?')->execute([$x['project']]);$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$x['tenant']]);$db->prepare('DELETE FROM users WHERE id=?')->execute([$x['user']]);$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$x['tenant']]);foreach($x['admins'] as $a){$db->prepare('DELETE FROM platform_admin_audit WHERE admin_id=?')->execute([$a['id']]);$db->prepare('DELETE FROM platform_administrators WHERE id=?')->execute([$a['id']]);}echo 'null';''')
 (out/'mock-http.json').write_text(json.dumps({'scope':'Actual local HTTP sessions,operator TOTP,quote/expiry/consent/run/refund/review; no real provider','checks':checks},indent=2))
print(json.dumps({'checks':len(checks)}))
