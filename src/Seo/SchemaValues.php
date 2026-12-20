<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

final class SchemaValues {
 // Supported by the order import. Other currencies require review, not necessarily correction.
 private const CURRENCIES=['USD','EUR','UAH','GBP','CAD','AUD','CHF','CNY'];
 private const TIME='(?:[01][0-9]|2[0-3]):[0-5][0-9]';
 public static function texts(string $lang):array {
  $labels=match($lang){
   'ru'=>['Проверьте синтаксис JSON-LD, поля профиля и их значения.',
    'Проверьте название, описание и изображение каждого товара.',
    'Укажите населённый пункт в каждом PostalAddress.',
    'Проверьте дни и время работы в 24-часовом формате.',
    'Проверьте ссылку additionalType на тип Schema.org.',
    'Сверьте валюту каждого предложения с поддерживаемыми кодами'],
   'ua','uk'=>['Перевірте синтаксис JSON-LD, поля профілю та їхні значення.',
    'Перевірте назву, опис і зображення кожного товару.',
    'Укажіть населений пункт у кожній PostalAddress.',
    'Перевірте дні й час роботи у 24-годинному форматі.',
    'Перевірте посилання additionalType на тип Schema.org.',
    'Звірте валюту кожної пропозиції з підтримуваними кодами'],
   default=>['Check JSON-LD syntax, profile fields and values.',
    'Check the name, description and image of each product.',
    'Check the locality of every PostalAddress.',
    'Check opening days and hours in 24-hour format.',
    'Check the additionalType link to a Schema.org type.',
    'Compare each offer currency with supported codes']
  };
  $labels[5].=' ('.implode(', ',self::CURRENCIES).').';
  return array_combine(['G30','H13','N04','N05','N06','N12'],$labels);
 }
 private static function every(mixed $value,callable $valid):bool {
  if(!is_array($value)||!array_is_list($value))return $valid($value);
  foreach($value as $v)if(!$valid($v))return false;
  return $value!==[];
 }
 private static function text(mixed $v):bool {
  return is_string($v)&&preg_match('/[^\s\p{Z}]/u',$v)===1;
 }
 private static function image(mixed $v):bool {
  if(is_array($v))$v=$v['contentUrl']??$v['url']??$v['@id']??null;
  return is_string($v)&&!preg_match('/[\s\p{Z}]/u',$v)&&
   (preg_match('~^/(?!/)[^?#]~',$v)||preg_match('~^https?://~i',$v)&&filter_var($v,FILTER_VALIDATE_URL));
 }
 private static function address(mixed $v):bool {
  return is_array($v)&&in_array('PostalAddress',array_map(
   fn($t)=>is_string($t)?preg_replace('~^https?://schema\.org/~','',$t):null,(array)($v['@type']??[])),true)
   &&self::text($v['addressLocality']??null);
 }
 private static function hours(mixed $v):bool {
  $day='(?:Mo|Tu|We|Th|Fr|Sa|Su|PH)';
  $range=$day.'(?:-'.$day.')?';
  return is_string($v)&&preg_match('~^'.$range.'(?:,\s*'.$range.')*(?:\s+'.self::TIME.'-'.self::TIME.')?$~D',$v)===1;
 }
 private static function schedule(mixed $v):bool {
  if(!is_array($v))return false;
  foreach(['opens','closes'] as $field){
   if(!is_string($v[$field]??null)||!preg_match('~^'.self::TIME.'(?::[0-5][0-9])?$~D',$v[$field]))return false;
  }
  return !array_key_exists('dayOfWeek',$v)||self::every($v['dayOfWeek'],fn($d)=>is_string($d)&&
   preg_match('~^(?:https?://schema\.org/)?(?:Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday|PublicHolidays)$~D',$d));
 }
 public static function review(array $groups,array $syntax,array $checks,callable $emit):void {
  $e=$syntax['evidence'];
  $syntaxFaults=$e['invalid_blocks']+$e['invalid_type_values'];
  $profile=$values=$seen=0;
  foreach($checks as $check){
   $p=$check['evidence'];
   $seen+=$p['nodes'];
   $profile+=(int)($p['missing_advisory_fields']!=='');
   $values+=$p['invalid_values'];
  }
  foreach($groups['Product']??[] as $row){
   if(array_key_exists('image',$row)&&!self::every($row['image'],self::image(...)))$values++;
  }
  $valid=$syntax['status']==='PASS';
  $measured=!$e['bounded_limit_reached']&&($seen||$syntaxFaults);
  $emit('G30',$measured?$syntaxFaults+$profile+$values:null,$seen,
   ['profile_faults'=>$profile,'value_faults'=>$values,'syntax_faults'=>$syntaxFaults]);
  $check=static function(string $id,string $type,callable $test)use($groups,$valid,$emit){
   $rows=$valid?($groups[$type]??[]):[];
   $errors=0;
   foreach($rows as $row)if(!$test($row))$errors++;
   $emit($id,$rows?$errors:null,count($rows));
  };
  $check('H13','Product',fn($r)=>self::text($r['name']??null)&&self::text($r['description']??null)
   &&self::every($r['image']??null,self::image(...)));
  $check('N04','LocalBusiness',fn($r)=>self::every($r['address']??null,self::address(...)));
  $check('N05','LocalBusiness',fn($r)=>
   (isset($r['openingHours'])||isset($r['openingHoursSpecification']))
   &&(!array_key_exists('openingHours',$r)||self::every($r['openingHours'],self::hours(...)))
   &&(!array_key_exists('openingHoursSpecification',$r)||self::every($r['openingHoursSpecification'],self::schedule(...))));
  $check('N06','LocalBusiness',fn($r)=>self::every($r['additionalType']??null,
   fn($t)=>is_string($t)&&preg_match('~^https://schema\.org/[A-Z][A-Za-z0-9]+$~D',$t)));
  $check('N12','Offer',fn($r)=>in_array($r['priceCurrency']??null,self::CURRENCIES,true));
 }
}
