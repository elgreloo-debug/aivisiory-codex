<?php
declare(strict_types=1);
namespace AIVisiory\PageSet;
require_once __DIR__.'/PageSetReport.php';require_once __DIR__.'/../LocalAnalysis/LocalReportStore.php';require_once __DIR__.'/../LocalAnalysis/WorkspaceText.php';
use AIVisiory\Security\Security;
use AIVisiory\LocalAnalysis\{LocalReportStore,WorkspaceText};
final class PageSetStore {
 public static function save(\PDO $db,int $tenant,int $user,int $project,array $pages,string $key,string $lang='en'):array {
  if(!preg_match('/^[a-f0-9]{32}$/D',$key)||!array_is_list($pages)||count($pages)<2||count($pages)>20)throw new \InvalidArgumentException('INVALID_PAGE_SET');$lang=WorkspaceText::locale($lang);$seen=[];$bytes=0;
  foreach($pages as $p){if(!is_array($p)||array_diff(array_keys($p),['url_id','html'])||!is_int($p['url_id']??null)||$p['url_id']<1||!is_string($p['html']??null)||trim($p['html'])===''||!preg_match('//u',$p['html'])||str_contains($p['html'],"\0")||isset($seen[$p['url_id']]))throw new \InvalidArgumentException('INVALID_PAGE_SET');$seen[$p['url_id']]=true;$bytes+=strlen($p['html']);}if($bytes>1048576)throw new \InvalidArgumentException('PAGE_SET_LIMIT');
  usort($pages,static fn($a,$b)=>$a['url_id']<=>$b['url_id']);if($db->inTransaction())throw new \LogicException('TRANSACTION_CONFLICT');$db->beginTransaction();
  try{Security::lockProjectAccess($db,$tenant,$user,$project,activeOnly:true);$bound=[];$q=$db->prepare('SELECT pu.url,p.hostname FROM project_urls pu JOIN projects p ON p.id=pu.project_id AND p.tenant_id=pu.tenant_id WHERE pu.id=? AND pu.tenant_id=? AND pu.project_id=? FOR UPDATE');
   foreach($pages as $p){$q->execute([$p['url_id'],$tenant,$project]);$row=$q->fetch(\PDO::FETCH_ASSOC);if(!$row)throw new \RuntimeException('FORBIDDEN');if(\AIVisiory\Dashboard\UrlIntake::normalize($row['url'],$row['hostname'])!==$row['url'])throw new \InvalidArgumentException('INVALID_STORED_URL');$bound[]=$p+['url'=>$row['url']];}
   $digest=hash('sha256',json_encode([PageSetReport::VERSION,$lang,$bound],JSON_THROW_ON_ERROR),true);
   $q=$db->prepare('SELECT id,input_sha256 FROM page_set_reports WHERE tenant_id=? AND project_id=? AND user_id=? AND request_key=? FOR UPDATE');$q->execute([$tenant,$project,$user,$key]);$old=$q->fetch(\PDO::FETCH_ASSOC);
   if($old){if(!hash_equals($old['input_sha256'],$digest))throw new \DomainException('IDEMPOTENCY_CONFLICT');$db->commit();return ['report_id'=>(int)$old['id'],'replayed'=>true];}
   $q=$db->prepare('SELECT COUNT(*) FROM page_set_reports WHERE tenant_id=? AND project_id=? AND user_id=? AND created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 10 MINUTE)');$q->execute([$tenant,$project,$user]);if((int)$q->fetchColumn()>=20)throw new \RuntimeException('LOCAL_ANALYSIS_RATE_LIMIT');
   $result=PageSetReport::analyze($bound,$project,$lang);$scope=hex2bin($result['scope_sha256']);$q=$db->prepare('SELECT id,report_json FROM page_set_reports WHERE tenant_id=? AND project_id=? AND user_id=? AND scope_sha256=? ORDER BY id DESC LIMIT 1');$q->execute([$tenant,$project,$user,$scope]);$baseline=$q->fetch(\PDO::FETCH_ASSOC);
   if($baseline){$result['comparison']=PageSetReport::compare(json_decode($baseline['report_json'],true,64,JSON_THROW_ON_ERROR),$result);$result['comparison']['baseline_report_id']=(int)$baseline['id'];}
   $json=json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);if(strlen($json)>524288)throw new \InvalidArgumentException('REPORT_TOO_LARGE');
   $q=$db->prepare('INSERT INTO page_set_reports(tenant_id,project_id,user_id,request_key,input_sha256,scope_sha256,analyzer_version,issues,report_json) VALUES(?,?,?,?,?,?,?,?,?)');$q->execute([$tenant,$project,$user,$key,$digest,$scope,PageSetReport::VERSION,$result['summary']['issues'],$json]);$id=(int)$db->lastInsertId();$db->commit();return ['report_id'=>$id,'replayed'=>false];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function get(\PDO $db,int $tenant,int $user,int $project,int $id):array {
  LocalReportStore::project($db,$tenant,$user,$project);
  if($id<1)throw new \InvalidArgumentException('INVALID_REPORT');
  $q=$db->prepare('SELECT id,created_at,source,analyzer_version,report_json,scope_sha256
    FROM page_set_reports WHERE tenant_id=? AND project_id=? AND user_id=? AND id=? LIMIT 1');
  $q->execute([$tenant,$project,$user,$id]);
  $row=$q->fetch(\PDO::FETCH_ASSOC);
  if(!$row)throw new \RuntimeException('LOCAL_REPORT_NOT_FOUND');
  $result=json_decode($row['report_json'],true,64,JSON_THROW_ON_ERROR);
  if(($result['source']??null)!=='USER_SUPPLIED_PAGE_SET'||!in_array($result['version']??null,[PageSetReport::VERSION,'page-set-v275'],true))
   throw new \RuntimeException('INVALID_SET_REPORT');
  // A legacy comparison may contain another member's results, even if this report is ours.
  $prior=$result['comparison']['baseline_report_id']??null;
  $visible=false;
  if(is_int($prior)&&$prior>0&&$prior<$id){
   $q=$db->prepare('SELECT 1 FROM page_set_reports
     WHERE tenant_id=? AND project_id=? AND user_id=? AND id=? AND scope_sha256=?');
   $q->execute([$tenant,$project,$user,$prior,$row['scope_sha256']]);
   $visible=(bool)$q->fetchColumn();
  }
  if(!$visible)$result['comparison']=['status'=>'NO_BASELINE'];
  $row['result']=$result;
  unset($row['report_json'],$row['scope_sha256']);
  return $row;
 }
 public static function page(\PDO $db,int $tenant,int $user,int $project,int $page=1,string $q='',string $state='all',string $sort='newest'):array {
  LocalReportStore::project($db,$tenant,$user,$project);if($page<1||$page>100000||strlen($q)>200||!in_array($state,['all','issues','clear'],true)||!in_array($sort,['newest','oldest','most_issues','fewest_issues'],true))throw new \InvalidArgumentException('INVALID_FILTER');
  $where=' WHERE tenant_id=? AND project_id=? AND user_id=?';$params=[$tenant,$project,$user];if($q!==''){if(!ctype_digit($q))$where.=' AND 1=0';else{$where.=' AND id=?';$params[]=$q;}}if($state!=='all')$where.=$state==='issues'?' AND issues>0':' AND issues=0';$order=match($sort){'oldest'=>'id ASC','most_issues'=>'issues DESC,id DESC','fewest_issues'=>'issues ASC,id DESC',default=>'id DESC'};
  $s=$db->prepare('SELECT COUNT(*) FROM page_set_reports'.$where);$s->execute($params);$total=(int)$s->fetchColumn();$pages=max(1,(int)ceil($total/20));$page=min($page,$pages);$s=$db->prepare('SELECT id,created_at,issues FROM page_set_reports'.$where.' ORDER BY '.$order.' LIMIT 20 OFFSET '.(($page-1)*20));$s->execute($params);return ['items'=>$s->fetchAll(\PDO::FETCH_ASSOC),'page'=>$page,'pages'=>$pages,'total'=>$total,'per_page'=>20];
 }
}
