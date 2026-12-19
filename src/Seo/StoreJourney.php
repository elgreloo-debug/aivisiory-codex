<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

/** Offline comparisons of an operator's test log. Never fetch URLs or submit forms. */
final class StoreJourney {
 public const IDS=['registration'=>'M12','quote'=>'M13','lead'=>'M14','catalog'=>'M20','checkout'=>'M21'];
 private const COMMON=['form','request','steps'];
 private const STEP=['request','status','total','receipt'];
 private const QUOTE=['sku','quantity','received_sku','received_quantity'];
 private static function ensure(bool $ok):void {
  if(!$ok)throw new \InvalidArgumentException('INVALID_SERVICE_INPUT');
 }
 private static function fields(mixed $row,array $keys):void {
  self::ensure(is_array($row)&&count($row)===count($keys)&&!array_diff($keys,array_keys($row)));
 }
 private static function token(mixed $v):void {
  self::ensure(is_string($v)&&preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._:-]{0,79}$/D',$v)===1);
 }
 private static function status(mixed $v):void {
  self::ensure(is_int($v)&&$v>=100&&$v<=599);
 }
 private static function url(mixed $v):void {
  self::ensure(is_string($v)&&strlen($v)<=512&&preg_match('~^https?://~i',$v)&&filter_var($v,FILTER_VALIDATE_URL)
   &&!isset(parse_url($v)['user'])&&!str_contains($v,'#'));
 }
 public static function validate(array $r):void {
  $logs=$r['journeys'];
  self::ensure(is_array($logs)&&$logs!==[]&&!array_diff_key($logs,self::IDS));
  $requests=[];$forms=[];
  foreach($logs as $key=>$log){
   self::ensure(isset($r[$key]));
   if(in_array($key,['catalog','checkout'],true)){
    $keys=['url','status','sku','received_sku'];
    if($key==='catalog')$keys=array_merge($keys,['item_url','links','item_status']);
    self::fields($log,$keys);
    self::url($log['url']);self::status($log['status']);
    self::token($log['sku']);
    if($log['received_sku']!=='')self::token($log['received_sku']);
    if($key==='catalog'){
     self::url($log['item_url']);self::status($log['item_status']);
     self::ensure(is_array($log['links'])&&array_is_list($log['links'])&&count($log['links'])<=100);
     foreach($log['links'] as $link)self::url($link);
    }
    continue;
   }
   self::fields($log,$key==='quote'?array_merge(self::COMMON,self::QUOTE):self::COMMON);
   self::token($log['form']);self::token($log['request']);
   self::ensure(!isset($requests[$log['request']])&&!isset($forms[$r[$key]]));
   $requests[$log['request']]=$forms[$r[$key]]=true;
   self::ensure(is_array($log['steps'])&&array_is_list($log['steps'])&&count($log['steps'])===3);
   foreach($log['steps'] as $s){
    self::fields($s,self::STEP);
    self::status($s['status']);self::token($s['request']);
    self::ensure(is_int($s['total'])&&$s['total']>=0&&$s['total']<=1000000);
    if($s['receipt']!=='')self::token($s['receipt']);
   }
   if($key==='quote'){
    self::token($log['sku']);
    if($log['received_sku']!=='')self::token($log['received_sku']);
    foreach(['quantity','received_quantity'] as $k)
     self::ensure(is_int($log[$k])&&$log[$k]>=($k==='quantity'?1:0)&&$log[$k]<=1000000);
   }
  }
 }
 private static function enabled(\DOMElement $control):bool {
  if($control->hasAttribute('disabled'))return false;
  for($p=$control->parentNode;$p instanceof \DOMElement;$p=$p->parentNode){
   if($p->tagName!=='fieldset'||!$p->hasAttribute('disabled'))continue;
   $legend=null;
   foreach($p->childNodes as $c)if($c instanceof \DOMElement&&$c->tagName==='legend'){$legend=$c;break;}
   if(!$legend)return false;
   for($q=$control;$q&&$q!==$legend;$q=$q->parentNode){}
   if(!$q)return false;
  }
  return true;
 }
 public static function controls(\DOMXPath $xp,\DOMElement $form):bool {
  $mail=$submit=false;
  foreach($xp->query('//input|//button') as $c){
   $owned=$c->hasAttribute('form')?$c->getAttribute('form')===$form->getAttribute('id'):$xp->query('ancestor::form[1]',$c)->item(0)===$form;
   if(!$owned||!self::enabled($c)||$xp->evaluate('boolean(ancestor::datalist)',$c))continue;
   $type=strtolower($c->getAttribute('type'));
   if($c->tagName==='input'){
    if($type==='email'&&trim($c->getAttribute('name'))!==''&&!$c->hasAttribute('readonly'))$mail=true;
    if($type==='submit'&&trim($c->getAttribute('value'))!=='')$submit=true;
   }elseif(in_array($type,['','submit'],true)&&trim($c->textContent)!=='')$submit=true;
  }
  return $mail&&$submit;
 }
 public static function compare(string $key,array $r,array $skus):array {
  $log=$r['journeys'][$key]??null;
  if(!$log)return ['journey_records'=>0];
  $ok=static fn($code)=>$code>=200&&$code<300&&$code!==204;
  if(isset($log['steps'])){
   [$reject,$sent,$retry]=$log['steps'];
   $same=fn($s)=>$s['request']===$log['request'];
   $errors=[
    'rejection_errors'=>(int)(!$same($reject)||$reject['status']<400||$reject['total']!==0||$reject['receipt']!==''),
    'delivery_errors'=>(int)(!$same($sent)||!in_array($sent['status'],[200,201],true)||$sent['total']!==1||$sent['receipt']===''),
    'retry_errors'=>(int)(!$same($retry)||!in_array($retry['status'],[200,409],true)||$retry['total']!==1||$retry['receipt']===''||$retry['receipt']!==$sent['receipt']),
    'binding_errors'=>(int)($log['form']!==$r[$key])
   ];
   if($key==='quote')$errors['payload_errors']=(int)($log['sku']!==$log['received_sku']||$log['quantity']!==$log['received_quantity']
    ||($skus&&!isset($skus[$log['sku']])));
   return ['journey_records'=>3]+$errors;
  }
  $errors=['binding_errors'=>(int)($log['url']!==$r[$key]||!$ok($log['status'])),
   'payload_errors'=>(int)($log['sku']!==$log['received_sku']||($key==='checkout'&&count($skus[$log['sku']]??[])!==1))];
  if($key==='catalog')$errors['path_errors']=(int)($log['url']===$log['item_url']||!in_array($log['item_url'],$log['links'],true)||!$ok($log['item_status']));
  return ['journey_records'=>$key==='catalog'?2:1]+$errors;
 }
}
