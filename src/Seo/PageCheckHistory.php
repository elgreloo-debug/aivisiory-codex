<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/PageReportIntegrity.php';
final class PageCheckHistory {
 public const MAX_REPORT_BYTES=2097152;
 public static function save(\PDO $db,int $tenant,int $project,int $urlId,int $user,array $report):int {
  if($tenant<1||$project<1||$urlId<1||$user<1)throw new \InvalidArgumentException('INVALID_SCOPE');
  PageReportIntegrity::validate($report);
  $json=json_encode($report,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
  if(strlen($json)>self::MAX_REPORT_BYTES)throw new \RuntimeException('REPORT_TOO_LARGE');
  // Recheck membership and URL ownership inside the INSERT to prevent cross-tenant writes.
  $q=$db->prepare('INSERT INTO seo_page_checks (tenant_id,project_id,url_id,user_id,http_status,issues,passed,report_json) SELECT :t,:p,:u,:actor,:status,:issues,:passed,:report FROM project_urls pu INNER JOIN projects p ON p.id=pu.project_id AND p.tenant_id=pu.tenant_id AND p.archived_at IS NULL INNER JOIN tenant_memberships tm ON tm.tenant_id=pu.tenant_id AND tm.user_id=:member AND tm.revoked_at IS NULL INNER JOIN project_memberships pm ON pm.tenant_id=pu.tenant_id AND pm.project_id=pu.project_id AND pm.user_id=:member_project AND pm.revoked_at IS NULL WHERE pu.id=:url_check AND pu.project_id=:project_check AND pu.tenant_id=:tenant_check AND BINARY pu.url=BINARY :report_url LIMIT 1');
  $q->execute(['t'=>$tenant,'p'=>$project,'u'=>$urlId,'actor'=>$user,'status'=>(int)$report['http_status'],'issues'=>(int)$report['issues'],'passed'=>(int)$report['passed'],'report'=>$json,'member'=>$user,'member_project'=>$user,'url_check'=>$urlId,'project_check'=>$project,'tenant_check'=>$tenant,'report_url'=>$report['url']]);
  if($q->rowCount()!==1)throw new \RuntimeException('FORBIDDEN');
  return (int)$db->lastInsertId();
 }
 public static function latestPair(\PDO $db,int $tenant,int $project,int $urlId):array {
  if($tenant<1||$project<1||$urlId<1)throw new \InvalidArgumentException('INVALID_SCOPE');
  $q=$db->prepare('SELECT id,checked_at,report_json FROM seo_page_checks WHERE tenant_id=:t AND project_id=:p AND url_id=:u ORDER BY id DESC LIMIT 2');
  $q->execute(['t'=>$tenant,'p'=>$project,'u'=>$urlId]);
  $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
  if(count($rows)<2)return [];
  $reports=[];
  foreach($rows as $row){
   $report=json_decode((string)$row['report_json'],true,64,JSON_THROW_ON_ERROR);
   if(!is_array($report))throw new \RuntimeException('INVALID_STORED_REPORT');
   $reports[]=['id'=>(int)$row['id'],'checked_at'=>$row['checked_at'],'report'=>$report];
  }
  return array_reverse($reports);
 }
 public static function recentSnapshots(\PDO $db,int $tenant,int $project,int $urlId,int $limit=20):array {
  if(min($tenant,$project,$urlId)<1)throw new \InvalidArgumentException('INVALID_SCOPE');
  $limit=max(2,min(100,$limit));
  $q=$db->prepare('SELECT id,checked_at,report_json FROM seo_page_checks WHERE tenant_id=:t AND project_id=:p AND url_id=:u ORDER BY id DESC LIMIT '.$limit);
  $q->execute(['t'=>$tenant,'p'=>$project,'u'=>$urlId]);
  $rows=array_reverse($q->fetchAll(\PDO::FETCH_ASSOC));$result=[];
  foreach($rows as $row){
   $report=json_decode((string)$row['report_json'],true,64,JSON_THROW_ON_ERROR);
   if(!is_array($report))throw new \RuntimeException('INVALID_STORED_REPORT');
   $result[]=['id'=>(int)$row['id'],'checked_at'=>(string)$row['checked_at'],'report'=>$report];
  }
  return $result;
 }
 public static function reportById(\PDO $db,int $tenant,int $project,int $urlId,int $checkId):?array {
  if(min($tenant,$project,$urlId,$checkId)<1)throw new \InvalidArgumentException('INVALID_SCOPE');
  $q=$db->prepare('SELECT id,checked_at,report_json FROM seo_page_checks WHERE id=:id AND tenant_id=:t AND project_id=:p AND url_id=:u LIMIT 1');
  $q->execute(['id'=>$checkId,'t'=>$tenant,'p'=>$project,'u'=>$urlId]);
  $row=$q->fetch(\PDO::FETCH_ASSOC);
  if(!is_array($row))return null;
  $report=json_decode((string)$row['report_json'],true,64,JSON_THROW_ON_ERROR);
  if(!is_array($report)||!in_array($report['source']??null,['LIVE_HTML','HTTP_STATUS_ONLY'],true))throw new \RuntimeException('INVALID_STORED_REPORT');
  return ['id'=>(int)$row['id'],'checked_at'=>(string)$row['checked_at'],'report'=>$report];
 }
 public static function recent(\PDO $db,int $tenant,int $project,int $urlId,int $limit=10):array {
  $limit=max(1,min(20,$limit));
  $q=$db->prepare('SELECT id,checked_at,http_status,issues,passed FROM seo_page_checks WHERE tenant_id=:t AND project_id=:p AND url_id=:u ORDER BY id DESC LIMIT '.$limit);
  $q->execute(['t'=>$tenant,'p'=>$project,'u'=>$urlId]);return $q->fetchAll(\PDO::FETCH_ASSOC);
 }
}
