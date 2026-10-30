<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/OfflineAIService.php';
require_once __DIR__.'/../src/AI/ServiceReadiness.php';
use AIVisiory\AI\OfflineAIService;use AIVisiory\AI\ServiceReadiness;
$f=['source'=>'GSC','observed_at'=>'2026-10-20T12:00:00Z','field'=>'clicks','value'=>25];
foreach(OfflineAIService::SUPPORTED as $id){$r=OfflineAIService::prepare($id,[$f],['objective'=>'Improve content']);assert($r['provider_called']===false);assert($r['billable']===false);assert($r['suggestions']===[]);assert($r['facts'][0]['value']===25);}
try{OfflineAIService::prepare('ai_mentions',[['source'=>'GSC','observed_at'=>'fake','field'=>'clicks','value'=>25]]);throw new Exception('invalid accepted');}catch(InvalidArgumentException $e){}
try{OfflineAIService::prepare('unknown',[]);throw new Exception('unknown accepted');}catch(InvalidArgumentException $e){}
$s=json_decode(file_get_contents(__DIR__.'/../config/services.json'),true,512,JSON_THROW_ON_ERROR);$c=ServiceReadiness::catalog($s);assert(count($c)===35);assert(count(array_filter($c,fn($x)=>$x['ai_related']))===9);echo "offline AI contracts OK\n";
