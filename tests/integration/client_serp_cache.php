<?php
declare(strict_types=1);
require_once __DIR__.'/../../scripts/assert_disposable_mysql_v228.php';
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Research/SerpPanel.php';
use AIVisiory\Research\{GoogleSerp,SerpPanel};
function verifySerp(bool $ok):void{if(!$ok)throw new RuntimeException('SERP_ASSERT');}
$f=new LargeDatasetFixture();$db=$f->db;$project=$f->projects[0];$calls=0;
try{
 $send=static function($input)use(&$calls){
  $calls++;
  if($input['keyword']==='uncertain')throw new RuntimeException('TIMEOUT');
  $result=$input+['type'=>'organic','datetime'=>gmdate('Y-m-d H:i:s P'),'items_count'=>2,'items'=>[
   ['type'=>'organic','rank_group'=>1,'title'=>'Tea & <test>','url'=>'https://shop.example/tea?private=abc'],
   ['type'=>'organic','rank_group'=>2,'title'=>'Own','url'=>'https://large.example/tea']]];
  return ['status_code'=>20000,'tasks_error'=>0,'cost'=>0.002,'tasks'=>[['data'=>$input,'id'=>bin2hex(random_bytes(18)),
    'status_code'=>20000,'cost'=>0.002,'path'=>['v3','serp','google','organic','live','advanced'],'result'=>[$result]]]];
 };
 $run=fn($user,$keyword)=>GoogleSerp::collect($db,$f->tenant,$user,$project,'large.example',$keyword,$send);
 $first=$run($f->user,'tea');$again=$run($f->user,'tea');
 verifySerp($calls===1&&$first['cost']===0.002&&$again['cached']&&$again['cost']===0.0&&$again['original_cost_usd']===0.002&&$first['task']===$again['task']);
 $history=GoogleSerp::history($db,$f->tenant,$f->user,$project,'large.example');
 ob_start();SerpPanel::panel($history,'large.example','ru');$html=ob_get_clean();
 verifySerp(str_contains($html,'data-competitor="shop.example"')&&!str_contains($html,'data-competitor="large.example"')&&!str_contains($html,'private=abc')&&!str_contains($html,'<test>'));
 foreach([[$f->other,'tea','RECONCILE'],[$f->user,'uncertain','TIMEOUT'],[$f->user,'uncertain','RECONCILE']] as [$user,$query,$expected]){
  try{$run($user,$query);throw new LogicException('Duplicate dispatch');}
  catch(RuntimeException $e){verifySerp($e->getMessage()===$expected);}
 }
 verifySerp($calls===2);
 echo "PASS SERP cache, receipt cost, tenant scope, pending reconciliation, competitor titles\n";
}finally{
 $db->prepare('DELETE FROM google_serp_snapshots WHERE project_id=?')->execute([$project]);$f->cleanup();
}
