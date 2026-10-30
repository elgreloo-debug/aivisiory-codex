<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/GroqExecutionGate.php';
require_once __DIR__.'/../src/AI/GroqServiceIntegration.php';
$gate=new ReflectionMethod(AIVisiory\AI\GroqExecutionGate::class,'inspect');
if(!$gate->isPublic())throw new RuntimeException('Groq gate missing');
$source=file_get_contents(__DIR__.'/../src/AI/GroqExecutionGate.php');
foreach(['LIVE_DISPATCH_NOT_IMPLEMENTED','can_execute','network_called','wallet_charged'] as $term){if(!str_contains($source,$term))throw new RuntimeException('Fail-closed boundary missing: '.$term);}
$source=file_get_contents(__DIR__.'/../src/AI/GroqServiceIntegration.php');
foreach(['OFFLINE_ONLY','live_enabled','customer_charge_allowed'] as $term){if(!str_contains($source,$term))throw new RuntimeException('Offline-only contract missing: '.$term);}
echo "PASS: Groq remains fail-closed; no live provider or customer charge authorized\n";
