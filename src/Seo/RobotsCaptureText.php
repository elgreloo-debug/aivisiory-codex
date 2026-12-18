<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

final class RobotsCaptureText {
 public static function dictionary(string $lang):array {
  $i=match($lang){'ru'=>1,'uk','ua'=>2,default=>0};
  return [
   'limit'=>['Supplied rules for Googlebot only. Indexing is unverified.','Только переданные правила для Googlebot. Индексация не проверена.','Лише надані правила для Googlebot. Індексацію не перевірено.'][$i],
   'HTTP_ROBOTS'=>[
    'title'=>'A04 · X-Robots-Tag',
    'ISSUE'=>['Check whether blocking indexing is intentional before removing noindex or none.','Перед удалением noindex или none уточните, нужен ли запрет индексации.','Перед видаленням noindex або none уточніть, чи потрібна заборона індексації.'][$i],
    'PASS'=>['The header allows indexing. Check HTML separately.','Заголовок разрешает индексацию. Проверьте HTML отдельно.','Заголовок дозволяє індексацію. Перевірте HTML окремо.'][$i],
    'NOT_MEASURED'=>['No explicit indexing rule. Supply all X-Robots-Tag lines.','Нет явного правила индексации. Передайте все строки X-Robots-Tag.','Немає явного правила індексації. Надайте всі рядки X-Robots-Tag.'][$i]
   ],
   'HTTP_META_CONFLICT'=>[
    'title'=>['A35 · HTTP and HTML rules','A35 · Правила HTTP и HTML','A35 · Правила HTTP та HTML'][$i],
    'ISSUE'=>['Align opposing directives in the response headers and HTML, then repeat the check.','Согласуйте противоположные правила в заголовках ответа и HTML, затем повторите проверку.','Узгодьте протилежні правила в заголовках відповіді та HTML, потім повторіть перевірку.'][$i],
    'PASS'=>['Comparable rules agree. Repeat after changes.','Сопоставимые правила согласованы. Повторите после изменений.','Зіставні правила узгоджено. Повторіть після змін.'][$i],
    'NOT_MEASURED'=>['No comparable rules. Supply headers and HTML from the same response.','Нет сопоставимых правил. Передайте заголовки и HTML одного ответа.','Немає зіставних правил. Надайте заголовки й HTML однієї відповіді.'][$i]
   ]
  ];
 }
}
