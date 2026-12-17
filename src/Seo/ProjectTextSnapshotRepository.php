<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/ProjectScopedDuplicateReport.php';
/** Authorized reads of previously stored page text; never trusts scope supplied by a snapshot. */
final class ProjectTextSnapshotRepository {
 public static function load(\PDO $db,int $tenant,int $project,int $user,int $targetUrlId,array $comparisonUrlIds):array {
  if(min($tenant,$project,$user,$targetUrlId)<1||!array_is_list($comparisonUrlIds)||count($comparisonUrlIds)<1||count($comparisonUrlIds)>25)throw new \InvalidArgumentException('INVALID_SNAPSHOT_REQUEST');
  $ids=[$targetUrlId];
  foreach($comparisonUrlIds as $id){if(!is_int($id)||$id<1||in_array($id,$ids,true))throw new \InvalidArgumentException('DUPLICATE_OR_INVALID_URL_ID');$ids[]=$id;}
  // Membership is checked in the same query as ownership, not before it.
  $placeholders=implode(',',array_fill(0,count($ids),'?'));
  $sql='SELECT pu.id,pu.url,s.visible_text FROM project_urls pu INNER JOIN tenant_memberships tm ON tm.tenant_id=pu.tenant_id AND tm.user_id=? AND tm.revoked_at IS NULL INNER JOIN project_memberships pm ON pm.tenant_id=pu.tenant_id AND pm.project_id=pu.project_id AND pm.user_id=? AND pm.revoked_at IS NULL INNER JOIN seo_page_text_snapshots s ON s.tenant_id=pu.tenant_id AND s.project_id=pu.project_id AND s.url_id=pu.id WHERE pu.tenant_id=? AND pu.project_id=? AND pu.id IN ('.$placeholders.')';
  $stmt=$db->prepare($sql);
  $stmt->execute(array_merge([$user,$user,$tenant,$project],$ids));
  $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
  $found=[];
  foreach($rows as $row){$id=(int)$row['id'];if(isset($found[$id]))throw new \RuntimeException('DUPLICATE_STORED_SNAPSHOT');$found[$id]=['tenant_id'=>$tenant,'project_id'=>$project,'user_id'=>$user,'url'=>(string)$row['url'],'text'=>(string)$row['visible_text']];}
  if(count($found)!==count($ids))throw new \DomainException('SNAPSHOT_NOT_FOUND_OR_FORBIDDEN');
  return ['scope'=>['tenant_id'=>$tenant,'project_id'=>$project,'user_id'=>$user],'target'=>$found[$targetUrlId], 'comparisons'=>array_map(static fn(int $id):array=>$found[$id],$comparisonUrlIds)];
 }
 /** Store only the visible text produced by a successful in-process HTML analysis.
  * Call exclusively after authorization of the capture job; never expose as a public text-upload endpoint.
  * The INSERT SELECT rechecks membership and URL ownership at write time.
  */
 public static function storeAnalyzedText(\PDO $db,int $tenant,int $project,int $user,int $urlId,array $analysis,string $visibleText):void {
  if(min($tenant,$project,$user,$urlId)<1)throw new \InvalidArgumentException('INVALID_SNAPSHOT_SCOPE');
  if(($analysis['source']??null)!=='LIVE_HTML'||!is_string($analysis['url']??null)||!is_array($analysis['canonical_factor_report']['factors']??null))throw new \InvalidArgumentException('UNVERIFIED_HTML_ANALYSIS');
  if(!is_string($visibleText)||strlen($visibleText)>200000||!preg_match('//u',$visibleText)||trim($visibleText)==='')throw new \InvalidArgumentException('INVALID_VISIBLE_TEXT');
  $sql='INSERT INTO seo_page_text_snapshots (tenant_id,project_id,url_id,visible_text,captured_at) SELECT pu.tenant_id,pu.project_id,pu.id,?,CURRENT_TIMESTAMP FROM project_urls pu INNER JOIN projects p ON p.id=pu.project_id AND p.tenant_id=pu.tenant_id AND p.archived_at IS NULL INNER JOIN tenant_memberships tm ON tm.tenant_id=pu.tenant_id AND tm.user_id=? AND tm.revoked_at IS NULL INNER JOIN project_memberships pm ON pm.tenant_id=pu.tenant_id AND pm.project_id=pu.project_id AND pm.user_id=? AND pm.revoked_at IS NULL WHERE pu.tenant_id=? AND pu.project_id=? AND pu.id=? AND pu.url=? ON DUPLICATE KEY UPDATE visible_text=VALUES(visible_text),captured_at=VALUES(captured_at)';
  $stmt=$db->prepare($sql);
  $stmt->execute([$visibleText,$user,$user,$tenant,$project,$urlId,$analysis['url']]);
  if($stmt->rowCount()<1)throw new \DomainException('SNAPSHOT_WRITE_FORBIDDEN_OR_UNCHANGED');
 }
 public static function attachToReport(\PDO $db,array $report,int $tenant,int $project,int $user,int $targetUrlId,array $comparisonUrlIds):array {
  $data=self::load($db,$tenant,$project,$user,$targetUrlId,$comparisonUrlIds);
  return ProjectScopedDuplicateReport::attach($report,$data['scope'],$data['target'],$data['comparisons']);
 }
}
