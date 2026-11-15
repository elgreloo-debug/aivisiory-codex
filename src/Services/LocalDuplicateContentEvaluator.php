<?php
declare(strict_types=1);
namespace AIVisiory\Services;
/** Bounded cross-page similarity of explicitly supplied visible text; no crawling or plagiarism claims. */
final class LocalDuplicateContentEvaluator {
 public const NORMALIZATION_VERSION='unicode-text-case-sensitive-path-20261115';
 public static function compare(string $targetUrl,string $targetText,array $pages):array {
  self::url($targetUrl);
  if(!array_is_list($pages)||count($pages)>25||$pages===[])throw new \InvalidArgumentException('INVALID_PAGE_SNAPSHOTS');
  $target=self::tokens($targetText);
  $targetShingles=self::shingles($target);
  $seen=[self::key($targetUrl)=>true];$results=[];
  foreach($pages as $page){
   if(!is_array($page)||!is_string($page['url']??null)||!is_string($page['text']??null))throw new \InvalidArgumentException('INVALID_PAGE_SNAPSHOT');
   self::url($page['url']);$key=self::key($page['url']);
   if(isset($seen[$key]))throw new \InvalidArgumentException('DUPLICATE_PAGE_URL');
   $seen[$key]=true;
   $tokens=self::tokens($page['text']);$shingles=self::shingles($tokens);
   $intersection=count(array_intersect_key($targetShingles,$shingles));
   $union=count($targetShingles)+count($shingles)-$intersection;
   $similarity=$union>0?round($intersection/$union,4):null;
   $exact=count($tokens)===count($target)&&$tokens===$target;
   $results[]=['url'=>$page['url'],'target_token_count'=>count($target),'comparison_token_count'=>count($tokens),
    'shared_five_word_shingles'=>$intersection,'jaccard_similarity'=>$similarity,
    'exact_normalized_text_match'=>$exact,'review_candidate'=>count($targetShingles)>=5&&($exact||($similarity!==null&&$similarity>=0.8))];
  }
  usort($results,static fn($a,$b)=>($b['jaccard_similarity']??-1)<=>($a['jaccard_similarity']??-1) ?: strcmp($a['url'],$b['url']));
  return ['normalization_version'=>self::NORMALIZATION_VERSION,'source'=>'USER_SUPPLIED_TEXT','status'=>'LOCAL_COMPARISON_NOT_LIVE','method'=>'FIVE_TOKEN_SHINGLE_JACCARD','method_version'=>'duplicate-shingle-evidence-20261115',
   'factor_id'=>'B20','factor_status'=>count($targetShingles)<5?'NOT_MEASURED':(count(array_filter($results,static fn($r)=>$r['review_candidate']))>0?'NEEDS_REVIEW':'OBSERVED'),
   'result'=>['target_url'=>$targetUrl,'compared_pages'=>count($results),'target_token_count'=>count($target),'target_shingle_count'=>count($targetShingles),'comparisons'=>$results],
   'limitations'=>['Only caller-supplied text; no fetching, indexing or cross-site discovery.','Text similarity is not proof of plagiarism, duplicate-content penalties, or canonical selection.','Short texts lack sufficient shingles for a factor verdict.']];
 }
 private static function tokens(string $text):array {
  if(strlen($text)>200000||!preg_match('//u',$text))throw new \InvalidArgumentException('INVALID_PAGE_TEXT');
  $clean=preg_replace('/[^\p{L}\p{N}]+/u',' ',trim($text));
  if($clean===null)throw new \InvalidArgumentException('INVALID_PAGE_TEXT');
  $clean=trim($clean);
  if($clean==='')return [];
  $parts=preg_split('/\s+/u',$clean,-1,PREG_SPLIT_NO_EMPTY);
  if(!is_array($parts)||count($parts)>20000)throw new \InvalidArgumentException('INVALID_PAGE_TEXT');
  // UTF-8 lowercase only; no stemming, transliteration or Unicode composition equivalence.
  return array_map(static fn(string $token):string=>mb_strtolower($token,'UTF-8'),$parts);
 }
 private static function shingles(array $tokens):array {
  $result=[];
  for($i=0,$end=count($tokens)-5;$i<=$end;$i++)$result[hash('sha256',implode("\x1f",array_slice($tokens,$i,5)))]=true;
  return $result;
 }
 private static function url(string $url):void {
  if(strlen($url)>2048||preg_match('/[\x00-\x20\x7F]/',$url)||filter_var($url,FILTER_VALIDATE_URL)===false||!in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true)||parse_url($url,PHP_URL_USER)!==null||parse_url($url,PHP_URL_PASS)!==null)throw new \InvalidArgumentException('INVALID_PAGE_URL');
 }
 private static function key(string $url):string{
  $parts=parse_url($url);if(!is_array($parts)||!isset($parts['scheme'],$parts['host']))throw new \InvalidArgumentException('INVALID_PAGE_URL');
  $scheme=strtolower($parts['scheme']);$host=strtolower($parts['host']);$port=$parts['port']??null;
  if(($scheme==='https'&&$port===443)||($scheme==='http'&&$port===80))$port=null;
  $path=rtrim($parts['path']??'','/');if($path==='')$path='/';
  return $scheme.'://'.$host.($port!==null?':'.$port:'').$path.(array_key_exists('query',$parts)?'?'.$parts['query']:'');
 }
}
