<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/ModelRegistryChange.php';
use AIVisiory\AI\ModelRegistryChange;
$current=json_decode(file_get_contents(__DIR__.'/../config/ai_model_registry.example.json'),true,32,JSON_THROW_ON_ERROR);
$next=$current;$next['models']['example_groq_disabled']['estimated_input_tokens']=1200;
$p=ModelRegistryChange::propose($current,$next,10,'Adjust offline estimate');
assert($p['status']==='PENDING_REVIEW'&&!$p['can_apply']);
$r=ModelRegistryChange::review($p,11,'APPROVE',$p['base_sha256']);assert($r['status']==='APPROVED_OFFLINE_ONLY'&&!$r['can_apply']);
$fail=static function(callable $fn):void{$thrown=false;try{$fn();}catch(\InvalidArgumentException|\RuntimeException $e){$thrown=true;}assert($thrown);};
$fail(fn()=>ModelRegistryChange::review($p,10,'APPROVE',$p['base_sha256']));
$fail(fn()=>ModelRegistryChange::review($p,11,'APPROVE',str_repeat('0',64)));
$altered=$p;$altered['document']['models']['example_groq_disabled']['estimated_input_tokens']=1400;
$fail(fn()=>ModelRegistryChange::review($altered,11,'APPROVE',$p['base_sha256']));
$enabled=$next;$enabled['models']['example_groq_disabled']['admin_approved']=true;$enabled['models']['example_groq_disabled']['privacy_approved']=true;$enabled['models']['example_groq_disabled']['price_status']='VERIFIED';$enabled['models']['example_groq_disabled']['enabled']=true;
$fail(fn()=>ModelRegistryChange::propose($current,$enabled,10,'Enable'));
$fail(fn()=>ModelRegistryChange::propose($current,$current,10,'No changes'));
echo "AI registry change v114 PASS\n";
