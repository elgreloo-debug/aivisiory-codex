<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use AIVisiory\Crawl\UrlReference as Url;
use AIVisiory\ServiceWorkbench\Input;

/** One supplied page. Never request a destination or infer a site's business priorities. */
final class PageBrief {
 private const EXCLUDE='not(ancestor-or-self::*[@hidden or self::script or self::style or self::template or self::noscript])';
 private static function requireValid(bool $valid):void {
  if(!$valid)throw new \InvalidArgumentException('INVALID_HTML_INPUT');
 }
 private static function normalized(string $s):string {
  return Input::key($s);
 }
 private static function listOfText(mixed $rows):array {
  self::requireValid(is_array($rows)&&array_is_list($rows)&&count($rows)>0&&count($rows)<=20);
  $keys=[];
  foreach($rows as $value){
   $key=self::normalized(Input::text($value,120));
   self::requireValid(!in_array($key,$keys,true)&&preg_match('/[\p{L}\p{N}]/u',$key)===1);
   $keys[]=$key;
  }
  return $keys;
 }
 private static function text(\DOMXPath $xp,\DOMNode $node,string $filter=''):string {
  $s='';
  foreach($xp->query('.//text()['.self::EXCLUDE.$filter.']',$node) as $part)$s.=$part->nodeValue;
  return self::normalized($s);
 }
 public static function analyze(\DOMXPath $xp,string $url,mixed $brief,array $seen,int $invalid,callable $add):void {
  self::requireValid(is_array($brief)&&!array_is_list($brief)&&!array_diff(array_keys($brief),['landings','category_path','sections','sentence_limit','locale_cluster']));
  $hash=['brief_sha256'=>hash('sha256',json_encode($brief,JSON_THROW_ON_ERROR))];
  $numbers=static fn(array $indexes)=>implode(', ',array_map(static fn($i)=>$i+1,$indexes));
  $main='(ancestor::main or ancestor::article) and not(ancestor::nav or ancestor::aside or ancestor::header or ancestor::footer) and '.self::EXCLUDE;
  $sentences=$words=$long=$max=0;
  $limit=array_key_exists('sentence_limit',$brief)?Input::integer($brief['sentence_limit'],1,200):null;
  $plain=[];
  foreach($xp->query("//p[$main]") as $p){
   foreach(preg_split('/[.!?…。]+/u',self::text($xp,$p)) as $sentence){
    $n=preg_match_all('/[\p{L}\p{N}][\p{L}\p{M}\p{N}]*/u',$sentence);
    if(!$n)continue;
    $sentences++;$words+=$n;$max=max($max,$n);
    if($limit!==null&&$n>$limit)$long++;
   }
   // Separate text around existing links so a phrase cannot span an anchor.
   if(!$xp->evaluate("boolean(.//a)",$p))$plain[]=self::text($xp,$p);
   if($xp->evaluate('boolean(.//a)',$p)){
    foreach($xp->query('.//text()[not(ancestor::a) and '.self::EXCLUDE.']',$p) as $part)$plain[]=self::normalized($part->nodeValue);
   }
  }
  $targets=$missing=$opportunities=[];
  if(array_key_exists('landings',$brief))foreach(Input::rows($brief['landings'],20) as $i=>$row){
   self::requireValid(!array_diff(array_keys($row),['url','phrase']));
   $dest=Input::url($row['url']??null);
   self::requireValid(Url::origin($dest)===Url::origin($url)&&$dest!==$url&&!isset($targets[$dest]));
   $targets[$dest]=true;
   $phrase=self::listOfText([$row['phrase']??null])[0];
   if(isset($seen[$dest]))continue;
   $missing[]=$i;
   $pattern='~(?<![\pL\pM\pN])'.preg_quote($phrase,'~').'(?![\pL\pM\pN])~u';
   foreach($plain as $chunk)if(preg_match($pattern,$chunk)){$opportunities[]=$i;break;}
  }
  $known=$targets&&!$invalid;
  $add('E11',$known?(bool)$missing:null,$hash+['landing_total'=>count($targets),'missing_landings'=>$known?count($missing):null,'landing_rows'=>$known&&$missing?$numbers($missing):null,'unresolved_hrefs'=>$invalid]);
  $expected=array_key_exists('category_path',$brief)?self::listOfText($brief['category_path']):[];
  $trails=$xp->query('//nav['.self::EXCLUDE.']/ol[not(@hidden)]');
  $actual=[];
  if($trails->length===1)foreach($xp->query('./li[not(@hidden)]',$trails->item(0)) as $li)$actual[]=self::text($xp,$li);
  $diff=null;
  if($expected&&$trails->length===1)foreach(array_unique(array_merge(array_keys($expected),array_keys($actual))) as $i){
   if(($expected[$i]??null)!==($actual[$i]??null)){$diff=$i+1;break;}
  }
  $add('E13',$expected&&$trails->length<=1?(!$actual||$diff!==null):null,$hash+['ordered_trails'=>$trails->length,'expected_levels'=>count($expected),'observed_levels'=>$trails->length===1?count($actual):null,'first_difference'=>$diff]);
  $add('E15',$known&&$sentences?(bool)$opportunities:null,$hash+['landing_total'=>count($targets),'candidate_links'=>$known&&$sentences?count($opportunities):null,'candidate_rows'=>$known&&$opportunities?$numbers($opportunities):null]);
  $faq=$answered=0;
  foreach($xp->query("//details[$main]") as $details){
   $q=$xp->query('./summary[not(@hidden)]',$details)->item(0);
   if(!$q||!preg_match('/[?？]$/u',self::text($xp,$q)))continue;
   $faq++;
   if(preg_match('/[\pL\pN]/u',self::text($xp,$details,' and not(ancestor::summary) and count(ancestor::details)=1')))$answered++;
  }
  $add('B19',$faq?$faq!==$answered:null,$hash+['faq_questions'=>$faq,'faq_answers'=>$answered]);
  $add('B22',$sentences&&$limit?$long>0:null,$hash+['sentence_total'=>$sentences,'prose_words'=>$words,'longest_sentence'=>$sentences?$max:null,'sentence_budget'=>$limit,'over_budget'=>$sentences&&$limit?$long:null]);
  $required=array_key_exists('sections',$brief)?self::listOfText($brief['sections']):[];
  $headings=[];
  foreach($xp->query("//*[self::h2 or self::h3][$main]") as $heading)$headings[]=self::text($xp,$heading);
  $absent=array_keys(array_diff($required,$headings));
  $add('B25',$required?(bool)$absent:null,$hash+['section_total'=>count($required),'missing_sections'=>$required?count($absent):null,'section_rows'=>$absent?$numbers($absent):null]);
 }
}
