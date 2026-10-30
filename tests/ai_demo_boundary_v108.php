<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/OfflineDemoInput.php';
use AIVisiory\AI\OfflineDemoInput;
$valid=['service_id'=>'content','observation'=>'The title is missing.','objective'=>'Improve clarity','language'=>'en'];
$r=OfflineDemoInput::build($valid);
assert($r['status']==='OFFLINE_DEMO');assert($r['prepared']['facts'][0]['source']==='USER_INPUT');assert($r['provider_called']===false);assert($r['preflight']['can_execute']===false);assert($r['billable']===false);
foreach([['observation'=>''],['service_id'=>'invalid'],['provider'=>'groq'],['language'=>'zz'],['objective'=>''],['observation'=>str_repeat('x',1501)]] as $change){try{OfflineDemoInput::build(array_replace($valid,$change));throw new Exception('Expected failure');}catch(InvalidArgumentException $e){}}
assert(str_contains(file_get_contents(__DIR__.'/../public/ai_offline_demo.php'),'Security::requireIdentity'));
assert(str_contains(file_get_contents(__DIR__.'/../public/ai_offline_demo.php'),'Security::requireCsrf'));
echo "ai_demo_boundary_v108 PASS\n";
