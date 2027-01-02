<?php
declare(strict_types=1);
namespace AIVisiory\NetworkAnalysis;
require_once __DIR__.'/../LocalAnalysis/WorkspaceText.php';require_once __DIR__.'/CapturedPageReport.php';require_once __DIR__.'/../LocalAnalysis/LocalReportStore.php';require_once __DIR__.'/../Seo/PageCheckLimiter.php';require_once __DIR__.'/../Crawl/HttpInspector.php';
use AIVisiory\LocalAnalysis\LocalReportStore;
use AIVisiory\Security\{Security,SafeUrlPolicy};
use AIVisiory\Crawl\{HttpInspector,HttpTransport};
/** Operator service. No public HTTP dispatch endpoint and no claim to implement customer billing. */
final class NetworkReportStore {
 public const VERSION='network-bundle-20261103-meta';
 public static function run(\PDO $db,int $tenant,int $user,int $project,int $urlId,string $key,string $lang='en',?HttpTransport $transport=null):array {
  if(min($tenant,$user,$project,$urlId)<1||!preg_match('/^[a-f0-9]{32}$/D',$key)||!in_array($lang,['en','ru','uk','ua'],true))throw new \InvalidArgumentException('INVALID_NETWORK_INPUT');
  $lang=\AIVisiory\LocalAnalysis\WorkspaceText::locale($lang);
  if($db->inTransaction())throw new \LogicException('TRANSACTION_CONFLICT');
  $source=($transport===null||$transport instanceof \AIVisiory\Crawl\SafeHttpTransport)?'NETWORK_HTTP':'CONTROLLED_HTTP_TEST';$db->beginTransaction();
  try{
   Security::lockProjectAccess($db,$tenant,$user,$project,activeOnly:true);
   $q=$db->prepare('SELECT pu.url,p.hostname FROM project_urls pu JOIN projects p ON p.id=pu.project_id AND p.tenant_id=pu.tenant_id WHERE pu.id=? AND pu.tenant_id=? AND pu.project_id=? FOR UPDATE');$q->execute([$urlId,$tenant,$project]);$row=$q->fetch(\PDO::FETCH_ASSOC);if(!$row)throw new \RuntimeException('FORBIDDEN');
   $url=$row['url'];if(\AIVisiory\Dashboard\UrlIntake::normalize($url,$row['hostname'])!==$url)throw new \InvalidArgumentException('INVALID_STORED_URL');SafeUrlPolicy::parse($url);
   $digest=hash('sha256',json_encode([$urlId,$url,$lang,$source,self::VERSION],JSON_THROW_ON_ERROR),true);
   $q=$db->prepare('SELECT id,input_sha256,state,error_code FROM network_analysis_runs WHERE tenant_id=? AND project_id=? AND user_id=? AND request_key=? FOR UPDATE');$q->execute([$tenant,$project,$user,$key]);$old=$q->fetch(\PDO::FETCH_ASSOC);
   if($old){if(!hash_equals($old['input_sha256'],$digest))throw new \DomainException('IDEMPOTENCY_CONFLICT');$db->commit();return ['run_id'=>(int)$old['id'],'state'=>$old['state'],'error_code'=>$old['error_code'],'replayed'=>true];}
   \AIVisiory\Seo\PageCheckLimiter::reserve($db,$tenant,$user,$urlId);
   $q=$db->prepare('INSERT INTO network_analysis_runs(tenant_id,project_id,url_id,user_id,request_key,input_sha256,state,source,analyzer_version) VALUES(?,?,?,?,?,?,?, ?,?)');$q->execute([$tenant,$project,$urlId,$user,$key,$digest,'CAPTURING',$source,self::VERSION]);$id=(int)$db->lastInsertId();$db->commit();
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
  // Never hold a database/session lock while waiting for HTTP. A crashed CAPTURING run is not auto-dispatched again.
  try{
   $capture=(new HttpInspector($transport))->capture($url);$result=CapturedPageReport::build($capture,$project,$lang);
   $db->beginTransaction();Security::lockProjectAccess($db,$tenant,$user,$project,activeOnly:true);
   $previous=$db->prepare("SELECT id,report_json FROM network_analysis_runs WHERE tenant_id=? AND project_id=? AND user_id=? AND url_id=? AND source=? AND state='COMPLETE' ORDER BY id DESC LIMIT 1");$previous->execute([$tenant,$project,$user,$urlId,$source]);$baseline=$previous->fetch(\PDO::FETCH_ASSOC);
   if($baseline){$prior=json_decode($baseline['report_json'],true,64,JSON_THROW_ON_ERROR);$result['diagnostics']['comparison']=\AIVisiory\Audit\DiagnosticReport::compare($prior['diagnostics'],$result['diagnostics']);$result['diagnostics']['comparison']['scope']='SERVER_RESPONSE_SNAPSHOT_CHANGE_NOT_CAUSAL_UPLIFT_OR_INDEX_VERIFICATION';$result['diagnostics']['comparison']['baseline_report_id']=(int)$baseline['id'];}
   $json=json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);if(strlen($json)>131072)throw new \InvalidArgumentException('REPORT_TOO_LARGE');
   $q=$db->prepare("UPDATE network_analysis_runs SET state='COMPLETE',report_json=?,issues=?,completed_at=UTC_TIMESTAMP() WHERE id=? AND state='CAPTURING'");$q->execute([$json,$result['summary']['findings'],$id]);if($q->rowCount()!==1)throw new \RuntimeException('NETWORK_RUN_CONFLICT');$db->commit();return ['run_id'=>$id,'state'=>'COMPLETE','replayed'=>false];
  }catch(\Throwable $e){
   if($db->inTransaction())$db->rollBack();$error=in_array($e->getMessage(),['FORBIDDEN','PAGE_CAPTURE_FAILED','REPORT_TOO_LARGE','NETWORK_RUN_CONFLICT'],true)?$e->getMessage():'CAPTURE_ANALYSIS_FAILED';
   $q=$db->prepare("UPDATE network_analysis_runs SET state='FAILED',error_code=?,completed_at=UTC_TIMESTAMP() WHERE id=? AND state='CAPTURING'");$q->execute([$error,$id]);return ['run_id'=>$id,'state'=>'FAILED','error_code'=>$error,'replayed'=>false];
  }
 }
 public static function get(\PDO $db,int $tenant,int $user,int $project,int $id):array {
  LocalReportStore::project($db,$tenant,$user,$project);if($id<1)throw new \InvalidArgumentException('INVALID_REPORT');
  $q=$db->prepare("SELECT n.id,n.url_id,pu.url,n.created_at,n.source,n.analyzer_version,n.report_json FROM network_analysis_runs n JOIN project_urls pu ON pu.id=n.url_id AND pu.project_id=n.project_id AND pu.tenant_id=n.tenant_id WHERE n.id=? AND n.tenant_id=? AND n.project_id=? AND n.user_id=? AND n.state='COMPLETE' LIMIT 1");$q->execute([$id,$tenant,$project,$user]);$row=$q->fetch(\PDO::FETCH_ASSOC);if(!$row)throw new \RuntimeException('LOCAL_REPORT_NOT_FOUND');
  $result=json_decode($row['report_json'],true,64,JSON_THROW_ON_ERROR);if(($result['source']??null)!==$row['source']||($result['status']??null)!=='SERVER_CAPTURE_ANALYZED')throw new \RuntimeException('INVALID_NETWORK_REPORT');
  // Earlier versions could select the last snapshot of any member on this URL.
  if(isset($result['diagnostics']['comparison'])){
   $prior=$result['diagnostics']['comparison']['baseline_report_id']??null;
   $visible=false;
   if(is_int($prior)&&$prior>0&&$prior<$id){
    $q=$db->prepare('SELECT 1 FROM network_analysis_runs
      WHERE tenant_id=? AND project_id=? AND user_id=? AND url_id=? AND id=? AND source=? AND state=?');
    $q->execute([$tenant,$project,$user,$row['url_id'],$prior,$row['source'],'COMPLETE']);
    $visible=(bool)$q->fetchColumn();
   }
   if(!$visible)$result['diagnostics']['comparison']=['status'=>'NO_BASELINE'];
  }
  // Older captures may contain comparison metadata alone. Keep its access
  // checks above, but never construct a plan from an incomplete snapshot.
  $diag=$result['diagnostics']??null;
  if(!is_array($diag)||!is_array($diag['checks']??null)||!is_array($diag['dimensions']??null)){
   $row['incomplete_capture']=true;
   // Preserve the owner's diagnostic fields in the authorized JSON export.
   // Only the HTML view needs a fallback for the missing plan.
   if(!is_array($diag))$result['diagnostics']=[];
   $result['recommendations']??=[];
  }
  unset($row['report_json']);$row['result']=$result;return $row;
 }
 public static function page(\PDO $db,int $tenant,int $user,int $project,int $page=1,string $search='',string $state='all',string $sort='newest'):array {
  LocalReportStore::project($db,$tenant,$user,$project);
  if($page<1||$page>100000||!mb_check_encoding($search,'UTF-8')||mb_strlen($search,'UTF-8')>200||
    preg_match('/[[:cntrl:]]/u',$search)||!in_array($state,['all','issues','clear'],true))
    throw new \InvalidArgumentException('INVALID_PAGE');
  $order=match($sort){
   'newest'=>'n.created_at DESC,n.id DESC','oldest'=>'n.created_at ASC,n.id ASC',
   'url'=>'pu.url ASC,n.id DESC','url_desc'=>'pu.url DESC,n.id DESC',
   'most_issues'=>'n.issues DESC,n.id DESC','fewest_issues'=>'n.issues ASC,n.id DESC',
   'source'=>'n.source ASC,n.id DESC','source_desc'=>'n.source DESC,n.id DESC',
   default=>throw new \InvalidArgumentException('INVALID_PAGE')
  };
  $from=" FROM network_analysis_runs n JOIN project_urls pu ON pu.id=n.url_id AND pu.tenant_id=n.tenant_id AND pu.project_id=n.project_id WHERE n.tenant_id=? AND n.project_id=? AND n.user_id=? AND n.state='COMPLETE'";$params=[$tenant,$project,$user];if($search!==''){$from.=" AND pu.url LIKE ? ESCAPE '!'";$params[]='%'.str_replace(['!','%','_'],['!!','!%','!_'],$search).'%';}if($state!=='all')$from.=$state==='issues'?' AND n.issues>0':' AND n.issues=0';
  $q=$db->prepare('SELECT COUNT(*)'.$from);$q->execute($params);$total=(int)$q->fetchColumn();$pages=max(1,(int)ceil($total/20));$page=min($page,$pages);
  $q=$db->prepare('SELECT n.id,pu.url,n.created_at,n.issues,n.source'.$from.' ORDER BY '.$order.' LIMIT 20 OFFSET '.(($page-1)*20));$q->execute($params);return ['items'=>$q->fetchAll(\PDO::FETCH_ASSOC),'total'=>$total,'page'=>$page,'pages'=>$pages,'per_page'=>20];
 }
}
