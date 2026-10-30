<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageCheckDiff.php';
use AIVisiory\Seo\PageCheckDiff;
function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
$old=['source'=>'LIVE_HTML','checks'=>[['id'=>'title','status'=>'ISSUE','evidence'=>'missing'],['id'=>'h1','status'=>'PASS','evidence'=>'one'],['id'=>'canonical','status'=>'ISSUE','evidence'=>'missing'],['id'=>'viewport','status'=>'PASS','evidence'=>'present']]];
$new=['source'=>'LIVE_HTML','checks'=>[['id'=>'title','status'=>'PASS','evidence'=>'new title'],['id'=>'h1','status'=>'ISSUE','evidence'=>'two'],['id'=>'canonical','status'=>'ISSUE','evidence'=>'missing'],['id'=>'viewport','status'=>'PASS','evidence'=>'present']]];
$d=PageCheckDiff::compare($old,$new);check($d['summary']['fixed']===1,'fixed');check($d['summary']['new_issues']===1,'new');check($d['summary']['remaining']===1,'remaining');check($d['summary']['still_passed']===1,'passed');
$new['checks'][]=['id'=>'html_lang','status'=>'PASS','evidence'=>'ru'];$d=PageCheckDiff::compare($old,$new);check($d['summary']['added_checks']===1,'added');
try{PageCheckDiff::compare(['checks'=>[]],$new);throw new RuntimeException('should fail');}catch(InvalidArgumentException $e){}
try{$dup=$old;$dup['checks'][]=$dup['checks'][0];PageCheckDiff::compare($dup,$new);throw new RuntimeException('should fail');}catch(InvalidArgumentException $e){}
echo "seo_diff_v73: OK\n";
