<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
$gateway=new \AIVisiory\Services\OfflineServiceGateway(__DIR__.'/../config/services.json');$n=0;
$cases=[
 ['monitoring',['rules'=>[['id'=>'daily-clicks','metric'=>'clicks','operator'=>'lt','threshold'=>50]]]],
 ['reports',['report_id'=>'weekly_2026_10']],
 ['content_gaps',['url'=>'https://example.com/','competitors'=>['https://competitor.com/']]],
];
foreach($cases as [$id,$input]){$r=$gateway->executeLocal($id,$input);if(($r['service']??null)!==$id||($r['execution_kind']??null)!=='LOCAL_PREPARATION_ONLY'||!isset($r['result'],$r['output_contract']))throw new RuntimeException('INVALID_OUTPUT '.$id);$n++;}
$bad=[
 ['monitoring',['rules'=>[['id'=>'x','metric'=>'clicks','operator'=>'lt','threshold'=>NAN]]]],
 ['monitoring',['rules'=>[['id'=>'x','metric'=>'clicks','operator'=>'lt','threshold'=>3],['id'=>'x','metric'=>'clicks','operator'=>'gt','threshold'=>4]]]],
 ['monitoring',['rules'=>[['id'=>'x','metric'=>'secret','operator'=>'lt','threshold'=>3]]]],
 ['reports',['report_id'=>'../secret']],
 ['content_gaps',['url'=>'file:///etc/passwd','competitors'=>['https://example.com']]],
 ['content_gaps',['url'=>'https://example.com','competitors'=>['https://user:pass@bad.com']]],
];
foreach($bad as [$id,$input]){try{$gateway->executeLocal($id,$input);throw new RuntimeException('ACCEPTED_BAD_INPUT '.$id);}catch(InvalidArgumentException $e){if(str_starts_with($e->getMessage(),'ACCEPTED_BAD_INPUT'))throw $e;$n++;}}
echo "PASS $n operational assertions\n";
