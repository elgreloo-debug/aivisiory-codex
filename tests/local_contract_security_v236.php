<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
use AIVisiory\Services\LocalPageAnalyzer;
$gate=new OfflineServiceGateway(__DIR__.'/../config/services.json');
$pass=0;$fail=[];
function check236(bool $ok,string $name):void {global $pass,$fail;if($ok)$pass++;else $fail[]=$name;}
function rejected236(callable $fn,string $name):void {try{$fn();check236(false,$name);}catch(InvalidArgumentException $e){check236(true,$name);}}
foreach(LocalPageAnalyzer::SUPPORTED as $id){
 rejected236(fn()=> $gate->executeLocal($id,[]),'reject missing inputs '.$id);
 rejected236(fn()=> LocalPageAnalyzer::run($id,['url'=>'https://user:password@example.com/','html'=>'<h1>x</h1>']),'reject embedded credentials '.$id);
 rejected236(fn()=> LocalPageAnalyzer::run($id,['url'=>'https://example.com','html'=>str_repeat('a',1048577)]),'reject oversized HTML '.$id);
 rejected236(fn()=> LocalPageAnalyzer::run($id,['url'=>"https://example.com/\nheader",'html'=>'<h1>x</h1>']),'reject control in URL '.$id);
}
rejected236(fn()=> $gate->executeLocal('rank_tracking',['keyword'=>'x','location'=>'Kyiv']),'no fixture-only service via local path');
$source=file_get_contents(__DIR__.'/../src/Services/LocalPageAnalyzer.php');
check236(str_contains($source,"'recommendations'=>" . '$recommendations'),'recommendations returned');
check236(str_contains($source,"'evidence'=>"),'recommendation evidence returned');
check236(str_contains($source,"'NOINDEX_META'"),'indexing finding');
$api=file_get_contents(__DIR__.'/../public/api/local_analyze.php');
foreach(['requireIdentity','requireCsrf','projectAccess','NOT_BILLABLE','charged_cents'] as $token)check236(str_contains($api,$token),'API safeguard '.$token);
$result=['status'=>$fail?'FAIL':'PASS','passed'=>$pass,'failed'=>$fail,'dom_runtime_available'=>class_exists('DOMDocument')];
echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";exit($fail?1:0);
