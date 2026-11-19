<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
/** Descriptive evidence from imported aggregates; never a certified SEO factor. */
final class ImportedMetricEvidence {
 public const VERSION='imported-metric-evidence-v1';
 public static function build(string $service,array $metrics,array $period,string $locale):array {
  if(!in_array($service,['gsc','ga4'],true))throw new \InvalidArgumentException('INVALID_IMPORT_SERVICE');
  $lang=in_array($locale,['ru','uk'],true)?$locale:'en';
  $out=[];
  $definitions=$service==='gsc'
   ?[['key'=>'ctr','code'=>'IMPORTED_GSC_CTR','unit'=>'ratio','description'=>['en'=>'Imported click-through ratio; not a ranking factor diagnosis.','ru'=>'Доля кликов в импортированных данных; не диагноз SEO-фактора.','uk'=>'Частка кліків в імпортованих даних; не діагноз SEO-фактора.']]]
   :[['key'=>'conversion_rate','code'=>'IMPORTED_GA4_CONVERSION_RATE','unit'=>'ratio','description'=>['en'=>'Imported converted-session ratio; not causal conversion attribution.','ru'=>'Доля сеансов с конверсией по импорту; не причинная атрибуция.','uk'=>'Частка сеансів із конверсією за імпортом; не причинна атрибуція.']]];
  foreach($definitions as $def){
   $value=$metrics[$def['key']]??null;
   if($value===null)continue;
   if(!is_int($value)&&!is_float($value))throw new \RuntimeException('INVALID_IMPORTED_METRIC');
   if(!is_finite((float)$value)||$value<0||$value>1)throw new \RuntimeException('INVALID_IMPORTED_RATIO');
   $out[]=['code'=>$def['code'],'status'=>'OBSERVATION_ONLY','certified_factor'=>false,'value'=>$value,'unit'=>$def['unit'],'period'=>$period,'source'=>'USER_IMPORTED','method_version'=>self::VERSION,'finding'=>$def['description'][$lang],
    'recommended_next_step'=>match($lang){
      'ru'=>'Сверьте агрегат с исходным экспортом и сравните с другим полным периодом того же источника. Не делайте выводов о причинах без дополнительных данных.',
      'uk'=>'Звірте агрегат із вихідним експортом і порівняйте з іншим повним періодом того самого джерела. Не робіть висновків про причини без додаткових даних.',
      default=>'Reconcile the aggregate against the source export and compare a second complete period from the same source. Do not infer causes without more evidence.'
    }];
  }
  return $out;
 }
}
