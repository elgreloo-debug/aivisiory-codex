<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineJobRunner.php';
use AIVisiory\Services\OfflineJobLifecycle as L;
use AIVisiory\Services\OfflineJobRunner as R;
use AIVisiory\Services\OfflineServiceGateway as G;
$gateway=new G(__DIR__.'/../config/services.json');
$record=L::advance(L::advance(L::create('job_347','content_gaps'),'VALIDATED'),'RUNNING');
$good=R::evaluate($gateway,$record,['url'=>'https://example.org/','target_keywords'=>['one'],'competitors'=>[['url'=>'https://competitor.org/','keywords'=>['two']]]]);
if($good['status']!=='SUCCEEDED'||($good['result']['result']['gap_count']??null)!==1)throw new RuntimeException('SUCCESS_PATH');
$bad=R::evaluate($gateway,$record,['url'=>'invalid','target_keywords'=>[],'competitors'=>[]]);
if($bad['status']!=='FAILED'||$bad['result']!==null||$bad['error']!=='SERVICE_EXECUTION_FAILED')throw new RuntimeException('FAILURE_PATH');
try{R::evaluate($gateway,L::create('bad','content_gaps'),[]);throw new RuntimeException('INVALID_STATUS_ACCEPTED');}catch(DomainException $e){}
$unsupported=L::advance(L::advance(L::create('unknown','unknown_service'),'VALIDATED'),'RUNNING');
if(R::evaluate($gateway,$unsupported,[])['status']!=='FAILED')throw new RuntimeException('UNKNOWN_SERVICE_ACCEPTED');
echo "PASS offline job runner\n";
