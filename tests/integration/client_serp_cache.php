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
  return ['status_code'=>20000,'tasks_error'=>0,'cost'=>0.004,'tasks'=>[['data'=>$input,'id'=>bin2hex(random_bytes(18)),
    'status_code'=>20000,'cost'=>0.004,'path'=>['v3','serp','google','organic','live','advanced'],'result'=>[$result]]]];
 };
 $quotes=0;
 $preflight=static function()use(&$quotes,$db){verifySerp(!$db->inTransaction());$quotes++;return 0.004;};
 $run=fn($user,$keyword)=>GoogleSerp::collect($db,$f->tenant,$user,$project,'large.example',$keyword,$send,$preflight);
 $first=$run($f->user,'tea');$again=$run($f->user,'tea');
 verifySerp($calls===1&&$first['cost']===0.004&&$again['cached']&&$again['cost']===0.0&&$again['original_cost_usd']===0.004&&$first['task']===$again['task']);
 $history=GoogleSerp::history($db,$f->tenant,$f->user,$project,'large.example');
 ob_start();SerpPanel::panel($history,'large.example','ru');$html=ob_get_clean();
 verifySerp(str_contains($html,'data-competitor="shop.example"')&&!str_contains($html,'data-competitor="large.example"')&&!str_contains($html,'private=abc')&&!str_contains($html,'<test>'));
 foreach([[$f->other,'tea','RECONCILE'],[$f->user,'uncertain','TIMEOUT'],[$f->user,'uncertain','RECONCILE']] as [$user,$query,$expected]){
  try{$run($user,$query);throw new LogicException('Duplicate dispatch');}
  catch(RuntimeException $e){verifySerp($e->getMessage()===$expected);}
 }
 verifySerp($calls===2&&$quotes===2);
 $request=fn($quote,$transport)=>GoogleSerp::collect($db,$f->tenant,$f->user,$project,'large.example','cost test',$transport,$quote);
 try{$request(fn()=>0.003,$send);throw new LogicException('Unapproved rate');}
 catch(RuntimeException $e){verifySerp($e->getMessage()==='PRICE_REVIEW_REQUIRED'&&$calls===2);}
 $changed=static function($input)use($send){
  $r=$send($input);$r['cost']=$r['tasks'][0]['cost']=0.003;return $r;
 };
 try{$request($preflight,$changed);throw new LogicException('Unapproved receipt');}
 catch(RuntimeException $e){verifySerp($e->getMessage()==='PRICE_REVIEW_REQUIRED');}
 try{$request($preflight,$send);throw new LogicException('Duplicate cost');}
 catch(RuntimeException $e){verifySerp($e->getMessage()==='RECONCILE'&&$quotes===3&&$calls===3);}
 verifySerp((int)$db->query("SELECT COUNT(*) FROM google_serp_snapshots WHERE project_id=$project AND report IS NULL AND cost_usd=0.003")->fetchColumn()===1);
 $ua=fn()=>GoogleSerp::collect($db,$f->tenant,$f->user,$project,'large.example','tea',$send,$preflight,'UA/uk');
 $local=$ua();
 verifySerp($local['report']['market']==='UA/uk'&&$local['task']!==$first['task']&&$ua()['cached']&&$calls===4);
 $args=[$f->tenant,$f->user,$project,'large.example','tea'];
 verifySerp(GoogleSerp::approvalScope(...[...$args,'UA/uk'])!==GoogleSerp::approvalScope(...[...$args,'US/en']));
 $phrase='автозапчастини оптом';
 $task=GoogleSerp::task($phrase,'UA/uk');
 verifySerp($task['location_code']===2804&&$task['language_code']==='uk'&&$task['depth']===10);
 $receipt=$send($task);
 verifySerp(str_contains(GoogleSerp::approvalScope(...[...$args,'UA/uk']),'"0.004"'));
 $wrapped=$receipt;
 foreach([['google.com','shop.example › page','shop.example'],['large.example','','large.example'],
  ['shop.example','https://www.shop.example/a','shop.example'],['shop.example','different.example',''],
  ['google.com','https://fake.example@large.example',''],['google.com','','']] as [$domain,$crumb,$expected]){
  $wrapped['tasks'][0]['result'][0]['items']=[['type'=>'organic','rank_group'=>1,'title'=>'Test',
    'url'=>'https://google.com/goto?url=opaque','domain'=>$domain,'breadcrumb'=>$crumb]];
  $wrapped['tasks'][0]['result'][0]['items_count']=1;
  $view=GoogleSerp::parse($wrapped,$phrase,'large.example','UA/uk')['report'];
  verifySerp($view['organic'][0]===[1,$expected,'Test',true]&&$view['position']===null);
 }
 verifySerp(GoogleSerp::parse($receipt,$phrase,'large.example','UA/uk')['report']['market']==='UA/uk');
 try{GoogleSerp::parse($receipt,$phrase,'large.example','US/en');throw new LogicException('Mixed markets');}
 catch(UnexpectedValueException $e){verifySerp($e->getMessage()==='WRONG_QUERY');}
 try{GoogleSerp::task($phrase,'invalid');throw new LogicException('Unknown market');}
 catch(InvalidArgumentException $e){verifySerp($e->getMessage()==='INVALID_MARKET');}
 ob_start();SerpPanel::panel([['at'=>'2026-12-02']+$local['report'],['at'=>'2026-12-01']+$first['report']],'large.example','uk');$markets=ob_get_clean();
 verifySerp(str_contains($markets,'data-serp-market="UA/uk"')&&!str_contains($markets,'rank-change'));
 $display=$local['report'];
 $display['organic']=[[1,'other.example','Title',true],[2,'www.large.example','Own',true]];
 ob_start();SerpPanel::panel([['at'=>'2026-12-03']+$display],'large.example','uk');$markup=ob_get_clean();
 verifySerp(str_contains($markup,'data-competitor="other.example"')&&!str_contains($markup,'data-competitor="www.large.example"'));
 $brand='АвтоНова-Д';
 $sample=$send(GoogleSerp::task($brand,'UA/uk'));
 $goto='https://google.com/goto?url=abc';
 $sample['tasks'][0]['result'][0]['items'][1]['url']=$goto;
 $page='https://large.example/tea';
 $conversion=['status_code'=>20000,'tasks_error'=>0,'tasks'=>[['status_code'=>20000,
  'path'=>['v3','appendix','goto_url_converter'],'data'=>['goto_urls'=>[$goto]],'result_count'=>1,
  'result'=>[['goto'=>$goto,'url'=>$page.'?srsltid=A-b_9']]]]];
 $exact=GoogleSerp::pageInput($sample,$conversion,$brand,'UA/uk',$page);
 verifySerp($exact['rows'][0]['position']===2&&$exact['rows'][0]['url']===$page&&!str_contains(json_encode($exact),'srsltid'));
 foreach([$page.'/other',$page.'?sku=2',$page.'?srsltid=X&sku=3',$page.'#hide',null] as $wrong){
  $invalid=$conversion;
  $invalid['tasks'][0]['result'][0]['url']=$wrong;
  try{GoogleSerp::pageInput($sample,$invalid,$brand,'UA/uk',$page);throw new LogicException('Wrong page');}
  catch(UnexpectedValueException $e){verifySerp($e->getMessage()==='PAGE_POSITION_UNCONFIRMED');}
 }
 $invalid=$conversion;
 $invalid['tasks'][0]['result'][0]['goto'].='mismatch';
 try{GoogleSerp::pageInput($sample,$invalid,$brand,'UA/uk',$page);throw new LogicException('Unrelated conversion');}
 catch(UnexpectedValueException $e){verifySerp($e->getMessage()==='UNBOUND_REDIRECT');}
 foreach(['-word','word -exclude','site:example.com'] as $invalid){
  try{GoogleSerp::task($invalid);throw new LogicException('Search operator');}catch(InvalidArgumentException $e){}
 }
 echo "PASS SERP cache, receipt cost, tenant scope, pending reconciliation, competitor titles\n";
}finally{
 $db->prepare('DELETE FROM google_serp_snapshots WHERE project_id=?')->execute([$project]);$f->cleanup();
}
