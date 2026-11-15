<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/DatasetComparisonText.php';
/** Translate display text only. Persisted status codes and report evidence stay immutable. */
final class ComparisonPresentation {
 public static function state(string $code,string $lang):string{return DatasetComparisonText::get($lang)['states'][$code]??$code;}
 public static function change(string $code,string $lang):string{
  $t=match($lang){'ru'=>['UNCHANGED'=>'Без изменений','CHANGED'=>'Изменилось'],'uk','ua'=>['UNCHANGED'=>'Без змін','CHANGED'=>'Змінилося'],default=>['UNCHANGED'=>'Unchanged','CHANGED'=>'Changed']};return $t[$code]??$code;
 }
 public static function limitation(string $text,string $lang):string{
  $keys=['Comparison requires the same service, URL, scope, source and analyzer version.','Periods are disclosed from report provenance; calendar comparability is not inferred.','A missing metric is NOT_MEASURED, never evidence that an issue was fixed.'];
  $values=match($lang){'ru'=>['Для сравнения должны совпадать сервис, страница, охват, источник и версия методики.','Периоды берутся из сведений о происхождении данных отчёта; календарная сопоставимость не предполагается автоматически.','Отсутствующий показатель считается неизмеренным и не доказывает исправление проблемы.'],'uk','ua'=>['Для порівняння мають збігатися сервіс, сторінка, охоплення, джерело та версія методики.','Періоди беруться з відомостей про походження даних звіту; календарна порівнюваність не припускається автоматично.','Відсутній показник вважається невиміряним і не доводить виправлення проблеми.'],default=>['Comparison requires the same service, page, scope, source and method version.','Periods come from report provenance; calendar comparability is not assumed.','A missing metric is unmeasured and does not prove that an issue was fixed.']};$i=array_search($text,$keys,true);return $i===false?$text:$values[$i];
 }
}
