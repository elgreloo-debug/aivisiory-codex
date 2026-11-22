<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Json.php';
use AIVisiory\Serialization\Json;
$n=0;$original=ini_get('serialize_precision');
$check=static function(bool $ok,string $label)use(&$n):void{if(!$ok)throw new RuntimeException($label);$n++;};
try{
 foreach(['3','14','-1'] as $setting){
  ini_set('serialize_precision',$setting);
  foreach([0.08000000000000002,9007199254740991.0,1e-320,PHP_FLOAT_MAX] as $value){
   $encoded=Json::encode(['value'=>$value]);$decoded=json_decode($encoded,true,512,JSON_THROW_ON_ERROR);
   $check((float)$decoded['value']===$value,'finite value round-trip');$check(ini_get('serialize_precision')===$setting,'success restores setting');
  }
  $check(Json::encode(['value'=>0.08])!==Json::encode(['value'=>0.08000000000000002]),'distinct threshold inputs cannot collide');
  $check(Json::encode(['z'=>'/ш','a'=>1.0],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION)==='{"z":"/ш","a":1.0}','flags and object order preserved');
  foreach([NAN,"\xff"] as $invalid){try{Json::encode($invalid);throw new LogicException('INVALID_JSON_ACCEPTED');}catch(JsonException $e){$check(ini_get('serialize_precision')===$setting,'failure restores setting');}}
 }
 ini_set('serialize_precision','-1');$data=['history'=>[['date'=>'2026-01-01','value'=>0.1],['date'=>'2026-01-02','value'=>0.08000000000000002]]];
 $check(Json::encode($data,JSON_UNESCAPED_UNICODE)===json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'default precision digest bytes unchanged');
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'lossless finite JSON, distinct threshold values, flags/order/default bytes, setting restoration on success and failure']).PHP_EOL;
}finally{if($original!==false)ini_set('serialize_precision',$original);}
