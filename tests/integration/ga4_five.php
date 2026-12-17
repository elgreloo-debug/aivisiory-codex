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
$d=['start'=>'2026-10-01','end'=>'2026-10-02','currency'=>'USD'];
$one=['date'=>$d['start'],'url'=>'https://large.example/a','channel'=>'organic','sessions'=>10,'converted_sessions'=>2,'conversions'=>3.5,'revenue_cents'=>2000];
$two=array_replace($one,['date'=>$d['end'],'sessions'=>30,'converted_sessions'=>4,'conversions'=>5.5,'revenue_cents'=>-400]);

$partial=$two;unset($partial['converted_sessions']);
$zero=array_replace($one,['sessions'=>0,'converted_sessions'=>0,'conversions'=>0,'revenue_cents'=>-500]);
$cases=[
 'before'=>['landingPage',[$one,$two],40,6,9,1600,0.15,40],
 'after'=>['landingPagePlusQueryString',[$one],10,2,3.5,2000,0.2,200],
 'partial'=>['pagePath',[$one,$partial],40,null,9,1600,null,40],
 'zero'=>['landingPage',[$zero],0,0,0,-500,null,null]
];
try{
 foreach($cases as $name=>[$dimension,$rows]){
  $input=$d+['url_dimension'=>$dimension,'rows'=>$rows];
  $key=bin2hex(random_bytes(16));
  $save=static fn()=>Store::save($db,$f->tenant,$f->user,$p,'ga4',$input,$key);
  $saved=$save();$again=$save();
  if(!$again['replayed']||$saved['report_id']!==$again['report_id']||in_array($saved['report_id'],$ids,true))throw new LogicException('REPLAY_OR_HISTORY');
  $ids[$name]=$saved['report_id'];
 }
 foreach($ids as $name=>$id){
  $row=Store::get($db,$f->tenant,$f->user,$p,$id);
  $checks=array_column($row['result']['checks'],null,'code');
  [$dimension,,$sessions,$converted,$events,$net,$rate,$per]=$cases[$name];
  $pages=[$one['url']=>['sessions'=>$sessions,'converted_sessions'=>$converted,'conversions'=>$events,'revenue_cents'=>$net,'session_conversion_rate'=>$rate]];
  foreach(['H25'=>['session_conversion_rate',$rate],'H27'=>['revenue_minor_units_per_session',$per],
    'H31'=>['revenue_cents',$net],'O13'=>['revenue_cents',$net],'O11'=>['pages',$pages]] as $code=>[$key,$expected]){
   $c=$checks[$code];$e=$c['evidence'];
   $status=$expected===null||($code==='O11'&&$dimension==='pagePath')?'NOT_MEASURED':'OBSERVED';
   if($c['source']!=='USER_IMPORTED_DATA'||$c['status']!==$status||$e['period']['start']!==$d['start']||$e['period']['end']!==$d['end']||$e['currency']!=='USD')throw new LogicException($name.$code.' scope');
   if(!array_key_exists($key,$e)||$e[$key]!=$expected||($expected===null)!==($e[$key]===null))throw new LogicException($name.$code.' values '.json_encode($e));
   if($code==='O11'&&$e['url_dimension']!==$dimension)throw new LogicException('URL dimension');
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
