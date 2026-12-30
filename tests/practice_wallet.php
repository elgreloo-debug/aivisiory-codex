<?php
declare(strict_types=1);
use AIVisiory\Finance\PracticeWallet;
require __DIR__.'/../src/Finance/PracticeWallet.php';
function verifyPractice(bool $test):void {if(!$test)throw new RuntimeException('Unexpected wallet transition');}
$s=[];$id=['user_id'=>1,'tenant_id'=>3];
$run=function(array $post=[])use(&$s,&$id){return PracticeWallet::handle($s,$id,$post);};
$reject=function(array $post)use(&$s,$run){$old=$s;try{$run($post);}catch(InvalidArgumentException|DomainException){verifyPractice($old===$s);return;}throw new RuntimeException('Accepted invalid request');};
putenv('AIVISIORY_PRACTICE_WALLET=YES');putenv('AIVISIORY_ENV=production');$reject([]);
putenv('AIVISIORY_ENV=test');putenv('AIVISIORY_PRACTICE_WALLET');$reject([]);
putenv('AIVISIORY_PRACTICE_WALLET=YES');
$a=$run();verifyPractice($a['free']===10000&&$a['cost']===4);
$hold=['practice'=>'hold','nonce'=>$a['nonce'],'amount'=>9999];
$reject(['practice'=>'finish','nonce'=>$a['nonce']]);
$b=$run($hold);verifyPractice($b['free']===9996&&$b['held']===4);$reject($hold);
$reject(['practice'=>'hold','nonce'=>$b['nonce']]);
$c=$run(['practice'=>'cancel','nonce'=>$b['nonce']]);verifyPractice($c['free']===10000&&$c['held']===0);
$d=$run(['practice'=>'hold','nonce'=>$c['nonce']]);$pay=['practice'=>'finish','nonce'=>$d['nonce']];
$e=$run($pay);$reject($pay);verifyPractice($e['spent']===4&&$e['free']===9996&&$e['held']===0);
$s['practice_wallet']['free']=3;$reject(['practice'=>'hold','nonce'=>$e['nonce']]);
$id['tenant_id']=4;verifyPractice($run()['free']===10000);$reject($pay);
$id['user_id']=2;verifyPractice($run()['free']===10000);
echo "PASS session simulation, disabled by default, tenant change, insufficient funds, replay, hold/cancel/finish\n";
