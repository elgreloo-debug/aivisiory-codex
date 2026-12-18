<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

/** Compare supplied text only. No network access and no excerpts in the result. */
final class TextOverlap {
 public static function compare(array $texts):array {
  if(!$texts)return [];
  if(count($texts)>32)throw new \InvalidArgumentException('INVALID_SITE_GRAPH');
  $sets=[];
  ksort($texts,SORT_STRING);
  foreach($texts as $url=>$text){
   if(!is_string($text)||strlen($text)>8192||!preg_match('//u',$text))
    throw new \InvalidArgumentException('INVALID_SITE_GRAPH');
   preg_match_all('/[\p{L}\p{N}\p{M}]+/u',mb_strtolower($text,'UTF-8'),$matches);
   $words=$matches[0];
   if(count($words)<20)continue;
   $set=[];
   for($index=2;$index<count($words);$index++){
    $set[$words[$index-2].' '.$words[$index-1].' '.$words[$index]]=true;
   }
   if(count($set)>=10)$sets[$url]=$set;
  }
  $urls=array_keys($sets);
  $pairs=0;$hits=0;$examples=[];
  foreach($urls as $i=>$left){
   for($j=$i+1;$j<count($urls);$j++){
    $right=$urls[$j];
    $common=count(array_intersect_key($sets[$left],$sets[$right]));
    $union=count($sets[$left])+count($sets[$right])-$common;
    $pairs++;
    if(5*$common<4*$union)continue;
    $hits++;
    if(count($examples)<5)$examples[]=['first_url'=>$left,'second_url'=>$right,
      'shared_trigrams'=>$common,'union_trigrams'=>$union,'similarity_percent'=>round(100*$common/$union,3)];
   }
  }
  return ['overlap_method'=>'Jaccard/3/v1','threshold_percent'=>80,'texts_supplied'=>count($texts),
    'texts_eligible'=>count($sets),'pairs_compared'=>$pairs,'similar_pairs'=>$pairs?$hits:null,
    'pairs_truncated'=>$hits>count($examples),'pair_examples'=>$examples];
 }
}
