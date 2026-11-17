<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/DeclineRecommendations.php';
/** Measured observations remain visible even when quality suppresses advice. */
final class DeclineObservations {
 public static function labels(string $lang):array {
  $keys=['caption','previous_date','date','previous','current','change_percent','comparison_days'];
  return array_combine($keys,match($lang){
   'ru'=>['Наблюдаемые снижения; рекомендации могут быть отключены','Предыдущая дата','Текущая дата','Предыдущее значение','Текущее значение','Изменение, %','Интервал, календарные дни'],
   'uk','ua'=>['Спостережувані зниження; рекомендації можуть бути вимкнені','Попередня дата','Поточна дата','Попереднє значення','Поточне значення','Зміна, %','Інтервал, календарні дні'],
   default=>['Observed declines; recommendations may be disabled','Previous date','Current date','Previous value','Current value','Change, %','Interval, calendar days']
  });
 }
 public static function render(array $result,string $lang):string {
  if(($result['service']??null)!=='decline_detection'||empty($result['detail']['alerts']))return '';
  $labels=self::labels($lang);$escape=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $out='<section class="decline-observations"><div class="table-responsive"><table><caption>'.$escape($labels['caption']).'</caption><thead><tr>';
  foreach($labels as $key=>$label)if($key!=='caption')$out.='<th scope="col">'.$escape($label).'</th>';
  $out.='</tr></thead><tbody>';
  foreach($result['detail']['alerts'] as $alert){$out.='<tr>';foreach($labels as $key=>$label)if($key!=='caption')$out.='<td>'.$escape(is_int($alert[$key]??null)||is_float($alert[$key]??null)?DeclineRecommendations::number($alert[$key]):($alert[$key]??'—')).'</td>';$out.='</tr>';}
  return $out.'</tbody></table></div></section>';
 }
}
