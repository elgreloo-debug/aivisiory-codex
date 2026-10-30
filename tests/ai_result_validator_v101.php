<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/OfflineAIService.php';
require_once __DIR__.'/../src/AI/AIResultValidator.php';
use AIVisiory\AI\OfflineAIService;
use AIVisiory\AI\AIResultValidator;
$p=OfflineAIService::prepare('content',[['source'=>'USER_INPUT','observed_at'=>'2026-10-21T10:00:00Z','field'=>'title','value'=>'Example']],['objective'=>'Improve clarity']);
$good=json_encode(['findings'=>[['finding'=>'Title is short','evidence_refs'=>['fact_0'],'confidence'=>'LOW','recommendation'=>'Review title','verification_method'=>'Manually review page']]],JSON_THROW_ON_ERROR);
$r=AIResultValidator::validate($p,$good);assert($r['count']===1);assert($r['provider_verified']===false);
$bad=[str_replace('fact_0','fact_1',$good),'not json',json_encode(['findings'=>[['finding'=>'a','evidence_refs'=>[],'confidence'=>'HIGH','recommendation'=>'b','verification_method'=>'c']]])];
foreach($bad as $v){$failed=false;try{AIResultValidator::validate($p,$v);}catch(InvalidArgumentException $e){$failed=true;}assert($failed);}
foreach(OfflineAIService::SUPPORTED as $id){$q=OfflineAIService::prepare($id,$p['facts'],['objective'=>'Improve']);assert(AIResultValidator::validate($q,'{"findings":[]}')['count']===0);}
echo "AI result validator OK\n";
