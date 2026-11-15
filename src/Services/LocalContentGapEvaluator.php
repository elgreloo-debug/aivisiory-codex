<?php
declare(strict_types=1);
namespace AIVisiory\Services;
/** Compares explicitly supplied keyword evidence, never infers rankings from URLs. */
final class LocalContentGapEvaluator {
 public const NORMALIZATION_VERSION='unicode-keywords-20261115';
 public static function evaluate(string $targetUrl,array $targetKeywords,array $competitorSnapshots):array {
  self::url($targetUrl);
  if(!array_is_list($targetKeywords)||count($targetKeywords)>5000||!array_is_list($competitorSnapshots)||!$competitorSnapshots||count($competitorSnapshots)>25)throw new \InvalidArgumentException('INVALID_CONTENT_GAP_INPUT');
  $target=self::keywords($targetKeywords);$competitors=[];$all=[];
  foreach($competitorSnapshots as $snapshot){
   if(!is_array($snapshot))throw new \InvalidArgumentException('INVALID_COMPETITOR_SNAPSHOT');
   $url=$snapshot['url']??null;self::url($url);
   $key=self::urlKey($url);
   if($key===self::urlKey($targetUrl)||isset($competitors[$key]))throw new \InvalidArgumentException('DUPLICATE_OR_TARGET_COMPETITOR');
   $keywords=self::keywords($snapshot['keywords']??null);$competitors[$key]=['url'=>$url,'keywords'=>$keywords];
   foreach($keywords as $word=>$label){if(!isset($target[$word])){$all[$word]['keyword']=$label;$all[$word]['competitors'][]=$url;}}
  }
  $gaps=array_values($all);
  // Deterministic lexical clusters: first two normalized tokens, not inferred search intent.
  $clusters=[];
  foreach($gaps as $gap){$tokens=preg_split('/\s+/u',mb_strtolower($gap['keyword'],'UTF-8'));if($tokens===false)throw new \InvalidArgumentException('INVALID_KEYWORD');$cluster=implode(' ',array_slice($tokens,0,2));$clusters[$cluster][]=$gap['keyword'];}
  ksort($clusters,SORT_STRING);foreach($clusters as &$terms)sort($terms,SORT_STRING);unset($terms);
  usort($gaps,static fn(array $a,array $b):int=>count($b['competitors'])<=>count($a['competitors']) ?: strcmp($a['keyword'],$b['keyword']));
  foreach($gaps as &$gap){$gap['competitor_count']=count($gap['competitors']);$gap['evidence']=['source'=>'USER_SUPPLIED_COMPETITOR_KEYWORDS','observed_competitor_urls'=>$gap['competitors'],'target_keyword_list_contains_term'=>false,'independent_serp_verification'=>false];$gap['recommendation']='Validate search intent and relevance before considering a new or improved target page; supplied keyword lists do not prove rankings.';}unset($gap);
  return ['normalization_version'=>self::NORMALIZATION_VERSION,'service'=>'content_gaps','source'=>'USER_SUPPLIED_DATA','status'=>'LOCAL_COMPARISON','execution_kind'=>'LOCAL_EVIDENCE_COMPARISON','observed_at'=>null,'billable'=>false,'limits'=>['Keywords are supplied by the caller; search rankings, search volume, traffic and topical relevance are not verified.','Absence from the target keyword list does not prove the target page cannot rank.','Lexical clusters are word-prefix groups, not semantic or SERP intent clusters.'],'result'=>['target_url'=>$targetUrl,'target_keyword_count'=>count($target),'competitor_count'=>count($competitors),'gap_count'=>count($gaps),'gaps'=>$gaps,'lexical_clusters'=>$clusters,'lexical_cluster_count'=>count($clusters),'competitor_support_distribution'=>self::supportDistribution($gaps,count($competitors))]];
 }
 /** Counts observed competitor support; never substitutes for search volume or rankings. */
 private static function supportDistribution(array $gaps,int $competitorCount):array {
  $buckets=['single_competitor'=>0,'multiple_competitors'=>0,'all_competitors'=>0];
  foreach($gaps as $gap){$n=$gap['competitor_count'];if($n===1)$buckets['single_competitor']++;if($n>=2)$buckets['multiple_competitors']++;if($n===$competitorCount)$buckets['all_competitors']++;}
  return $buckets;
 }
 private static function keywords(mixed $items):array {
  if(!is_array($items)||!array_is_list($items)||count($items)>5000)throw new \InvalidArgumentException('INVALID_KEYWORDS');
  $result=[];
  foreach($items as $word){
   if(!is_string($word)||strlen($word)>200||preg_match('/[\x00-\x1F\x7F]/',$word)||trim($word)==='')throw new \InvalidArgumentException('INVALID_KEYWORD');
   $label=preg_replace('/\s+/u',' ',trim($word));if($label===null)throw new \InvalidArgumentException('INVALID_KEYWORD');
   $key=mb_strtolower($label,'UTF-8');$result[$key]=$label;
  }
  return $result;
 }

 /** Stable comparison key for caller-provided URLs; never fetches the address. */
 private static function urlKey(string $url):string {
  $parts=parse_url($url);
  if(!is_array($parts)||!isset($parts['host'],$parts['scheme']))throw new \InvalidArgumentException('INVALID_URL');
  $scheme=strtolower($parts['scheme']);$host=strtolower($parts['host']);
  $port=$parts['port']??null;
  if(($scheme==='https'&&$port===443)||($scheme==='http'&&$port===80))$port=null;
  $path=rtrim($parts['path']??'','/');if($path==='')$path='/';
  $query=array_key_exists('query',$parts)?'?'.$parts['query']:'';
  return $scheme.'://'.$host.($port!==null?':'.$port:'').$path.$query;
 }
 private static function url(mixed $url):void {
  if(!is_string($url)||strlen($url)>2048||preg_match('/[\x00-\x1F\x7F]/',$url)||filter_var($url,FILTER_VALIDATE_URL)===false||!in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true)||parse_url($url,PHP_URL_USER)!==null||parse_url($url,PHP_URL_PASS)!==null)throw new \InvalidArgumentException('INVALID_URL');
 }
}
