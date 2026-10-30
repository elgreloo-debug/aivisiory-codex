<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/VerifiedJobEvidence.php';
use AIVisiory\Finance\VerifiedJobEvidence;
$j=['user_id'=>1,'project_id'=>2,'job_id'=>'job_1','service_id'=>'seo_audit','status'=>'SUCCEEDED','revision'=>3];
$a=VerifiedJobEvidence::digest($j,['score'=>80]);
if(strlen($a)!==64||$a!==VerifiedJobEvidence::digest($j,['score'=>80]))throw new RuntimeException('unstable digest');
if($a===VerifiedJobEvidence::digest($j,['score'=>81]))throw new RuntimeException('result not bound');
$j['status']='RUNNING';
try {VerifiedJobEvidence::digest($j,['score'=>80]);throw new RuntimeException('accepted running job');}catch(DomainException $e){if($e->getMessage()!=='JOB_NOT_SUCCESSFUL')throw $e;}
$method=(new ReflectionMethod(VerifiedJobEvidence::class,'inspect'));
if(!$method->isPublic())throw new RuntimeException('missing inspection');
echo "PASS verified job evidence v354 (pure tests; MySQL pending)\n";
