<?php
declare(strict_types=1);
namespace AIVisiory\Google;
require_once __DIR__."/../Dashboard/ProjectRepository.php";
use AIVisiory\Dashboard\ProjectRepository;
use AIVisiory\Security\Security;
final class GoogleMetrics {
 public static function binding(\PDO $db,int $tenant,int $user,int $project,string $type):array {
  if(!in_array($type,['GSC','GA4'],true)||!ProjectRepository::activeProject($db,$tenant,$user,$project))throw new \RuntimeException('FORBIDDEN');
  $q=$db->prepare('SELECT b.resource_id,b.connection_id FROM google_resource_bindings b INNER JOIN google_connections c ON c.id=b.connection_id AND c.tenant_id=b.tenant_id AND c.project_id=b.project_id AND c.disconnected_at IS NULL AND (c.consent_source=b.resource_type OR c.consent_source=\'LEGACY\') WHERE b.tenant_id=? AND b.project_id=? AND b.resource_type=? LIMIT 1');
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
 private static function dailyRows(array $response):array {
  if(!array_key_exists('rows',$response))return [];
  $rows=$response['rows'];
  if(!is_array($rows)||!array_is_list($rows)||count($rows)>90)throw new \UnexpectedValueException('INVALID_METRIC_ROWS');
  return $rows;
 }
 private static function amount(mixed $value,bool $count=false):float|int {
  if(!is_numeric($value)||!is_finite((float)$value)||$value<0||$value>9007199254740991
    ||($count&&floor((float)$value)!==(float)$value))throw new \UnexpectedValueException('INVALID_METRIC_VALUE');
  return $count?(int)$value:(float)$value;
 }
 /** Same denominator and precision for both daily and query-level observations. */
 public static function gscValues(array $row):array {
   $clicks=self::amount($row['clicks']??null,true);
   $impressions=self::amount($row['impressions']??null,true);
   $ctr=self::amount($row['ctr']??null);
   $position=self::amount($row['position']??null);
   // Row and period values must agree at the precision shown in the report.
   $dailyCtr=$impressions?round(100*$clicks/$impressions,2):null;
   if($ctr>1||$clicks>$impressions||($impressions>0&&($position<1||round($ctr*100,2)!==$dailyCtr))||
      ($impressions===0&&$ctr!=0))throw new \UnexpectedValueException('INVALID_METRIC_VALUE');
   return ['clicks'=>$clicks,'impressions'=>$impressions,
    'ctr'=>$dailyCtr,'position'=>$impressions?$position:null];
 }
 public static function normalizeGsc(array $response):array {
  $out=[];
  foreach(self::dailyRows($response) as $row){
   $date=$row['keys'][0]??null;
   if(!is_array($row["keys"]??null)||count($row["keys"])!==1)throw new \UnexpectedValueException("INVALID_GSC_DIMENSIONS");
   if(!is_string($date)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)||!checkdate((int)substr($date,5,2),(int)substr($date,8),(int)$date))continue;
   if(isset($out[$date]))throw new \UnexpectedValueException('DUPLICATE_METRIC_DAY');
   $out[$date]=['date'=>$date]+self::gscValues($row);
  }
  ksort($out);
  return array_values($out);
 }
 private static function headersMatch(mixed $headers,array $names):bool {
  if(!is_array($headers)||!array_is_list($headers)||count($headers)!==count($names))return false;
  foreach($names as $index=>$name)if(($headers[$index]['name']??null)!==$name)return false;
  return true;
 }
 public static function normalizeGa4(array $response):array {
  $out=[];
  if(isset($response['metricHeaders'])&&!self::headersMatch($response["metricHeaders"],["sessions","activeUsers","keyEvents"]))
   throw new \UnexpectedValueException('INVALID_METRIC_ORDER');
  foreach(self::dailyRows($response) as $row){
   $d=$row['dimensionValues'][0]['value']??null;
   if(!is_string($d)||!preg_match('/^\d{8}$/D',$d)||!checkdate((int)substr($d,4,2),(int)substr($d,6),(int)substr($d,0,4)))continue;
   $date=substr($d,0,4).'-'.substr($d,4,2).'-'.substr($d,6,2);
   if(isset($out[$date]))throw new \UnexpectedValueException('DUPLICATE_METRIC_DAY');
   $metrics=$row['metricValues']??null;
   if(!is_array($metrics)||count($metrics)!==3||count($row["dimensionValues"])!==1)throw new \UnexpectedValueException("INVALID_METRIC_VALUES");
   $out[$date]=['date'=>$date,'sessions'=>self::amount($metrics[0]['value']??null,true),
    'active_users'=>self::amount($metrics[1]['value']??null,true),'key_events'=>self::amount($metrics[2]['value']??null)];
  }
  ksort($out);
  return array_values($out);
 }
 private static function verifiedRows(string $type,array $response,string $start,string $end):array {
  if(array_key_exists("error",$response))throw new \UnexpectedValueException("GOOGLE_METRIC_ERROR");
  $rows=$type==='GSC'?self::normalizeGsc($response):self::normalizeGa4($response);
  if(count($rows)!==count(self::dailyRows($response)))throw new \UnexpectedValueException('INVALID_METRIC_DATE');
  foreach($rows as $row)if($row['date']<$start||$row['date']>$end)throw new \UnexpectedValueException('INVALID_METRIC_DATE');
  return $rows;
 }
 /** A session can span multiple dates. Only GA4 can supply its period count. */
 public static function ga4Window(array $payload, callable $read):array {
  $range=$payload['dateRanges'][0];
  $daily=$read($payload);
  self::checkCoverage($daily);
  $rows=self::verifiedRows('GA4',$daily,$range['startDate'],$range['endDate']);
  if(!$rows){
   // GA4 can omit the rows array on an empty report. Do not treat arbitrary JSON as a zero.
   if(!array_key_exists('rows',$daily)&&($daily['rowCount']??null)!==0&&
      !(isset($daily['dimensionHeaders'])&&isset($daily['metricHeaders'])))
    throw new \UnexpectedValueException('INCOMPLETE_GA4_RESPONSE');
   if((array_key_exists('dimensionHeaders',$daily)&&!self::headersMatch($daily['dimensionHeaders'],['date']))||
      (array_key_exists('metricHeaders',$daily)&&!self::headersMatch($daily['metricHeaders'],['sessions','activeUsers','keyEvents'])))
    throw new \UnexpectedValueException('INVALID_GA4_DAY');
   return [[],null];
  }
  if(!self::headersMatch($daily["metricHeaders"]??null,["sessions","activeUsers","keyEvents"]) ||
     !self::headersMatch($daily["dimensionHeaders"]??null,["date"]))throw new \UnexpectedValueException("INVALID_GA4_DAY");
  // Retain the identical date, page, host and channel filters.
  unset($payload['dimensions']);
  $payload['limit']='1';
  $period=$read($payload);
  self::checkCoverage($period);
  $totals=self::dailyRows($period);
  if(count($totals)!==1 || !empty($period['dimensionHeaders']) || !empty($totals[0]['dimensionValues'])
     || !self::headersMatch($period["metricHeaders"]??null,["sessions","activeUsers","keyEvents"])
     || !is_array($totals[0]["metricValues"]??null) || count($totals[0]["metricValues"])!==3
     || ($daily['metadata']['timeZone']??null)!==($period['metadata']['timeZone']??null))
   throw new \UnexpectedValueException('INVALID_GA4_PERIOD');
  $values=$totals[0]['metricValues'];
  return [$rows,['sessions'=>self::amount($values[0]['value']??null,true),
    'active_users'=>self::amount($values[1]['value']??null,true),
    'key_events'=>self::amount($values[2]['value']??null)]];
 }
 public static function checkCoverage(array $response):void {
  $meta=$response['metadata']??[];
  if(!$response||!is_array($meta)||(isset($meta["samplingMetadatas"])&&!is_array($meta["samplingMetadatas"])))
   throw new \UnexpectedValueException("INCOMPLETE_GA4_RESPONSE");
  foreach(["subjectToThresholding","dataLossFromOtherRow"] as $flag)
   if(array_key_exists($flag,$meta)&&!is_bool($meta[$flag]))throw new \UnexpectedValueException("INCOMPLETE_GA4_RESPONSE");
  if(!empty($meta['subjectToThresholding']) || !empty($meta['dataLossFromOtherRow']) ||
     !empty($meta['samplingMetadatas']) || isset($response['error']) ||
     (array_key_exists('rowCount',$response) && $response['rowCount']!==count(self::dailyRows($response))))
   throw new \UnexpectedValueException('INCOMPLETE_GA4_RESPONSE');
 }
 /** Verified, page-scoped Google measurements. GA4 sessions are landing-page sessions, not organic-only sessions. */
 public static function fetchPage(\PDO $db,int $tenant,int $user,int $project,int $urlId,string $type,int $days=28,bool $compare=true,bool $organicOnly=false):array {
  if($urlId<1||!in_array($type,['GSC','GA4'],true)||$days<1||$days>90)throw new \InvalidArgumentException('INVALID_REQUEST');
  if(!Security::projectAccess($db,$tenant,$user,$project)||!Security::urlAccess($db,$tenant,$project,$urlId))throw new \RuntimeException('FORBIDDEN');
  $q=$db->prepare('SELECT url FROM project_urls WHERE id=? AND tenant_id=? AND project_id=? LIMIT 1');
  $q->execute([$urlId,$tenant,$project]);$page=$q->fetchColumn();
  if(!is_string($page)||$page==='')throw new \RuntimeException('PAGE_NOT_FOUND');
  $binding=self::binding($db,$tenant,$user,$project,$type);
  $token=static fn():string=>GoogleConnections::accessToken($db,$tenant,$user,$project,(int)$binding['connection_id'],$type);
  [$start,$end]=self::dates($days);
  $fetch=static function(string $from,string $to)use($type,$binding,$token,$page,$organicOnly):array {
   if($type==='GSC'){
    $resource=(string)$binding['resource_id'];
    if(!str_starts_with($resource,'sc-domain:')&&!preg_match('~^https?://~',$resource))throw new \RuntimeException('INVALID_GSC_RESOURCE');
    $endpoint='https://searchconsole.googleapis.com/webmasters/v3/sites/'.rawurlencode($resource).'/searchAnalytics/query';
    $response=GoogleOAuth::requestJson($endpoint,PageMetricsScope::gsc($page,$from,$to),$token());
    $rows=self::verifiedRows($type,$response,$from,$to);
    return [$rows,$rows?self::summarize($type,$rows):null];
   }
   $resource=(string)$binding['resource_id'];
   if(!preg_match('~^properties/[0-9]+$~D',$resource))throw new \RuntimeException('INVALID_GA4_RESOURCE');
   $endpoint='https://analyticsdata.googleapis.com/v1beta/'.$resource.':runReport';
   return self::ga4Window(PageMetricsScope::ga4($page,$from,$to,$organicOnly),
    static fn(array $payload)=>GoogleOAuth::requestJson($endpoint,$payload,$token()));
  };
  [$rows,$summary]=$fetch($start,$end);
  $result=['source'=>$type,'scope'=>'PAGE','url_id'=>$urlId,'page_url'=>$page,'metric_scope'=>$type==='GSC'?'gsc_page_exact_filter':($organicOnly?'ga4_landing_page_sessions_organic_search':'ga4_landing_page_sessions_all_channels'),'status'=>'VERIFIED','start'=>$start,'end'=>$end,'rows'=>$rows,'summary'=>$summary,'row_count'=>count($rows),'fetched_at'=>gmdate('c'),'limitations'=>['Google may attribute Search Console data to canonical URLs. GA4 reports landing-page sessions (not page views); Organic Search is a channel classification. Period changes do not establish causality.']];
  if($compare){[$from,$to]=self::priorDates($start,$days);[$previous,$priorSummary]=$fetch($from,$to);$result['previous']=['start'=>$from,'end'=>$to,'summary'=>$priorSummary,'row_count'=>count($previous)];}
  // Revalidate membership, URL ownership and unchanged provider binding after external requests.
  if(!Security::projectAccess($db,$tenant,$user,$project)||!Security::urlAccess($db,$tenant,$project,$urlId))throw new \RuntimeException('FORBIDDEN');
  $q=$db->prepare('SELECT url FROM project_urls WHERE id=? AND tenant_id=? AND project_id=? LIMIT 1');$q->execute([$urlId,$tenant,$project]);
  if(!hash_equals($page,(string)$q->fetchColumn()))throw new \RuntimeException('PAGE_CHANGED');
  $current=self::binding($db,$tenant,$user,$project,$type);
  if((int)$current['connection_id']!==(int)$binding['connection_id']||!hash_equals((string)$binding['resource_id'],(string)$current['resource_id']))throw new \RuntimeException('GOOGLE_BINDING_CHANGED');
  return $result;
 }
 public static function fetch(\PDO $db,int $tenant,int $user,int $project,string $type,int $days=28,bool $compare=false):array {
  $binding=self::binding($db,$tenant,$user,$project,$type);$token=static fn():string=>GoogleConnections::accessToken($db,$tenant,$user,$project,(int)$binding['connection_id'],$type);[$start,$end]=self::dates($days);
  $getRows=static function(string $start,string $end)use($type,$binding,$token):array {
  if($type==='GSC'){$resource=(string)$binding['resource_id'];if(!str_starts_with($resource,'sc-domain:')&&!preg_match('~^https?://~',$resource))throw new \RuntimeException('INVALID_GSC_RESOURCE');
   $url='https://searchconsole.googleapis.com/webmasters/v3/sites/'.rawurlencode($resource).'/searchAnalytics/query';$data=GoogleOAuth::requestJson($url,self::gscPayload($start,$end),$token());$rows=self::verifiedRows($type,$data,$start,$end);
  }else{$resource=(string)$binding['resource_id'];if(!preg_match('~^properties/[0-9]+$~D',$resource))throw new \RuntimeException('INVALID_GA4_RESOURCE');
   $url='https://analyticsdata.googleapis.com/v1beta/'.$resource.':runReport';
   return self::ga4Window(self::ga4Payload($start,$end),
     static fn(array $payload)=>GoogleOAuth::requestJson($url,$payload,$token()));
  }
  return [$rows,$rows?self::summarize($type,$rows):null];
  };
  [$rows,$summary]=$getRows($start,$end);$result=['source'=>$type,'status'=>'VERIFIED','start'=>$start,'end'=>$end,'rows'=>$rows,'summary'=>$summary,'row_count'=>count($rows),'fetched_at'=>gmdate('c')];
  if($compare){[$priorStart,$priorEnd]=self::priorDates($start,$days);[$previous,$priorSummary]=$getRows($priorStart,$priorEnd);$result['previous']=['start'=>$priorStart,'end'=>$priorEnd,'summary'=>$priorSummary,'row_count'=>count($previous)];}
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
