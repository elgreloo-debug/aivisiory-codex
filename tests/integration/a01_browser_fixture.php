<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Seo/PageReportPipeline.php';
require_once __DIR__.'/../../src/Seo/PageCheckHistory.php';
use AIVisiory\Infrastructure\Db;
use AIVisiory\Seo\{PageReportPipeline,PageCheckHistory};
$dsn=(string)getenv('AIVISIORY_DSN');
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||
 !preg_match('/^mysql:host=(?:mysql|127\.0\.0\.1);port=\d+;dbname=aivisiory_integration_test;charset=utf8mb4$/D',$dsn))exit(77);
$db=Db::connect();$tag=bin2hex(random_bytes(8));$tenant=$project=$user=$urlId=0;$rows=[];
try{
 $db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['DEMO factor persistence '.$tag]);$tenant=(int)$db->lastInsertId();
 $db->prepare('INSERT INTO users(email) VALUES(?)')->execute(['demo-factor-'.$tag.'@example.invalid']);$user=(int)$db->lastInsertId();
 $db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$tenant,$user]);
 $host='demo-'.$tag.'.example.invalid';$url='https://'.$host.'/a';
 $db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$tenant,$host]);$project=(int)$db->lastInsertId();
 $db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$tenant,$project,$user]);
 $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$tenant,$project,$url,hash('sha256',$url,true)]);$urlId=(int)$db->lastInsertId();
 $html='<!doctype html><html lang="en"><head><title>DEMO isolated page for factor persistence</title><meta name="description" content="DEMO supplied markup; no external facts or user data."><meta name="robots" content="noindex"><link rel="canonical" href="'.$url.'"></head><body><main><h1>DEMO analysis</h1><p>Evidence comes from this controlled fixture, never a live website observation.</p><img src="x.png"><a href="/b">Related document</a></main></body></html>';
 require_once __DIR__.'/../../src/Seo/SafePageFetcher.php';
 // Real loopback HTTP, with a fixed test origin. No DNS or production transport changes.
 $port=filter_var(getenv('A01_ORIGIN_PORT'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1024,'max_range'=>65535]]);
 if(!$port)throw new RuntimeException('INVALID_TEST_PORT');
 require_once __DIR__.'/../../src/Security.php';
 require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
 require_once __DIR__.'/../../src/ServiceWorkbench/View.php';
 require_once __DIR__.'/../../src/ServiceWorkbench/GroqExecutionPresentation.php';
 require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
 $ids=[];$times=[];
 foreach([404,500,null,200] as $code){
  if($code===null){
   $report=PageReportPipeline::analyze($html,$url);
  }else{
   $transport=new class($port,$code) implements \AIVisiory\Crawl\HttpTransport {
    public function __construct(private int $port,private int $code){}
    public function get(string $url,int $maxBytes,int $timeoutMs):array {
     $ctx=stream_context_create(['http'=>['ignore_errors'=>true,'follow_location'=>0,'timeout'=>$timeoutMs/1000]]);
     $body=file_get_contents('http://127.0.0.1:'.$this->port.'/'.$this->code,false,$ctx,0,$maxBytes);
     if(!is_string($body)||!preg_match('~^HTTP/1[.]\\d (\\d{3}) ~',$http_response_header[0]??'',$m))throw new RuntimeException('ORIGIN_FAILED');
     $headers=[];
     foreach($http_response_header as $line)if(str_starts_with(strtolower($line),'content-type:'))$headers['content-type'][]=trim(substr($line,13));
     return ['url'=>$url,'status'=>(int)$m[1],'headers'=>$headers,'body'=>$body,'fetched_at'=>gmdate('Y-m-d\TH:i:s\Z')];
    }
   };
   $page=\AIVisiory\Seo\SafePageFetcher::fetch($url,true,new \AIVisiory\Crawl\HttpInspector($transport));
   $report=PageReportPipeline::fromPageCheck($page,$url);
   if($report['http_status']!==$code||str_contains(json_encode($report,JSON_THROW_ON_ERROR),'PRIVATE_ERROR_BODY'))throw new LogicException('HTTP_REPORT_MISMATCH');
  }
  $times[]=$report['data_provenance']['http_observed_at']??null;
  if($code===500){
   require_once __DIR__.'/../../src/Seo/SeoJobQueue.php';
   $queue=\AIVisiory\Seo\SeoJobQueue::class;
   if($db->query("SELECT COUNT(*) FROM seo_jobs WHERE status IN ('queued','running')")->fetchColumn())throw new RuntimeException('REQUIRE_EMPTY_TEST_QUEUE');
   $job=$queue::enqueue($db,$tenant,$project,$urlId,$user);
   if($queue::enqueue($db,$tenant,$project,$urlId,$user)!==$job)throw new LogicException('DUPLICATE_JOB');
   for($attempt=1;$attempt<=3;$attempt++){
    $token=bin2hex(random_bytes(32));
    $claimed=$queue::claim($db,$token);
    if((int)$claimed['id']!==$job||(int)$claimed['attempts']!==$attempt)throw new LogicException('CLAIM_FAILED');
    if($attempt<3){
     $queue::retryOrFail($db,$job,$token,$attempt,$queue::isTemporary(new RuntimeException('HTTP_STATUS_500')));
     $db->prepare('UPDATE seo_jobs SET available_at=UTC_TIMESTAMP() WHERE id=?')->execute([$job]);
    }
   }
   $db->beginTransaction();
   try{
    try{$queue::assertLease($db,$job,str_repeat('0',64));throw new LogicException('STALE_TOKEN');}
    catch(RuntimeException $error){if($error->getMessage()!=='JOB_LEASE_LOST')throw $error;}
    $queue::assertLease($db,$job,$token);
    $check=PageCheckHistory::save($db,$tenant,$project,$urlId,$user,$report);
    $queue::finish($db,$job,$token,$check,null);
    $db->commit();
   }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
   $state=$queue::status($db,$tenant,$project,$user,$job);
   if($state['status']!=='completed'||(int)$state['check_id']!==$check)throw new LogicException('QUEUE_REPORT');
   $ids[]=$check;
   continue;
  }
  $ids[]=PageCheckHistory::save($db,$tenant,$project,$urlId,$user,$report);
 }
 $out=getenv('A01_TEST_OUTPUT');
 if(!$out||!is_dir($out))throw new RuntimeException('A01_TEST_OUTPUT_REQUIRED');
 foreach([404,500,200] as $code){
  $input=['url'=>$url,'html'=>$html,'http_evidence'=>['status'=>$code,'observed_at'=>'2026-01-03T09:00:00Z']];
  $key=bin2hex(random_bytes(16));
  $save=static fn()=>\AIVisiory\ServiceWorkbench\Store::save($db,$tenant,$user,$project,'page_seo',$input,$key,'en',$urlId);
  $saved=$save();$again=$save();
  if(!$again['replayed']||$saved['report_id']!==$again['report_id'])throw new LogicException('REPLAY_FAILED');
  $row=\AIVisiory\ServiceWorkbench\Store::get($db,$tenant,$user,$project,$saved['report_id']);
  $factor=$row['result']['detail']['http_factor_observations']['A01'];
  if($factor['final_status']!==$code||$factor['independently_verified']!==false||$factor['observed_at']!==$input['http_evidence']['observed_at'])throw new LogicException('A01_DETAIL');
  foreach(['en','ru','uk'] as $lang){
   $view=\AIVisiory\ServiceWorkbench\View::render($row,$lang);
   if(!str_contains($view,'A01 · HTTP '.$code))throw new LogicException('A01_NOT_RENDERED');
   file_put_contents("$out/page-$lang-$code.pdf",\AIVisiory\ServiceWorkbench\Pdf::render($row,$lang));
  }
 }
 session_start(\AIVisiory\Security\Security::sessionOptions(false));
 $_SESSION=['tenant_id'=>$tenant,'user_id'=>$user,'credentials_version'=>(int)$db->query("SELECT credentials_version FROM users WHERE id=".$user)->fetchColumn(),'authenticated_at'=>time(),'last_seen_at'=>time()];
 $cookie=session_id();session_write_close();
 echo json_encode(compact('cookie','project','urlId','ids','times')).PHP_EOL;
 fflush(STDOUT);
 fgets(STDIN);
}finally{
 if($project){
  $db->prepare('DELETE FROM seo_jobs WHERE project_id=?')->execute([$project]);
  $db->prepare('DELETE FROM service_runs WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM seo_page_checks WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM project_urls WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM project_memberships WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM projects WHERE id=?')->execute([$project]);}
 if($tenant)$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$tenant]);
 if($user)$db->prepare('DELETE FROM users WHERE id=?')->execute([$user]);
 if($tenant)$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$tenant]);
}
