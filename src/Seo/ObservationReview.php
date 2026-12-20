<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

/** Local, bounded observations. No network, credentials, or inferred provider access.
 * A boolean records whether the named condition holds, not a universal quality score.
 */
final class ObservationReview {
 public const FIELDS=[
  'A33'=>'url inspection','B09'=>'paragraph source','B23'=>'claim reference','B30'=>'origin duration method',
  'C10'=>'original_bytes compressed_bytes readable','C14'=>'headers',
  'D02'=>'specialty topic','D03'=>'author publisher source_type','D11'=>'specification reference',
  'D13'=>'origin sections','D14'=>'customer consent_subject','D15'=>'total histogram review_ids',
  'D19'=>'entity_ids source_ids','D20'=>'seller checkout returns','D21'=>'reference_price offer_price claim',
  'G10'=>'claim reference','G12'=>'results known','G25'=>'answer','G26'=>'claim cited_claim','G29'=>'business reference',
  'H03'=>'label','H06'=>'seller registry_id','H09'=>'actual_steps expected_steps','H12'=>'status reason before after',
  'H14'=>'review_order purchase','H17'=>'assignment outcomes','H21'=>'entry_visit order_visit','H23'=>'steps',
  'I08'=>'key focus overlay_visible','I10'=>'announced required','I14'=>'visitors visits days','I15'=>'timestamps',
  'J17'=>'query volume','K13'=>'appearance_groups','N01'=>'profile verified_profile','N02'=>'city service_areas footer',
  'N03'=>'international_phone local_phone location other_location','N07'=>'location review_location date',
  'N09'=>'requested_region page_region','N13'=>'region delivery_regions navigation_language',
  'N14'=>'source_facts translated_facts','O07'=>'lead campaign',
  'P09'=>'intents total_visits','P10'=>'kind date source_host','P12'=>'revenue loss_percent',
  'P15'=>'rank margin demand','P16'=>'cited_version current_version','P20'=>'target competing_model competing_terms'
 ];
 private static function valid(bool $ok):void {
  if(!$ok)throw new \InvalidArgumentException('INVALID_OBSERVATION');
 }
 private static function text(mixed $s):string {
  self::valid(is_string($s)&&strlen($s)<=16384&&mb_check_encoding($s,'UTF-8'));
  return trim(preg_replace('/[\s\p{Z}]+/u',' ',$s));
 }
 private static function number(mixed $v):int|float {
  self::valid((is_int($v)||is_float($v))&&is_finite($v)&&$v>=0&&$v<=1e15);
  return $v;
 }
 private static function items(mixed $v):array {
  self::valid(is_array($v)&&array_is_list($v)&&count($v)<=10000);
  foreach($v as $item)self::valid(is_int($item)||is_float($item)||is_string($item)&&self::text($item)!=='');
  return $v;
 }
 private static function distinct(array $v):int {
  return count(array_unique(self::items($v),SORT_STRING));
 }
 private static function date(mixed $s):bool {
  if(!$s)return false;
  $s=self::text($s);
  return preg_match('/^\d{4}-\d\d-\d\d$/D',$s)&&checkdate((int)substr($s,5,2),(int)substr($s,8,2),(int)$s);
 }
 private static function same(mixed $a,mixed $b):bool {
  if($a===null||$b===null)return false;
  if(is_array($a))return self::items($a)!==[]&&$a===$b;
  self::valid(is_string($a)||is_int($a));
  return trim((string)$a)!==''&&$a===$b;
 }
 public static function review(string $id,array $input):array {
  self::valid(isset(self::FIELDS[$id]));
  $keys=explode(' ',self::FIELDS[$id]);
  self::valid(!array_diff($keys,array_keys($input))&&!array_diff(array_keys($input),$keys));
  $raw=json_encode($input,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION,10);
  self::valid(strlen($raw)<=262144);
  $ordered=array_map(static fn($field)=>$input[$field],$keys);
  foreach($ordered as $part)if(is_string($part))self::valid(self::text($part)!==''||in_array($id,['N02','H12'],true));
  $value=self::calculate($id,...array_pad($ordered,4,null));
  return ['code'=>$id,'source'=>'USER_SUPPLIED_DATA','input_sha256'=>hash('sha256',$raw),
   'status'=>$value===null?'NOT_MEASURED':'OBSERVED','value'=>$value];
 }
 private static function calculate(string $id,mixed $a,mixed $b,mixed $c,mixed $d):mixed {
  switch($id){
   case 'A33':
    self::valid(is_array($b)&&filter_var(self::text($a),FILTER_VALIDATE_URL)&&preg_match('~^https?://~i',$a));
    return ($b['url']??null)===$a&&is_bool($b['indexed']??null)?$b['indexed']:null;
   case 'B09':
    $text=self::text($a);
    return preg_match_all('/[\p{L}\p{N}]+/u',$text)>=5&&$text===self::text($b);
   case 'B30':return $a==='own'&&self::number($b)>0&&$c!==null&&self::text($c)!=='';
   case 'C10':
    self::valid(is_bool($c));
    return $c?self::number($a)-self::number($b):null;
   case 'C14':
    self::valid(is_array($a));
    $cache=array_change_key_case($a)['cache-status']??'';
    return preg_match('/(?:^|;)\s*hit\s*(?:;|,|$)/i',self::text($cache))===1;
   case 'D03':return $c==='association'&&self::text($a)!==''&&self::text($b)!==''&&$a!==$b;
   case 'D13':return $a==='observed'&&!array_diff(['baseline','change','period','result'],self::items($b));
   case 'D15':
    self::valid(is_int($a)&&$a>=0);
    foreach(self::items($b) as $n)self::valid(is_int($n)&&$n>=0);
    return array_sum($b)===$a&&self::distinct($c)===$a&&count($c)===$a;
   case 'D19':return self::distinct($a)===1&&self::distinct($b)>=2&&count($a)===count($b);
   case 'D20':return self::same($a,$b)&&self::same($a,$c);
   case 'D21':
    if($c!=='discount'||$a===null||$b===null||!self::number($a)||self::number($b)>$a)return null;
    return 100.0*($a-$b)/$a;
   case 'G12':
    return count(array_diff(array_unique(self::items($a),SORT_STRING),self::items($b)));
   case 'G25':
    return preg_match('/^(?:I recommend|Я рекомендую|Рекомендую)\s+(?!(?:not|не)\b)\S/iu',self::text($a))===1;
   case 'H03':
    return preg_match('/^(?:download|buy|open|скачать|купить|открыть|завантажити|купити|відкрити)\s+\S/iu',self::text($a))===1;
   case 'H12':
    self::valid(is_int($a)&&$a>=100&&$a<=599);
    return $a>=400&&!in_array(mb_strtolower(self::text($b)),['','success','ok'],true)&&self::same($c,$d);
   case 'H17':return $a==='random'&&count(self::items($b))===1;
   case 'H23':return count(array_keys(self::items($a),'required-login',true))>=2;
   case 'I08':return $a==='Escape'&&$b==='opener'&&$c===false;
   case 'I10':return self::items($b)!==[]&&!array_diff($b,self::items($a));
   case 'I14':
    self::valid(is_array($a)&&is_array($b)&&is_array($c)&&count($a)===count($b)&&count($b)===count($c));
    return self::distinct($a)===1&&self::distinct($b)>1&&self::distinct($c)>1;
   case 'I15':
    self::valid(is_array($a)&&!array_is_list($a));
    foreach($a as $page=>$stamp){
     if($stamp===null)return null;
     self::valid(is_string($page)&&self::text($page)!=='');
     self::number($stamp);
    }
    if(count(array_unique($a,SORT_NUMERIC))!==count($a))return null;
    asort($a,SORT_NUMERIC);
    return array_keys($a);
   case 'J17':
    self::number($b);
    $query=self::text($a);
    return preg_match('/\b(price|pricing|цена|ціна)\b/iu',$query)&&preg_match('/\b(delivery|shipping|доставка)\b/iu',$query);
   case 'K13':
    self::valid(is_array($a)&&array_is_list($a));
    $seen=[];$counts=[];
    foreach($a as $rows){
     foreach(self::items($rows) as $key){
      if(isset($seen[(string)$key]))return null;
      $seen[(string)$key]=true;
     }
     $counts[]=count($rows);
    }
    return $counts?:null;
   case 'N02':case 'N13':return in_array(self::text($a),self::items($b),true);
   case 'N03':
    if(!self::same($c,$d))return null;
    $normalize=static function($number){
     $digits=preg_replace('/\D/','',self::text($number));
     return preg_replace('/^38(?=0\d{9}$)/','',$digits);
    };
    $phone=$normalize($a);
    return strlen($phone)>=7&&$phone===$normalize($b);
   case 'N07':return self::same($a,$b)&&self::date($c);
   case 'O07':
    self::valid(is_array($a)&&is_array($b));
    return self::same($a['id']??null,$b['id']??null);
   case 'P09':
    self::valid(is_int($b)&&$b>=0&&count(self::items($a))<=$b);
    return $a?100.0*count(array_keys($a,'transaction',true))/$b:null;
   case 'P10':return $a==='citation'&&self::date($b)&&filter_var(self::text($c),FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)!==false;
   case 'P12':
    if($a===null||$b===null)return null;
    self::valid(self::number($b)<=100);
    return self::number($a)*$b/100;
   case 'P15':
    if($a===null||$b===null||$c===null)return false;
    self::valid(is_int($a)&&$a>0&&(is_int($b)||is_float($b))&&is_finite($b));
    return self::number($c)>0&&$a>10&&$b>0;
   case 'P16':return $a===null||$b===null?null:self::text($a)!==self::text($b);
   case 'P20':return self::same($a,$b)?!in_array('warranty',self::items($c),true):null;
   case 'B23':case 'D02':case 'D11':case 'D14':case 'G10':case 'G26':case 'G29':
   case 'H06':case 'H09':case 'H14':case 'H21':case 'N01':case 'N09':case 'N14':
    return self::same($a,$b);
   default:throw new \LogicException('MISSING_OBSERVATION_RULE');
  }
 }
}
