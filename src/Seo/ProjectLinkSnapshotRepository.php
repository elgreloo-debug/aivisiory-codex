<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/SiteInternalLinkGraph.php';
/** Only capture-derived link targets; project membership is enforced in SQL for reads and writes. */
final class ProjectLinkSnapshotRepository {
 public static function store(\PDO $db,int $tenant,int $project,int $user,int $urlId,array $report,array $links):void {
  if(min($tenant,$project,$user,$urlId)<1||($report['source']??null)!=='LIVE_HTML'||!is_string($report['url']??null))throw new \InvalidArgumentException('INVALID_CAPTURE');
  if(count($links)>20000||!array_is_list($links))throw new \InvalidArgumentException('INVALID_LINKS');
  foreach($links as $link)if(!is_string($link)||strlen($link)>2048)throw new \InvalidArgumentException('INVALID_LINK');
  $json=json_encode(array_values(array_unique($links)),JSON_THROW_ON_ERROR);
  if(strlen($json)>1000000)throw new \InvalidArgumentException('LINK_PAYLOAD_TOO_LARGE');
  $sql='INSERT INTO seo_page_link_snapshots (tenant_id,project_id,url_id,links_json,captured_at) SELECT pu.tenant_id,pu.project_id,pu.id,?,CURRENT_TIMESTAMP FROM project_urls pu INNER JOIN projects p ON p.id=pu.project_id AND p.tenant_id=pu.tenant_id AND p.archived_at IS NULL INNER JOIN tenant_memberships tm ON tm.tenant_id=pu.tenant_id AND tm.user_id=? AND tm.revoked_at IS NULL INNER JOIN project_memberships pm ON pm.tenant_id=pu.tenant_id AND pm.project_id=pu.project_id AND pm.user_id=? AND pm.revoked_at IS NULL WHERE pu.tenant_id=? AND pu.project_id=? AND pu.id=? AND pu.url=? ON DUPLICATE KEY UPDATE links_json=VALUES(links_json),captured_at=VALUES(captured_at)';
  $q=$db->prepare($sql);$q->execute([$json,$user,$user,$tenant,$project,$urlId,$report['url']]);
  if($q->rowCount()===0)throw new \DomainException('LINK_SNAPSHOT_WRITE_NOT_CONFIRMED');
 }
 public static function graph(\PDO $db,int $tenant,int $project,int $user,array $urlIds):array {
  if(min($tenant,$project,$user)<1||!array_is_list($urlIds)||count($urlIds)<2||count($urlIds)>100||count(array_unique($urlIds))!==count($urlIds))throw new \InvalidArgumentException('INVALID_GRAPH_SELECTION');
  foreach($urlIds as $id)if(!is_int($id)||$id<1)throw new \InvalidArgumentException('INVALID_GRAPH_ID');
  $sql='SELECT pu.id,pu.url,s.links_json,s.captured_at FROM project_urls pu INNER JOIN tenant_memberships tm ON tm.tenant_id=pu.tenant_id AND tm.user_id=? AND tm.revoked_at IS NULL INNER JOIN project_memberships pm ON pm.tenant_id=pu.tenant_id AND pm.project_id=pu.project_id AND pm.user_id=? AND pm.revoked_at IS NULL INNER JOIN seo_page_link_snapshots s ON s.tenant_id=pu.tenant_id AND s.project_id=pu.project_id AND s.url_id=pu.id WHERE pu.tenant_id=? AND pu.project_id=? AND pu.id IN ('.implode(',',array_fill(0,count($urlIds),'?')).')';
  $q=$db->prepare($sql);$q->execute(array_merge([$user,$user,$tenant,$project],$urlIds));$found=[];$capturedAt=[];
  foreach($q->fetchAll(\PDO::FETCH_ASSOC) as $row){$id=(int)$row['id'];if(isset($found[$id]))throw new \DomainException('DUPLICATE_LINK_SNAPSHOT');$links=json_decode((string)$row['links_json'],true,32,JSON_THROW_ON_ERROR);if(!is_array($links)||!array_is_list($links)||!is_string($row['captured_at']??null))throw new \DomainException('CORRUPT_LINK_SNAPSHOT');$url=(string)$row['url'];$found[$id]=['url'=>$url,'links'=>$links];$capturedAt[$url]=$row['captured_at'];}
  if(count($found)!==count($urlIds))throw new \DomainException('LINK_SNAPSHOT_NOT_FOUND_OR_FORBIDDEN');
  $analysis=SiteInternalLinkGraph::analyze(array_map(static fn(int $id):array=>$found[$id],$urlIds));
  ksort($capturedAt,SORT_STRING);$times=array_values($capturedAt);sort($times,SORT_STRING);
  $analysis['snapshot_provenance']=['captured_at_by_url'=>$capturedAt,'earliest_captured_at'=>$times[0]??null,'latest_captured_at'=>$times[count($times)-1]??null,'timestamps_are_database_capture_times'=>true];
  return $analysis;
 }
}
