<?php
declare(strict_types=1);
namespace AIVisiory\Pagination;

use PDO;
use InvalidArgumentException;
use DomainException;

/** Bounded server-side table pagination using a fixed dataset/column allowlist. */
final class SqlPager {
 private const MAX_PAGE=1000;
 private const MAX_SIZE=100;

 /**
  * Only datasets with an explicit query and access contract may be added here.
  * Never interpolate request values into table, column, or ORDER BY identifiers.
  */
 public static function fetch(PDO $pdo,string $dataset,int $tenantId,int $userId,int $page=1,int $size=20,string $sort='newest',string $search=''):array {
  if($dataset!=='projects')throw new DomainException('DATASET_NOT_FOUND');
  if($tenantId<1||$userId<1||$page<1||$page>self::MAX_PAGE||$size<1||$size>self::MAX_SIZE)throw new InvalidArgumentException('INVALID_PAGING');
  if(strlen($search)>800||preg_match('//u',$search)!==1||mb_strlen($search,'UTF-8')>200||preg_match('/[\x00-\x1f\x7f]/',$search))throw new InvalidArgumentException('INVALID_SEARCH');
  $sortSql=match($sort){'newest'=>'p.created_at DESC, p.id DESC','oldest'=>'p.created_at ASC, p.id ASC','id_asc'=>'p.id ASC','id_desc'=>'p.id DESC','hostname_asc'=>'p.hostname ASC, p.id ASC','hostname_desc'=>'p.hostname DESC, p.id DESC',default=>throw new InvalidArgumentException('INVALID_SORT')};
  $scope='p.tenant_id=:tenant AND tm.user_id=:user AND tm.revoked_at IS NULL AND pm.revoked_at IS NULL';
  if($search!=='')$scope.=" AND p.hostname LIKE :search ESCAPE '='";
  $from=' FROM projects p INNER JOIN tenant_memberships tm ON tm.tenant_id=p.tenant_id INNER JOIN project_memberships pm ON pm.tenant_id=p.tenant_id AND pm.project_id=p.id AND pm.user_id=tm.user_id WHERE '.$scope;
  $count=$pdo->prepare('SELECT COUNT(DISTINCT p.id)'.$from);
  $count->bindValue(':tenant',$tenantId,PDO::PARAM_INT);$count->bindValue(':user',$userId,PDO::PARAM_INT);if($search!=='')$count->bindValue(':search','%'.strtr($search,['='=>'==','%'=>'=%','_'=>'=_']).'%',PDO::PARAM_STR);$count->execute();
  $total=(int)$count->fetchColumn();
  $offset=($page-1)*$size;
  $query=$pdo->prepare('SELECT DISTINCT p.id,p.hostname,p.created_at'.$from.' ORDER BY '.$sortSql.' LIMIT :limit OFFSET :offset');
  $query->bindValue(':tenant',$tenantId,PDO::PARAM_INT);$query->bindValue(':user',$userId,PDO::PARAM_INT);
  if($search!=='')$query->bindValue(':search','%'.strtr($search,['='=>'==','%'=>'=%','_'=>'=_']).'%',PDO::PARAM_STR);
  $query->bindValue(':limit',$size,PDO::PARAM_INT);$query->bindValue(':offset',$offset,PDO::PARAM_INT);$query->execute();
  $rows=$query->fetchAll(PDO::FETCH_ASSOC);$pages=max(1,(int)ceil($total/$size));
  return ['dataset'=>$dataset,'rows'=>$rows,'page'=>$page,'size'=>$size,'total'=>$total,'pages'=>$pages,'has_more'=>$page<$pages,'sort'=>$sort,'q'=>$search];
 }
}
