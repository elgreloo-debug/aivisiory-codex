<?php
declare(strict_types=1);
namespace AIVisiory\Services;
/** Keyword-target overlap is a review signal, not evidence of Google ranking cannibalization. */
final class LocalCannibalizationEvaluator {
 public const NORMALIZATION_VERSION='unicode-keywords-20261115';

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
 public static function evaluate(array $pages):array {
  if(!array_is_list($pages)||count($pages)<2||count($pages)>100)throw new \InvalidArgumentException('INVALID_CANNIBALIZATION_PAGES');
  $byKeyword=[];$seen=[];$intentByUrl=[];
  foreach($pages as $page){
   if(!is_array($page)||!is_string($page['url']??null)||!is_array($page['keywords']??null)||!array_is_list($page['keywords'])||count($page['keywords'])>100)throw new \InvalidArgumentException('INVALID_CANNIBALIZATION_PAGE');
   $url=$page['url'];
   if(strlen($url)>2048||filter_var($url,FILTER_VALIDATE_URL)===false||!in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true)||parse_url($url,PHP_URL_USER)!==null||parse_url($url,PHP_URL_PASS)!==null)throw new \InvalidArgumentException('INVALID_CANNIBALIZATION_URL');
   $key=self::urlKey($url);if(isset($seen[$key]))throw new \InvalidArgumentException('DUPLICATE_CANNIBALIZATION_URL');$seen[$key]=true;
   $intent=$page['intent']??null;
   if($intent!==null&&(!is_string($intent)||!in_array($intent,['informational','commercial','transactional','navigational'],true)))throw new \InvalidArgumentException('INVALID_PAGE_INTENT');
   $intentByUrl[$url]=$intent;
   $unique=[];
   foreach($page['keywords'] as $keyword){
    if(!is_string($keyword)||strlen($keyword)>200||trim($keyword)===''||preg_match('/[\x00-\x1F\x7F]/',$keyword)||!preg_match('//u',$keyword))throw new \InvalidArgumentException('INVALID_CANNIBALIZATION_KEYWORD');
    $normalized=preg_replace('/\s+/u',' ',trim($keyword));if($normalized===null)throw new \InvalidArgumentException('INVALID_CANNIBALIZATION_KEYWORD');$normalized=mb_strtolower($normalized,'UTF-8');$unique[$normalized]=true;
   }
   foreach(array_keys($unique) as $keyword)$byKeyword[$keyword][]=$url;
  }
  $overlap=[];$pairwise=[];foreach($byKeyword as $keyword=>$urls)if(count($urls)>1){
   $intents=array_map(static fn($url)=>$intentByUrl[$url],$urls);$known=array_values(array_filter($intents,static fn($x)=>$x!==null));
   $intentStatus=count($known)!==count($urls)?'INSUFFICIENT_INTENT_DATA':(count(array_unique($known))===1?'SAME_DECLARED_INTENT':'DIFFERENT_DECLARED_INTENTS');
   for($i=0;$i<count($urls);$i++)for($j=$i+1;$j<count($urls);$j++){
    $pair=[$urls[$i],$urls[$j]];sort($pair,SORT_STRING);$pairKey=json_encode($pair,JSON_THROW_ON_ERROR);
    if(!isset($pairwise[$pairKey]))$pairwise[$pairKey]=['urls'=>$pair,'shared_keyword_count'=>0,'shared_keywords'=>[]];
    $pairwise[$pairKey]['shared_keyword_count']++;$pairwise[$pairKey]['shared_keywords'][]=$keyword;
   }
   $overlap[]=['keyword'=>$keyword,'urls'=>$urls,'page_count'=>count($urls),'declared_intent_status'=>$intentStatus,'recommendation'=>'Review whether these pages target distinct search intents; do not consolidate without SERP evidence.'];
  }
  usort($overlap,static fn($a,$b)=>$b['page_count']<=>$a['page_count'] ?: strcmp($a['keyword'],$b['keyword']));
  $pairs=array_values($pairwise);foreach($pairs as &$pair){sort($pair['shared_keywords'],SORT_STRING);$pair['evidence']=['source'=>'USER_SUPPLIED_KEYWORD_TARGETS','shared_keywords'=>$pair['shared_keywords'],'serp_overlap_verified'=>false];$pair['recommendation']='Review declared intent and independent SERP evidence before changing either page.';}unset($pair);
  usort($pairs,static fn($a,$b)=>$b['shared_keyword_count']<=>$a['shared_keyword_count'] ?: strcmp($a['urls'][0],$b['urls'][0]) ?: strcmp($a['urls'][1],$b['urls'][1]));
  return ['normalization_version'=>self::NORMALIZATION_VERSION,'service'=>'cannibalization','source'=>'USER_SUPPLIED_KEYWORD_TARGETS','status'=>'LOCAL_OVERLAP_REVIEW','billable'=>false,'result'=>['pages'=>count($pages),'overlap_count'=>count($overlap),'overlaps'=>$overlap,'page_pair_count'=>count($pairs),'page_pairs'=>$pairs],'limitations'=>['Keyword overlap alone does not establish search cannibalization.','No search impressions, ranking positions, or intent similarity were measured.','Declared intent is caller-provided and is not independently verified.']];
 }
}
