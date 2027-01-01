<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/AttributedCount.php';
require_once __DIR__.'/Input.php';
/** Supplied CSV normalization. Missing dimensions/currency are never invented. */
final class CsvDataset {
 /** fgetcsv tolerates malformed enclosures; validate before it can normalize them away. */
 private static function assertQuotes(string $text,string $delimiter):void {
  $quoted=false;$closed=false;$fieldStart=true;$length=strlen($text);
  for($i=0;$i<$length;$i++){
   $ch=$text[$i];
   if($quoted){if($ch==='"'){if($i+1<$length&&$text[$i+1]==='"')$i++;else{$quoted=false;$closed=true;}}continue;}
   if($ch===$delimiter||$ch==="\r"||$ch==="\n"){$fieldStart=true;$closed=false;continue;}
   if($closed){if($ch!==' ')throw new \InvalidArgumentException('INVALID_CSV_QUOTE');continue;}
   if($ch==='"'){if(!$fieldStart)throw new \InvalidArgumentException('INVALID_CSV_QUOTE');$quoted=true;continue;}
   if($ch!==' '&&$ch!=="\t")$fieldStart=false;
  }
  if($quoted)throw new \InvalidArgumentException('INVALID_CSV_QUOTE');
 }
 public static function parse(string $service,string $text,array $context=[]):array {
  if(!in_array($service,['gsc','gsc_queries','cannibalization','ga4'],true)||strlen($text)>1048576||str_contains($text,"\0")||!preg_match('//u',$text))throw new \InvalidArgumentException('INVALID_CSV_DATASET');$text=preg_replace('/^\xEF\xBB\xBF/','',$text);$first=strtok($text,"\r\n")?:'';$choices=[",",";","\t"];usort($choices,static fn($a,$b)=>substr_count($first,$b)<=>substr_count($first,$a));$delimiter=$context['delimiter']??$choices[0];if(!in_array($delimiter,$choices,true))throw new \InvalidArgumentException('INVALID_CSV_DELIMITER');
  if(str_contains($text,'"'))self::assertQuotes($text,$delimiter);
  $stream=fopen('php://temp','w+');fwrite($stream,$text);rewind($stream);$raw=fgetcsv($stream,0,$delimiter,'"','');if(!is_array($raw))throw new \InvalidArgumentException('CSV_HEADER_REQUIRED');
  $aliases=['page'=>'url','page location'=>'url','session default channel group'=>'channel','key events'=>'conversions','total revenue'=>'revenue','converted sessions'=>'converted_sessions',
   'дата'=>'date',
   'запит'=>'query','запрос'=>'query','пошуковий запит'=>'query','поисковый запрос'=>'query',
   'сторінка'=>'url','страница'=>'url','адрес страницы'=>'url','адреса сторінки'=>'url','url страницы'=>'url','url сторінки'=>'url',
   'кліки'=>'clicks','клики'=>'clicks',
   'покази'=>'impressions','показы'=>'impressions',
   'позиція'=>'position','позиция'=>'position','середня позиція'=>'position','средняя позиция'=>'position',
   'країна'=>'country','страна'=>'country',
   'пристрій'=>'device','устройство'=>'device',
   'канал'=>'channel','група каналів сеансу за умовчанням'=>'channel','група каналів сеансу за замовчуванням'=>'channel','группа каналов сеанса по умолчанию'=>'channel',
   'сеанси'=>'sessions','сеансы'=>'sessions',
   'сеанси з конверсіями'=>'converted_sessions','сеансы с конверсиями'=>'converted_sessions',
   'ключові події'=>'conversions','ключевые события'=>'conversions','конверсії'=>'conversions','конверсии'=>'conversions',
   'загальний дохід'=>'revenue','общий доход'=>'revenue',
   'валюта'=>'currency','код валюти'=>'currency','код валюты'=>'currency',
  ];
  $headers=[];foreach($raw as $h){$h=Input::key((string)$h);$headers[]=$aliases[$h]??$h;}
  if(count(array_unique($headers))!==count($headers)||in_array('',$headers,true))throw new \InvalidArgumentException('DUPLICATE_CSV_HEADER');$rows=[];
  $line=1;try{while(($values=fgetcsv($stream,0,$delimiter,'"',''))!==false){$line++;if($values===[null])continue;try{if(count($values)!==count($headers)||count($rows)>=1000)throw new \InvalidArgumentException('INVALID_CSV_ROWS');$r=array_combine($headers,array_map(static fn($v)=>trim((string)$v),$values));unset($r['ctr']);$allowed=$service==='ga4'?['date','url','channel','sessions','converted_sessions','conversions','revenue_cents','revenue','currency']:['date','query','url','device','country','clicks','impressions','position'];if(array_diff(array_keys($r),$allowed))throw new \InvalidArgumentException('UNKNOWN_CSV_COLUMNS');
   // Match the workbench's treatment of blank optional dimensions.
   foreach(['device','country'] as $field)if(($r[$field]??null)==='')unset($r[$field]);
   if(preg_match('/^[0-9]{8}$/D',$r['date']??''))$r['date']=substr($r['date'],0,4).'-'.substr($r['date'],4,2).'-'.substr($r['date'],6,2);$r['date']=Input::date($r['date']??null);if(isset($r['url']))$r['url']=Input::url($r['url']);
   // A comma followed by three digits could be a thousands separator.
   foreach(['position','revenue','conversions'] as $field){
    if(isset($r[$field])&&preg_match('/^-?[0-9]+,[0-9]{1,2}$/D',$r[$field]))
     $r[$field]=str_replace(',','.',$r[$field]);
   }
   if(isset($r['revenue'])){if(isset($r['revenue_cents']))throw new \InvalidArgumentException('AMBIGUOUS_REVENUE_COLUMNS');$digits=match($r['currency']??null){'USD','EUR','UAH','GBP','CAD','AUD','CHF','CNY'=>2,'JPY','KRW'=>0,'KWD','BHD'=>3,default=>throw new \InvalidArgumentException('CSV_CURRENCY_REQUIRED')};if(!preg_match('/^(-?)(0|[1-9][0-9]{0,11})(?:\.([0-9]+))?$/D',$r['revenue'],$m))throw new \InvalidArgumentException('INVALID_CSV_MONEY');$fraction=$m[3]??'';if(strlen($fraction)>$digits&&trim(substr($fraction,$digits),'0')!=='')throw new \InvalidArgumentException('CSV_MONEY_PRECISION_LOSS');$minor=(int)$m[2]*(10**$digits)+(int)str_pad(substr($fraction,0,$digits),$digits,'0');if($minor>1000000000000)throw new \InvalidArgumentException('INVALID_CSV_MONEY');$r['revenue_cents']=(string)($m[1]==='-'?-$minor:$minor);unset($r['revenue']);}
   foreach(['clicks','impressions','sessions','converted_sessions','conversions','revenue_cents'] as $key)if(isset($r[$key])){if($r[$key]===''&&$key==='converted_sessions'){unset($r[$key]);continue;}if($service==='ga4'&&$key==='conversions'){$r[$key]=AttributedCount::normalize($r[$key]);continue;}if($service==='ga4'&&$key==='revenue_cents'){if(!preg_match('/^-?(0|[1-9][0-9]{0,12})$/D',$r[$key]))throw new \InvalidArgumentException('INVALID_CSV_INTEGER');$r[$key]=Input::integer((int)$r[$key],-1000000000000);continue;}if(!preg_match('/^(0|[1-9][0-9]{0,12})$/D',$r[$key]))throw new \InvalidArgumentException('INVALID_CSV_INTEGER');$r[$key]=Input::integer((int)$r[$key]);}
   if(isset($r['position'])){if($r['position']===''&&($r['impressions']??0)===0)$r['position']=null;elseif(!preg_match('/^(0|[1-9][0-9]*)(?:\.[0-9]+)?$/D',$r['position']))throw new \InvalidArgumentException('INVALID_CSV_POSITION');else $r['position']=Input::number((float)$r['position'],1000);}$rows[]=$r;
  }catch(\InvalidArgumentException $e){$field=match($e->getMessage()){'INVALID_DATE'=>'date','INVALID_CSV_MONEY','CSV_MONEY_PRECISION_LOSS'=>'revenue','CSV_CURRENCY_REQUIRED','MIXED_CSV_CURRENCIES'=>'currency','INVALID_CSV_POSITION'=>'position','INVALID_CSV_INTEGER'=>'numeric value',default=>'row'};throw new \InvalidArgumentException('CSV_ROW_'.$line.'_FIELD_'.str_replace(' ','_',$field).'__'.$e->getMessage());}}}finally{fclose($stream);}
  if(!$rows)throw new \InvalidArgumentException('CSV_ROWS_REQUIRED');$dates=array_column($rows,'date');sort($dates,SORT_STRING);$period=$context['period']??['start'=>$dates[0],'end'=>$dates[count($dates)-1]];$period=Input::period($period);foreach($dates as $date)if($date<$period['start']||$date>$period['end'])throw new \InvalidArgumentException('CSV_DATE_OUTSIDE_PERIOD');$out=['start'=>$period['start'],'end'=>$period['end'],'rows'=>$rows,'_input_origin'=>'USER_IMPORTED'];
  if($service==='ga4'){$currencies=array_values(array_unique(array_column($rows,'currency')));if(count($currencies)===0)throw new \InvalidArgumentException('CSV_CURRENCY_REQUIRED');foreach($currencies as $currency)if(!is_string($currency)||!preg_match('/^[A-Z]{3}$/D',$currency))throw new \InvalidArgumentException('CSV_CURRENCY_REQUIRED');if(count($currencies)!==1)throw new \InvalidArgumentException('MIXED_CSV_CURRENCIES');$out['currency']=$currencies[0];}
  if(isset($context['source_context']))$out['_source_context']=$context['source_context'];return $out;
 }
}
