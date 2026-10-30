<?php
declare(strict_types=1);
namespace AIVisiory\Recommendations;
use PDO;
/** Read-only tenant-scoped, server-side page retrieval. Never trust tenant from query string. */
final class RecommendationRepository {
 public function __construct(private PDO $db) {}
 public function page(int $tenantId,int $projectId,int $urlId,int $userId,int $limit=20,?int $beforeId=null,string $sort='newest'):array {
  if(min($tenantId,$projectId,$urlId,$userId)<1 || $limit<1 || $limit>100 || ($beforeId!==null && $beforeId<1)) throw new \InvalidArgumentException('Invalid scope/pagination');
  if(!in_array($sort,['newest','oldest'],true)) throw new \InvalidArgumentException('Invalid sort');
  // Membership is checked in the same query as data retrieval (no unscoped lookup).
  $op=$sort==='newest'?'DESC':'ASC';
  $cursor=$beforeId===null?'':(' AND r.id '.($sort==='newest'?'<':'>').' :cursor');
  $sql='SELECT r.id,r.check_id,r.severity,r.status,r.priority_score,r.content_json,r.created_at FROM recommendations r '
   .'JOIN project_memberships pm ON pm.tenant_id=r.tenant_id AND pm.project_id=r.project_id AND pm.user_id=:user_id AND pm.revoked_at IS NULL '
   .'JOIN tenant_memberships tm ON tm.tenant_id=r.tenant_id AND tm.user_id=:member_id AND tm.revoked_at IS NULL '
   .'WHERE r.tenant_id=:tenant_id AND r.project_id=:project_id AND r.url_id=:url_id'.$cursor.' ORDER BY r.id '.$op.' LIMIT :page_limit';
  $s=$this->db->prepare($sql);
  $s->bindValue(':user_id',$userId,PDO::PARAM_INT);$s->bindValue(':member_id',$userId,PDO::PARAM_INT);
  $s->bindValue(':tenant_id',$tenantId,PDO::PARAM_INT);$s->bindValue(':project_id',$projectId,PDO::PARAM_INT);$s->bindValue(':url_id',$urlId,PDO::PARAM_INT);
  if($beforeId!==null)$s->bindValue(':cursor',$beforeId,PDO::PARAM_INT);
  $s->bindValue(':page_limit',$limit+1,PDO::PARAM_INT);$s->execute();
  $rows=$s->fetchAll(PDO::FETCH_ASSOC);$more=count($rows)>$limit;
  if($more)array_pop($rows);
  return ['rows'=>$rows,'has_more'=>$more,'next_cursor'=>$more&&$rows?(int)end($rows)['id']:null];
 }
}
