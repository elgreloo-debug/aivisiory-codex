<?php
declare(strict_types=1);
namespace AIVisiory\Growth;
/** Compares observed GSC metrics, never infers causation or financial impact. */
final class ImpactReview {
 public static function compare(array $plan,array $after,string $baselineEnd,string $afterStart,string $afterEnd):array {
  foreach([$baselineEnd,$afterStart,$afterEnd] as $date){
   $dt=\DateTimeImmutable::createFromFormat('!Y-m-d',$date,new \DateTimeZone('UTC'));
   if(!$dt||$dt->format('Y-m-d')!==$date)throw new \InvalidArgumentException('INVALID_DATE');
  }
  if($afterStart<=$baselineEnd||$afterEnd<$afterStart)throw new \InvalidArgumentException('OVERLAPPING_PERIODS');
  $base=$plan['verification']['baseline']??null;
  if(!is_array($base)||($base['source']??null)!=='GSC')throw new \InvalidArgumentException('INVALID_BASELINE');
  foreach([$base,$after] as $row){
   foreach(['impressions','clicks','average_position'] as $key){if(!isset($row[$key])||!is_numeric($row[$key])||!is_finite((float)$row[$key]))throw new \InvalidArgumentException('INVALID_METRICS');}
   if((float)$row['impressions']<0||(float)$row['clicks']<0||(float)$row['clicks']>(float)$row['impressions']||(float)$row['average_position']<1)throw new \InvalidArgumentException('INVALID_METRICS');
  }
  $ctr=static fn(array $row):?float => (float)$row['impressions']>0?(float)$row['clicks']/(float)$row['impressions']:null;
  $beforeCtr=$ctr($base);$afterCtr=$ctr($after);
  $result=['status'=>'OBSERVED_COMPARISON','source'=>'GSC','baseline_end'=>$baselineEnd,'after_start'=>$afterStart,'after_end'=>$afterEnd,
   'before'=>['impressions'=>(float)$base['impressions'],'clicks'=>(float)$base['clicks'],'ctr'=>$beforeCtr,'average_position'=>(float)$base['average_position']],
   'after'=>['impressions'=>(float)$after['impressions'],'clicks'=>(float)$after['clicks'],'ctr'=>$afterCtr,'average_position'=>(float)$after['average_position']],
   'delta'=>['impressions'=>(float)$after['impressions']-(float)$base['impressions'],'clicks'=>(float)$after['clicks']-(float)$base['clicks'],
    'ctr_percentage_points'=>$beforeCtr!==null&&$afterCtr!==null?round(($afterCtr-$beforeCtr)*100,4):null,
    'average_position'=>(float)$after['average_position']-(float)$base['average_position']],
   'causality'=>'NOT_ESTABLISHED','verified_fix'=>false,'estimated_revenue_gain'=>null];
  return $result;
 }
}
