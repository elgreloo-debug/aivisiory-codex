<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

/** Summarize imported observations without extrapolating to the rest of the site. */
final class ComparisonChecks {
 public const VERSION='comparison-20270101-completeness';
 private static function check(string $code,string $status,array $evidence,string $lang,array $tips,array $limits):array {
  $i=match($lang){'ru'=>1,'uk','ua'=>2,default=>0};
  return compact('code','status','evidence')+['severity'=>'low','source'=>'USER_IMPORTED_DATA',
   'recommendation'=>$tips[$i],'verification_method'=>$tips[$i],'limitation'=>$limits[$i]];
 }
 public static function gaps(string $service,array $detail,string $url,string $lang):array {
  // Analyses already normalizes each phrase and counts distinct competitor URLs.
  $rows=$detail['gap_evidence'];
  $n=count($rows);
  $pages=$detail['pages'];
  $own=$pages[$url];
  unset($pages[$url]);
  $complete=$own&&!in_array([],$pages,true);
  $shared=$universal=0;$affected=[];
  foreach($rows as $row){
   if($row['competitor_pages']>1)$shared++;
   if($row['competitor_pages']===count($pages))$universal++;
   foreach($row['evidence_urls'] as $page)$affected[$page]=true;
  }
  $matches=count(array_intersect($own,array_merge(...array_values($pages))));
  $facts=['gap_phrases'=>$complete?$n:null,'competitor_pages'=>count($pages),'period'=>$detail['period'],
   'comparison_sha256'=>hash('sha256',json_encode([$url,$detail['period'],$detail['pages']],JSON_THROW_ON_ERROR))];
  $state=$n?'NEEDS_REVIEW':'OBSERVED';
  $limit=['Only the supplied pages were compared. Search demand is unknown.',
   'Сравнивались только переданные страницы. Поисковый спрос неизвестен.',
   'Порівняно лише надані сторінки. Пошуковий попит невідомий.'];
  if(!$complete){
   $tips=['Supply a nonempty keyword list for every page and compare again.',
    'Заполните списки фраз для каждой страницы и повторите сравнение.',
    'Заповніть списки фраз для кожної сторінки й повторіть порівняння.'];
   return array_map(fn($id)=>self::check($id,'NOT_MEASURED',$facts,$lang,$tips,$limit),
    $service==='competitor_analysis'?['J08']:['B27','J07']);
  }
  if($service==='competitor_analysis')return [self::check('J08',$state,
   $facts+['shared_gaps'=>$shared,'universal_gaps'=>$universal],$lang,[
   "Gaps: $n. On multiple pages: $shared. On all rival pages: $universal. Check relevance.",
   "Пропуски: $n. На нескольких страницах: $shared. На всех страницах конкурентов: $universal. Проверьте уместность.",
   "Пропуски: $n. На кількох сторінках: $shared. На всіх сторінках конкурентів: $universal. Перевірте доречність."],$limit)];
  return [
   self::check('B27',$state,$facts+['matched_phrases'=>$matches],$lang,[
    "Missing phrases: $n. Check whether your page covers their topics, then repeat.",
    "Отсутствующих фраз: $n. Проверьте, раскрыты ли их темы на странице, и повторите анализ.",
    "Відсутніх фраз: $n. Перевірте, чи розкрито їхні теми на сторінці, і повторіть аналіз."],$limit),
   self::check('J07',$state,$facts+['shared_gaps'=>$shared,'pages_with_gaps'=>count($affected)],$lang,[
    "Of $n missing phrases, $shared occur on two or more competing pages. Check their intent.",
    "Из $n отсутствующих фраз на двух и более страницах конкурентов встречается $shared. Проверьте намерение пользователя.",
    "Із $n відсутніх фраз на двох і більше сторінках конкурентів трапляється $shared. Перевірте намір користувача."],$limit)
  ];
 }
 private static function p75(array $samples):int|float|null {
  if(count($samples)<2)return null;
  sort($samples,SORT_NUMERIC);
  return $samples[(int)ceil(count($samples)*0.75)-1];
 }
 public static function timing(array $samples,string $digest,string $lang,int|float|null $singleHttp):array {
  $facts=['observations_sha256'=>$digest];
  $summary=[];
  if($singleHttp!==null){
   $facts['single_response_ms']=$singleHttp;
   $summary[]="HTTP $singleHttp ms";
  }
  foreach($samples as $kind=>$values){
   $n=count($values);
   $facts[$kind.'_samples']=$n;
   $single=$facts[$kind.'_single_ms']=$n===1?$values[0]:null;
   $p75=$facts[$kind.'_p75_ms']=self::p75($values);
   $summary[]="{$kind} (n=$n) ".($single!==null?"$single ms":'p75 '.($p75===null?'—':"$p75 ms"));
  }
  $line=implode(' · ',$summary).'. ';
  return self::check('C22',($samples['lab']||$samples['field']||$singleHttp!==null)?'OBSERVED':'NOT_MEASURED',$facts,$lang,[
   $line.'Repeat measurements for this URL under comparable conditions.',
   $line.'Повторите замеры этого URL в сопоставимых условиях.',
   $line.'Повторіть вимірювання цього URL за порівнянних умов.'],[
   'Response time only. Each p75 requires two or more samples of the same kind.',
   'Только время ответа. Для p75 нужны минимум два замера одного типа.',
   'Лише час відповіді. Для p75 потрібно щонайменше два вимірювання одного типу.']);
 }
}
