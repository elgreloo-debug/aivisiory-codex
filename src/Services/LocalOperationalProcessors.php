<?php
declare(strict_types=1);
namespace AIVisiory\Services;
/** Offline-only preparation of rules and reports; does not monitor or fetch provider data. */
final class LocalOperationalProcessors {
 public const SUPPORTED=['monitoring','reports','content_gaps'];
 public static function run(string $id,array $input):array {
  if(!in_array($id,self::SUPPORTED,true))throw new \InvalidArgumentException('LOCAL_PROCESSOR_UNAVAILABLE');
  $base=['service'=>$id,'source'=>'USER_SUPPLIED_DATA','status'=>'LOCAL_ANALYSIS_NOT_LIVE','observed_at'=>null,'execution_kind'=>'LOCAL_PREPARATION_ONLY','limits'=>['No background jobs, live provider data, database persistence or billing.']];
  if($id==='monitoring'){
   $rules=$input['rules']??null;
   if(!is_array($rules)||!array_is_list($rules)||!$rules||count($rules)>100)throw new \InvalidArgumentException('INVALID_RULES');
   $out=[];$ids=[];
   foreach($rules as $r){
    if(!is_array($r)||!is_string($r['id']??null)||!preg_match('/^[a-zA-Z0-9_-]{1,64}$/D',$r['id'])||isset($ids[$r['id']]))throw new \InvalidArgumentException('INVALID_RULES');
    if(!in_array($r['metric']??null,['clicks','impressions','sessions','conversions'],true)||!in_array($r['operator']??null,['lt','gt'],true)||!is_numeric($r['threshold']??null)||!is_int($r['threshold'])&&!is_float($r['threshold'])||!is_finite((float)$r['threshold'])||$r['threshold']<0)throw new \InvalidArgumentException('INVALID_RULES');
    $ids[$r['id']]=true;$out[]=['id'=>$r['id'],'metric'=>$r['metric'],'operator'=>$r['operator'],'threshold'=>$r['threshold']];
   }
   return $base+['result'=>['validated_rules'=>$out,'count'=>count($out),'execution'=>'NOT_SCHEDULED']];
  }
  if($id==='reports'){
   $report=$input['report_id']??null;
   if(!is_string($report)||!preg_match('/^[a-zA-Z0-9_-]{1,100}$/D',$report))throw new \InvalidArgumentException('INVALID_REPORT_ID');
   return $base+['result'=>['report_id'=>$report,'state'=>'REQUIRES_PERSISTED_REPORT','export_ready'=>false]];
  }
  $url=$input['url']??null;$competitors=$input['competitors']??null;
  if(!self::safeUrl($url)||!is_array($competitors)||!array_is_list($competitors)||!$competitors||count($competitors)>25)throw new \InvalidArgumentException('INVALID_COMPETITORS');
  $unique=[];
  foreach($competitors as $competitor){if(!self::safeUrl($competitor))throw new \InvalidArgumentException('INVALID_COMPETITORS');$unique[strtolower($competitor)]=true;}
  return $base+['result'=>['target_url'=>$url,'competitor_urls'=>array_keys($unique),'count'=>count($unique),'gap_status'=>'NOT_EVALUATED','reason'=>'Content evidence is required to calculate gaps; URLs alone cannot establish them.']];
 }
 private static function safeUrl(mixed $url):bool {
  return is_string($url)&&strlen($url)<=2048&&!preg_match('/[\x00-\x1F\x7F]/',$url)&&filter_var($url,FILTER_VALIDATE_URL)!==false&&in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true)&&parse_url($url,PHP_URL_USER)===null&&parse_url($url,PHP_URL_PASS)===null;
 }
}
