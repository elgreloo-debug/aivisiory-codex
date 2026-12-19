<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

/** Advisory profile over the bounded, typed nodes already collected by SchemaAudit. */
final class SchemaValueReview {
 // Local ISO 4217 reference subset, excluding testing and no-currency codes.
 private const CURRENCIES='AED AFN ALL AMD ANG AOA ARS AUD AWG AZN BAM BBD BDT BGN BHD BIF BMD BND BOB BOV BRL BSD BTN BWP BYN BZD CAD CDF CHE CHF CHW CLF CLP CNY COP COU CRC CUP CVE CZK DJF DKK DOP DZD EGP ERN ETB EUR FJD FKP GBP GEL GHS GIP GMD GNF GTQ GYD HKD HNL HTG HUF IDR ILS INR IQD IRR ISK JMD JOD JPY KES KGS KHR KMF KPW KRW KWD KYD KZT LAK LBP LKR LRD LSL LYD MAD MDL MGA MKD MMK MNT MOP MRU MUR MVR MWK MXN MXV MYR MZN NAD NGN NIO NOK NPR NZD OMR PAB PEN PGK PHP PKR PLN PYG QAR RON RSD RUB RWF SAR SBD SCR SDG SEK SGD SHP SLE SOS SRD SSP STN SVC SYP SZL THB TJS TMT TND TOP TRY TTD TWD TZS UAH UGX USD USN UYI UYU UYW UZS VED VES VND VUV WST XAF XAG XAU XBA XBB XBC XBD XCD XCG XDR XOF XPD XPF XPT XSU XUA YER ZAR ZMW ZWG';
 private static function text(mixed $v):bool{
  return is_string($v)&&preg_match('/\p{L}/u',$v)&&!in_array(strtolower(trim($v)),['n/a','null','unknown','undefined','none','tbd'],true);
 }
 private static function all(mixed $value,callable $valid):bool{
  $list=is_array($value)&&array_is_list($value)?$value:[$value];
  foreach($list as $v)if(!$valid($v))return false;
  return (bool)$list;
 }
 private static function address(mixed $v):bool{
  if(!is_array($v))return self::text($v);
  return self::text($v['streetAddress']??null)||self::text($v['addressLocality']??null);
 }
 private static function link(mixed $v):bool{
  return is_string($v)&&filter_var($v,FILTER_VALIDATE_URL)&&preg_match('~^https?://~i',$v);
 }
 private static function category(mixed $v):bool{
  if(is_array($v))return self::link($v['@id']??null);
  return self::text($v)&&(!str_contains($v,':')||self::link($v));
 }
 private static function image(mixed $v):bool{
  if(is_array($v))$v=$v['contentUrl']??$v['url']??$v['@id']??null;
  return self::link($v)||(is_string($v)&&preg_match('~^(?:/|\.\.?/)[^\s?#]+$~D',$v));
 }
 private static function hours(mixed $v):bool{
  if(!is_string($v))return false;
  $day='(?:Mo|Tu|We|Th|Fr|Sa|Su)';
  $time='(?:[01]\d|2[0-3]):[0-5]\d';
  return (bool)preg_match("~^$day(?:[ ,-] *$day)* +$time-(?:$time|24:00)$~D",trim($v));
 }
 private static function schedule(mixed $v):bool{
  return is_array($v)&&self::all($v['dayOfWeek']??null,static fn($day)=>is_string($day)&&
    preg_match('~^(?:https?://schema\.org/)?(?:Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday|PublicHolidays)$~D',$day))
    &&is_string($v['opens']??null)&&is_string($v['closes']??null)
    &&preg_match('~^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$~D',$v['opens'])
    &&preg_match('~^(?:(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?|24:00(?::00)?)$~D',$v['closes']);
 }
 public static function apply(array $groups,array $syntax,array $profiles,callable $emit):void{
  $valid=$syntax['status']==='PASS';
  $business=$groups['LocalBusiness']??[];
  $locations=array_merge($business,$groups['Organization']??[],$groups['Corporation']??[]);
  $offers=array_merge($groups['Offer']??[],$groups['AggregateOffer']??[],$groups['PriceSpecification']??[],$groups['UnitPriceSpecification']??[]);
  $products=$groups['Product']??[];
  $currency=explode(' ',self::CURRENCIES);
  $total=0;
  foreach([
   'N12'=>[$offers,static fn($n)=>!in_array($n['priceCurrency']??null,$currency,true)],
   'N04'=>[$locations,static fn($n)=>!self::all($n['address']??null,self::address(...))],
   'N06'=>[$business,static fn($n)=>!self::all($n['additionalType']??null,self::category(...))],
   'N05'=>[$business,static function($n){
    $plain=array_key_exists('openingHours',$n);
    $spec=array_key_exists('openingHoursSpecification',$n);
    return (!$plain&&!$spec)||($plain&&!self::all($n['openingHours'],self::hours(...)))||
     ($spec&&!self::all($n['openingHoursSpecification'],self::schedule(...)));
   }],
  ] as $id=>[$nodes,$invalid]){
   $issues=count(array_filter($nodes,$invalid));
   $total+=$issues;
   $emit($id,$valid&&$nodes?$issues:null,count($nodes));
  }
  $faults=['product_name_errors'=>0,'product_description_errors'=>0,'product_image_errors'=>0];
  foreach($products as $p){
   if(!self::text($p['name']??null))$faults['product_name_errors']++;
   if(!self::text($p['description']??null))$faults['product_description_errors']++;
   if(!self::all($p['image']??null,self::image(...)))$faults['product_image_errors']++;
  }
  $emit('H13',$valid&&$products?array_sum($faults):null,count($products),$faults);
  $e=$syntax['evidence'];
  $structural=$e['invalid_blocks']+$e['invalid_type_values']+(int)$e['bounded_limit_reached'];
  $covered=array_intersect_key($groups,\AIVisiory\Audit\SchemaAudit::PROFILES)||$locations||$offers;
  $profilesFailed=count(array_filter($profiles,fn($p)=>$p['status']==='ISSUE'));
  $values=$total+array_sum($faults);
  $emit('G30',$structural?:($covered?$profilesFailed+$values:null),$e['blocks'],
   ['syntax_faults'=>$structural,'profile_faults'=>$profilesFailed,'value_faults'=>$values]);
 }
}
