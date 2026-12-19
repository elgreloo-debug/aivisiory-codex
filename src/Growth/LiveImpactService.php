<?php
declare(strict_types=1);
namespace AIVisiory\Growth;
use AIVisiory\Google\GoogleMetrics;
use AIVisiory\Google\GoogleConnections;
use AIVisiory\Google\GoogleOAuth;
use AIVisiory\Security\Security;
/** Fetches BOTH comparison windows from GSC, never trusts client supplied metrics. */
final class LiveImpactService {
 public static function windows(string $afterStart,int $days):array {
  if(!in_array($days,[7,14,28],true))throw new \InvalidArgumentException('INVALID_DAYS');
  $start=\DateTimeImmutable::createFromFormat('!Y-m-d',$afterStart,new \DateTimeZone('UTC'));
  if(!$start||$start->format('Y-m-d')!==$afterStart)throw new \InvalidArgumentException('INVALID_DATE');
  $end=$start->modify('+'.($days-1).' days');
  $latest=new \DateTimeImmutable('yesterday',new \DateTimeZone('UTC'));
  if($end>$latest)throw new \InvalidArgumentException('INCOMPLETE_WINDOW');
  $beforeEnd=$start->modify('-1 day');$beforeStart=$start->modify('-'.$days.' days');
  return ['before_start'=>$beforeStart->format('Y-m-d'),'before_end'=>$beforeEnd->format('Y-m-d'),'after_start'=>$afterStart,'after_end'=>$end->format('Y-m-d')];
 }
 public static function payload(string $start,string $end,string $url):array {
  if(strlen($url)>2048||!filter_var($url,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true))throw new \InvalidArgumentException('INVALID_URL');
  return ['startDate'=>$start,'endDate'=>$end,'dimensions'=>['page'],'dimensionFilterGroups'=>[['filters'=>[['dimension'=>'page','operator'=>'equals','expression'=>$url]]]],'rowLimit'=>1,'dataState'=>'final'];
 }
 public static function metrics(array $response):array {
  $row=$response['rows'][0]??null;
  if($row===null)return ['source'=>'GSC','impressions'=>0,'clicks'=>0,'average_position'=>1,'no_data'=>true];
  if(!is_array($row)||!isset($row['clicks'],$row['impressions'],$row['position'])||!is_numeric($row['clicks'])||!is_numeric($row['impressions'])||!is_numeric($row['position']))throw new \RuntimeException('INVALID_GSC_RESPONSE');
  $clicks=(float)$row['clicks'];$impressions=(float)$row['impressions'];$position=(float)$row['position'];
  if(!is_finite($clicks)||!is_finite($impressions)||!is_finite($position)||$clicks<0||$impressions<0||$clicks>$impressions||$position<1)throw new \RuntimeException('INVALID_GSC_RESPONSE');
  return ['source'=>'GSC','impressions'=>$impressions,'clicks'=>$clicks,'average_position'=>$position,'no_data'=>false];
 }
 public static function fetch(\PDO $db,int $tenant,int $user,int $project,int $actionId,string $afterStart,int $days):array {
  if($actionId<1||!Security::projectAccess($db,$tenant,$user,$project))throw new \RuntimeException('FORBIDDEN');
  $windows=self::windows($afterStart,$days);
  $q=$db->prepare('SELECT url,kind,status FROM growth_actions WHERE id=? AND tenant_id=? AND project_id=? LIMIT 1');
  $q->execute([$actionId,$tenant,$project]);$action=$q->fetch(\PDO::FETCH_ASSOC);
  if(!$action||$action['status']!=='IMPLEMENTED')throw new \RuntimeException('ACTION_NOT_IMPLEMENTED');
  $binding=GoogleMetrics::binding($db,$tenant,$user,$project,'GSC');$resource=(string)$binding['resource_id'];
  if(!str_starts_with($resource,'sc-domain:')&&!preg_match('~^https?://~',$resource))throw new \RuntimeException('INVALID_GSC_RESOURCE');
  $token=GoogleConnections::accessToken($db,$tenant,$user,$project,(int)$binding['connection_id'],'GSC');
  $endpoint='https://searchconsole.googleapis.com/webmasters/v3/sites/'.rawurlencode($resource).'/searchAnalytics/query';
  $get=static fn(string $start,string $end):array=>self::metrics(GoogleOAuth::requestJson($endpoint,self::payload($start,$end,(string)$action['url']),$token));
  $before=$get($windows['before_start'],$windows['before_end']);$after=$get($windows['after_start'],$windows['after_end']);
  $current=GoogleMetrics::binding($db,$tenant,$user,$project,'GSC');
  if((int)$current['connection_id']!==(int)$binding['connection_id']||!hash_equals((string)$current['resource_id'],$resource))throw new \RuntimeException('GOOGLE_BINDING_CHANGED');
  $q->execute([$actionId,$tenant,$project]);$again=$q->fetch(\PDO::FETCH_ASSOC);
  if(!$again||$again['status']!=='IMPLEMENTED'||!hash_equals((string)$again['url'],(string)$action['url']))throw new \RuntimeException('ACTION_CHANGED');
  if(!Security::projectAccess($db,$tenant,$user,$project))throw new \RuntimeException('FORBIDDEN');
  if($before['no_data']||$after['no_data'])return ['status'=>'INSUFFICIENT_DATA','source'=>'GSC','periods'=>$windows,'before'=>$before,'after'=>$after,'causality'=>'NOT_ESTABLISHED','verified_fix'=>false];
  $plan=['verification'=>['baseline'=>$before]];
  $result=ImpactReview::compare($plan,$after,$windows['before_end'],$windows['after_start'],$windows['after_end']);
  $result['periods']=$windows;$result['action_id']=$actionId;$result['fetched_at']=gmdate('c');
  return $result;
 }
}
