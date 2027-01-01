<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

/** Translate the two supplied-query heuristics on read. Keep stored measurements and IDs intact. */
final class GrowthPresentation {
 public static function localize(array $result,string $lang,bool $localizedMetrics=false):array {
  $code=match($result['service']??null){'ctr_opportunities'=>'P01','ranking_opportunities'=>'P02',default=>null};
  if(!$code)return $result;
  $locale=match($lang){'ru'=>'ru','ua','uk'=>'uk',default=>'en'};
  $warnings=[
   'en'=>'Data is declared incomplete or sampled. CTR/ranking recommendations are disabled; metrics describe only the supplied data. Source completeness has not been independently verified.',
   'ru'=>'Данные отмечены как неполные или выборочные. Рекомендации CTR/позиций отключены; показатели описывают только предоставленные данные. Полнота источника независимо не проверена.',
   'uk'=>'Дані позначено як неповні або вибіркові. Рекомендації CTR/позицій вимкнено; показники описують лише надані дані. Повноту джерела незалежно не перевірено.'
  ];
  foreach($result['limits']??[] as $i=>$line)if(in_array($line,$warnings,true))$result['limits'][$i]=$warnings[$locale];
  [$title,$fix,$baseline,$verify]=match($locale){
   'ru'=>[
    $code==='P01'?'Низкий CTR при 100 и более показах':'Диапазон позиций от 4 до 20',
    $code==='P01'?'Сравните заголовок и описание страницы с запросом. Уточните, что получит посетитель.':'Проверьте, отвечает ли страница на запрос. Добавьте недостающий ответ и подходящие внутренние ссылки.',
    'Зафиксируйте запрос, период, показы, клики и среднюю позицию до изменения.',
    'Повторите анализ за равный период с теми же фильтрами. Сравните CTR и позицию. Отсутствие строки не подтверждает улучшение.'
   ],
   'uk'=>[
    $code==='P01'?'Низький CTR за 100 і більше показів':'Діапазон позицій від 4 до 20',
    $code==='P01'?'Зіставте заголовок і опис сторінки із запитом. Уточніть, що отримає відвідувач.':'Перевірте, чи відповідає сторінка на запит. Додайте відсутню відповідь і доречні внутрішні посилання.',
    'Зафіксуйте запит, період, покази, кліки та середню позицію до зміни.',
    'Повторіть аналіз за такий самий період із тими самими фільтрами. Порівняйте CTR та позицію. Відсутність рядка не підтверджує покращення.'
   ],
   default=>[
    $code==='P01'?'Low CTR with at least 100 impressions':'Ranking range from 4 to 20',
    $code==='P01'?'Compare the title and description with the query. Clarify what visitors will find.':'Check whether the page answers the query. Add missing information and relevant internal links.',
    'Record the query, period, impressions, clicks and average position before editing.',
    'Repeat with the same filters and an equally long period. Compare CTR and position. A missing row does not confirm improvement.'
   ]
  };
  foreach($result['recommendations']??[] as $i=>$rec){
   if(($rec['factor']??null)!==[$code]||($rec['evidence']['rule']??null)!=='SERVICE_OPPORTUNITY')continue;
   $e=$rec['evidence']['observations']??[];
   if(!is_string($e['query']??null)||!is_numeric($e['position']??null)||!is_numeric($e['ctr_percent']??null))continue;
   $ctr=$e['ctr_percent'].'%';
   $position=$e['position'];
   if($localizedMetrics){
    require_once __DIR__.'/MetricText.php';
    $decimal=$locale==='en'?'.':',';
    $ctr=MetricText::percentage((float)$e['ctr_percent'],$decimal);
    $position=str_replace('.',$decimal,(string)$position);
   }
   if($e['ctr_percent']<0.005&&($e['clicks']??0)>0)$ctr=$locale==='en'?'<0.01%':'<0,01%';
   $result['recommendations'][$i]=array_replace($rec,[
    'problem'=>$title.' · '.$e['query'].' · CTR '.$ctr.' · #'.$position,
    'recommended_fix'=>$fix,'implementation_steps'=>[$baseline,$fix,$verify],'verification_method'=>$verify
   ]);
  }
  return $result;
 }
}
