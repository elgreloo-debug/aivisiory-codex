<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Csv.php';
use AIVisiory\ServiceWorkbench\Csv;
$n=0;$p=ini_get('precision');$s=ini_get('serialize_precision');$check=static function(bool $ok,string $why)use(&$n):void{if(!$ok)throw new RuntimeException($why);$n++;};
$record=['below'=>0.07999999999999999,'above'=>0.08000000000000002,'count'=>9007199254740991.0,'tiny'=>5e-324,'large'=>1e100,'negative'=>-0.07999999999999999,'integer'=>7,'flag'=>false,'empty'=>null,'label'=>'дані🙂','=field'=>'=SUM(1,2)'];$reference=null;
try{
 foreach([[14,-1],[3,3],[17,3]] as [$precision,$serialize]){
  ini_set('precision',(string)$precision);ini_set('serialize_precision',(string)$serialize);$before=serialize($record);$csv=Csv::render($record);$stream=fopen('php://temp','w+');fwrite($stream,$csv);rewind($stream);$check(fgetcsv($stream,0,',','"','')===['field','value'],'header unchanged');$cells=[];while(($r=fgetcsv($stream,0,',','"',''))!==false)$cells[$r[0]]=$r[1];fclose($stream);
  $check($cells['below']==='0.07999999999999999'&&$cells['above']==='0.08000000000000002','distinct literal threshold-adjacent values retained');
  foreach(['below','above','count','tiny','large'] as $key)$check((float)$cells[$key]===$record[$key],'round-trip numeric identity '.$key);
  $check($cells['negative'][0]==="'"&&(float)substr($cells['negative'],1)===$record['negative'],'negative value exact and formula safe');
  $check($cells['integer']==='7'&&$cells['flag']==='false'&&$cells['empty']===''&&$cells['label']==='дані🙂','other cell types and Unicode unchanged');
  $check(($cells["'=field"]??null)==="'=SUM(1,2)",'field and formula guards retained');
  if($reference===null)$reference=$csv;$check($csv===$reference,'CSV independent of PHP numeric settings');
  $check(ini_get('precision')===(string)$precision&&ini_get('serialize_precision')===(string)$serialize,'caller settings restored');$check(serialize($record)===$before,'source record immutable');
  try{Csv::render(['padding'=>str_repeat('x',1048577)]);throw new LogicException('Oversize export accepted');}catch(InvalidArgumentException $e){$check($e->getMessage()==='REPORT_TOO_LARGE','existing byte bound');}
  $check(ini_get('serialize_precision')===(string)$serialize,'setting retained on failure');
 }
}finally{if($p!==false)ini_set('precision',$p);if($s!==false)ini_set('serialize_precision',$s);}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Lossless numeric service CSV at precision14/3/17 and serialize_precision-1/3;literal near-threshold decimals,large/small floats,formula guards,other types,Unicode,settings,immutable source,existing byte limit;not full export acceptance']).PHP_EOL;
