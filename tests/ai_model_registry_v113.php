<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/ModelRegistry.php';
use AIVisiory\AI\ModelRegistry;
$path=__DIR__.'/../config/ai_model_registry.example.json';
$catalog=ModelRegistry::load($path);
assert(count($catalog)===1);
assert($catalog['example_groq_disabled']['enabled']===false);
$doc=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
$fail=static function(array $d):void {try{ModelRegistry::validate($d);throw new \RuntimeException('Unexpected acceptance');}catch(\InvalidArgumentException $e){}};
$d=$doc;$d['models']['example_groq_disabled']['enabled']=true;$fail($d);
$d=$doc;$d['models']['example_groq_disabled']['evil_field']='yes';$fail($d);
$d=$doc;$d['models']['example_groq_disabled']['estimated_input_tokens']='1000';$fail($d);
$d=$doc;$d['models']['example_groq_disabled']['provider']='untrusted';$fail($d);
$d=$doc;$d['models']['example_groq_disabled']['admin_approved']=1;$fail($d);
$d=$doc;$d['models']['example_groq_disabled']['price_status']='VERIFIED';$d['models']['example_groq_disabled']['enabled']=true;$fail($d);
$prepared=['execution_mode'=>'OFFLINE_PREPARATION','service_id'=>'content','requires_human_privacy_review'=>true,'facts'=>[['value'=>'example']]];
$route=ModelRegistry::chooseFromFile($path,$prepared,1000000);
assert($route['status']==='NO_ELIGIBLE_ROUTE' && $route['can_execute']===false && $route['wallet_mutated']===false);
$tmp=tempnam(sys_get_temp_dir(),'reg');file_put_contents($tmp,'{"models":{}}');try{ModelRegistry::load($tmp);throw new \RuntimeException('Unexpected acceptance');}catch(\InvalidArgumentException $e){}finally{unlink($tmp);}
echo "AI registry v113 PASS\n";
