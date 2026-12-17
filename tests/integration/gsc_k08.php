<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/../../src/ServiceWorkbench/GroqExecutionPresentation.php';
use AIVisiory\ServiceWorkbench\{Store,View,Pdf};
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$out=$argv[1]??'';
if(!is_dir($out))throw new RuntimeException('TEST_DIRECTORY_REQUIRED');
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$ids=[];$results=[];
$base=['date'=>'2026-10-01','query'=>'alpha','url'=>'https://large.example/a','device'=>'mobile','country'=>'ua','clicks'=>2,'impressions'=>10,'position'=>2];
$second=array_replace($base,['date'=>'2026-10-02','clicks'=>3,'impressions'=>30,'position'=>6]);
$third=array_replace($base,['query'=>'beta','url'=>'https://large.example/b','device'=>'desktop','country'=>'fr','clicks'=>5,'impressions'=>10,'position'=>9]);
$zero=array_replace($base,['clicks'=>0,'impressions'=>0,'position'=>null]);
$partial=$third;unset($partial['country'],$partial['device']);
$cases=['before'=>[$base,$second,$third],'after'=>[array_replace($base,['clicks'=>4])],'zero'=>[$zero],'partial'=>[$base,$partial]];
$totals=['before'=>[50,10,0.2,5.8],'after'=>[10,4,0.4,2],'zero'=>[0,0,null,null],'partial'=>[20,7,0.35,5.5]];
$expectedGroup=static function(int $clicks,int $impressions,?float $ctr,?int $position):array{return compact('clicks','impressions','ctr','position');};
try{
 foreach($cases as $name=>$rows){
  $input=['start'=>'2026-10-01','end'=>'2026-10-02','rows'=>$rows];
  $key=bin2hex(random_bytes(16));
  $save=static fn()=>Store::save($db,$f->tenant,$f->user,$p,'gsc',$input,$key);
  $saved=$save();$again=$save();
  if(!$again['replayed']||$saved['report_id']!==$again['report_id']||in_array($saved['report_id'],$ids,true))throw new LogicException('REPLAY_OR_HISTORY');
  $ids[$name]=$saved['report_id'];
 }
 foreach($ids as $name=>$id){
  $row=Store::get($db,$f->tenant,$f->user,$p,$id);
  $checks=array_column($row['result']['checks'],null,'code');
  foreach(['impressions','clicks','ctr','position','query','url','device','country'] as $i=>$key){
   $code='K0'.($i+1);$c=$checks[$code];$e=$c['evidence'];
   $measured=!($name==='zero'&&in_array($i,[2,3],true)||$name==='partial'&&$i>=6);
   $status=$measured?'OBSERVED':'NOT_MEASURED';
   if($c['source']!=='USER_IMPORTED_DATA'||$c['status']!==$status||$e['period']['start']!=='2026-10-01'||$e['period']['end']!=='2026-10-02')throw new LogicException($name.$code.' scope');
   if($i<4){$expected=$totals[$name][$i];}
   else{
    if($e['dimension']!==$key)throw new LogicException('wrong dimension');
    $expected=[$base[$key]=>match($name){
     'before'=>$expectedGroup(5,40,0.125,5),'zero'=>$expectedGroup(0,0,null,null),'after'=>$expectedGroup(4,10,0.4,2),default=>$expectedGroup(2,10,0.2,2)}];
    if(in_array($name,['before','partial'],true))$expected[$third[$key]]=$expectedGroup(5,10,0.5,9);
    if(!$measured)$expected=[];
    $key='groups';
   }
   if(!array_key_exists($key,$e)||$e[$key]!=$expected||($expected===null)!==($e[$key]===null))throw new LogicException($name.$code.' values '.json_encode($e));
   $results[$name][$code]=[$status,$key,$expected];
  }
  foreach(['en','ru','uk'] as $lang){
   file_put_contents("$out/$name-$lang.html",View::render($row,$lang));
   file_put_contents("$out/$name-$lang.pdf",Pdf::render($row,$lang));
  }
 }
 $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$p,$f->user]);
 foreach($ids as $id){
  try{Store::get($db,$f->tenant,$f->user,$p,$id);throw new LogicException('REVOKED_ACCESS');}
  catch(RuntimeException $e){if($e->getMessage()!=='FORBIDDEN')throw $e;}
 }
 echo json_encode($results,JSON_THROW_ON_ERROR);
}finally{
 $db->prepare('DELETE FROM service_runs WHERE project_id=?')->execute([$p]);$f->cleanup();
}
