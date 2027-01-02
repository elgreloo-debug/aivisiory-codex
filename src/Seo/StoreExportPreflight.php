<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use InvalidArgumentException, DateTimeImmutable, DateTimeZone;
/**
 * Offline preflight for a normalized, de-identified export.
 * This checks consistency against an independently supplied manifest.
 * It cannot authenticate a provider or attest the original export.
 */
final class StoreExportPreflight {
 private static function guard(bool $ok,string $reason):void {
  if(!$ok)throw new InvalidArgumentException($reason);
 }
 private static function instant(mixed $s):int {
  self::guard(is_string($s)&&preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D',$s)===1,'date');
  $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$s,new DateTimeZone('UTC'));
  self::guard($date&&$date->format('Y-m-d\TH:i:s\Z')===$s,'date');
  return $date->getTimestamp();
 }
 private static function id(mixed $id):void {
  self::guard(is_string($id)&&preg_match('/^[a-zA-Z0-9._:-]{1,80}$/D',$id)===1,'identifier');
 }
 private static function fields(mixed $record,array $allowed):void {
  self::guard(is_array($record)&&!array_is_list($record)&&!array_diff(array_keys($record),$allowed),'unexpected_fields');
 }
 private static function item(array $row,bool $feed):void {
  if($feed){
   self::guard(is_string($row['currency']??null)&&preg_match('/^[A-Z]{3}$/D',$row['currency'])===1&&
    is_string($row['price']??null)&&preg_match('/^\d{1,15}(?:\.\d{1,6})?$/D',$row['price'])===1,'price');
  }else{
   self::guard(in_array($row['status']??null,['InStock','OutOfStock','BackOrder','PreOrder'],true),'stock');
  }
 }
 // Compare money without converting decimal strings to binary floats.
 public static function amount(mixed $value):?string {
  if(is_float($value)){
   if(!is_finite($value)||$value<0)return null;
   $value=json_encode($value,JSON_THROW_ON_ERROR);
   if(preg_match('/^([1-9])(?:\.(\d+))?e-([1-6])$/D',$value,$m))
    $value='0.'.str_repeat('0',(int)$m[3]-1).$m[1].rtrim($m[2],'0');
  }
  if(!(is_int($value)||is_string($value))||!preg_match('/^\d{1,15}(?:\.\d{1,6})?$/D',(string)$value))return null;
  [$whole,$fraction]=explode('.',(string)$value,2)+[1=>''];
  return (ltrim($whole,'0')?:'0').'.'.rtrim($fraction,'0');
 }
 // Each object member has one colon outside strings. A decoded duplicate loses
 // at least one member, even if the names used different Unicode escapes.
 public static function decode(string $json,int $depth=12):mixed {
  $data=json_decode($json,true,$depth,JSON_THROW_ON_ERROR);
  $members=0;
  for($i=0,$n=strlen($json);$i<$n;$i++){
   if($json[$i]===':')$members++;
   elseif($json[$i]==='"'){
    while(++$i<$n){
     if($json[$i]==='"')break;
     if($json[$i]==='\\')$i++;
    }
   }
  }
  self::guard($members===self::members($data),'ambiguous_fields');
  return $data;
 }
 private static function members(mixed $value):int {
  if(!is_array($value))return 0;
  // A numeric-keyed object must not substitute for a list of rows.
  $count=array_is_list($value)?0:count($value);
  foreach($value as $child)if(is_array($child))$count+=self::members($child);
  return $count;
 }
 public static function check(array $m,string $bytes,int $now):array {
  self::guard(strlen($bytes)<=1048576&&($m['sha256']??null)===hash('sha256',$bytes),'digest');
  $export=self::decode($bytes);
  self::guard(is_array($export)&&isset($export['rows'])&&is_array($export['rows'])&&array_is_list($export['rows'])&&$export['rows']!==[],'rows');
  \AIVisiory\ServiceWorkbench\Input::clean($export);
  $kind=$m['factor']??null;
  self::guard(in_array($kind,['M11','M18','M22'],true),'factor');
  // Only normalized shop data belongs here. Do not accept raw customer profiles.
  $common=['factor','project','source','captured_at'];
  if(array_key_exists('page_url',$m)||array_key_exists('page_url',$export)){
   $url=$m['page_url']??null;
   self::guard(is_string($url)&&strlen($url)<=2048&&filter_var($url,FILTER_VALIDATE_URL)
    &&parse_url($url,PHP_URL_SCHEME)==='https'&&parse_url($url,PHP_URL_USER)===null
    &&parse_url($url,PHP_URL_FRAGMENT)===null,'page_url');
   $common[]='page_url';
  }
  $specific=match($kind){
   'M11'=>['sku','variant','price','currency'],
   'M18'=>['sku','warehouse','status'],
   'M22'=>['from','to','cohort','funnel']
  };
  self::fields($export,[...$common,'rows']);
  self::fields($m,[...$common,...$specific,'max_age_seconds','row_count','sha256']);
  foreach($common as $k)
   self::guard(isset($m[$k])&&$m[$k]===($export[$k]??null),'binding');
  self::id($m['project']);self::id($m['source']);
  $at=self::instant($m['captured_at']);
  $age=$m['max_age_seconds']??null;
  self::guard(is_int($age)&&$age>0&&$at<=$now&&$now-$at<=$age,'freshness');
  self::guard(count($export['rows'])===($m['row_count']??null),'incomplete');
  if($kind==='M22'){
   $from=self::instant($m['from']??null);$to=self::instant($m['to']??null);
   self::guard($from<$to&&$to<=$at,'period');
   self::id($m['cohort']??null);
   $orders=[];$visits=[];$events=[];
   $timeline=[];
   foreach($export['rows'] as $e){
    self::fields($e,['event','visit','cohort','stage','at','order']);
    self::guard(($e['stage']??null)==='purchase'||!array_key_exists('order',$e),'unexpected_order');
    self::guard(($e['cohort']??null)===$m['cohort'],'cohort');
    $t=self::instant($e['at']??null);
    self::guard($t>=$from&&$t<$to,'outside_period');
    self::id($e['event']??null);self::id($e['visit']??null);
    self::guard(!isset($events[$e['event']]),'duplicate_event');
    $events[$e['event']]=true;
    $timeline[]=[$t,$e];
   }
   // Stable sort preserves the original order when timestamps are tied.
   usort($timeline,static fn($a,$b)=>$a[0]<=>$b[0]);
   foreach($timeline as [$t,$e]){
    $v=$e['visit'];
    $stage=array_search($e['stage']??null,['view','cart','checkout','purchase'],true);
    self::guard($stage!==false&&$stage===($visits[$v]['next']??0)&&$t>=($visits[$v]['last']??0),'sequence');
    $visits[$v]=['next'=>$stage+1,'last'=>$t];
    if($stage===3){
     self::id($e['order']??null);
     self::guard(!isset($orders[$e['order']]),'duplicate_order');$orders[$e['order']]=true;
    }
   }
   $counts=array_map(fn($n)=>count(array_filter($visits,fn($v)=>$v['next']>=$n)),[1,2,3,4]);
   self::guard(($m['funnel']??null)===$counts,'totals');
  }else{
   self::id($m['sku']??null);
   $dimension=$kind==='M11'?'variant':'warehouse';
   self::id($m[$dimension]??null);
   $match=[];$seen=[];
   self::item($m,$kind==='M11');
   foreach($export['rows'] as $r){
    self::fields($r,$specific);
    self::item($r,$kind==='M11');
    self::id($r['sku']??null);self::id($r[$dimension]??null);
    self::guard(!isset($seen[$r['sku']][$r[$dimension]]),'ambiguous_sku');
    $seen[$r['sku']][$r[$dimension]]=true;
    if($r['sku']===$m['sku']&&$r[$dimension]===$m[$dimension])$match[]=$r;
   }
   self::guard(count($match)===1,'ambiguous_sku');
   if($kind==='M11'){
    self::guard($m['currency']===($match[0]['currency']??null)&&self::amount($m['price'])===self::amount($match[0]['price']),'amount');
   }else{
    self::guard($m['status']===($match[0]['status']??null),'stock');
   }
  }
  return ['factor'=>$kind,'consistent'=>true,'provider_verified'=>false,'rows'=>count($export['rows'])];
 }
}
