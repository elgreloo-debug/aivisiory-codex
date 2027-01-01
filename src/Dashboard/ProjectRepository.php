<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;
require_once __DIR__.'/../Ui/CheckScore.php';
require_once __DIR__.'/../Ui/Grid.php';
use AIVisiory\Ui\{CheckScore,Grid};
final class ProjectRepository {
 public static function listForUser(\PDO $db,int $tenant,int $user,int $limit=20,int $offset=0):array {
  if($tenant<1||$user<1)throw new \InvalidArgumentException('INVALID_SCOPE');
  $limit=max(1,min(50,$limit));$offset=max(0,$offset);
  $sql='SELECT p.id,p.hostname,p.created_at FROM projects p INNER JOIN project_memberships pm ON pm.project_id=p.id AND pm.tenant_id=p.tenant_id AND pm.user_id=:u AND pm.revoked_at IS NULL INNER JOIN tenant_memberships tm ON tm.tenant_id=p.tenant_id AND tm.user_id=:u2 AND tm.revoked_at IS NULL WHERE p.tenant_id=:t AND p.archived_at IS NULL ORDER BY p.id DESC LIMIT '.$limit.' OFFSET '.$offset;
  $q=$db->prepare($sql);$q->execute(['u'=>$user,'u2'=>$user,'t'=>$tenant]);return $q->fetchAll(\PDO::FETCH_ASSOC);
 }
 /** Active working lists exclude archived projects without deleting historical reports. */
 public static function activeProject(\PDO $db,int $tenant,int $user,int $project):?array {
  if(min($tenant,$user,$project)<1)throw new \InvalidArgumentException('INVALID_SCOPE');
  $q=$db->prepare('SELECT p.id,p.hostname FROM projects p
   JOIN project_memberships pm ON pm.tenant_id=p.tenant_id AND pm.project_id=p.id AND pm.user_id=? AND pm.revoked_at IS NULL
   JOIN tenant_memberships tm ON tm.tenant_id=p.tenant_id AND tm.user_id=pm.user_id AND tm.revoked_at IS NULL
   WHERE p.tenant_id=? AND p.id=? AND p.archived_at IS NULL');
  $q->execute([$user,$tenant,$project]);
  return $q->fetch(\PDO::FETCH_ASSOC)?:null;
 }
 public static function activePage(\PDO $db,int $tenant,int $user,int $page):array {
  if(min($tenant,$user,$page)<1||$page>100000)throw new \InvalidArgumentException('INVALID_PAGE');
  $q=$db->prepare('SELECT COUNT(*) FROM projects p
   JOIN project_memberships pm ON pm.tenant_id=p.tenant_id AND pm.project_id=p.id AND pm.user_id=? AND pm.revoked_at IS NULL
   JOIN tenant_memberships tm ON tm.tenant_id=p.tenant_id AND tm.user_id=pm.user_id AND tm.revoked_at IS NULL
   WHERE p.tenant_id=? AND p.archived_at IS NULL');
  $q->execute([$user,$tenant]);
  $total=(int)$q->fetchColumn();
  $pages=max(1,(int)ceil($total/20));
  $page=min($page,$pages);
  $items=self::listForUser($db,$tenant,$user,20,($page-1)*20);
  return compact('items','page','pages','total');
 }
 /** Resolve a deep link within the caller's active projects, including later pages. */
 public static function dashboardPage(\PDO $db,int $tenant,int $user,int $requested,int $page,array $filters=[]):array {
  if(min($tenant,$user,$page)<1||$requested<0)throw new \InvalidArgumentException('INVALID_SCOPE');
  $joins=' FROM projects p
   JOIN project_memberships pm ON pm.tenant_id=p.tenant_id AND pm.project_id=p.id AND pm.user_id=? AND pm.revoked_at IS NULL
   JOIN tenant_memberships tm ON tm.tenant_id=p.tenant_id AND tm.user_id=pm.user_id AND tm.revoked_at IS NULL';
  $conditions=' WHERE p.tenant_id=? AND p.archived_at IS NULL';
  $scope=$joins.$conditions;
  $lang=in_array($filters['lang']??'', ['ru','uk','en'],true)?$filters['lang']:'ru';
  $grid=Grid::live($filters,$lang,20,['added'=>['ru'=>'Дата','uk'=>'Дата','en'=>'Date'][$lang],'site'=>'URL',
    'score'=>['ru'=>'Оценка','uk'=>'Оцінка','en'=>'Score'][$lang],'urls'=>'URL ×','checks'=>['ru'=>'Анализы','uk'=>'Аналізи','en'=>'Checks'][$lang]],'project');
  $bindings=[$user,$tenant];
  $conditions.=$grid->filter(['p.hostname','p.created_at'],$bindings);
  $order=$grid->order(['added'=>'created_at','site'=>'hostname','score'=>'check_score','urls'=>'url_count','checks'=>'analysis_count'],'id DESC');
  if($grid->sort==='score')$order='check_score IS NULL,'.$order;
  // For date/domain order, paginate authorized project IDs before reading URL history.
  $deferStats=in_array($grid->sort,['added','site'],true);
  $metrics='(SELECT COUNT(*) FROM seo_page_checks c WHERE c.tenant_id=p.tenant_id AND c.project_id=p.id) AS analysis_count,
   stats.url_count,stats.rated,stats.check_score';
  $statsJoin=' JOIN LATERAL (SELECT COUNT(*) AS url_count,COUNT('.CheckScore::VALUE.') AS rated,AVG('.CheckScore::VALUE.') AS check_score
     FROM project_urls pu '.CheckScore::LATEST.' WHERE pu.tenant_id=p.tenant_id AND pu.project_id=p.id) stats ON TRUE';
  $base='SELECT p.id,p.hostname,p.created_at'.($deferStats?',p.tenant_id':','.$metrics).
    $joins.($deferStats?'':$statsJoin).$conditions;
  $ranked='WITH active_projects AS ('.$base.'), numbered AS
    (SELECT active_projects.*,ROW_NUMBER() OVER (ORDER BY '.$order.') AS rn FROM active_projects) ';
  if ($requested) {
   $q=$db->prepare($ranked.'SELECT COUNT(*) AS total,MAX(IF(id=?,rn,NULL)) AS pos FROM numbered');
   $q->execute([...$bindings,$requested]);
  } else {
   $q=$db->prepare('SELECT COUNT(*) AS total'.$joins.$conditions);
   $q->execute($bindings);
  }
  $counts=$q->fetch(\PDO::FETCH_ASSOC);
  if($requested&&!$counts['pos'])return [];
  $total=(int)$counts['total'];
  $pages=max(1,(int)ceil($total/20));
  $page=$requested?intdiv((int)$counts['pos']-1,20)+1:min($page,$pages);
  // A direct link needs a rank only to locate its page. Browsing only reads that page.
  $slice=$base.' ORDER BY '.$order.' LIMIT '.$grid->limit.' OFFSET '.(($page-1)*20);
  $q=$db->prepare($deferStats?
    'SELECT p.id,p.hostname,p.created_at,'.$metrics.' FROM ('.$slice.') p'.$statsJoin.' ORDER BY '.$order:$slice);
  $q->execute($bindings);
  $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
  $grid=Grid::live(['project_page'=>$page]+$filters,$lang,20,$grid->labels(),'project');
  $ids=array_map('intval',array_column($rows,'id'));
  $active=$requested;
  if($requested&&!in_array($requested,$ids,true))return [];
  $search=[];
  $term=$grid->fragment?'':($filters['project_search']??'');
  if(!is_string($term)||!mb_check_encoding($term,'UTF-8')||mb_strlen($term,'UTF-8')>253||preg_match('/[[:cntrl:]]/u',$term))throw new \InvalidArgumentException('INVALID_FILTER');
  $term=trim($term);
  if($term!==''){
   $number=filter_var($filters['search_page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
   if(!$number)throw new \InvalidArgumentException('INVALID_ID');
   $match=$scope." AND p.hostname LIKE ? ESCAPE '!'";
   $args=[$user,$tenant,'%'.str_replace(['!','%','_'],['!!','!%','!_'],$term).'%'];
   $q=$db->prepare('SELECT COUNT(*)'.$match);
   $q->execute($args);
   $count=(int)$q->fetchColumn();
   $last=max(1,(int)ceil($count/10));
   $number=min($number,$last);
   $q=$db->prepare('SELECT p.id,p.hostname'.$match.' ORDER BY p.hostname,p.id LIMIT 10 OFFSET '.(($number-1)*10));
   $q->execute($args);
   $matches=$q->fetchAll(\PDO::FETCH_ASSOC);
   $search=compact('term','number','last','count','matches');
  }
  $history=$active?self::serviceHistory($db,$tenant,$user,$active,$filters):[];
  $services=$history['rows']??[];
  return compact('grid','rows','total','page','pages','active','services','history','search');
 }
 public static function serviceHistory(\PDO $db,int $tenant,int $user,int $project,array $input):array {
  require_once __DIR__.'/../ServiceWorkbench/HistoryFilters.php';
  require_once __DIR__.'/DashboardLocalization.php';
  $defaults=['service_q'=>'','service_kind'=>'','service_state'=>'','service_number'=>'','service_from'=>'','service_to'=>'','service_order'=>'newest','service_page'=>'1','service_blocks'=>'1'];
  $f=array_intersect_key($input,$defaults)+$defaults;
  foreach($f as $key=>$value)if(!is_string($value)||strlen($value)>($key==='service_q'?800:64))throw new \InvalidArgumentException('INVALID_FILTER');
  $sort=$f['service_order']==='issues'?'most_issues':$f['service_order'];
  $lang=DashboardLocalization::locale($input['lang']??null);
  $filter=\AIVisiory\ServiceWorkbench\HistoryFilters::compile($lang,$f['service_q'],$sort);
  $f['service_q']=trim($f['service_q']);
  if(!in_array($f['service_state'],['','PARTIAL','NEEDS_DATA','NEEDS_CONNECTION'],true)
    ||!preg_match('/^[a-zA-Z0-9_-]{0,64}$/D',$f['service_kind']))throw new \InvalidArgumentException('INVALID_FILTER');
  foreach(['service_number','service_page'] as $key){
   if($key==='service_number'&&$f[$key]==='')continue;
   if(!preg_match('/^[1-9][0-9]*$/D',$f[$key])||!filter_var($f[$key],FILTER_VALIDATE_INT))throw new \InvalidArgumentException('INVALID_ID');
  }
  foreach(['service_from','service_to'] as $key){
   $date=$f[$key];
   if($date!==''&&(!preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D',$date)
      ||\DateTimeImmutable::createFromFormat('!Y-m-d',$date)?->format('Y-m-d')!==$date))throw new \InvalidArgumentException('INVALID_DATE');
  }
  if($f['service_to']!==''&&$f['service_from']>$f['service_to'])throw new \InvalidArgumentException('INVALID_DATE_RANGE');
  // Keep the same membership and ownership checks on options, totals and rows.
  $where=' FROM service_runs r
    JOIN projects p ON p.tenant_id=r.tenant_id AND p.id=r.project_id AND p.archived_at IS NULL
    JOIN tenant_memberships tm ON tm.tenant_id=r.tenant_id AND tm.user_id=r.user_id AND tm.revoked_at IS NULL
    JOIN project_memberships pm ON pm.tenant_id=r.tenant_id AND pm.project_id=r.project_id AND pm.user_id=r.user_id AND pm.revoked_at IS NULL
    WHERE r.tenant_id=? AND r.user_id=? AND r.project_id=?';
  $params=[$tenant,$user,$project];
  $q=$db->prepare('SELECT r.service_id,COUNT(*)'.$where.' GROUP BY r.service_id ORDER BY r.service_id');
  $q->execute($params);
  $kinds=$q->fetchAll(\PDO::FETCH_KEY_PAIR);
  $total=array_sum($kinds);
  foreach(['service_kind'=>'service_id =','service_state'=>'state =','service_number'=>'id =','service_from'=>'created_at >=','service_to'=>'created_at <='] as $key=>$condition){
   if($f[$key]==='')continue;
   $where.=' AND r.'.$condition.' ?';
   $params[]=$f[$key].match($key){'service_from'=>' 00:00:00','service_to'=>' 23:59:59',default=>''};
  }
  $where.=$filter['where'];
  array_push($params,...$filter['params']);
  if(count($params)>3||$filter['where']!==''){
   $q=$db->prepare('SELECT COUNT(*)'.$where);
   $q->execute($params);
   $total=(int)$q->fetchColumn();
  }
  if(!preg_match('/^[1-5]$/D',$f['service_blocks']))throw new \InvalidArgumentException('INVALID_PAGE');
  $blocks=(int)$f['service_blocks'];
  $size=5;
  $pages=max(1,(int)ceil($total/$size));
  $page=min($pages,(int)$f['service_page']);
  $f['service_page']=(string)$page;
  $query=array_diff_assoc($f,$defaults);
  $q=$db->prepare('SELECT r.id,r.service_id,r.created_at,r.state,r.issues'.$where.' ORDER BY '.$filter['order'].' LIMIT '.($size*$blocks).' OFFSET '.(($page-1)*$size));
  $q->execute([...$params,...$filter['orderParams']]);
  $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
  return compact('rows','kinds','query','page','pages','total');
 }
 public static function membershipRole(\PDO $db,int $tenant,int $user):?string {
  $q=$db->prepare('SELECT role FROM tenant_memberships WHERE tenant_id=:t AND user_id=:u AND revoked_at IS NULL LIMIT 1');$q->execute(['t'=>$tenant,'u'=>$user]);$role=$q->fetchColumn();return is_string($role)?$role:null;
 }
 public static function listArchivedForManager(\PDO $db,int $tenant,int $user,int $limit=50,?Grid $grid=null):array {
  if($tenant<1||$user<1)throw new \InvalidArgumentException('INVALID_SCOPE');$role=self::membershipRole($db,$tenant,$user);if(!in_array($role,['owner','admin'],true))throw new \RuntimeException('FORBIDDEN');
  $order=$grid?->order(['date'=>'archived_at','host'=>'hostname'],'id DESC')??'archived_at DESC,id DESC';
  $args=[$tenant,$user];
  $filter=$grid?->filter(['hostname','archived_at'],$args)??'';
  $q=$db->prepare("SELECT COUNT(*) OVER() AS total,id,hostname,created_at,archived_at,archived_by_user_id
    FROM projects p WHERE tenant_id=? AND archived_at IS NOT NULL
    AND EXISTS (SELECT 1 FROM tenant_memberships tm WHERE tm.tenant_id=p.tenant_id AND tm.user_id=?
      AND tm.revoked_at IS NULL AND tm.role IN ('owner','admin'))".$filter.' ORDER BY '.$order.
    ' LIMIT '.($grid?->limit??max(1,min(50,$limit))).' OFFSET '.($grid?->offset??0));
  $q->execute($args);return $q->fetchAll(\PDO::FETCH_ASSOC);
 }
}
