<?php
declare(strict_types=1);
namespace AIVisiory\Http;
require_once __DIR__.'/Security.php';
require_once __DIR__.'/ImpactCalculator.php';
require_once __DIR__.'/ImpactDashboard.php';
use AIVisiory\Security\Security;
use AIVisiory\Impact\ImpactDashboard;
use AIVisiory\Impact\PdoDailyMetricStore;
final class ImpactEndpoint {
 public static function handle(\PDO $db,array $session,array $query):array {
  $identity=Security::requireIdentity($session);
  $project=self::id($query['project_id']??null);
  $url=self::id($query['url_id']??null);
  if(!Security::projectAccess($db,$identity['tenant_id'],$identity['user_id'],$project)||!Security::urlAccess($db,$identity['tenant_id'],$project,$url))throw new \RuntimeException('FORBIDDEN');
  if(($query['source']??null)==='geo'&&($query['metric']??null)==='page_citations'){
   require_once __DIR__.'/PageCitations.php';
   return \AIVisiory\Impact\PageCitations::read($db,$identity['tenant_id'],$identity['user_id'],$project,$url,$query);
  }
  $allowed=[$project];
  $auth=['tenant_id'=>$identity['tenant_id'],'allowed_project_ids'=>$allowed,'owns_url'=>fn(int $t,int $p,int $u):bool=>Security::urlAccess($db,$t,$p,$u)];
  $request=$query;
  $request['project_id']=$project;$request['url_id']=$url;
  return (new ImpactDashboard(new PdoDailyMetricStore($db)))->report($auth,$request);
 }
 private static function id(mixed $id):int {if(!is_string($id)||!preg_match('/^[1-9][0-9]{0,17}$/D',$id))throw new \InvalidArgumentException('INVALID_ID');$n=filter_var($id,FILTER_VALIDATE_INT);if($n===false)throw new \InvalidArgumentException('INVALID_ID');return $n;}
}
