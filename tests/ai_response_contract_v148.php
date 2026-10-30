<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/OfflineAIService.php';
require_once __DIR__.'/../src/AI/AIResultValidator.php';
use AIVisiory\AI\AIResultValidator;
use AIVisiory\AI\OfflineAIService;
$prepared=['execution_mode'=>'OFFLINE_PREPARATION','service_id'=>OfflineAIService::SUPPORTED[0],'facts'=>[['source'=>'local','field'=>'title','observed_at'=>'2026-10-21','value'=>'Example']]];
$ok=0;
function expectOk(array $p,string $json):void {global $ok; $r=AIResultValidator::validate($p,$json);if($r['count']!==1)throw new RuntimeException('Unexpected count');$ok++;}
function expectBad(array $p,string $json):void {global $ok;try{AIResultValidator::validate($p,$json);}catch(InvalidArgumentException $e){$ok++;return;}throw new RuntimeException('Expected rejection: '.$json);}
$finding=['finding'=>'Missing title','recommendation'=>'Add title','verification_method'=>'Review page','confidence'=>'LOW','evidence_refs'=>['fact_0']];
expectOk($prepared,json_encode(['findings'=>[$finding]],JSON_THROW_ON_ERROR));
expectBad($prepared,json_encode([$finding]));
expectBad($prepared,json_encode(['findings'=>[$finding],'unexpected'=>1]));
expectBad($prepared,json_encode(['findings'=>[['finding'=>'Missing title','recommendation'=>'Add title','verification_method'=>'Review page','confidence'=>'LOW','evidence_refs'=>['fact_99']]]]));
expectBad($prepared,json_encode(['findings'=>'invalid']));
expectBad($prepared,'{invalid');
expectBad($prepared,json_encode(['findings'=>array_fill(0,31,$finding)]));
echo "PASS: $ok AI response contract tests\n";
