<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/../Crawl/UrlReference.php';
use AIVisiory\Crawl\UrlReference as U;
/** Supplied head declarations only; no HTTP, crawler behavior or indexability inference. */
final class DeclarationFactorEvidence {
 public const VERSION='declaration-factors-20261106';
 public static function inspect(\DOMXPath $xpath,string $url):array {
  $url=U::absolute($url);$base=$url;$baseValid=true;
  $bases=$xpath->query('//head/base[@href]');
  if($bases->length){try{$base=U::resolve($url,trim($bases->item(0)->getAttribute('href')));}catch(\InvalidArgumentException $e){$baseValid=false;}}
  $targets=[];$count=0;$invalid=0;$fragments=0;$unresolved=0;
  foreach($xpath->query('//head/link[@rel]') as $node){
   if(!preg_match('/(?:^|\s)canonical(?:$|\s)/i',$node->getAttribute('rel')))continue;
   if(++$count>100)throw new \InvalidArgumentException('DECLARATION_LIMIT');$ref=trim($node->getAttribute('href'));
   if($ref===''||strlen($ref)>2048||preg_match('/[\x00-\x20\x7f\\\\]/',$ref)){$invalid++;continue;}
   $parts=parse_url($ref);if($parts===false){$invalid++;continue;}
   if(!$baseValid&&!isset($parts['scheme'])&&!str_starts_with($ref,'//')){$unresolved++;continue;}
   try{$target=U::resolve($baseValid?$base:$url,$ref);$targets[]=$target;if(isset($parts['fragment'])&&$parts['fragment']!=='')$fragments++;}catch(\InvalidArgumentException $e){$invalid++;}
  }
  $unique=array_values(array_unique($targets));$conflicts=max(0,count($unique)-1);
  $canonical=['canonical_declarations'=>$count,'resolved_unique_targets'=>count($unique),'invalid_canonical_declarations'=>$invalid,'fragment_declarations'=>$fragments,'unresolved_relative_declarations'=>$unresolved,'conflicting_canonical_targets'=>$conflicts,'duplicate_resolved_declarations'=>count($targets)-count($unique),'resolved_targets'=>$unique,'base_url_resolved'=>$baseValid];
  $canonStatus=$invalid+$fragments+$conflicts>0?'NEEDS_REVIEW':($count===0||$unresolved>0?'NOT_MEASURED':'OBSERVED');
  $sets=['robots'=>[],'googlebot'=>[]];$tags=0;$unknown=0;
  foreach($xpath->query('//head/meta[@name]') as $node){
   $agent=strtolower(trim($node->getAttribute('name')));if(!isset($sets[$agent]))continue;if(++$tags>100)throw new \InvalidArgumentException('DECLARATION_LIMIT');
   foreach(preg_split('/[\s,]+/',strtolower(trim($node->getAttribute('content'))),-1,PREG_SPLIT_NO_EMPTY)?:[] as $token){
    if($token==='none'){$sets[$agent]['noindex']=true;$sets[$agent]['nofollow']=true;}
    elseif($token==='all'){$sets[$agent]['index']=true;$sets[$agent]['follow']=true;}
    elseif(in_array($token,['index','noindex','follow','nofollow'],true))$sets[$agent][$token]=true;else $unknown++;
   }
  }
  $oppositions=[];foreach(['robots'=>$sets['robots'],'googlebot'=>$sets['robots']+$sets['googlebot']] as $agent=>$tokens){foreach([['index','noindex'],['follow','nofollow']] as [$yes,$no])if(isset($tokens[$yes],$tokens[$no]))$oppositions[]=$agent.':'.$yes.'/'.$no;}
  foreach($sets as &$tokens){$tokens=array_keys($tokens);sort($tokens,SORT_STRING);}unset($tokens);
  $robots=['supported_meta_declarations'=>$tags,'parsed_directive_scopes'=>$sets,'literal_opposition_count'=>count($oppositions),'literal_oppositions'=>$oppositions,'unsupported_token_count'=>$unknown,'http_headers_checked'=>false];
  $robotStatus=$oppositions?'NEEDS_REVIEW':(!$sets['robots']&&!$sets['googlebot']?'NOT_MEASURED':'OBSERVED');
  return ['version'=>self::VERSION,'A31'=>['status'=>$canonStatus,'evidence'=>$canonical],'A35'=>['status'=>$robotStatus,'evidence'=>$robots]];
 }
 public static function fromSignals(array $signals):array {
  $data=$signals['declaration_factor_evidence']??null;$items=[];
  foreach(['A31','A35'] as $id){$r=is_array($data)&&($data['version']??null)===self::VERSION?($data[$id]??null):null;
   $valid=is_array($r)&&in_array($r['status']??null,['OBSERVED','NEEDS_REVIEW','NOT_MEASURED'],true)&&is_array($r['evidence']??null);
   $items[$id]=['factor_id'=>$id,'source'=>'HTML_ONLY','status'=>$valid?$r['status']:'NOT_MEASURED','evidence'=>['measurement_version'=>self::VERSION]+($valid?$r['evidence']:[]),'limitation'=>$id==='A31'?'Supplied static head canonical declarations and first base href only. Missing canonical is not an error. Relative references are resolved syntactically; distinct targets or invalid/fragment references need review. Target availability, correctness, HTTP canonical headers and search-engine selected canonical are unverified.':'Literal index/noindex and follow/nofollow opposition in supplied static head robots/googlebot declarations only; all/none expand into their simple directives. General robots and googlebot scopes overlap for Googlebot. Unknown tokens, other agents, HTTP X-Robots-Tag, robots.txt, crawler precedence and actual indexing are not established.'];
  }return $items;
 }
}
