<?php
declare(strict_types=1);
namespace AIVisiory\Platform;

/**
 * Offline-only request builder/normalizer for documented DataForSEO v3 APIs.
 * It never performs network I/O and never authorizes billing.
 */
final class DataForSeoAdapter {
 private const BASE='https://api.dataforseo.com/v3/';
 private const PATHS=[
  'keyword_ideas'=>'dataforseo_labs/google/keyword_ideas/live',
  'search_volume'=>'keywords_data/google_ads/search_volume/live',
  'organic_serp'=>'serp/google/organic/live/advanced',
  'backlinks_summary'=>'backlinks/summary/live',
  'llm_mentions'=>'ai_optimization/llm_mentions/target_metrics/live',
 ];
 private const IDS=[
  'keyword_ideas'=>'dataforseo.keyword_ideas_live',
  'search_volume'=>'dataforseo.google_ads_search_volume_live',
  'organic_serp'=>'dataforseo.google_organic_serp_live',
  'backlinks_summary'=>'dataforseo.backlinks_summary_live',
  'llm_mentions'=>'dataforseo.ai_mentions_target_metrics_live',
 ];

 public static function prepare(string $operation,array $input):array {
  if(!isset(self::PATHS[$operation]))throw new \InvalidArgumentException('UNKNOWN_DATAFORSEO_OPERATION');
  $task=match($operation){
   'keyword_ideas'=>self::keywordIdeas($input),
   'search_volume'=>self::searchVolume($input),
   'organic_serp'=>self::serp($input),
   'backlinks_summary'=>self::backlinks($input),
   'llm_mentions'=>self::mentions($input),
  };
  return [
   'provider'=>'dataforseo',
   'operation'=>self::IDS[$operation],
   'method'=>'POST',
   'url'=>self::BASE.self::PATHS[$operation],
   'body'=>[$task],
   'send_allowed'=>false,
   'network_called'=>false,
   'billing_eligible'=>false,
   'price_quote_required'=>true,
   'retry_policy'=>'NO_BLIND_RETRY_RECONCILE_UNKNOWN_OUTCOME',
  ];
 }

 private static function keywordIdeas(array $i):array {
  $keywords=self::keywords($i['keywords']??null,200);
  $t=['keywords'=>$keywords,'limit'=>self::boundedInt($i['limit']??50,1,100,'INVALID_LIMIT')];
  self::optionalText($t,$i,'location_name',200);
  self::optionalText($t,$i,'language_name',100);
  return $t;
 }
 private static function searchVolume(array $i):array {
  $t=['keywords'=>self::keywords($i['keywords']??null,1000)];
  self::optionalText($t,$i,'location_name',200);
  self::optionalText($t,$i,'language_name',100);
  self::optionalInt($t,$i,'location_code',1,2147483647);
  self::optionalBool($t,$i,'search_partners');
  if(isset($t['location_name'])&&isset($t['location_code']))throw new \InvalidArgumentException('LOCATION_NAME_OR_CODE_ONLY');
  return $t;
 }
 private static function serp(array $i):array {
  $keyword=self::text($i['keyword']??null,1,800,'INVALID_KEYWORD');
  $location=self::text($i['location_name']??null,1,200,'LOCATION_REQUIRED');
  $t=['keyword'=>$keyword,'location_name'=>$location];
  self::optionalText($t,$i,'language_name',100);
  $device=$i['device']??'desktop';
  if(!in_array($device,['desktop','mobile'],true))throw new \InvalidArgumentException('INVALID_DEVICE');
  $t['device']=$device;
  if(isset($i['depth']))$t['depth']=self::boundedInt($i['depth'],10,100,'INVALID_DEPTH');
  return $t;
 }
 private static function backlinks(array $i):array {
  $raw=$i['target']??null;
  if(!is_string($raw)||trim($raw)===''||strlen($raw)>2048)throw new \InvalidArgumentException('INVALID_TARGET');
  $raw=trim($raw);$fullUrl=null;
  if(str_contains($raw,'://')){
   $p=parse_url($raw);
   if(!is_array($p)||!in_array(strtolower((string)($p['scheme']??'')),['http','https'],true)||isset($p['user'])||isset($p['pass'])||isset($p['port'])||isset($p['query'])||isset($p['fragment'])||!is_string($p['host']??null))throw new \InvalidArgumentException('INVALID_TARGET');
   $host=strtolower(rtrim($p['host'],'.'));
   $fullUrl=strtolower((string)$p['scheme']).'://'.$host.((string)($p['path']??'')===''?'/':(string)$p['path']);
  }else $host=strtolower(rtrim($raw,'.'));
  if(!preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D',$host)||filter_var($host,FILTER_VALIDATE_IP))throw new \InvalidArgumentException('INVALID_TARGET');
  $t=['target'=>$fullUrl??$host,'include_subdomains'=>($i['include_subdomains']??true)];
  if(!is_bool($t['include_subdomains']))throw new \InvalidArgumentException('INVALID_INCLUDE_SUBDOMAINS');
  $t['backlinks_status_type']='all';
  return $t;
 }
 private static function mentions(array $i):array {
  $targets=$i['target']??null;
  if(!is_array($targets)||!array_is_list($targets)||$targets===[]||count($targets)>10)throw new \InvalidArgumentException('INVALID_MENTION_TARGETS');
  $hasIncluded=false;
  foreach($targets as &$target){
   if(!is_array($target)||array_is_list($target))throw new \InvalidArgumentException('INVALID_MENTION_TARGET');
   if(array_diff(array_keys($target),['domain','keyword','search_filter','search_scope','match_type']))throw new \InvalidArgumentException('UNKNOWN_MENTION_TARGET_FIELD');
   $domain=isset($target['domain']);$keyword=isset($target['keyword']);
   if($domain===$keyword)throw new \InvalidArgumentException('ONE_MENTION_ENTITY_REQUIRED');
   if($domain)$target['domain']=self::domain($target['domain']);
   if($keyword)$target['keyword']=self::text($target['keyword'],1,200,'INVALID_MENTION_KEYWORD');
   $target['search_filter']=$target['search_filter']??'include';
   if(!in_array($target['search_filter'],['include','exclude'],true))throw new \InvalidArgumentException('INVALID_SEARCH_FILTER');
   if($target['search_filter']==='include')$hasIncluded=true;
   if(isset($target['search_scope'])){
    if(!is_array($target['search_scope'])||!array_is_list($target['search_scope'])||count($target['search_scope'])>10)throw new \InvalidArgumentException('INVALID_SEARCH_SCOPE');
    foreach($target['search_scope'] as $scope)if(!is_string($scope)||!in_array($scope,['question','answer','sources'],true))throw new \InvalidArgumentException('INVALID_SEARCH_SCOPE');
   }
   if(isset($target['match_type'])&&!in_array($target['match_type'],['partial_match','exact_match'],true))throw new \InvalidArgumentException('INVALID_MATCH_TYPE');
  }
  unset($target);
  if(!$hasIncluded)throw new \InvalidArgumentException('MENTION_TARGET_INCLUDE_REQUIRED');
  $t=['target'=>$targets];
  if(isset($i['platform'])){
   if(!in_array($i['platform'],['google','chat_gpt'],true))throw new \InvalidArgumentException('INVALID_PLATFORM');
   $t['platform']=$i['platform'];
  }
  self::optionalText($t,$i,'location_name',200);
  self::optionalText($t,$i,'language_name',100);
  if(($t['platform']??null)==='chat_gpt'){
   if(isset($t['location_name'])&&$t['location_name']!=='United States')throw new \InvalidArgumentException('CHAT_GPT_LOCATION_UNSUPPORTED');
   if(isset($t['language_name'])&&$t['language_name']!=='English')throw new \InvalidArgumentException('CHAT_GPT_LANGUAGE_UNSUPPORTED');
   $t['location_name']='United States';$t['language_name']='English';
  }
  return $t;
 }
 private static function domain(mixed $raw):string {
  if(!is_string($raw)||strlen($raw)>253)throw new \InvalidArgumentException('INVALID_DOMAIN');
  $domain=strtolower(rtrim(trim($raw),'.'));
  if(!preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D',$domain)||filter_var($domain,FILTER_VALIDATE_IP))throw new \InvalidArgumentException('INVALID_DOMAIN');
  return $domain;
 }
 private static function keywords(mixed $raw,int $max):array {
  if(!is_array($raw)||!array_is_list($raw)||$raw===[]||count($raw)>$max)throw new \InvalidArgumentException('INVALID_KEYWORDS');
  $out=[];
  foreach($raw as $v)$out[]=self::text($v,1,80,'INVALID_KEYWORD');
  return array_values(array_unique($out));
 }
 private static function text(mixed $v,int $min,int $max,string $code):string {
  if(!is_string($v)||strlen(trim($v))<$min||strlen($v)>$max||preg_match('/[\x00-\x1F\x7F]/',$v))throw new \InvalidArgumentException($code);
  return trim($v);
 }
 private static function boundedInt(mixed $v,int $min,int $max,string $code):int {
  if(!is_int($v)||$v<$min||$v>$max)throw new \InvalidArgumentException($code);
  return $v;
 }
 private static function optionalText(array &$out,array $in,string $key,int $max):void {
  if(array_key_exists($key,$in))$out[$key]=self::text($in[$key],1,$max,'INVALID_'.$key);
 }
 private static function optionalInt(array &$out,array $in,string $key,int $min,int $max):void {
  if(array_key_exists($key,$in))$out[$key]=self::boundedInt($in[$key],$min,$max,'INVALID_'.$key);
 }
 private static function optionalBool(array &$out,array $in,string $key):void {
  if(array_key_exists($key,$in)){if(!is_bool($in[$key]))throw new \InvalidArgumentException('INVALID_'.$key);$out[$key]=$in[$key];}
 }

 /** Normalize one synthetic or future provider envelope; never grants customer validity. */
 public static function normalize(string $operation,array $envelope):array {
  if(!isset(self::PATHS[$operation]))throw new \InvalidArgumentException('UNKNOWN_DATAFORSEO_OPERATION');
  $fixture=$envelope['_fixture']??null;
  $isFixture=is_array($fixture)&&($fixture['status']??null)==='DEMO'&&($fixture['provider']??null)==='dataforseo'&&($fixture['live']??null)===false;
  if(!$isFixture)throw new \DomainException('LIVE_PROVIDER_RESPONSE_NOT_ACCEPTED_IN_OFFLINE_PIPELINE');
  if(!is_int($envelope['status_code']??null))throw new \UnexpectedValueException('INVALID_DATAFORSEO_ENVELOPE');
  if($envelope['status_code']!==20000){
   return ['ok'=>false,'status'=>'DEMO_ERROR','provider'=>'dataforseo','operation'=>self::IDS[$operation],'error'=>['code'=>$envelope['status_code'],'message'=>self::safeMessage($envelope['status_message']??'Provider error')],'billing_eligible'=>false];
  }
  $tasks=$envelope['tasks']??null;
  if(!is_array($tasks)||!array_is_list($tasks)||count($tasks)!==1||!is_array($tasks[0]))throw new \UnexpectedValueException('INVALID_DATAFORSEO_TASKS');
  $task=$tasks[0];
  if(!is_int($task['status_code']??null))throw new \UnexpectedValueException('INVALID_DATAFORSEO_TASK_STATUS');
  if($task['status_code']!==20000){
   return ['ok'=>false,'status'=>'DEMO_ERROR','provider'=>'dataforseo','operation'=>self::IDS[$operation],'task_id'=>is_string($task['id']??null)?$task['id']:null,'error'=>['code'=>$task['status_code'],'message'=>self::safeMessage($task['status_message']??'Task error')],'billing_eligible'=>false];
  }
  if(!array_key_exists('cost',$task)&&!array_key_exists('cost',$envelope))throw new \UnexpectedValueException('DATAFORSEO_COST_MISSING');
  foreach([$task,$envelope] as $level){
   if(!array_key_exists('cost',$level))continue;
   $cost=$level['cost'];
   if((!is_int($cost)&&!is_float($cost))||!is_finite((float)$cost)||$cost<0)throw new \UnexpectedValueException('INVALID_DATAFORSEO_COST');
   if(($fixture['cost_is_synthetic']??false)!==true||$cost!=0)throw new \DomainException('FIXTURE_COST_MUST_BE_SYNTHETIC_ZERO');
  }
  $result=$task['result']??null;
  if(!is_array($result)||!array_is_list($result))throw new \UnexpectedValueException('INVALID_DATAFORSEO_RESULT');
  $normalized=match($operation){
   'keyword_ideas'=>self::normalizeKeywordIdeas($result),
   'search_volume'=>self::normalizeSearchVolume($result),
   'organic_serp'=>self::normalizeSerp($result),
   'backlinks_summary'=>self::normalizeBacklinks($result),
   'llm_mentions'=>self::normalizeMentions($result),
  };
  return [
   'ok'=>true,'status'=>'DEMO','provider'=>'dataforseo','operation'=>self::IDS[$operation],
   'task_id'=>is_string($task['id']??null)?$task['id']:null,
   'reported_provider_cost_usd'=>0.0,'billing_eligible'=>false,'customer_charge_usd'=>null,
   'source_freshness'=>is_string($task['updated_at']??null)?$task['updated_at']:null,
   'items'=>$normalized['items']??[],'summary'=>$normalized['summary']??null,
   'empty'=>($normalized['items']??[])===[]&&($normalized['summary']??null)===null,
   'evidence_origin'=>'SYNTHETIC_PROVIDER_FIXTURE','limits'=>$normalized['limits']??[],
  ];
 }
 /** Synthetic task data must echo the request that the caller prepared. */
 public static function assertFixtureBinding(array $expectedTask,array $envelope):void {
  if(($envelope['_fixture']['status']??null)!=='DEMO'||($envelope['_fixture']['provider']??null)!=='dataforseo'||($envelope['_fixture']['live']??null)!==false)throw new \DomainException('DATAFORSEO_FIXTURE_REQUIRED');
  $task=$envelope['tasks'][0]??null;
  $actual=is_array($task)?($task['data']??null):null;
  if(!is_array($actual)||array_is_list($actual))throw new \UnexpectedValueException('DATAFORSEO_FIXTURE_REQUEST_ECHO_MISSING');
  foreach($expectedTask as $key=>$value){
   if(!array_key_exists($key,$actual))throw new \DomainException('DATAFORSEO_FIXTURE_SUBJECT_MISMATCH');
   $expected=json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
   $received=json_encode($actual[$key],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
   if(!is_string($expected)||!is_string($received)||!hash_equals($expected,$received))throw new \DomainException('DATAFORSEO_FIXTURE_SUBJECT_MISMATCH');
  }
 }
 private static function normalizeKeywordIdeas(array $result):array {
  $items=[];
  foreach($result as $group){
   if(!is_array($group))throw new \UnexpectedValueException('INVALID_KEYWORD_IDEA_GROUP');
   foreach(($group['items']??[]) as $row){
    if(!is_array($row)||!is_string($row['keyword']??null)||strlen($row['keyword'])>500)continue;
    $info=$row['keyword_info']??[];
    $volume=is_int($info['search_volume']??null)?$info['search_volume']:null;
    if($volume!==null&&$volume<0)throw new \UnexpectedValueException('INVALID_SEARCH_VOLUME');
    $items[]=['keyword'=>$row['keyword'],'search_volume'=>$volume,'competition_level'=>is_string($info['competition_level']??null)?mb_strcut($info['competition_level'],0,40,'UTF-8'):null,'cpc_usd'=>self::finiteOrNull($info['cpc']??null),'trend'=>is_array($info['monthly_searches']??null)?array_slice($info['monthly_searches'],0,24):null,'source'=>'DataForSEO Keyword Ideas'];
    if(count($items)>=200)break 2;
   }
  }
  return ['items'=>$items,'limits'=>['category/relevance-based provider ideas; volume/competition are estimates; no ranking or conversion forecast']];
 }
 private static function normalizeSearchVolume(array $result):array {
  $items=[];
  foreach($result as $row){
   if(!is_array($row)||!is_string($row['keyword']??null)||strlen($row['keyword'])>500)continue;
   $volume=$row['search_volume']??null;
   if($volume!==null&&(!is_int($volume)||$volume<0))throw new \UnexpectedValueException('INVALID_SEARCH_VOLUME');
   $items[]=['keyword'=>$row['keyword'],'search_volume'=>$volume,'competition_index'=>self::finiteOrNull($row['competition_index']??null),'monthly_searches'=>is_array($row['monthly_searches']??null)?$row['monthly_searches']:null,'source'=>'DataForSEO Google Ads'];
  }
  return ['items'=>$items,'limits'=>['null search_volume means provider supplied no volume; do not convert null to zero']];
 }
 /** Require explicit dimensions for comparable samples. Never issue a request. */
 public static function scopedSerpFixture(array $input,array $envelope):array {
  if(!isset($input['language_name'],$input['device']))throw new \InvalidArgumentException('SERP_SCOPE_REQUIRED');
  $scope=self::serp($input);
  self::assertFixtureBinding($scope,$envelope);
  $report=self::normalize('organic_serp',$envelope);
  return $report+['scope'=>$scope];
 }
 private static function normalizeSerp(array $result):array {
  $items=[];
  foreach($result as $page){
   if(!is_array($page)||!is_array($page['items']??null)||!array_is_list($page['items']))throw new \UnexpectedValueException('INVALID_SERP_PAGE');
   foreach($page['items'] as $row){
    if(!is_array($row)||!is_string($row['type']??null)||trim($row['type'])==='')throw new \UnexpectedValueException('INVALID_SERP_ITEM');
    if($row['type']!=='organic')continue;
    $rank=$row['rank_absolute']??$row['rank_group']??null;
    if(!is_int($rank)||$rank<1||$rank>1000||!is_string($row['url']??null))throw new \UnexpectedValueException('INVALID_ORGANIC_RESULT');
    $url=self::providerUrl($row['url']);
    if($url===null)throw new \UnexpectedValueException('INVALID_ORGANIC_URL');
    $items[]=['position'=>$rank,'url'=>$url,'domain'=>is_string($row['domain']??null)?mb_strcut($row['domain'],0,253,'UTF-8'):null,'title'=>is_string($row['title']??null)?mb_strcut($row['title'],0,1000,'UTF-8'):null,'snippet'=>is_string($row['description']??null)?mb_strcut($row['description'],0,3000,'UTF-8'):null,'type'=>'organic'];
    if(count($items)>=100)break 2;
   }
  }
  return ['items'=>$items,'limits'=>['location/device/language/date-specific SERP sample; rank is not universal or permanent']];
 }
 private static function normalizeBacklinks(array $result):array {
  $row=$result[0]??null;
  if(!is_array($row))return ['items'=>[],'summary'=>null,'limits'=>['provider returned no summary']];
  $backlinks=self::nonNegativeIntOrNull($row['backlinks']??null);
  $domains=self::nonNegativeIntOrNull($row['referring_domains']??null);
  return ['items'=>[],'summary'=>['target'=>is_string($row['target']??null)?$row['target']:null,'backlinks'=>$backlinks,'referring_domains'=>$domains,'referring_main_domains'=>self::nonNegativeIntOrNull($row['referring_main_domains']??null),'rank'=>self::nonNegativeIntOrNull($row['rank']??null),'source'=>'DataForSEO Backlinks Summary'],'limits'=>['scope depends on target/subdomains/status filters; provider index is not a complete web graph']];
 }
 private static function normalizeMentions(array $result):array {
  $rows=[];
  foreach($result as $row){
   if(!is_array($row))continue;
   $metrics=$row['aggregated_metrics']??null;
   if(!is_array($metrics))continue;
   $rows[]=['target'=>$row['target']??($row['keyword']??($row['domain']??null)),'metrics'=>$metrics,'source'=>'DataForSEO LLM Mentions'];
  }
  return ['items'=>$rows,'limits'=>['aggregated vendor dataset, not arbitrary prompt-by-prompt responses or universal model visibility']];
 }
 private static function nonNegativeIntOrNull(mixed $v):?int {
  if($v===null)return null;
  if(!is_int($v)||$v<0)throw new \UnexpectedValueException('INVALID_NON_NEGATIVE_INTEGER');
  return $v;
 }
 private static function finiteOrNull(mixed $v):int|float|null {
  if($v===null)return null;
  if((!is_int($v)&&!is_float($v))||!is_finite((float)$v))throw new \UnexpectedValueException('INVALID_NUMERIC_METRIC');
  return $v;
 }
 private static function safeMessage(mixed $value):string {
  return is_string($value)?mb_strcut(preg_replace('/[\x00-\x1F\x7F]/',' ',trim($value))??'Provider error',0,300,'UTF-8'):'Provider error';
 }
 private static function providerUrl(string $value):?string {
  if(strlen($value)>2048||preg_match('/[\x00-\x20\x7F]/',$value))return null;
  $p=parse_url($value);
  if(!is_array($p)||!in_array(strtolower((string)($p['scheme']??'')),['http','https'],true)||!is_string($p['host']??null)||isset($p['user'])||isset($p['pass']))return null;
  return $value;
 }
}
