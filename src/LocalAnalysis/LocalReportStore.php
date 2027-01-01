<?php
declare(strict_types=1);
namespace AIVisiory\LocalAnalysis;
require_once __DIR__.'/../Security.php';
require_once __DIR__.'/../Dashboard/UrlIntake.php';
require_once __DIR__.'/../Services/LocalPageBundle.php';
require_once __DIR__.'/../Notifications/NotificationStore.php';
use AIVisiory\Security\Security;
use AIVisiory\Dashboard\UrlIntake;
use AIVisiory\Services\LocalPageBundle;
use AIVisiory\Notifications\NotificationStore;
final class LocalReportStore {
 public const VERSION='local-bundle-v273';
 public static function project(\PDO $db,int $tenant,int $user,int $project):array {
  if(min($tenant,$user,$project)<1)throw new \InvalidArgumentException('INVALID_SCOPE');
  $q=$db->prepare('SELECT p.id,p.hostname FROM projects p JOIN project_memberships pm ON pm.tenant_id=p.tenant_id AND pm.project_id=p.id AND pm.user_id=? AND pm.revoked_at IS NULL JOIN tenant_memberships tm ON tm.tenant_id=p.tenant_id AND tm.user_id=? AND tm.revoked_at IS NULL WHERE p.tenant_id=? AND p.id=? AND p.archived_at IS NULL');$q->execute([$user,$user,$tenant,$project]);$r=$q->fetch(\PDO::FETCH_ASSOC);
  if(!$r)throw new \RuntimeException('FORBIDDEN');return $r;
 }
 public static function save(\PDO $db,int $tenant,int $user,int $project,int $urlId,string $html,string $key,string $lang='en',array $httpEvidence=[],array $crawlEvidence=[]):array {
  if(!preg_match('/^[a-f0-9]{32}$/D',$key)||trim($html)===''||strlen($html)>1048576||!preg_match('//u',$html))throw new \InvalidArgumentException('INVALID_ANALYSIS_INPUT');
  $httpEvidence=\AIVisiory\Audit\HttpEvidence::normalize($httpEvidence);
  if($urlId<1)throw new \InvalidArgumentException('INVALID_URL_ID');
  if($db->inTransaction())throw new \LogicException('TRANSACTION_CONFLICT');
  $db->beginTransaction();
  try {
   Security::lockProjectAccess($db,$tenant,$user,$project,activeOnly:true);
   $q=$db->prepare('SELECT pu.url,p.hostname FROM project_urls pu JOIN projects p ON p.id=pu.project_id AND p.tenant_id=pu.tenant_id WHERE pu.id=? AND pu.tenant_id=? AND pu.project_id=? FOR UPDATE');$q->execute([$urlId,$tenant,$project]);$url=$q->fetch(\PDO::FETCH_ASSOC);
   if(!$url)throw new \RuntimeException('FORBIDDEN');
   if(UrlIntake::normalize($url['url'],$url['hostname'])!==$url['url'])throw new \InvalidArgumentException('INVALID_STORED_URL');
   $crawlEvidence=\AIVisiory\Audit\CrawlEvidence::normalize($crawlEvidence,$url['url']);
   $digest=hash('sha256',$url['url']."\0".$html.($httpEvidence?"\0http:".json_encode($httpEvidence,JSON_THROW_ON_ERROR):'').($crawlEvidence?"\0crawl:".json_encode($crawlEvidence,JSON_THROW_ON_ERROR):''),true);
   $q=$db->prepare('SELECT id,input_sha256 FROM local_page_reports WHERE tenant_id=? AND project_id=? AND user_id=? AND request_key=? FOR UPDATE');$q->execute([$tenant,$project,$user,$key]);$existing=$q->fetch(\PDO::FETCH_ASSOC);
   if($existing){
    if(!hash_equals($existing['input_sha256'],$digest))throw new \DomainException('IDEMPOTENCY_CONFLICT');
    $id=(int)$existing['id'];$db->commit();return ['report_id'=>$id,'replayed'=>true];
   }
   $q=$db->prepare('SELECT COUNT(*) FROM local_page_reports WHERE tenant_id=? AND project_id=? AND user_id=? AND created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 10 MINUTE)');$q->execute([$tenant,$project,$user]);
   if((int)$q->fetchColumn()>=60)throw new \RuntimeException('LOCAL_ANALYSIS_RATE_LIMIT');
   $result=LocalPageBundle::run(['url'=>$url['url'],'html'=>$html,'project_id'=>$project,'lang'=>$lang,'diagnostic_version'=>'v272','http_evidence'=>$httpEvidence,'crawl_evidence'=>$crawlEvidence]);
   $previous=$db->prepare('SELECT id,report_json FROM local_page_reports WHERE tenant_id=? AND project_id=? AND user_id=? AND url_id=? ORDER BY id DESC LIMIT 1');$previous->execute([$tenant,$project,$user,$urlId]);$baseline=$previous->fetch(\PDO::FETCH_ASSOC);
   if($baseline){$old=json_decode($baseline['report_json'],true,64,JSON_THROW_ON_ERROR);$result['diagnostics']['comparison']=\AIVisiory\Audit\DiagnosticReport::compare($old['diagnostics']??['version'=>'legacy'],$result['diagnostics']);$result['diagnostics']['comparison']['baseline_report_id']=(int)$baseline['id'];}

   $json=json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
   if(strlen($json)>131072)throw new \InvalidArgumentException('REPORT_TOO_LARGE');
   $q=$db->prepare('INSERT INTO local_page_reports(tenant_id,project_id,url_id,user_id,request_key,input_sha256,analyzer_version,issues,report_json,created_at) VALUES(?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())');
   $q->execute([$tenant,$project,$urlId,$user,$key,$digest,self::VERSION,(int)$result['summary']['findings'],$json]);$id=(int)$db->lastInsertId();NotificationStore::create($db,$tenant,$user,'report_ready:'.$id,'report_ready',$id);$db->commit();
   return ['report_id'=>$id,'replayed'=>false];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 private static function scope(int $tenant,int $user,int $project,string $kind,string $search,string $state):array {
  if(min($tenant,$user,$project)<1||!in_array($kind,['urls','reports'],true)||!mb_check_encoding($search,'UTF-8')||mb_strlen($search,'UTF-8')>200||preg_match('/[[:cntrl:]]/u',$search)||!in_array($state,['all','issues','clear'],true))throw new \InvalidArgumentException('INVALID_FILTER');
  $alias=$kind==='urls'?'pu':'r';
  $from=$kind==='urls'?'FROM project_urls pu':'FROM local_page_reports r JOIN project_urls pu ON pu.id=r.url_id AND pu.tenant_id=r.tenant_id AND pu.project_id=r.project_id';
  $from.=' JOIN project_memberships pm ON pm.tenant_id='.$alias.'.tenant_id AND pm.project_id='.$alias.'.project_id AND pm.user_id=? AND pm.revoked_at IS NULL JOIN tenant_memberships tm ON tm.tenant_id='.$alias.'.tenant_id AND tm.user_id=? AND tm.revoked_at IS NULL WHERE '.$alias.'.tenant_id=? AND '.$alias.'.project_id=?';$params=[$user,$user,$tenant,$project];
  if($kind==='reports'){$from.=' AND r.user_id=?';$params[]=$user;}
  if($search!==''){$from.=" AND pu.url LIKE ? ESCAPE '!'";$params[]='%'.str_replace(['!','%','_'],['!!','!%','!_'],$search).'%';}
  if($kind==='reports'&&$state!=='all')$from.=$state==='issues'?' AND r.issues>0':' AND r.issues=0';
  return [$from,$params];
 }
 public static function page(\PDO $db,int $tenant,int $user,int $project,string $kind,int $page=1,string $search='',string $state='all',string $sort='newest'):array {
  self::project($db,$tenant,$user,$project);
  [$from,$params]=self::scope($tenant,$user,$project,$kind,$search,$state);
  if($page<1||$page>100000)throw new \InvalidArgumentException('INVALID_PAGE');
  $alias=$kind==='urls'?'pu':'r';
  $orders=['newest'=>$alias.'.created_at DESC,'.$alias.'.id DESC','oldest'=>$alias.'.created_at ASC,'.$alias.'.id ASC',
   'url'=>'pu.url ASC,'.$alias.'.id DESC','url_desc'=>'pu.url DESC,'.$alias.'.id DESC']+
   ($kind==='urls'?['checked'=>'has_check DESC,pu.id DESC','unchecked'=>'has_check ASC,pu.id DESC']:
     ['most_issues'=>'r.issues DESC,r.id DESC','fewest_issues'=>'r.issues ASC,r.id DESC']);
  $order=$orders[$sort]??throw new \InvalidArgumentException('INVALID_PAGE');
  $q=$db->prepare('SELECT COUNT(*) '.$from);$q->execute($params);$total=(int)$q->fetchColumn();$pages=max(1,(int)ceil($total/20));$page=min($page,$pages);
  $select=$kind==='urls'?'pu.id,pu.url,pu.created_at,EXISTS(SELECT 1 FROM seo_page_checks sc WHERE sc.tenant_id=pu.tenant_id AND sc.project_id=pu.project_id AND sc.url_id=pu.id) AS has_check':'r.id,r.url_id,pu.url,r.created_at,r.issues,r.source,r.analyzer_version';
  $q=$db->prepare('SELECT '.$select.' '.$from.' ORDER BY '.$order.' LIMIT 20 OFFSET '.(($page-1)*20));$q->execute($params);
  return ['items'=>$q->fetchAll(\PDO::FETCH_ASSOC),'total'=>$total,'page'=>$page,'pages'=>$pages,'per_page'=>20];
 }
 public static function get(\PDO $db,int $tenant,int $user,int $project,int $id):array {
  if($id<1)throw new \InvalidArgumentException('INVALID_REPORT');
  self::project($db,$tenant,$user,$project);
  [$from,$params]=self::scope($tenant,$user,$project,'reports','','all');$params[]=$id;
  $q=$db->prepare('SELECT r.id,r.url_id,pu.url,r.created_at,r.source,r.analyzer_version,r.report_json '.$from.' AND r.id=? LIMIT 1');$q->execute($params);$row=$q->fetch(\PDO::FETCH_ASSOC);
  if(!$row)throw new \RuntimeException('LOCAL_REPORT_NOT_FOUND');
  $result=json_decode($row['report_json'],true,64,JSON_THROW_ON_ERROR);
  if(($result['source']??'')!=='USER_SUPPLIED_HTML'||($result['status']??'')!=='LOCAL_ANALYSIS_NOT_LIVE'||($result['billing_status']??'')!=='NOT_BILLABLE')throw new \RuntimeException('INVALID_LOCAL_REPORT');
  // Earlier versions could select the last snapshot of any member on this URL.
  if(isset($result['diagnostics']['comparison'])){
   $prior=$result['diagnostics']['comparison']['baseline_report_id']??null;
   $visible=false;
   if(is_int($prior)&&$prior>0&&$prior<$id){
    $q=$db->prepare('SELECT 1 FROM local_page_reports
      WHERE tenant_id=? AND project_id=? AND user_id=? AND url_id=? AND id=?');
    $q->execute([$tenant,$project,$user,$row['url_id'],$prior]);
    $visible=(bool)$q->fetchColumn();
   }
   if(!$visible)$result['diagnostics']['comparison']=['status'=>'NO_BASELINE'];
  }
  unset($row['report_json']);$row['result']=$result;return $row;
 }
 public static function projectPage(\PDO $db,int $tenant,int $user,int $page=1):array {
  if(min($tenant,$user,$page)<1||$page>100000)throw new \InvalidArgumentException('INVALID_PAGE');
  $from='FROM projects p JOIN project_memberships pm ON pm.project_id=p.id AND pm.tenant_id=p.tenant_id AND pm.user_id=? AND pm.revoked_at IS NULL JOIN tenant_memberships tm ON tm.tenant_id=p.tenant_id AND tm.user_id=? AND tm.revoked_at IS NULL WHERE p.tenant_id=?';$params=[$user,$user,$tenant];
  $q=$db->prepare('SELECT COUNT(*) '.$from);$q->execute($params);$total=(int)$q->fetchColumn();$pages=max(1,(int)ceil($total/20));$page=min($page,$pages);
  $q=$db->prepare('SELECT p.id,p.hostname '.$from.' ORDER BY p.id DESC LIMIT 20 OFFSET '.(($page-1)*20));$q->execute($params);
  return ['items'=>$q->fetchAll(\PDO::FETCH_ASSOC),'page'=>$page,'pages'=>$pages];
 }
}
