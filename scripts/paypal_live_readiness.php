<?php
declare(strict_types=1);
use AIVisiory\Finance\{PayPalLiveReader,PayPalLiveWebhook};
if(PHP_SAPI!=='cli'||$argc!==2||!in_array($argv[1],['--check','--verify-registration'],true))exit(77);
ini_set('zend.exception_ignore_args','1');
require_once __DIR__.'/../src/Finance/PayPalLiveWebhook.php';
$result=['configured'=>PayPalLiveWebhook::configured(),'registration_checked'=>false,
    'payment_tested'=>false,'delivery_tested'=>false];
if($result['configured']&&$argv[1]==='--verify-registration'){
    try{
        $result['registration']=PayPalLiveReader::verifyRegistration();
        $result['registration_checked']=true;
    }catch(Throwable){
        $result['error']='REGISTRATION_CHECK_FAILED';
    }
}
echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
exit(($argv[1]==='--check'?$result['configured']:($result['registration']['matches']??false))?0:2);
