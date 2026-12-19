<?php
declare(strict_types=1);
namespace AIVisiory\Growth;
use AIVisiory\Google\GoogleConnections;
use AIVisiory\Google\GoogleMetrics;
use AIVisiory\Google\GoogleOAuth;

/** Read-only, on-demand GSC page opportunities. No paid APIs or persistent cache. */
final class GscOpportunityService {
 public static function payload(string $start,string $end,int $limit=250):array {
  if($limit<1||$limit>250)throw new \InvalidArgumentException('INVALID_LIMIT');
  return ['startDate'=>$start,'endDate'=>$end,'dimensions'=>['page'],'rowLimit'=>$limit,'dataState'=>'final'];
 }
 public static function normalize(array $response):array {
  $out=[];
  foreach(($response['rows']??[]) as $row){
   if(!is_array($row))continue;
   $url=$row['keys'][0]??null;
   $clicks=$row['clicks']??null;$impressions=$row['impressions']??null;$position=$row['position']??null;
   if(!is_string($url)||!is_numeric($clicks)||!is_numeric($impressions)||!is_numeric($position))continue;
   if((float)$clicks<0||(float)$impressions<0||!is_finite((float)$position))continue;
   $out[]=['url'=>$url,'clicks'=>(int)$clicks,'impressions'=>(int)$impressions,'position'=>(float)$position];
  }
  return $out;
 }
 public static function fetch(\PDO $db,int $tenant,int $user,int $project,int $days=28):array {
  if(!in_array($days,[7,28,90],true))throw new \InvalidArgumentException('INVALID_RANGE');
  $binding=GoogleMetrics::binding($db,$tenant,$user,$project,'GSC');
  $resource=(string)$binding['resource_id'];
  if(!str_starts_with($resource,'sc-domain:')&&!preg_match('~^https?://~',$resource))throw new \RuntimeException('INVALID_GSC_RESOURCE');
  $token=GoogleConnections::accessToken($db,$tenant,$user,$project,(int)$binding['connection_id'],'GSC');
  [$start,$end]=GoogleMetrics::dates($days);
  $url='https://searchconsole.googleapis.com/webmasters/v3/sites/'.rawurlencode($resource).'/searchAnalytics/query';
  $response=GoogleOAuth::requestJson($url,self::payload($start,$end),$token);
  $rows=self::normalize($response);
  // A Google call can outlive project access or resource authorization.
  $current=GoogleMetrics::binding($db,$tenant,$user,$project,'GSC');
  if((int)$current['connection_id']!==(int)$binding['connection_id']||!hash_equals((string)$current['resource_id'],$resource))throw new \RuntimeException('GOOGLE_BINDING_CHANGED');
  $opportunities=OpportunityEngine::fromGscPages($rows,100,20);
  return ['status'=>'VERIFIED','source'=>'GSC','start'=>$start,'end'=>$end,'sampled_pages'=>count($rows),'sample_limit'=>250,'coverage'=>'TOP_PAGES_ONLY','opportunities'=>$opportunities,'action_plan'=>ActionPlan::build($opportunities),'fetched_at'=>gmdate('c')];
 }
}
