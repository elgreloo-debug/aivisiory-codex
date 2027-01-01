#!/usr/bin/env python3
"""Authenticated local HTTP acceptance for reopening the A19 previous/current comparison."""
import http.cookiejar, json, os, pathlib, re, socket, subprocess, tempfile, time, urllib.error, urllib.parse, urllib.request

ROOT=pathlib.Path(__file__).resolve().parents[2]
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or 'dbname=aivisiory_integration_test' not in os.getenv('AIVISIORY_DSN',''):
 print('SKIP: disposable MySQL database required');raise SystemExit(77)

password='Customer-password-'+os.urandom(8).hex();outsider_password='Outside-password-'+os.urandom(8).hex(); tag=os.urandom(8).hex()
env=os.environ.copy();env.update(AIVISIORY_ENV='test',AIVISIORY_TEST_PASSWORD=password,AIVISIORY_TEST_OUTSIDER_PASSWORD=outsider_password)
seed=r'''<?php
require_once 'src/Db.php';require_once 'src/Seo/ProjectComparisonReportStore.php';require_once 'src/Seo/ProjectGraphFactorIntegration.php';require_once 'src/Seo/ProjectLinkSnapshotRepository.php';require_once 'src/Seo/CanonicalFactorCatalog.php';require_once 'src/Seo/FactorCoverageSummary.php';require_once 'src/Seo/PageReportPresenter.php';
use AIVisiory\Infrastructure\Db;use AIVisiory\Seo\ProjectComparisonReportStore as Store;use AIVisiory\Seo\ProjectGraphFactorIntegration as Integration;use AIVisiory\Seo\ProjectLinkSnapshotRepository as Links;use AIVisiory\Seo\CanonicalFactorCatalog as Catalog;use AIVisiory\Seo\FactorCoverageSummary as Coverage;use AIVisiory\Seo\PageReportPresenter as Presenter;
$db=Db::connect();$tag=getenv('AIV_TEST_TAG');$email='cmp-http-'.$tag.'@example.invalid';$db->beginTransaction();
$db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['comparison http '.$tag]);$tenant=(int)$db->lastInsertId();
$db->prepare('INSERT INTO users(email,password_hash) VALUES(?,?)')->execute([$email,password_hash(getenv('AIVISIORY_TEST_PASSWORD'),PASSWORD_DEFAULT)]);$user=(int)$db->lastInsertId();$outsiderEmail='cmp-outsider-'.$tag.'@example.invalid';$db->prepare('INSERT INTO users(email,password_hash) VALUES(?,?)')->execute([$outsiderEmail,password_hash(getenv('AIVISIORY_TEST_OUTSIDER_PASSWORD'),PASSWORD_DEFAULT)]);$outsider=(int)$db->lastInsertId();
$db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$tenant,$user]);
$db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'customer')")->execute([$tenant,$outsider]);
$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$tenant,'cmp-'.$tag.'.example.invalid']);$project=(int)$db->lastInsertId();$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$tenant,$project,$user]);
$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$tenant,$project,$outsider]);
$targetUrl='https://cmp-'.$tag.'.example.invalid/target';$otherUrl='https://cmp-'.$tag.'.example.invalid/other';$q=$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)');$q->execute([$tenant,$project,$targetUrl,hash('sha256',$targetUrl,true)]);$target=(int)$db->lastInsertId();$q->execute([$tenant,$project,$otherUrl,hash('sha256',$otherUrl,true)]);$other=(int)$db->lastInsertId();$db->commit();
$base=Catalog::report(Catalog::load('config/factors.json'),['factors'=>[]]);$pageReport=['source'=>'LIVE_HTML','url'=>$targetUrl,'http_status'=>200,'issues'=>0,'passed'=>1,'checks'=>[],'canonical_factor_report'=>$base];$pageReport['factor_coverage_summary']=Coverage::build($base);$pageReport['actionable_summary']=Presenter::build($pageReport);$reportJson=json_encode($pageReport,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);$q=$db->prepare('INSERT INTO seo_page_checks(tenant_id,project_id,url_id,user_id,http_status,issues,passed,report_json) VALUES(?,?,?,?,200,0,1,?)');$q->execute([$tenant,$project,$target,$user,$reportJson]);$check=(int)$db->lastInsertId();$q->execute([$tenant,$project,$other,$user,json_encode(['url'=>$otherUrl]+$pageReport,JSON_THROW_ON_ERROR)]);
$otherCheck=(int)$db->lastInsertId();$q=$db->prepare('INSERT INTO seo_page_link_snapshots(tenant_id,project_id,url_id,links_json,captured_at,check_id) VALUES(?,?,?,?,?,?)');$q->execute([$tenant,$project,$target,json_encode([],JSON_THROW_ON_ERROR),gmdate('Y-m-d H:i:s'),$check]);$q->execute([$tenant,$project,$other,json_encode([$targetUrl],JSON_THROW_ON_ERROR),gmdate('Y-m-d H:i:s'),$otherCheck]);
$r=Integration::attach($pageReport,Links::graph($db,$tenant,$project,$user,[$target,$other]));$first=Store::save($db,$tenant,$project,$user,$target,$check,'links',[$target,$other],$r);
$capture=['source'=>'LIVE_HTML','url'=>$otherUrl];
$db->prepare('INSERT INTO seo_page_checks(tenant_id,project_id,url_id,user_id,http_status,issues,passed,report_json) VALUES(?,?,?,?,200,0,1,?)')
   ->execute([$tenant,$project,$other,$user,json_encode($capture+$pageReport,JSON_THROW_ON_ERROR)]);
Links::store($db,$tenant,$project,$user,$other,$capture,[],(int)$db->lastInsertId());$r=Integration::attach($pageReport,Links::graph($db,$tenant,$project,$user,[$target,$other]));$second=Store::save($db,$tenant,$project,$user,$target,$check,'links',[$target,$other],$r);
echo json_encode(['tenant'=>$tenant,'user'=>$user,'outsider'=>$outsider,'outsider_email'=>$outsiderEmail,'project'=>$project,'target'=>$target,'other'=>$other,'check'=>$check,'first'=>$first['report_id'],'second'=>$second['report_id']],JSON_THROW_ON_ERROR);
'''
env['AIV_TEST_TAG']=tag
p=subprocess.run(['php'],input=seed,cwd=ROOT,env=env,text=True,capture_output=True,timeout=60)
if p.returncode: print(p.stdout,p.stderr);raise SystemExit(p.returncode)
ids=json.loads(p.stdout)
sock=socket.socket();sock.bind(('127.0.0.1',0));port=sock.getsockname()[1];sock.close();base=f'http://127.0.0.1:{port}'
jar=http.cookiejar.CookieJar();client=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
class NoRedirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,*args,**kwargs):return None
strict_client=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar),NoRedirect())
serverlog=tempfile.TemporaryFile(mode='w+')
server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(ROOT/'public'),str(ROOT/'scripts/dev_router.php')],cwd=ROOT,env=env,stdout=serverlog,stderr=serverlog)
cases=[]
def check(name,ok,detail=''):
 cases.append({'test':name,'status':'PASS' if ok else 'FAIL'})
 if not ok:raise AssertionError(name+' '+detail)
def request(path,data=None):
 body=urllib.parse.urlencode(data).encode() if data is not None else None
 try:r=client.open(urllib.request.Request(base+path,data=body),timeout=10)
 except urllib.error.HTTPError as e:r=e
 return r.status,r.read().decode(),r.headers
def strict_request(path,data):
 body=urllib.parse.urlencode(data).encode()
 try:r=strict_client.open(urllib.request.Request(base+path,data=body),timeout=10)
 except urllib.error.HTTPError as e:r=e
 return r.status,r.read().decode(),r.headers
try:
 for _ in range(60):
  try:socket.create_connection(('127.0.0.1',port),.2).close();break
  except OSError:time.sleep(.1)
 status,login,_=request('/aivisiory/login');m=re.search(r'name="csrf" value="([a-f0-9]+)"',login);check('login form provides CSRF token',status==200 and m is not None)
 status,login_result,_=request('/aivisiory/login',{'csrf':m.group(1),'tenant_id':ids['tenant'],'email':'cmp-http-'+tag+'@example.invalid','password':password})
 if not (status==303 or (status==200 and 'Your projects' in login_result)):raise RuntimeError(f'login failed: status={status}, body={login_result[:500]}')
 check('customer session authenticates',True)
 form_path=f"/aivisiory/project-seo-comparison?project_id={ids['project']}&lang=en";status,form_body,_=request(form_path);csrf_match=re.search(r'name="csrf" value="([a-f0-9]+)"',form_body);check('customer comparison form loads selected project pages',status==200 and csrf_match is not None and 'comparison-target' in form_body and 'comparison-pages' in form_body)
 post_data={'csrf':csrf_match.group(1),'project_id':ids['project'],'url_id':ids['target'],'check_id':ids['check'],'mode':'links','comparison_ids':json.dumps([ids['other']]),'response_format':'page','lang':'en'}
 post_status,post_body,post_headers=strict_request('/aivisiory/project-seo-comparison',post_data);location=post_headers.get('Location','');query=urllib.parse.parse_qs(urllib.parse.urlsplit(location).query);post_report_id=(query.get('report_id') or [''])[0];check('comparison form POST redirects to persisted report',post_status==303 and post_report_id.isdigit() and query.get('project_id')==[str(ids['project'])],f'status={post_status}, location={location!r}, body={post_body[:500]!r}')
 repeat_status,repeat_body,repeat_headers=strict_request('/aivisiory/project-seo-comparison',post_data);check('repeated customer POST reopens same idempotent report',repeat_status==303 and repeat_headers.get('Location')==location,f'status={repeat_status}, location={repeat_headers.get("Location")!r}, body={repeat_body[:500]!r}')
 bad_data=dict(post_data);bad_data['csrf']='invalid';bad_status,_,bad_headers=strict_request('/aivisiory/project-seo-comparison',bad_data);bad_location=bad_headers.get('Location','');bad_query=urllib.parse.parse_qs(urllib.parse.urlsplit(bad_location).query);check('invalid CSRF redirects to a safe form error without report ID',bad_status==303 and bad_query.get('error')==['1'] and 'report_id' not in bad_query)
 bad_path=urllib.parse.urlsplit(bad_location).path+'?'+urllib.parse.urlsplit(bad_location).query;bad_page_status,bad_page,_=request(bad_path);check('CSRF error page is localized and does not expose report data',bad_page_status==422 and 'This request could not be completed.' in bad_page and 'Saved comparison #' not in bad_page)
 parsed=urllib.parse.urlsplit(location);saved_path=parsed.path+('?'+parsed.query if parsed.query else '');status,posted_report,_=request(saved_path)
 check('redirected customer report renders stored comparison',status==200 and f"Saved comparison #{post_report_id}" in posted_report and 'NEEDS_REVIEW' in posted_report and '0' in posted_report,
     f"status={status}, saved={('Saved comparison #'+post_report_id) in posted_report}, states={re.findall(r'NEEDS_REVIEW|OBSERVED|NOT_MEASURED|NEEDS_DATA|PARTIAL',posted_report)[:6]}")
 route=f"/aivisiory/project-seo-comparison?project_id={ids['project']}&report_id={ids['second']}"
 status,en,_=request(route+'&lang=en');serverlog.flush();serverlog.seek(0);details=serverlog.read()[-2500:];check('latest report opens with customer A19 delta',status==200 and 'Change since previous comparison' in en and f"#{ids['first']}" in en and f"#{ids['second']}" in en and 'OBSERVED → NEEDS_REVIEW' in en and '1 → 0' in en,f'status={status} body={en[:1200]!r} server={details!r}')
 status,ru,_=request(route+'&lang=ru');check('delta is localized in Russian',status==200 and 'Изменение относительно прошлой проверки' in ru and '1 → 0' in ru)
 status,uk,_=request(route+'&lang=uk');check('delta is localized in Ukrainian',status==200 and 'Зміна відносно попередньої перевірки' in uk and '1 → 0' in uk)
 status,missing,_=request(f"/aivisiory/project-seo-comparison?project_id={ids['project']}&report_id=99999999&lang=en");check('nonexistent report returns localized not-found page',status==404 and 'This request could not be completed.' in missing and 'Saved comparison #' not in missing)
 jar.clear();status,login,_=request('/aivisiory/login');m=re.search(r'name="csrf" value="([a-f0-9]+)"',login);check('second account receives login form',status==200 and m is not None)
 status,login_result,_=request('/aivisiory/login',{'csrf':m.group(1),'tenant_id':ids['tenant'],'email':ids['outsider_email'],'password':outsider_password});check('second project member authenticates',status==200 and 'Your projects' in login_result)
 status,foreign_report,_=request(route+'&lang=en');check('different project member cannot open another user report',status==404 and 'This request could not be completed.' in foreign_report and 'Saved comparison #' not in foreign_report and 'Recent comparisons' not in foreign_report)
finally:
 server.terminate();server.wait(timeout=5);serverlog.close()
cleanup=r'''<?php require 'src/Db.php';$db=\AIVisiory\Infrastructure\Db::connect();$tag=getenv('AIV_TEST_TAG');$q=$db->prepare('SELECT id FROM tenants WHERE name=?');$q->execute(['comparison http '.$tag]);$t=(int)$q->fetchColumn();if($t){$q=$db->prepare('SELECT id FROM projects WHERE tenant_id=?');$q->execute([$t]);$p=(int)$q->fetchColumn();if($p){foreach(['project_comparison_reports','seo_page_checks','seo_page_link_snapshots','project_urls','project_memberships'] as $table)$db->prepare("DELETE FROM $table WHERE tenant_id=? AND project_id=?")->execute([$t,$p]);$db->prepare('DELETE FROM projects WHERE id=? AND tenant_id=?')->execute([$p,$t]);}$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$t]);$db->prepare('DELETE FROM users WHERE email IN (?,?)')->execute(['cmp-http-'.$tag.'@example.invalid','cmp-outsider-'.$tag.'@example.invalid']);$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$t]);}'''
subprocess.run(['php'],input=cleanup,cwd=ROOT,env=env,text=True,capture_output=True,timeout=30,check=True)
out=ROOT/os.getenv('AIVISIORY_AUDIT_DIR','verification/v483');out.mkdir(parents=True,exist_ok=True);(out/'project_comparison_http.json').write_text(json.dumps({'scope':'actual PHP HTTP + disposable MySQL + authenticated customer session; no browser or external services','cases':cases},indent=2)+'\n')
print(json.dumps({'cases':cases}));raise SystemExit(any(x['status']!='PASS' for x in cases))
