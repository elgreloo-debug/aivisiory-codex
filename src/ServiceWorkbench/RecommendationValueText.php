<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
/** Presentation only. Unknown structures retain their original representation. */
final class RecommendationValueText {
 private static function text(string $key,string $lang):string{
  $lang=$lang==='ua'?'uk':(in_array($lang,['en','ru','uk'],true)?$lang:'en');
  $d=[
   'en'=>['impact'=>'Not estimated. No verified forecast for traffic, conversions or revenue.','effort'=>'Requires an effort estimate.','confidence'=>'Only the supplied observation is recorded; the source has not been independently verified.','dependencies'=>'Not assessed. An empty list does not establish that there are no dependencies.','cost'=>'Cost is unknown; this does not mean zero cost.','status'=>'Open','source'=>'User-supplied data; external source not verified','source_imported'=>'Imported supplied data; external source not verified'],
   'ru'=>['impact'=>'Не оценён. Подтверждённого прогноза трафика, конверсий или выручки нет.','effort'=>'Требуется оценка трудозатрат.','confidence'=>'Зафиксировано только предоставленное наблюдение; источник независимо не проверен.','dependencies'=>'Не оценены. Пустой список не подтверждает отсутствие зависимостей.','cost'=>'Стоимость неизвестна; это не означает нулевую стоимость.','status'=>'Открыта','source'=>'Предоставленные пользователем данные; внешний источник не проверен','source_imported'=>'Импортированные данные пользователя; внешний источник не проверен'],
   'uk'=>['impact'=>'Не оцінено. Підтвердженого прогнозу трафіку, конверсій або виторгу немає.','effort'=>'Потрібна оцінка трудомісткості.','confidence'=>'Зафіксовано лише надане спостереження; джерело незалежно не перевірено.','dependencies'=>'Не оцінено. Порожній список не підтверджує відсутність залежностей.','cost'=>'Вартість невідома; це не означає нульову вартість.','status'=>'Відкрита','source'=>'Надані користувачем дані; зовнішнє джерело не перевірено','source_imported'=>'Імпортовані дані користувача; зовнішнє джерело не перевірено']
  ];return $d[$lang][$key];
 }
 private static function shape(array $value,array $expected):bool{
  if(count($value)!==count($expected))return false;
  foreach($expected as $key=>$v)if(!array_key_exists($key,$value)||$value[$key]!==$v)return false;
  return true;
 }
 public static function value(array $rec,string $field,mixed $value,string $lang,bool $pdf=false):string{
  $eligible=in_array($rec['service']??null,['decline_detection','ctr_opportunities','ranking_opportunities'],true)&&in_array($rec['data_source']??null,['USER_SUPPLIED_DATA','USER_IMPORTED'],true);
  if($pdf&&in_array($rec['data_source']??null,['USER_SUPPLIED_HTTP_CAPTURE','USER_SUPPLIED_HTML','USER_SUPPLIED_DATA','USER_IMPORTED_DATA','USER_IMPORTED','USER_IMPORTED_AI_OBSERVATIONS'],true)){
   $eligible=true;
   if($field==='source'&&$value===$rec['data_source']){
    if($value==='USER_SUPPLIED_HTTP_CAPTURE')return match($lang){'ru'=>'Предоставленный HTTP-ответ','uk','ua'=>'Надана HTTP-відповідь',default=>'Supplied HTTP response'};
    if($value==='USER_SUPPLIED_HTML')return PdfText::source($value,$lang);
    if($value==='USER_IMPORTED_DATA')return self::text('source_imported',$lang);
    if($value==='USER_IMPORTED_AI_OBSERVATIONS')return match($lang){
     'ru'=>'Импортированные наблюдения об ответах ИИ без независимой проверки',
     'uk','ua'=>'Імпортовані спостереження щодо відповідей ШІ без незалежної перевірки',
     default=>'Imported AI response observations, not independently verified'
    };
   }
   if($field==='confidence'&&is_array($value)&&self::shape($value,['level'=>'MARKUP_OBSERVATION_ONLY','data_quality'=>'USER_SUPPLIED_NOT_INDEPENDENTLY_VERIFIED'])){
    return match($lang){
     'ru'=>'Только наблюдение по предоставленной разметке без независимой проверки.',
     'uk','ua'=>'Лише спостереження за наданою розміткою без незалежної перевірки.',
     default=>'Observation based only on supplied markup, not independently verified.'
    };
   }
  }
  if($eligible){
   $known=match($field){
    'impact'=>is_array($value)&&self::shape($value,['traffic'=>null,'conversion'=>null,'revenue'=>null,'status'=>'NOT_ESTIMATED']),
    'effort'=>is_array($value)&&self::shape($value,['level'=>'REQUIRES_REVIEW','cost'=>null]),
    'confidence'=>is_array($value)&&self::shape($value,['level'=>'CAPTURE_OBSERVATION_ONLY','data_quality'=>'USER_SUPPLIED_NOT_INDEPENDENTLY_VERIFIED']),
    'dependencies'=>is_array($value)&&self::shape($value,['status'=>'NOT_ASSESSED','items'=>[]]),
    'cost'=>is_array($value)&&self::shape($value,['status'=>'UNKNOWN_NOT_ZERO','currency'=>null,'amount'=>null,'source'=>null]),
    'status'=>$value==='OPEN','source'=>in_array($value,['USER_SUPPLIED_DATA','USER_IMPORTED'],true),default=>false
   };if($known)return self::text($field==='source'&&$value==='USER_IMPORTED'?'source_imported':$field,$lang);
  }
  if($pdf&&$field==='cost'&&is_array($value)&&isset($value['amount'])&&is_numeric($value['amount'])&&!array_diff(array_keys($value),['status','amount','currency','source'])){
   if(($value["status"]??null)==="UNKNOWN_NOT_ZERO")$value["status"]=match($lang){
    "ru"=>"Стоимость неизвестна. Проверьте указанную сумму.",
    "uk","ua"=>"Вартість невідома. Перевірте зазначену суму.",
    default=>"Cost unknown. Verify the supplied amount."
   };
   return implode(' · ',PdfText::evidence($value,$lang));
  }
  return is_scalar($value)?(string)$value:(string)json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
 }
}
