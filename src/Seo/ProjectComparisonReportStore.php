<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/../Security.php';
require_once __DIR__.'/PageReportContract.php';
require_once __DIR__.'/../Dashboard/ProjectRepository.php';
use AIVisiory\Dashboard\ProjectRepository;
use AIVisiory\Security\Security;

/** Stores bounded, non-billable project comparisons with membership-scoped reads. */
final class ProjectComparisonReportStore {
 public const VERSION='project-comparison-report-v481';

 public static function save(\PDO $db,int $tenant,int $project,int $user,int $targetUrlId,int $baseReportId,string $mode,array $selectedUrlIds,array $report):array {
  if(min($tenant,$project,$user,$targetUrlId,$baseReportId)<1||!in_array($mode,['keywords','links'],true)||!array_is_list($selectedUrlIds)||count($selectedUrlIds)<2||count($selectedUrlIds)>26||count(array_unique($selectedUrlIds))!==count($selectedUrlIds))throw new \InvalidArgumentException('INVALID_COMPARISON_SCOPE');
  foreach($selectedUrlIds as $id)if(!is_int($id)||$id<1)throw new \InvalidArgumentException('INVALID_COMPARISON_URL');
  if(!in_array($targetUrlId,$selectedUrlIds,true)||($report['source']??null)!=='LIVE_HTML'||!is_string($report['url']??null)||!is_array($report['canonical_factor_report']??null)||!is_array($report['factor_coverage_summary']??null)||!is_array($report['actionable_summary']??null))throw new \InvalidArgumentException('INVALID_COMPARISON_REPORT');
  if($mode==='links'){
   if(($report['internal_link_graph']['source']??null)!=='USER_SUPPLIED_PROJECT_PAGE_LINKS')throw new \InvalidArgumentException('INVALID_LINK_COMPARISON_REPORT');
   $source='USER_SUPPLIED_PROJECT_PAGE_LINKS';
  }else{
   if(($report['keyword_comparison_scope']['keywords_source']??null)!=='USER_SUPPLIED'||($report['keyword_comparison_scope']['search_performance_verified']??null)!==false)throw new \InvalidArgumentException('INVALID_KEYWORD_COMPARISON_REPORT');
   $source='USER_SUPPLIED_KEYWORD_TARGETS';
  }
  PageReportContract::assertConsistent($report);
  $json=json_encode($report,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
  if(strlen($json)>2097152)throw new \InvalidArgumentException('COMPARISON_REPORT_TOO_LARGE');
  $digest=hash('sha256',json_encode([$targetUrlId,$baseReportId,$mode,$selectedUrlIds,$json],JSON_THROW_ON_ERROR),true);
  $requestKey=substr(hash('sha256',implode(':',[$tenant,$project,$user,bin2hex($digest)])),0,32);
  if($db->inTransaction())throw new \LogicException('TRANSACTION_CONFLICT');
  $db->beginTransaction();
  try{
   Security::lockProjectAccess($db,$tenant,$user,$project,activeOnly:true);
   $ids=implode(',',array_fill(0,count($selectedUrlIds),'?'));
   $q=$db->prepare('SELECT id,url FROM project_urls WHERE tenant_id=? AND project_id=? AND id IN ('.$ids.') FOR UPDATE');
   $q->execute(array_merge([$tenant,$project],$selectedUrlIds));$urls=[];foreach($q->fetchAll(\PDO::FETCH_ASSOC) as $row)$urls[(int)$row['id']]=(string)$row['url'];
   if(count($urls)!==count($selectedUrlIds)||($urls[$targetUrlId]??null)!==$report['url'])throw new \RuntimeException('FORBIDDEN');
   $q=$db->prepare('SELECT id,input_sha256 FROM project_comparison_reports WHERE tenant_id=? AND project_id=? AND user_id=? AND request_key=? FOR UPDATE');$q->execute([$tenant,$project,$user,$requestKey]);$old=$q->fetch(\PDO::FETCH_ASSOC);
   if($old){if(!hash_equals($old['input_sha256'],$digest))throw new \DomainException('IDEMPOTENCY_CONFLICT');$db->commit();return ['report_id'=>(int)$old['id'],'replayed'=>true,'request_key'=>$requestKey];}
   $q=$db->prepare('SELECT COUNT(*) FROM project_comparison_reports WHERE tenant_id=? AND project_id=? AND user_id=? AND created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 10 MINUTE)');$q->execute([$tenant,$project,$user]);if((int)$q->fetchColumn()>=60)throw new \RuntimeException('LOCAL_ANALYSIS_RATE_LIMIT');
   $q=$db->prepare('INSERT INTO project_comparison_reports(tenant_id,project_id,user_id,target_url_id,base_report_id,comparison_mode,request_key,input_sha256,source,report_json) VALUES(?,?,?,?,?,?,?,?,?,?)');
   $q->execute([$tenant,$project,$user,$targetUrlId,$baseReportId,$mode,$requestKey,$digest,$source,$json]);$id=(int)$db->lastInsertId();$db->commit();
   return ['report_id'=>$id,'replayed'=>false,'request_key'=>$requestKey];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }

 public static function get(\PDO $db,int $tenant,int $project,int $user,int $reportId):array {
  if(min($tenant,$project,$user,$reportId)<1)throw new \InvalidArgumentException('INVALID_COMPARISON_REPORT_ID');
  if(!ProjectRepository::activeProject($db,$tenant,$user,$project))throw new \RuntimeException('FORBIDDEN');
  $q=$db->prepare('SELECT id,target_url_id,base_report_id,comparison_mode,source,created_at,report_json FROM project_comparison_reports WHERE id=? AND tenant_id=? AND project_id=? AND user_id=? LIMIT 1');
  $q->execute([$reportId,$tenant,$project,$user]);$row=$q->fetch(\PDO::FETCH_ASSOC);if(!$row)throw new \RuntimeException('COMPARISON_REPORT_NOT_FOUND');
  $row['id']=(int)$row['id'];$row['target_url_id']=(int)$row['target_url_id'];$row['base_report_id']=(int)$row['base_report_id'];$row['report']=json_decode((string)$row['report_json'],true,128,JSON_THROW_ON_ERROR);unset($row['report_json']);
  if(($row['report']['source']??null)!=='LIVE_HTML'||!is_string($row['report']['url']??null)||$row['report']['url']==='')throw new \RuntimeException('INVALID_STORED_COMPARISON_REPORT');
  return $row;
 }

 /** Returns only this customer's recent saved comparisons within the selected project. */
 public static function listForUser(\PDO $db,int $tenant,int $project,int $user,int $limit=20):array {
  if(min($tenant,$project,$user)<1||$limit<1||$limit>50)throw new \InvalidArgumentException('INVALID_COMPARISON_HISTORY_SCOPE');
  if(!ProjectRepository::activeProject($db,$tenant,$user,$project))throw new \RuntimeException('FORBIDDEN');
  $q=$db->prepare('SELECT r.id,r.target_url_id,r.comparison_mode,r.source,r.created_at,pu.url AS target_url FROM project_comparison_reports r INNER JOIN project_urls pu ON pu.id=r.target_url_id AND pu.tenant_id=r.tenant_id AND pu.project_id=r.project_id WHERE r.tenant_id=? AND r.project_id=? AND r.user_id=? ORDER BY r.id DESC LIMIT '.$limit);
  $q->execute([$tenant,$project,$user]);
  return $q->fetchAll(\PDO::FETCH_ASSOC);
 }
}
