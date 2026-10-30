<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
final class MetricText {
 public static function labels(string $lang):array {
  $keys=['count','percent','ratio','milliseconds','CSS_pixels','minor_currency_units','boolean','average_position','missing','true','false','period_missing','clicks','impressions','sessions','conversions','converted_sessions','revenue_cents','conversion_rate','conversion_rate_percent','position','before','after','absolute_change','percent_change','checks','issues','orders','backlinks','referring_domains','query_terms','body_coverage_percent','title_coverage_percent','description_coverage_percent','h1_coverage_percent'];
  return array_combine($keys,match($lang){
   'ru'=>['шт.','%','доля','мс','CSS px','мин. ден. ед.','','средняя позиция','Не измерено','Да','Нет','Период источника не предоставлен','Клики','Показы','Сеансы','События конверсии','Сеансы с конверсией','Выручка','Доля сеансов с конверсией','Конверсия','Позиция','До','После','Изменение','Изменение, %','Проверки','Проблемы','Заказы','Обратные ссылки','Ссылающиеся домены','Слова запроса','Покрытие текста страницы','Покрытие title','Покрытие description','Покрытие H1'],
   'uk','ua'=>['шт.','%','частка','мс','CSS px','мін. грош. од.','','середня позиція','Не виміряно','Так','Ні','Період джерела не надано','Кліки','Покази','Сеанси','Події конверсії','Сеанси з конверсією','Дохід','Частка сеансів з конверсією','Конверсія','Позиція','До','Після','Зміна','Зміна, %','Перевірки','Проблеми','Замовлення','Зворотні посилання','Домени, що посилаються','Слова запиту','Покриття тексту сторінки','Покриття title','Покриття description','Покриття H1'],
   default=>['count','%','ratio','ms','CSS px','minor currency units','','average position','Not measured','Yes','No','Source period not supplied','Clicks','Impressions','Sessions','Conversion events','Converted sessions','Revenue','Session conversion rate','Conversion rate','Position','Before','After','Change','Change, %','Checks','Issues','Orders','Backlinks','Referring domains','Query terms','Page text coverage','Title coverage','Description coverage','H1 coverage']});
 }
 public static function name(string $key,array $t):string {return implode(' · ',array_map(static fn($p)=>$t[$p]??$p,explode('.',$key)));}
 public static function value(array $m,array $t):string {$v=$m['value'];return ($v===null?$t['missing']:(is_bool($v)?$t[$v?'true':'false']:(is_array($v)?json_encode($v,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR):(string)$v))).' '.($t[$m['unit']]??$m['unit']).(!empty($m['currency'])?' '.$m['currency']:'');}
 public static function period(array $m,array $t):string {return ($m['period']['kind']??null)==='ANALYSIS_SNAPSHOT_NOT_SOURCE_PERIOD'?$t['period_missing']:$m['period']['start'].' - '.$m['period']['end'];}
}
