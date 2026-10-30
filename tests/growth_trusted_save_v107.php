<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Growth/TrustedActionSelection.php';
use AIVisiory\Growth\TrustedActionSelection;
$key=str_repeat('a',20);
$trusted=['id'=>$key,'url'=>'https://example.org/page','verification'=>['baseline'=>['source'=>'GSC','impressions'=>100]]];
if(TrustedActionSelection::select([$trusted],$key)!==$trusted)throw new RuntimeException('TRUSTED_ACTION_MISMATCH');
foreach(['fake',str_repeat('b',20)] as $bad){try{TrustedActionSelection::select([$trusted],$bad);throw new RuntimeException('UNTRUSTED_ACTION_ACCEPTED');}catch(InvalidArgumentException $expected){}}
$endpoint=file_get_contents(__DIR__.'/../public/growth_actions.php');
foreach(['GscOpportunityService::fetch','TrustedActionSelection::select',"'action_key'",'ActionTracker::save'] as $required)if(!str_contains($endpoint,$required))throw new RuntimeException('MISSING_TRUSTED_SAVE: '.$required);
if(str_contains($endpoint,'$_POST[\'action\']'))throw new RuntimeException('CLIENT_EVIDENCE_ACCEPTED');
$js=file_get_contents(__DIR__.'/../public/assets/js/growth-actions.js');
if(str_contains($js,'JSON.stringify(action)')||!str_contains($js,'action_key:actionKey'))throw new RuntimeException('CLIENT_SENDING_EVIDENCE');
$opportunities=file_get_contents(__DIR__.'/../public/assets/js/growth-opportunities.js');
if(!str_contains($opportunities,'AIVisioryGrowthSave(plan.id,'))throw new RuntimeException('CLIENT_MISSING_ACTION_KEY');
echo "growth trusted save v107: OK\n";
