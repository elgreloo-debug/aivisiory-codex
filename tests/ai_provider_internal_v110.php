<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/OfflineDemoInput.php';
use AIVisiory\AI\OfflineDemoInput;
$input=['service_id'=>'content','observation'=>'Public heading is missing','objective'=>'Improve content','language'=>'en'];
$result=OfflineDemoInput::build($input);
assert(!array_key_exists('provider',$result));
assert(!array_key_exists('model',$result));
assert(!array_key_exists('provider',$result['preflight']));
assert($result['provider_called']===false && $result['wallet_mutated']===false);
foreach(['groq','claude','other'] as $value){try{OfflineDemoInput::build($input+['provider'=>$value]);throw new RuntimeException('Accepted client provider');}catch(InvalidArgumentException $e){}}
$endpoint=file_get_contents(__DIR__.'/../public/ai_offline_demo.php');
assert(!str_contains($endpoint,"'language','provider'"));
$page=file_get_contents(__DIR__.'/../public/ai_demo.php');
assert(!str_contains($page,'name="provider"'));
assert(!str_contains(file_get_contents(__DIR__.'/../public/assets/js/ai-demo.js'),'provider-label'));
echo "ai_provider_internal_v110 PASS\n";
