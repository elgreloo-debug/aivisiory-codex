<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use AIVisiory\Crawl\UrlReference;
require_once __DIR__.'/StoreExportPreflight.php';

/** Only user-supplied comparisons. Nothing here contacts or authenticates a seller. */
final class StoreReferences {
 private static function requireThat(bool $ok):void {
  if(!$ok)throw new \InvalidArgumentException('INVALID_SERVICE_INPUT');
 }
 private static function text(mixed $s):string {
  self::requireThat(is_string($s)&&strlen($s)<=256&&preg_match('/\S/u',$s)===1);
  return mb_strtolower(trim(preg_replace('/\s+/u',' ',$s)),'UTF-8');
 }
 private static function code(mixed $s):void {
  self::requireThat(is_string($s)&&preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,79}$/D',$s)===1);
 }
 private static function url(mixed $s):void {
  self::requireThat(is_string($s)&&strlen($s)<=512&&preg_match('~^https?://~i',$s)&&filter_var($s,FILTER_VALIDATE_URL)
   &&!isset(parse_url($s)['user'])&&!str_contains($s,'#'));
 }
 private static function rows(mixed $r,int $min,int $max):void {
  self::requireThat(is_array($r)&&array_is_list($r)&&count($r)>=$min&&count($r)<=$max);
 }
 public static function sellers(mixed $rows,array $orgs,string $url):array {
  self::rows($rows,2,10);
  $seen=[$url=>true];$errors=0;
  foreach($rows as $row){
   self::requireThat(is_array($row)&&!array_diff(array_keys($row),['url','name','email']));
   $page=$row['url']??null;self::url($page);
   self::requireThat(!isset($seen[$page])&&UrlReference::origin($page)===UrlReference::origin($url));
   $seen[$page]=true;
   $name=self::text($row['name']??null);
   $email=self::text($row['email']??null);
   self::requireThat((bool)filter_var($email,FILTER_VALIDATE_EMAIL));
   if(count($orgs)!==1)continue;
   $org=$orgs[0];
   if(!is_string($org['name']??null)||!is_string($org['email']??null)||
      $name!==mb_strtolower(trim(preg_replace('/\s+/u',' ',$org['name'])),'UTF-8')||
      $email!==strtolower(trim($org['email'])))$errors++;
  }
  return ['reference_rows'=>count($rows),'seller_conflicts'=>count($orgs)===1?$errors:null];
 }
 public static function models(mixed $table,array $products):array {
  self::requireThat(is_array($table)&&!array_diff(array_keys($table),['source','pairs']));
  self::url($table['source']??null);
  self::rows($table['pairs']??null,1,500);
  $map=[];
  foreach($table['pairs'] as $row){
   self::requireThat(is_array($row)&&!array_diff(array_keys($row),['sku','model','compatible']));
   self::code($row['sku']??null);self::code($row['model']??null);
   self::requireThat($row['sku']!==$row['model']&&is_bool($row['compatible']??null)&&!isset($map[$row['sku']][$row['model']]));
   $map[$row['sku']][$row['model']]=$row['compatible'];
  }
  $unknown=$conflicts=0;$seen=[];
  foreach($products as $p){
   $items=$p['isAccessoryOrSparePartFor']??null;
   foreach(is_array($items)&&array_is_list($items)?$items:[$items] as $item){
    $a=$p['sku']??null;$b=$item['sku']??null;
    if(!is_string($a)||!is_string($b)){$unknown++;continue;}
    if(isset($seen[$a][$b]))continue;
    $seen[$a][$b]=true;
    if(!isset($map[$a][$b]))$unknown++;
    elseif(!$map[$a][$b])$conflicts++;
   }
  }
  return ['reference_rows'=>count($table['pairs']),'unknown_pairs'=>$unknown,'model_conflicts'=>$conflicts];
 }
 public static function exports(mixed $set,array $r,int $project,?string $url=null):array {
  self::requireThat(is_array($set)&&$set&&!array_diff(array_keys($set),['M11','M18','M22']));
  $facts=[];
  foreach($set as $id=>$row){
   self::requireThat(is_array($row)&&!array_diff(array_keys($row),['manifest','json'])&&is_array($row['manifest']??null)&&is_string($row['json']??null));
   $m=$row['manifest'];
   self::requireThat(($m['factor']??null)===$id&&($m['project']??null)===(string)$project);
   if(isset($m['page_url']))self::requireThat($m['page_url']===$url);
   $fields=match($id){
    'M11'=>['sku'=>'feed_sku','price'=>'feed_price','currency'=>'feed_currency'],
    'M18'=>['sku'=>'stock_sku','status'=>'stock_status'],
    'M22'=>['funnel'=>'funnel']
   };
   foreach($fields as $key=>$input){
    self::requireThat(isset($r[$input],$m[$key]));
    self::requireThat($key==='price'?StoreExportPreflight::amount($m[$key])===StoreExportPreflight::amount($r[$input]):$m[$key]===$r[$input]);
   }
   try{$result=StoreExportPreflight::check($m,$row['json'],time());}
   catch(\JsonException|\InvalidArgumentException $e){throw new \InvalidArgumentException('INVALID_SERVICE_INPUT',0,$e);}
   $facts[$id]=['reference_rows'=>$result['rows'],'provider_verified'=>false,
    'reference_at'=>$m['captured_at'],'page_bound'=>(int)isset($m['page_url'])];
   if($id==='M22')$facts[$id]+=['period_start'=>$m['from'],'period_end_exclusive'=>$m['to']];
  }
  return $facts;
 }
}
