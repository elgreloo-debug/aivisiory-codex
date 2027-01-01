<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/BacklinkScope.php';
require_once __DIR__.'/Input.php';
require_once __DIR__.'/../Services/LocalDataProcessors.php';
/** Storage bytes, distinct from input/file limits. No truncation of accepted reports. */
final class ReportBudget {
 public const DEFAULT_BYTES=524288,DECLINE_BYTES=2097152;
 public static function isCurrentLocalDecline(string $service,array $report,bool $providerExecution=false):bool{
  return !$providerExecution&&$service==='decline_detection'&&($report['service']??null)===$service
   &&in_array($report['source']??null,['USER_SUPPLIED_DATA','USER_IMPORTED'],true)
   &&DeclineMethods::isGeneric($report['version']??null);
 }
 public static function isContentDecline(string $service,array $report,bool $providerExecution=false):bool{
  return !$providerExecution&&$service==='decline_detection'&&($report['service']??null)===$service&&in_array($report['source']??null,['USER_SUPPLIED_DATA','USER_IMPORTED'],true)&&DeclineMethods::isContent($report['version']??null)&&is_array($report['detail']['content_context']??null);
 }
 // A single disclosed query can appear in detail, signals and localized recommendations.
 public const SEARCH_BYTES=6291456;
 public static function isLocalSearch(string $service,array $report):bool{
  if($service==='cannibalization'){
   require_once __DIR__.'/OverlapReportBudget.php';
   return OverlapReportBudget::accepts($report);
  }
  $detail=$report['detail']??[];
  $rows=$detail['rows_checked']??null;
  return in_array($service,['ctr_opportunities','ranking_opportunities'],true)
   &&($report['service']??null)===$service
   &&($report['version']??null)==='service-workbench-20261105-html'
   &&in_array($report['source']??null,['USER_SUPPLIED_DATA','USER_IMPORTED'],true)
   &&!isset($detail['provider_execution'])&&($detail['method']??null)==='HEURISTIC_NOT_FORECAST'
   &&is_int($rows)&&$rows>=1&&$rows<=1000
   &&is_array($detail['opportunities']??null)&&count($detail['opportunities'])<=$rows;
 }
 /** Only native answer samples repeat each supplied URL as a citation and a host.
  * Budget the actual rows plus bounded metadata. The input gate remains 1 MiB. */
 public static function mentionBytes(string $service,array $report):int{
  if($service!=='ai_mentions'||($report['service']??null)!==$service||
    ($report['version']??null)!=='service-workbench-20261105-html'||
    ($report['source']??null)!=='USER_IMPORTED_AI_OBSERVATIONS'||($report['status']??null)!=='PARTIAL'||
    ($report['scope']??null)!=='SUPPLIED_DATASET'||($report['billing_status']??null)!=='NOT_BILLABLE'||
    ($report['recommendations']??null)!==[]||($report['input_provenance']['fixture_is_demo']??null)!==false)return 0;
  $d=$report['detail']??null;
  if(!is_array($d)||array_diff(array_keys($d),['entity','observations','metrics','method','dataset_factor_observations','dataset_factor_counts'])||
    ($d['method']??null)!=='Literal Unicode-boundary entity matching in supplied answers; rate describes only supplied response sample; citation list is supplied, not independently fetched or semantic endorsement')return 0;
  $rows=$d['observations']??null;
  if(!is_array($rows)||!array_is_list($rows)||!$rows||count($rows)>100||($report['metrics']['observations']??null)!==count($rows))return 0;
  $count=0;
  try{
   // Minimum serialized input after replacing discarded prompt/answer text with one byte.
   $bytes=strlen(json_encode(['entity'=>Input::text($d['entity']??null,200),'responses'=>[]],JSON_THROW_ON_ERROR))-1;
   foreach($rows as $r){
    if(!is_array($r)||count($r)!==8||!is_bool($r['entity_text_match']??null)||
      !is_string($r['prompt_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['prompt_sha256'])||
      !is_string($r['answer_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['answer_sha256']))return 0;
    Input::text($r['provider']??null,80);
    Input::text($r['model']??null,100);
    Input::stamp($r['observed_at']??null);
    $urls=$r['citations']??null;
    if(!is_array($urls)||!array_is_list($urls)||count($urls)>50)return 0;
    $hosts=[];
    $minimal=[];
    foreach($urls as $url){
     if(!is_string($url)||strlen($url)>2049)return 0;
     // Normalization can add a missing slash between the authority and query.
     $short=preg_replace('~^(https?://[^/?]+)/(?=\\?|$)~','$1',$url);
     if(Input::url($short)!==$url)return 0;
     $hosts[]=(string)parse_url($url,PHP_URL_HOST);
     $minimal[]=$short;
    }
    if(($r['citation_hosts']??null)!==array_values(array_unique($hosts))||count(array_unique($urls))!==count($urls))return 0;
    $count+=count($urls);
    $bytes+=1+strlen(json_encode(['provider'=>$r['provider'],'model'=>$r['model'],'observed_at'=>$r['observed_at'],
     'prompt'=>'x','answer'=>'x']+($minimal?['citations'=>$minimal]:[]),JSON_THROW_ON_ERROR));
    if($bytes>1048576)return 0;
   }
   if(($report['metrics']['listed_citations']??null)!==$count)return 0;
   return strlen(json_encode($rows,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))+65536;
  }catch(\InvalidArgumentException|\JsonException){return 0;}
 }
 // A matched response can occur in both factor samples and in a localized repair instruction.
 // Preserve the original request limits. Only a bounded local HTML analysis gets this allowance.
 private static function linkResponseBytes(array $report):int{
  require_once __DIR__.'/LinkResponses.php';
  $d=$report['detail']??[];
  $a=$d['link_response_analysis']??[];
  $rows=$a['observations']??null;
  if(($report['service']??null)!=='broken_links'||($report['status']??null)!=='PARTIAL'
     ||($report['version']??null)!==LinkResponses::VERSION||($a['version']??null)!==LinkResponses::VERSION
     ||($report['source']??null)!=='USER_SUPPLIED_HTML'||($a['source']??null)!=='USER_IMPORTED_DATA'
     ||($report['scope']??null)!=='SELECTED_SUPPLIED_PAGE'||($report['billing_status']??null)!=='NOT_BILLABLE'
     ||isset($d['provider_execution'])||isset($d['groq_import_receipt'])||($report['input_provenance']['fixture_is_demo']??null)!==false
     ||!is_array($rows)||!array_is_list($rows)||!$rows||count($rows)>200||($a['provided_link_responses']??null)!==count($rows)
     ||!is_array($a['broken_links']??null)||($d['broken_links']??null)!==$a['broken_links']
     ||($a['broken_observations']??null)!==count($a['broken_links'])||count($a['broken_links'])>count($rows))return 0;
  $json=json_encode($rows,JSON_UNESCAPED_SLASHES);
  if($json===false||strlen($json)>1048576||($a['observations_sha256']??null)!==hash('sha256',$json))return 0;
  return min(6291456,self::DEFAULT_BYTES+strlen($json)*12+count($a['broken_links'])*6144);
 }
 public static function limit(string $service,array $report,bool $providerExecution=false):int{
  if(!$providerExecution&&$service==='technical_seo'&&isset($report['detail']['graph_pages'])){
   require_once __DIR__.'/GraphPages.php';
   return GraphPages::storageLimit($report);
  }
  if(!$providerExecution&&$service==='technical_seo'&&isset($report['detail']['duplicate_addresses'])){
   require_once __DIR__.'/InventoryGrid.php';
   if(InventoryGrid::eligible($report)){
    $bytes=strlen(json_encode($report['detail']['duplicate_addresses'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
    return min(2*1048576,self::DEFAULT_BYTES+$bytes);
   }
  }
  if(!$providerExecution&&$service==='action_plan'){
   require_once __DIR__.'/ActionPlanRows.php';
   if(($report['version']??null)===ActionPlanRows::VERSION&&ActionPlanRows::eligible($report))
    return max(self::DEFAULT_BYTES,65536+count($report['detail']['actions'])*5120);
  }
  if(!$providerExecution&&$service==='broken_links')return max(self::DEFAULT_BYTES,self::linkResponseBytes($report));
  if(!$providerExecution&&self::isLocalSearch($service,$report))return self::SEARCH_BYTES;
  if(!$providerExecution&&$service==='ai_mentions')return max(self::DEFAULT_BYTES,self::mentionBytes($service,$report));
  // A bounded 1 MiB input can repeat anchors in detail, checks and observations.
  if(!$providerExecution&&$service==='backlinks'&&($report['service']??null)===$service
   &&($report['version']??null)===BacklinkScope::VERSION
   &&in_array($report['source']??null,['USER_SUPPLIED_DATA','USER_IMPORTED'],true)
   &&!isset($report['detail']['provider_execution']))return 4194304;
  if(self::isContentDecline($service,$report,$providerExecution))return 6291456;
  return self::isCurrentLocalDecline($service,$report,$providerExecution)?self::DECLINE_BYTES:self::DEFAULT_BYTES;
 }
 public static function assertFits(string $service,array $report,string $json,bool $providerExecution=false,
   ?\AIVisiory\Google\LinkInventory $linkInventory=null,\AIVisiory\Google\GaTable|\AIVisiory\Google\GscTable|null $importTable=null):void{
  $limit=self::limit($service,$report,$providerExecution);
  if($importTable!==null){
   if($service!==$importTable::SERVICE||$providerExecution||!$importTable::eligible($report)||$report['detail'][$importTable::KEY]!==$importTable->table)
    throw new \InvalidArgumentException('INVALID_GOOGLE_EXPORT');
   $limit=self::DEFAULT_BYTES+$importTable->bytes;
  }
  if($linkInventory!==null){
   if($service!=='backlinks'||$providerExecution||!$linkInventory::eligible($report)
      ||$report['detail']['source_inventory']!==$linkInventory->lists)
    throw new \InvalidArgumentException('INVALID_LINKING_PAGES');
   $limit=self::DEFAULT_BYTES+$linkInventory->bytes;
  }
  if(strlen($json)>$limit)throw new \InvalidArgumentException('REPORT_TOO_LARGE');
 }
}
