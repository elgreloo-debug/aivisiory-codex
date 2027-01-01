<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/MetricText.php';require_once __DIR__.'/GroqExecutionPresentation.php';
require_once __DIR__.'/DailyDecrease.php';
require_once __DIR__.'/SustainedDecline.php';
require_once __DIR__.'/ImportedNextChecks.php';
/** Presentation of persisted evidence only; never promotes source trust or changes results. */
final class SupplementalEvidence {
 public const MAX_OBSERVATIONS=5;
 public const MAX_CITATIONS=10;
 public static function sections(string $service,array $detail,string $lang):array {
  $t=MetricText::labels($lang);$sections=ImportedNextChecks::sections($service,$detail['dataset_factor_observations']??[],$lang);$execution=GroqExecutionPresentation::section($detail,$lang);if($execution!==null)$sections[]=$execution;
  if($service==='backlinks'&&($detail['method']??null)==='GSC_LINKING_PAGES'){
   require_once __DIR__.'/../Google/LinkSummary.php';
   $lines=[\AIVisiory\Google\LinkSummary::note($lang)];
   foreach($detail['top_hosts'] as $row)$lines[]=$row['host'].' · '.$row['pages'];
   $sections[]=['title'=>'Search Console · '.$t['source_hosts'],'lines'=>$lines];
  }
  if($service==='gsc'&&!empty($detail['projections'])){
   $labels=match($lang){
    'ru'=>['page'=>'Страницы','country'=>'Страны','device'=>'Устройства','zero'=>'Без кликов','note'=>'Группы посчитаны отдельно по каждой таблице. Их итоги нельзя складывать.'],
    'uk','ua'=>['page'=>'Сторінки','country'=>'Країни','device'=>'Пристрої','zero'=>'Без кліків','note'=>'Групи пораховано окремо за кожною таблицею. Їхні підсумки не можна додавати.'],
    default=>['page'=>'Pages','country'=>'Countries','device'=>'Devices','zero'=>'Without clicks','note'=>'Each table is grouped independently. Do not add their totals.']
   };
   $lines=[$labels['note']];
   foreach($detail['projections'] as $key=>$group)$lines[]=$labels[$key].' · '.$group['rows'].' · '.$labels['zero'].' · '.$group['groups_without_clicks'];
   $sections[]=['title'=>'Search Console','lines'=>$lines];
  }
  if($service==='ga4'&&($detail['method']??null)==='PROJECT_TITLE_TOTALS'){
   $note=match($lang){
    'ru'=>'Итоги по заголовкам страниц. Один заголовок может объединять несколько URL. Число сеансов неизвестно.',
    'uk','ua'=>'Підсумки за заголовками сторінок. Один заголовок може об’єднувати кілька URL. Кількість сеансів невідома.',
    default=>'Totals by page title. One title can cover multiple URLs. Session counts are unavailable.'
   };
   $sections[]=['title'=>'Google Analytics 4','lines'=>[$note]];
  }
  $daily=$service==='gsc'&&($detail['method']??null)==='PROJECT_DAILY_TOTALS';
  $queries=$service==='gsc_queries'&&($detail['method']??null)==='PROJECT_DISCLOSED_QUERIES';
  if($daily||$queries){
   [$title,$note]=match($lang){
    'ru'=>$daily?['Итоги проекта по датам','Показаны последние дни. Средняя позиция за период взвешена по числу показов.']:
     ['Запросы с наибольшим числом показов','Итоги относятся только к раскрытым запросам. Связь с отдельными URL неизвестна.'],
    'uk','ua'=>$daily?['Підсумки проєкту за датами','Показано останні дні. Середня позиція за період зважена за кількістю показів.']:
     ['Запити з найбільшою кількістю показів','Підсумки стосуються лише розкритих запитів. Зв’язок з окремими URL невідомий.'],
    default=>$daily?['Daily project totals','Latest days shown. Average position for the period is weighted by impressions.']:
     ['Queries with the most impressions','Totals cover only disclosed queries. There is no mapping to individual URLs.']
   };
   $rows=$detail['rows'];
   usort($rows,static fn($a,$b)=>$daily?strcmp($b['date'],$a['date']):$b['impressions']<=>$a['impressions']);
   $lines=[$note];
   foreach(array_slice($rows,0,10) as $row){
    $ctr=$row['impressions']?number_format(100*$row['clicks']/$row['impressions'],2,$lang==='en'?'.':',','').'%':'—';
    $lines[]=($daily?$row['date']:$row['query']).' · '.$t['impressions'].' '.$row['impressions'].' · '.$t['clicks'].' '.$row['clicks'].' · CTR '.$ctr;
   }
   $sections[]=['title'=>$title.' · '.min(10,count($rows)).' / '.count($rows),'lines'=>$lines];
  }
  if($service==='keyword_recommendations'){
   require_once __DIR__.'/HeadingPhrases.php';
   if(($detail['method']??null)===HeadingPhrases::VERSION)$sections[]=HeadingPhrases::section($detail,$lang);
  }
  if($service==='decline_detection'){
   $series=DailyDecrease::section($detail,$lang);
   if($series!==null)$sections[]=$series;
   $trend=SustainedDecline::section($detail,$lang);
   if($trend!==null)$sections[]=$trend;
  }
  if(in_array($service,['gsc','ga4'],true)&&is_array($detail['imported_metric_evidence']??null)){
   foreach($detail['imported_metric_evidence'] as $observation){
    if(!is_array($observation)||($observation['status']??null)!=='OBSERVATION_ONLY'||($observation['certified_factor']??null)!==false)continue;
    $expectedCode=$service==='gsc'?'IMPORTED_GSC_CTR':'IMPORTED_GA4_CONVERSION_RATE';
    if(($observation['code']??null)!==$expectedCode||!is_string($observation['finding']??null)||!is_string($observation['recommended_next_step']??null))continue;
    $sections[]=['title'=>$service==='gsc'?'CTR':$t['conversion_rate'],'lines'=>[$observation['finding'],$observation['recommended_next_step']]];
   }
  }
  if($service==='ai_mentions'&&!empty($detail['observations'])&&is_array($detail['observations'])){
   $lines=[$t['entity'].': '.($detail['entity']??$t['missing'])];$omitted=count($detail['observations'])>self::MAX_OBSERVATIONS;
   foreach(array_slice($detail['observations'],0,self::MAX_OBSERVATIONS) as $i=>$row){
    if(!is_array($row))continue;
    $lines[]='#'.($i+1).' · '.$t['provider'].': '.($row['provider']??'').' · '.$t['model'].': '.($row['model']??'');
    $lines[]=$t['observed_at'].': '.($row['observed_at']??'');
    $match=$row['entity_text_match']??null;$lines[]=$t['literal_match'].': '.($match===null?$t['missing']:$t[$match?'true':'false']);
    $citations=is_array($row['citations']??null)?$row['citations']:[];
    $lines[]=$t['supplied_citations'].': '.count($citations);
    foreach(array_slice($citations,0,self::MAX_CITATIONS) as $url)$lines[]=(string)$url;
    if(count($citations)>self::MAX_CITATIONS)$omitted=true;
   }
   if($omitted)$lines[]=$t['partial_evidence'];
   $sections[]=['title'=>$t['ai_observations'],'lines'=>$lines];
  }
  if($service==='growth_opportunities'&&is_array($detail['trend']??null)){
   $lines=[];foreach(['first'=>'first_observation_value','last'=>'last_observation_value','absolute_change'=>'absolute_change','percent_change'=>'percent_change'] as $key=>$label){
    $value=$detail['trend'][$key]??null;$lines[]=$t[$label].': '.($value===null?$t['missing']:(string)$value).($key==='percent_change'&&$value!==null?' %':'');
   }
   $sections[]=['title'=>$t['trend_summary'],'lines'=>$lines];
  }
  return $sections;
 }
}
