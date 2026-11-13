<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/LargeDatasetText.php';
use AIVisiory\ServiceWorkbench\LargeDatasetText as T;
$n=0;$old=getenv('AIVISIORY_PILOT_LIMITS');$keys=null;
function llCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
try{
 foreach(['en','ru','uk','ua'] as $lang){
  putenv('AIVISIORY_PILOT_LIMITS=NO');$off=T::upload($lang);$expected=T::dictionary($lang)['upload'];unset($expected['upload_help_pilot']);llCheck($off===$expected,'off preserves existing upload text '.$lang);
  $million=$lang==='en'?'1,000,000':'1 000 000';$native=$lang==='en'?'50,000':'50 000';$cap=$lang==='en'?'10,000':'10 000';llCheck(str_contains($off['upload_help'],$million)&&str_contains($off['upload_help'],$native),'technical maxima '.$lang);
  putenv('AIVISIORY_PILOT_LIMITS=YES');$on=T::upload($lang);llCheck(substr_count($on['upload_help'],$cap)===2&&!str_contains($on['upload_help'],$million)&&!str_contains($on['upload_help'],$native),'both active row caps '.$lang);
  llCheck(substr_count($on['upload_help'],'16 MiB')===2&&!str_contains($on['upload_help'],'256 MiB')&&!str_contains($on['upload_help'],'64 MiB')&&str_contains($on['upload_help'],'32 MiB'),'distinct byte limits '.$lang);
  $a=$on;$b=$off;unset($a['upload_help'],$b['upload_help']);llCheck($a===$b,'unrelated upload labels unchanged '.$lang);
  llCheck(!array_key_exists('upload_help_pilot',$on),'only effective hint exposed '.$lang);
  if($keys!==null)llCheck(array_keys($on)===$keys,'locale key parity '.$lang);$keys=array_keys($on);
  foreach($on as $v)llCheck(is_string($v)&&trim($v)!==''&&preg_match('//u',$v)===1,'complete UTF8 upload label '.$lang);
 }
 putenv('AIVISIORY_PILOT_LIMITS=broken');try{T::upload('en');throw new LogicException('bad config accepted');}catch(RuntimeException $e){llCheck($e->getMessage()==='PILOT_LIMITS_CONFIGURATION','strict configuration');}
}finally{putenv($old===false?'AIVISIORY_PILOT_LIMITS':'AIVISIORY_PILOT_LIMITS='.$old);}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Large import active/off hint, upload locale keys/values and immutable other labels']).PHP_EOL;
