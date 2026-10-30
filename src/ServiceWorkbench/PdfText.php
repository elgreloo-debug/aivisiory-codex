<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/MetricText.php';
/** Human-readable summaries; full immutable evidence remains in the report/export. */
final class PdfText {
 public static function source(string $source,string $lang):string{
  $html=str_contains($source,'HTML');return match($lang){'ru'=>$html?'Предоставленный HTML; внешний источник не проверен':'Предоставленные данные; внешний источник не проверен','uk','ua'=>$html?'Наданий HTML; зовнішнє джерело не перевірено':'Надані дані; зовнішнє джерело не перевірено',default=>$html?'Supplied HTML; source not independently verified':'Supplied data; source not independently verified'};
 }
 public static function number(int|float $value,int $digits=2):string{return rtrim(rtrim(number_format($value,$digits,'.',''),'0'),'.');}
 public static function metric(string $key,array $metric,string $lang):string {
  $t=MetricText::labels($lang);$v=$metric['value'];if($v===null)return $t['missing'];
  if(in_array($key,['ctr','conversion_rate'],true)&&is_numeric($v))return self::number($v*100).'%';
  if($key==='position'&&is_numeric($v))return self::number($v).' '.($t['average_position']);
  return MetricText::value($metric,$t);
 }
 public static function state(string $value,string $lang):string {
  $states=match($lang){'ru'=>['OBSERVED'=>'Наблюдение','NOT_MEASURED'=>'Не измерено','NEEDS_REVIEW'=>'Требует проверки','low'=>'низкая','medium'=>'средняя','high'=>'высокая','critical'=>'критическая'],'uk','ua'=>['OBSERVED'=>'Спостереження','NOT_MEASURED'=>'Не виміряно','NEEDS_REVIEW'=>'Потребує перевірки','low'=>'низька','medium'=>'середня','high'=>'висока','critical'=>'критична'],default=>['OBSERVED'=>'Observed','NOT_MEASURED'=>'Not measured','NEEDS_REVIEW'=>'Needs review']};return $states[$value]??$value;
 }
 public static function evidence(array $e,string $lang):array {
  $t=MetricText::labels($lang);$out=[];
  foreach($e as $key=>$value){
   if($key==='period'&&is_array($value)){$out[]=($value['start']??'').' — '.($value['end']??'');continue;}
   if($key==='groups'&&is_array($value)){foreach(array_slice($value,0,25,true) as $name=>$group){$parts=[];foreach($group as $metric=>$v){$m=['value'=>$v,'unit'=>in_array($metric,['ctr','position'],true)?'ratio':'count'];$parts[]=($metric==='ctr'?'CTR':($t[$metric]??$metric)).': '.self::metric($metric,$m,$lang);}$out[]=$name.' — '.implode('; ',$parts);}if(count($value)>25)$out[]=match($lang){'ru'=>'Показаны25 групп из'.count($value).'; полный набор доступен в исходном отчёте.','uk','ua'=>'Показано25 груп із'.count($value).'; повний набір доступний у вихідному звіті.',default=>'Showing25 of'.count($value).' groups; full evidence is available in the original report.'};continue;}
   if($key==='assessment'&&is_array($value)){if(isset($value['sample_count']))$out[]=(match($lang){'ru'=>'Наблюдений','uk','ua'=>'Спостережень',default=>'Samples'}).': '.$value['sample_count'];continue;}
   if(is_array($value)){$flat=implode(', ',array_map(static fn($v)=>is_scalar($v)?(string)$v:'…',$value));$out[]=str_replace('_',' ',$key).': '.$flat;continue;}
   $label=$key==='ctr'?'CTR':($t[$key]??str_replace('_',' ',$key));$formatted=$value===null?$t['missing']:(is_bool($value)?$t[$value?'true':'false']:(string)$value);
   if($key==='ctr'&&is_numeric($value))$formatted=self::number($value*100).'%';if($key==='position'&&is_numeric($value))$formatted=self::number($value);$out[]=$label.': '.$formatted;
  }return $out;
 }
}
