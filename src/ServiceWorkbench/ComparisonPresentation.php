<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/DatasetComparisonText.php';
require_once __DIR__.'/Text.php';
/** Translate display text only. Persisted status codes and report evidence stay immutable. */
final class ComparisonPresentation {
 private static function metric(array $row,string $lang):string{
  $key=(string)($row['metric']??'—');
  // Grouped metrics already have a localized label. Older exports used JSON prefixes.
  // Dot splitting is only for ordinary metric paths, never a dimension value.
  if(($row['grouped']??false)===true||str_starts_with($key,'{')) return $key;
  return MetricText::name($key,MetricText::labels($lang));
 }
 public static function measurement(array $row,string $lang):string{
  $labels=MetricText::labels($lang);
  $metric=self::metric($row,$lang);
  $unit=(string)($row['unit']??'');
  $displayUnit=$labels[$unit]??$unit;
  if($unit==='minor_currency_units'){
   $currency=$row['currency']??null;
   $displayUnit.=' '.(is_string($currency)&&preg_match('/^[A-Z]{3}$/D',$currency)?$currency:'—');
  }
  $source=(string)($row['source']??'—');
  if($source==='USER_IMPORTED'){
   $source=match($lang){'ru'=>'Импорт пользователя','uk','ua'=>'Імпорт користувача',default=>'User import'};
  }
  if($source==='USER_SUPPLIED_DATA'){
   $source=match($lang){'ru'=>'Данные пользователя','uk','ua'=>'Дані користувача',default=>'User-supplied data'};
  }
  $source=Text::source($source,$lang);
  $value=static fn($v)=>$v===null?($labels['missing']??'—'):json_encode($v,JSON_UNESCAPED_UNICODE);
  return $metric.' · '.$value($row['before']??null).' → '.$value($row['after']??null)
   .' '.$displayUnit.' · '.$source.' · '.self::change((string)($row['change']??''),$lang);
 }
 public static function missing(array $row,string $lang):string{
  $metric=self::metric($row,$lang);
  return $metric.': '.ReportComparison::reasonText((string)($row['reason']??'NOT_MEASURED'),$lang);
 }
 public static function state(string $code,string $lang):string{return DatasetComparisonText::get($lang)['states'][$code]??$code;}
 public static function change(string $code,string $lang):string{
  $t=match($lang){'ru'=>['UNCHANGED'=>'Без изменений','CHANGED'=>'Изменилось'],'uk','ua'=>['UNCHANGED'=>'Без змін','CHANGED'=>'Змінилося'],default=>['UNCHANGED'=>'Unchanged','CHANGED'=>'Changed']};return $t[$code]??$code;
 }
 public static function limitation(string $text,string $lang):string{
  $keys=['Comparison requires the same service, URL, scope, source and analyzer version.','Periods are disclosed from report provenance; calendar comparability is not inferred.','A missing metric is NOT_MEASURED, never evidence that an issue was fixed.'];
  $values=match($lang){'ru'=>['Для сравнения должны совпадать сервис, страница, охват, источник и версия методики.','Периоды берутся из сведений о происхождении данных отчёта; календарная сопоставимость не предполагается автоматически.','Отсутствующий показатель считается неизмеренным и не доказывает исправление проблемы.'],'uk','ua'=>['Для порівняння мають збігатися сервіс, сторінка, охоплення, джерело та версія методики.','Періоди беруться з відомостей про походження даних звіту; календарна порівнюваність не припускається автоматично.','Відсутній показник вважається невиміряним і не доводить виправлення проблеми.'],default=>['Comparison requires the same service, page, scope, source and method version.','Periods come from report provenance; calendar comparability is not assumed.','A missing metric is unmeasured and does not prove that an issue was fixed.']};$i=array_search($text,$keys,true);return $i===false?$text:$values[$i];
 }
}
