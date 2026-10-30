<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/LocalAdditionalProcessors.php';
use AIVisiory\Services\LocalAdditionalProcessors as P;
function check(bool $ok):void {if(!$ok)throw new RuntimeException('ASSERTION_FAILED');}
$g=['clicks'=>20,'impressions'=>100];
$r=P::run('conversion_opportunities',['gsc'=>$g,'ga4'=>['sessions'=>100,'conversions'=>150,'converted_sessions'=>8]]);
$m=$r['result']['metrics'];
check($m['converted_session_rate_percent']===8.0);
check($m['converted_session_rate_interval']['lower_percent']===4.11);
check($m['conversion_rate_percent']===150.0);
$r=P::run('conversion_opportunities',['gsc'=>$g,'ga4'=>['sessions'=>0,'conversions'=>0]]);
check($r['result']['metrics']['converted_session_rate_interval']===null);
foreach([101,-1,1.5] as $invalid){try{P::run('conversion_opportunities',['gsc'=>$g,'ga4'=>['sessions'=>100,'conversions'=>1,'converted_sessions'=>$invalid]]);throw new RuntimeException('INVALID_ACCEPTED');}catch(InvalidArgumentException $e){check($e->getMessage()==='INVALID_CONVERTED_SESSIONS'||$e->getMessage()==='INVALID_METRIC');}}
echo "PASS conversion metrics v284\n";
