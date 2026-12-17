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
$metrics=['C01'=>'lcp_ms','C02'=>'inp_ms','C03'=>'cls','C04'=>'ttfb_ms','C05'=>'fcp_ms','C06'=>'lighthouse_performance'];
try{
 foreach(['before'=>[4200,600,0.4,1900,3200,0],'after'=>[2500,200,0.1,800,1800,1]] as $phase=>$values){
  foreach(['field_samples','lab'] as $kind){
   $name=$phase.'-'.$kind;
   $input=['kind'=>$kind,'observed_at'=>$phase==='before'?'2026-11-01T12:00:00Z':'2026-11-02T12:00:00Z'];
   foreach(array_values($metrics) as $i=>$metric){
    if($kind==='lab'&&$i===5)$input[$metric]=$values[$i];
    if($kind==='field_samples'&&$i<5)$input[$metric]=[$values[$i]+1,0,$values[$i],0];
   }
   $key=bin2hex(random_bytes(16));
   $save=static fn()=>Store::save($db,$f->tenant,$f->user,$p,'pagespeed',$input,$key);
   $saved=$save();$again=$save();
   if(!$again['replayed']||$saved['report_id']!==$again['report_id']||in_array($saved['report_id'],$ids,true))throw new LogicException('REPLAY_OR_HISTORY');
   $ids[$name]=$saved['report_id'];
  }
 }
 foreach($ids as $name=>$id){
  [$phase,$kind]=explode('-',$name);
  $row=Store::get($db,$f->tenant,$f->user,$p,$id);
  $checks=array_column($row['result']['checks'],null,'code');$recs=$row['result']['recommendations'];
  $values=$phase==='before'?[4200,600,0.4,1900,3200,0]:[2500,200,0.1,800,1800,1];
  foreach($metrics as $code=>$metric){
   $i=(int)substr($code,1)-1;$measured=($kind==='lab')===($i===5);$c=$checks[$code];
   $status=$measured?'OBSERVED':'NOT_MEASURED';$expected=$measured?$values[$i]:null;
   if($c['source']!=='USER_IMPORTED_DATA'||$c['status']!==$status||!array_key_exists($metric,$c['evidence'])||$c['evidence'][$metric]!==$expected||$c['evidence']['kind']!==$kind)throw new LogicException($name.$code);
   $matched=array_filter($recs,static fn($r)=>$r['factor']===[$code]);
   if(count($matched)!==(int)($measured&&$phase==='before'))throw new LogicException('RECOMMENDATION_'.$name.$code);
   foreach($matched as $r)if($r['evidence']['observations']['metric']!==$metric||$r['evidence']['observed_at']!=='2026-11-01T12:00:00Z')throw new LogicException('PROVENANCE');
   $results[$name][$code]=[$status,$metric,$expected];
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
