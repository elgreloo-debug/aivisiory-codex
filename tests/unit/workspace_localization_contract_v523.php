<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/LocalAnalysis/WorkspaceText.php';
use AIVisiory\LocalAnalysis\WorkspaceText;
$n=0;
$check=static function(bool $ok,string $label)use(&$n):void{if(!$ok)throw new RuntimeException($label);$n++;};
$check(WorkspaceText::locale('ua')==='uk','UA route resolves Ukrainian translations');
$check(WorkspaceText::locale('ru')==='ru','RU route');
$check(WorkspaceText::locale('en')==='en','EN route');
$methods=['get','actions','metrics','recommendationDetails'];
$ref=new ReflectionClass(WorkspaceText::class);
foreach($methods as $method){
 if(!$ref->hasMethod($method))continue;
 $base=WorkspaceText::$method('en');
 $check(is_array($base)&&count($base)>0,$method.' EN nonempty');
 $keys=array_keys($base);
 foreach(['en','ru','ua','uk'] as $lang){
  $values=WorkspaceText::$method($lang);
  $check(array_keys($values)===$keys,$method.' key parity '.$lang);
  foreach($values as $key=>$value){
   $check(is_string($value)&&trim($value)!==''&&!preg_match('/^TODO|^TBD|^FIXME/i',$value),$method.' translated value '.$lang.' '.$key);
  }
 }
}
echo 'PASS '.$n." workspace EN/RU/UA assertions\n";
