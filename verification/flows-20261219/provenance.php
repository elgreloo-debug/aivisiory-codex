<?php
declare(strict_types=1);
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
  self::guard(is_string($s),'date');
  $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$s,new DateTimeZone('UTC'));
  self::guard($date&&$date->format('Y-m-d\TH:i:s\Z')===$s,'date');
  return $date->getTimestamp();
 }
 private static function id(mixed $id):void {
  self::guard(is_string($id)&&preg_match('/^[a-zA-Z0-9._:-]{1,80}$/D',$id)===1,'identifier');
 }
 public static function check(array $m,string $bytes,int $now):array {
  self::guard(strlen($bytes)<=1048576&&($m['sha256']??null)===hash('sha256',$bytes),'digest');
  $export=json_decode($bytes,true,12,JSON_THROW_ON_ERROR);
  self::guard(is_array($export)&&isset($export['rows'])&&is_array($export['rows'])&&array_is_list($export['rows'])&&$export['rows']!==[],'rows');
  $kind=$m['factor']??null;
  self::guard(in_array($kind,['M11','M18','M22'],true),'factor');
  foreach(['factor','project','source','captured_at'] as $k)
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
   foreach($export['rows'] as $e){
    self::guard(($e['cohort']??null)===$m['cohort'],'cohort');
    $t=self::instant($e['at']??null);
    self::guard($t>=$from&&$t<$to,'outside_period');
    self::id($e['event']??null);self::id($e['visit']??null);
    self::guard(!isset($events[$e['event']]),'duplicate_event');
    $events[$e['event']]=true;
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
   $match=[];
   foreach($export['rows'] as $r){
    self::id($r['sku']??null);self::id($r[$dimension]??null);
    if($r['sku']===$m['sku']&&$r[$dimension]===$m[$dimension])$match[]=$r;
   }
   self::guard(count($match)===1,'ambiguous_sku');
   if($kind==='M11'){
    self::guard(is_string($m['currency']??null)&&preg_match('/^[A-Z]{3}$/D',$m['currency'])===1&&
     is_string($m['price']??null)&&preg_match('/^\d{1,15}(?:\.\d{1,6})?$/D',$m['price'])===1,'price');
    self::guard($m['currency']===($match[0]['currency']??null)&&$m['price']===($match[0]['price']??null),'amount');
   }else{
    self::guard(in_array($m['status']??null,['InStock','OutOfStock','BackOrder','PreOrder'],true)&&
     $m['status']===($match[0]['status']??null),'stock');
   }
  }
  return ['factor'=>$kind,'consistent'=>true,'provider_verified'=>false,'rows'=>count($export['rows'])];
 }
}
if(PHP_SAPI==='cli'&&realpath($_SERVER['SCRIPT_FILENAME'])===__FILE__){
 try{
  if($argc!==3)throw new InvalidArgumentException('usage: php provenance.php manifest.json export.json');
  $read=static function(string $file):string{
   if(!stream_is_local($file)||!is_file($file)||filesize($file)>1048576)throw new InvalidArgumentException('local_file_required');
   return file_get_contents($file);
  };
  echo json_encode(StoreExportPreflight::check(json_decode($read($argv[1]),true,12,JSON_THROW_ON_ERROR),$read($argv[2]),time()),JSON_THROW_ON_ERROR)."\n";
 }catch(Throwable $e){fwrite(STDERR,($e instanceof InvalidArgumentException?$e->getMessage():'invalid_input')."\n");exit(1);}
}
