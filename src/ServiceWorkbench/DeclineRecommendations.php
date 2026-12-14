<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/DeclineContentContext.php';
/** Review supplied observations; never infer a cause, metric identity or a repair. */
final class DeclineRecommendations {
 public static function number(int|float $value):string{
  $old=ini_get('serialize_precision');try{ini_set('serialize_precision','-1');return json_encode($value,JSON_THROW_ON_ERROR);}finally{if($old!==false)ini_set('serialize_precision',$old);}
 }
 public static function apply(array $rec,array $e,string $lang):array{
  $a=$e['previous_date']??null;$b=$e['date']??null;$days=$e['comparison_days']??null;
  if(!is_string($a)||!is_string($b)||$a>=$b||!is_int($days)||$days<1)throw new \InvalidArgumentException('INVALID_DECLINE_EVIDENCE');
  foreach(['previous','current','change_percent'] as $key)if((!is_int($e[$key]??null)&&!is_float($e[$key]??null))||!is_finite((float)$e[$key]))throw new \InvalidArgumentException('INVALID_DECLINE_EVIDENCE');
  $previous=self::number($e['previous']);$current=self::number($e['current']);$change=self::number($e['change_percent']);
  $lang=$lang==='ua'?'uk':(in_array($lang,['en','ru','uk'],true)?$lang:'en');
  [$problem,$fix,$steps,$verify]=match($lang){
   'ru'=>[
    "Снижение показателя между наблюдениями $a и $b: $previous → $current ($change%).",
    "Проверьте исходную выгрузку за $a и $b: сравнивать можно только одну метрику в одинаковых единицах, с одинаковыми фильтрами и часовым поясом. Причина снижения не установлена.",
    ["Повторно выгрузите значения за $a и $b из того же источника; проверьте полноту и семплирование.","Интервал между датами в календарных днях: $days. При пропусках сравниваются только наблюдаемые точки, без ежедневной интерполяции.","Проверьте журнал сбора данных и изменений за этот интервал. Не меняйте сайт только на основании этого сигнала: сначала подтвердите снижение и исследуйте причину."],
    "Повторите анализ проверенной выгрузки за $a и $b с теми же единицами и настройками. Подтверждённое снижение не доказывает его причину; отсутствие новых данных не означает исправление."
   ],
   'uk'=>[
    "Зниження показника між спостереженнями $a та $b: $previous → $current ($change%).",
    "Перевірте вихідне вивантаження за $a та $b: порівнювати можна лише одну метрику в однакових одиницях, з однаковими фільтрами й часовим поясом. Причину зниження не встановлено.",
    ["Повторно вивантажте значення за $a та $b з того самого джерела; перевірте повноту й семплювання.","Інтервал між датами в календарних днях: $days. За наявності пропусків порівнюються лише спостережувані точки, без щоденної інтерполяції.","Перевірте журнал збору даних і змін за цей інтервал. Не змінюйте сайт лише на підставі цього сигналу: спочатку підтвердьте зниження та дослідіть причину."],
    "Повторіть аналіз перевіреного вивантаження за $a та $b з тими самими одиницями й налаштуваннями. Підтверджене зниження не доводить його причину; відсутність нових даних не означає виправлення."
   ],
   default=>[
    "Observed metric decline between $a and $b: $previous → $current ($change%).",
    "Check the source export for $a and $b: compare only the same metric and units, with the same filters and timezone. The cause of the decline is not established.",
    ["Export the values for $a and $b again from the same source; check completeness and sampling.","Calendar-day interval: $days. Gaps compare observed endpoints only, without daily interpolation.","Review the collection and change logs for this interval. Do not change the site based on this signal alone: first confirm the decline and investigate the cause."],
    "Repeat the analysis with a checked export for $a and $b using the same units and settings. A confirmed decline does not establish its cause; missing new data does not mean resolved."
   ]
  };
  if(isset($e['content_context'])){
   $verify=match($lang){
    'ru'=>"Повторите анализ проверенной выгрузки за $a и $b для той же страницы и метрики, с теми же единицами, фильтрами и часовым поясом. Подтверждение снижения показывает, что оно воспроизводится в данных. Причина требует отдельной проверки. Отсутствие новых данных оставляет результат проверки неизвестным.",
    'uk'=>"Повторіть аналіз перевіреного вивантаження за $a та $b для тієї самої сторінки й метрики, з тими самими одиницями, фільтрами й часовим поясом. Підтвердження зниження показує, що воно відтворюється в даних. Причина потребує окремої перевірки. За відсутності нових даних результат перевірки залишається невідомим.",
    default=>"Repeat the analysis of a checked export for $a and $b for the same page and metric, using the same units, filters and timezone. A confirmed decline shows that it is reproducible in the data. Investigate the cause separately. The result remains unknown when new data is missing."
   };
   $problem=implode(' · ',DeclineContentContext::lines($e['content_context'],$lang)).' — '.$problem;
   $steps[1]=match($lang){
    'ru'=>'Контентный ряд должен содержать последовательные полные календарные дни в заявленном часовом поясе. День перехода на летнее или зимнее время длительностью 23 или 25 часов остаётся одним днём; пропущенные и несуществующие локальные даты отклоняются.',
    'uk'=>'Ряд даних контенту має містити послідовні повні календарні дні в заявленому часовому поясі. День переходу на літній або зимовий час тривалістю 23 або 25 годин залишається одним днем; пропущені та неіснуючі локальні дати відхиляються.',
    default=>'The content series must contain consecutive complete calendar days in the declared timezone. A 23- or 25-hour DST day is still one day; missing or nonexistent local dates are rejected.'
   };
  }
  $rec['problem']=$problem;$rec['recommended_fix']=$fix;$rec['implementation_steps']=$steps;$rec['verification_method']=$verify;return $rec;
 }
}
