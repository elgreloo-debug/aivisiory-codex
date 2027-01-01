<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/FactorCoverageSummary.php';
require_once __DIR__.'/FactorLocale.php';
/** Read-only, bounded view of the coverage already persisted with a page check. */
final class StoredFactorCoverage {
 public static function read(array $report): ?array {
  $summary=$report['factor_coverage_summary']??null;
  if(!is_array($summary) || ($summary['canonical_total']??null)!==349)return null;
  $measured=$summary['measured_total']??null;
  $unmeasured=$summary['unmeasured_total']??null;
  if(!is_int($measured)||!is_int($unmeasured)||$measured<0||$unmeasured<0||$measured+$unmeasured!==349)return null;
  $counts=$summary['status_counts']??null;
  if(!is_array($counts))return null;
  foreach(['OBSERVED','NEEDS_REVIEW','NOT_MEASURED'] as $key)if(!isset($counts[$key])||!is_int($counts[$key])||$counts[$key]<0)return null;
  if($counts['OBSERVED']+$counts['NEEDS_REVIEW']!==$measured||$counts['NOT_MEASURED']!==$unmeasured)return null;
  $categories=[];$totals=['total'=>0,'OBSERVED'=>0,'NEEDS_REVIEW'=>0,'NOT_MEASURED'=>0];
  $rawCategories=$summary['by_category']??null;
  if(!is_array($rawCategories)||count($rawCategories)!==16)return null;
  $categoryCodes=[];
  foreach($rawCategories as $key=>$entry){
   if(!is_string($key)||!preg_match('/^([A-P])(?:\s.*)?$/uD',$key,$match)||!is_array($entry))return null;
   $key=$match[1];if(isset($categoryCodes[$key]))return null;$categoryCodes[$key]=true;
   $n=$entry['total']??null;
   if(!is_int($n)||$n<1)return null;
   $sum=0;
   foreach(['OBSERVED','NEEDS_REVIEW','NOT_MEASURED'] as $status){
    $value=$entry[$status]??null;
    if(!is_int($value)||$value<0||$value>$n)return null;
    $totals[$status]+=$value;$sum+=$value;
   }
   if($sum!==$n)return null;
   $totals['total']+=$n;
   $categories[$key]=['total'=>$n,'measured'=>$entry['OBSERVED']+$entry['NEEDS_REVIEW']];
  }
  if($totals['total']!==349||count($categoryCodes)!==16)return null;
  foreach(['OBSERVED','NEEDS_REVIEW','NOT_MEASURED'] as $status){
   if($totals[$status]!==$counts[$status])return null;
  }
  $sources=$summary['by_source']??null;
  if(!is_array($sources))return null;
  $sourceTotal=0;
  foreach($sources as $source=>$amount){
   if(!in_array($source,FactorCoverageSummary::MEASURED_SOURCES,true)||!is_int($amount)||$amount<1)return null;
   $sourceTotal+=$amount;
  }
  if($sourceTotal!==$measured)return null;
  $reviewCount=$summary['review_count']??null;
  $reviewItems=$summary['review_items']??null;
  if(!is_int($reviewCount)||$reviewCount!==$counts['NEEDS_REVIEW']||!is_array($reviewItems)||count($reviewItems)!==$reviewCount)return null;
  ksort($categories);
  $factors=[];$rows=$report['canonical_factor_report']['factors']??null;
  // Summary-only queries in the dashboard do not fetch full reports. When a catalog is
  // present it must support the same totals, categories, sources and review links.
  if(isset($report['canonical_factor_report'])){
   if(!is_array($rows)||count($rows)!==349)return null;
   try{$actual=FactorCoverageSummary::build($report['canonical_factor_report']);}
   catch(\InvalidArgumentException|\TypeError){return null;}
   foreach(['by_source','by_category','status_counts'] as $field){
    if($actual[$field]!=$summary[$field])return null;
   }
   $ids=array_column($reviewItems,'factor_id');
   $expected=array_column($actual['review_items'],'factor_id');
   sort($ids);sort($expected);
   if($ids!==$expected)return null;
   $canonical=FactorLocale::names('en');
   if(array_diff_key($canonical,$rows)||array_diff_key($rows,$canonical))return null;
   foreach($rows as $id=>$row){
    if(!is_string($id)||($row['category'][0]??null)!==$id[0]||!preg_match('/^[A-P][0-9]{2}$/D',$id)||!is_array($row)||($row['factor_id']??null)!==$id||!in_array($row['status']??null,['OBSERVED','NEEDS_REVIEW','NOT_MEASURED'],true))return null;
    $recommendation=$row['recommendation']??null;
    $factors[]=['factor_id'=>$id,'category'=>$row['category']??'', 'name'=>$row['name']??$id,'status'=>$row['status'],
     'source'=>$row['source']??null,'evidence'=>is_array($row['evidence']??null)?$row['evidence']:[],
     'limitation'=>is_string($row['limitation']??null)?$row['limitation']:'',
     'recommendation'=>is_array($recommendation)?($recommendation['text']??''):''];
   }
  }
  return ['total'=>349,'measured'=>$measured,'not_measured'=>$unmeasured,'observed'=>$counts['OBSERVED'],'needs_review'=>$counts['NEEDS_REVIEW'],'by_category'=>$categories,'factors'=>$factors];
 }
}
