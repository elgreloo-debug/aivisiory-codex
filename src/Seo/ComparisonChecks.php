<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

/** Summarize imported observations without extrapolating to the rest of the site. */
final class ComparisonChecks {
 public const VERSION='comparison-20261220';
 private static function check(string $code,string $status,array $evidence,string $lang,array $tips,array $limits):array {
  $i=match($lang){'ru'=>1,'uk','ua'=>2,default=>0};
  return compact('code','status','evidence')+['severity'=>'low','source'=>'USER_IMPORTED_DATA',
   'recommendation'=>$tips[$i],'verification_method'=>$tips[$i],'limitation'=>$limits[$i]];
 }
 public static function gaps(string $service,array $detail,string $lang):array {
  // Analyses already normalizes each phrase and counts distinct competitor URLs.
  $rows=$detail['gap_evidence'];
  $n=count($rows);
  $facts=['gap_phrases'=>$n,'competitor_pages'=>$detail['metrics']['competitor_pages'],'period'=>$detail['period']];
  $state=$n?'NEEDS_REVIEW':'OBSERVED';
  $limit=['Only the supplied pages were compared. Search demand is unknown.',
   'Сравнивались только переданные страницы. Поисковый спрос неизвестен.',
   'Порівняно лише надані сторінки. Пошуковий попит невідомий.'];
  if($service==='competitor_analysis')return [self::check('J08',$state,$facts,$lang,[
   "Check the relevance of the $n missing search phrases and compare the lists again.",
   "Проверьте уместность отсутствующих фраз ($n) и повторите сравнение списков.",
   "Перевірте доречність відсутніх фраз ($n) і повторіть порівняння списків."],$limit)];
  $shared=count(array_filter($rows,static fn($row)=>$row['competitor_pages']>=2));
  return [
   self::check('B27',$state,$facts,$lang,[
    "Missing phrases: $n. Check whether your page covers their topics, then repeat.",
    "Отсутствующих фраз: $n. Проверьте, раскрыты ли их темы на странице, и повторите анализ.",
    "Відсутніх фраз: $n. Перевірте, чи розкрито їхні теми на сторінці, і повторіть аналіз."],$limit),
   self::check('J07',$state,$facts+['shared_gaps'=>$shared],$lang,[
    "Of $n missing phrases, $shared occur on two or more competing pages. Check their intent.",
    "Из $n отсутствующих фраз на двух и более страницах конкурентов встречается $shared. Проверьте намерение пользователя.",
    "Із $n відсутніх фраз на двох і більше сторінках конкурентів трапляється $shared. Перевірте намір користувача."],$limit)
  ];
 }
 private static function p75(array $samples):int|float|null {
  if(count($samples)<4)return null;
  sort($samples,SORT_NUMERIC);
  return $samples[(int)ceil(count($samples)*0.75)-1];
 }
 public static function timing(array $samples,string $digest,string $lang):array {
  $facts=['observations_sha256'=>$digest];
  $summary=[];
  foreach($samples as $kind=>$values){
   $n=count($values);
   $facts[$kind.'_samples']=$n;
   $single=$facts[$kind.'_single_ms']=$n===1?$values[0]:null;
   $p75=$facts[$kind.'_p75_ms']=self::p75($values);
   $summary[]="{$kind} (n=$n) ".($single!==null?"$single ms":'p75 '.($p75===null?'—':"$p75 ms"));
  }
  $line=implode(' · ',$summary).'. ';
  return self::check('C22','OBSERVED',$facts,$lang,[
   $line.'Repeat measurements for this URL under comparable conditions.',
   $line.'Повторите замеры этого URL в сопоставимых условиях.',
   $line.'Повторіть вимірювання цього URL за порівнянних умов.'],[
   'Response time only. Each p75 requires four or more samples of the same kind.',
   'Только время ответа. Для p75 нужны минимум четыре замера одного типа.',
   'Лише час відповіді. Для p75 потрібно щонайменше чотири вимірювання одного типу.']);
 }
}
