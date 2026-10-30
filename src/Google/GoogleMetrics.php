<?php
declare(strict_types=1);
namespace AIVisiory\Google;
use AIVisiory\Security\Security;
final class GoogleMetrics {
 public static function binding(\PDO $db,int $tenant,int $user,int $project,string $type):array {
  if(!in_array($type,['GSC','GA4'],true)||!Security::projectAccess($db,$tenant,$user,$project))throw new \RuntimeException('FORBIDDEN');
  $q=$db->prepare('SELECT b.resource_id,b.connection_id FROM google_resource_bindings b INNER JOIN google_connections c ON c.id=b.connection_id AND c.tenant_id=b.tenant_id AND c.project_id=b.project_id AND c.disconnected_at IS NULL WHERE b.tenant_id=? AND b.project_id=? AND b.resource_type=? LIMIT 1');
  $q->execute([$tenant,$project,$type]);$r=$q->fetch(\PDO::FETCH_ASSOC);if(!$r)throw new \RuntimeException('GOOGLE_RESOURCE_NOT_CONNECTED');return $r;
 }
 public static function dates(int $days=28):array {
  if($days<1||$days>90)throw new \InvalidArgumentException('INVALID_RANGE');
  $end=new \DateTimeImmutable('yesterday',new \DateTimeZone('UTC'));return [$end->sub(new \DateInterval('P'.($days-1).'D'))->format('Y-m-d'),$end->format('Y-m-d')];
 }
 public static function priorDates(string $start,int $days):array {
  if($days<1||$days>90||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$start))throw new \InvalidArgumentException('INVALID_RANGE');
  $first=\DateTimeImmutable::createFromFormat('!Y-m-d',$start,new \DateTimeZone('UTC'));
  if(!$first||$first->format('Y-m-d')!==$start)throw new \InvalidArgumentException('INVALID_DATE');
  return [$first->sub(new \DateInterval('P'.$days.'D'))->format('Y-m-d'),$first->sub(new \DateInterval('P1D'))->format('Y-m-d')];
 }
 public static function summarize(string $type,array $rows):array {
  $sum=static fn(string $key):float=>array_reduce($rows,static fn(float $n,array $r):float=>$n+(float)($r[$key]??0),0.0);
  if($type==='GSC'){
   $clicks=$sum('clicks');$impressions=$sum('impressions');$weighted=0.0;
   foreach($rows as $r)$weighted+=(float)($r['position']??0)*(float)($r['impressions']??0);
   return ['clicks'=>$clicks,'impressions'=>$impressions,'ctr'=>$impressions>0?round(100*$clicks/$impressions,2):null,'position'=>$impressions>0?round($weighted/$impressions,2):null];
  }
  if($type==='GA4')return ['sessions'=>$sum('sessions'),'key_events'=>$sum('key_events'),'active_users_daily_sum'=>$sum('active_users')];
  throw new \InvalidArgumentException('INVALID_SOURCE');
 }
 public static function gscPayload(string $start,string $end):array {return ['startDate'=>$start,'endDate'=>$end,'dimensions'=>['date'],'rowLimit'=>90,'dataState'=>'final'];}
 public static function ga4Payload(string $start,string $end):array {return ['dateRanges'=>[['startDate'=>$start,'endDate'=>$end]],'dimensions'=>[['name'=>'date']],'metrics'=>[['name'=>'sessions'],['name'=>'activeUsers'],['name'=>'keyEvents']],'limit'=>'90'];}
 public static function normalizeGsc(array $response):array {
  $out=[];foreach($response['rows']??[] as $row){$date=$row['keys'][0]??null;if(!is_string($date)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date))continue;
   $out[]=['date'=>$date,'clicks'=>max(0,(int)($row['clicks']??0)),'impressions'=>max(0,(int)($row['impressions']??0)),'ctr'=>round((float)($row['ctr']??0)*100,2),'position'=>round((float)($row['position']??0),2)];}
  return $out;
 }
 public static function normalizeGa4(array $response):array {
  $out=[];foreach($response['rows']??[] as $row){$d=$row['dimensionValues'][0]['value']??null;if(!is_string($d)||!preg_match('/^\d{8}$/D',$d))continue;
   $out[]=['date'=>substr($d,0,4).'-'.substr($d,4,2).'-'.substr($d,6,2),'sessions'=>max(0,(int)($row['metricValues'][0]['value']??0)),'active_users'=>max(0,(int)($row['metricValues'][1]['value']??0)),'key_events'=>max(0,(float)($row['metricValues'][2]['value']??0))];}
  return $out;
 }
 /** Verified, page-scoped Google measurements. GA4 sessions are landing-page sessions, not organic-only sessions. */
 public static function fetchPage(\PDO $db,int $tenant,int $user,int $project,int $urlId,string $type,int $days=28,bool $compare=true,bool $organicOnly=false):array {
  if($urlId<1||!in_array($type,['GSC','GA4'],true)||$days<1||$days>90)throw new \InvalidArgumentException('INVALID_REQUEST');
  if(!Security::projectAccess($db,$tenant,$user,$project)||!Security::urlAccess($db,$tenant,$project,$urlId))throw new \RuntimeException('FORBIDDEN');
  $q=$db->prepare('SELECT url FROM project_urls WHERE id=? AND tenant_id=? AND project_id=? LIMIT 1');
  $q->execute([$urlId,$tenant,$project]);$page=$q->fetchColumn();
  if(!is_string($page)||$page==='')throw new \RuntimeException('PAGE_NOT_FOUND');
  $binding=self::binding($db,$tenant,$user,$project,$type);
  $token=GoogleConnections::accessToken($db,$tenant,$user,$project,(int)$binding['connection_id']);
  [$start,$end]=self::dates($days);
  $fetch=static function(string $from,string $to)use($type,$binding,$token,$page,$organicOnly):array {
   if($type==='GSC'){
    $resource=(string)$binding['resource_id'];
    if(!str_starts_with($resource,'sc-domain:')&&!preg_match('~^https?://~',$resource))throw new \RuntimeException('INVALID_GSC_RESOURCE');
    $endpoint='https://searchconsole.googleapis.com/webmasters/v3/sites/'.rawurlencode($resource).'/searchAnalytics/query';
    $response=GoogleOAuth::requestJson($endpoint,PageMetricsScope::gsc($page,$from,$to),$token);
    return self::normalizeGsc($response);
   }
   $resource=(string)$binding['resource_id'];
   if(!preg_match('~^properties/[0-9]+$~D',$resource))throw new \RuntimeException('INVALID_GA4_RESOURCE');
   $endpoint='https://analyticsdata.googleapis.com/v1beta/'.$resource.':runReport';
   $response=GoogleOAuth::requestJson($endpoint,PageMetricsScope::ga4($page,$from,$to,$organicOnly),$token);
   return self::normalizeGa4($response);
  };
  $rows=$fetch($start,$end);
  $result=['source'=>$type,'scope'=>'PAGE','url_id'=>$urlId,'page_url'=>$page,'metric_scope'=>$type==='GSC'?'gsc_page_exact_filter':($organicOnly?'ga4_landing_page_sessions_organic_search':'ga4_landing_page_sessions_all_channels'),'status'=>'VERIFIED','start'=>$start,'end'=>$end,'rows'=>$rows,'summary'=>self::summarize($type,$rows),'row_count'=>count($rows),'fetched_at'=>gmdate('c'),'limitations'=>['Google may attribute Search Console data to canonical URLs. GA4 reports landing-page sessions (not page views); Organic Search is a channel classification. Period changes do not establish causality.']];
  if($compare){[$from,$to]=self::priorDates($start,$days);$previous=$fetch($from,$to);$result['previous']=['start'=>$from,'end'=>$to,'summary'=>self::summarize($type,$previous),'row_count'=>count($previous)];}
  // Revalidate membership, URL ownership and unchanged provider binding after external requests.
  if(!Security::projectAccess($db,$tenant,$user,$project)||!Security::urlAccess($db,$tenant,$project,$urlId))throw new \RuntimeException('FORBIDDEN');
  $q=$db->prepare('SELECT url FROM project_urls WHERE id=? AND tenant_id=? AND project_id=? LIMIT 1');$q->execute([$urlId,$tenant,$project]);
  if(!hash_equals($page,(string)$q->fetchColumn()))throw new \RuntimeException('PAGE_CHANGED');
  $current=self::binding($db,$tenant,$user,$project,$type);
  if((int)$current['connection_id']!==(int)$binding['connection_id']||!hash_equals((string)$binding['resource_id'],(string)$current['resource_id']))throw new \RuntimeException('GOOGLE_BINDING_CHANGED');
  return $result;
 }
 public static function fetch(\PDO $db,int $tenant,int $user,int $project,string $type,int $days=28,bool $compare=false):array {
  $binding=self::binding($db,$tenant,$user,$project,$type);$token=GoogleConnections::accessToken($db,$tenant,$user,$project,(int)$binding['connection_id']);[$start,$end]=self::dates($days);
  $getRows=static function(string $start,string $end)use($type,$binding,$token):array {
  if($type==='GSC'){$resource=(string)$binding['resource_id'];if(!str_starts_with($resource,'sc-domain:')&&!preg_match('~^https?://~',$resource))throw new \RuntimeException('INVALID_GSC_RESOURCE');
   $url='https://searchconsole.googleapis.com/webmasters/v3/sites/'.rawurlencode($resource).'/searchAnalytics/query';$data=GoogleOAuth::requestJson($url,self::gscPayload($start,$end),$token);$rows=self::normalizeGsc($data);
  }else{$resource=(string)$binding['resource_id'];if(!preg_match('~^properties/[0-9]+$~D',$resource))throw new \RuntimeException('INVALID_GA4_RESOURCE');
   $url='https://analyticsdata.googleapis.com/v1beta/'.$resource.':runReport';$data=GoogleOAuth::requestJson($url,self::ga4Payload($start,$end),$token);$rows=self::normalizeGa4($data);
  }
  return $rows;
  };
  $rows=$getRows($start,$end);$result=['source'=>$type,'status'=>'VERIFIED','start'=>$start,'end'=>$end,'rows'=>$rows,'summary'=>self::summarize($type,$rows),'row_count'=>count($rows),'fetched_at'=>gmdate('c')];
  if($compare){[$priorStart,$priorEnd]=self::priorDates($start,$days);$previous=$getRows($priorStart,$priorEnd);$result['previous']=['start'=>$priorStart,'end'=>$priorEnd,'summary'=>self::summarize($type,$previous),'row_count'=>count($previous)];}
  // Google requests are external and may take seconds. A user's membership,
  // connection, or resource binding may be revoked while the requests run.
  // Revalidate immediately before returning tenant data to the caller.
  $current=self::binding($db,$tenant,$user,$project,$type);
  if((int)$current['connection_id']!==(int)$binding['connection_id'] ||
     !hash_equals((string)$binding['resource_id'],(string)$current['resource_id'])) {
   throw new \RuntimeException('GOOGLE_BINDING_CHANGED');
  }
  return $result;
 }
}
