<?php
declare(strict_types=1);
require_once __DIR__.'/support/P2ServiceFixture_20261109.php';
$manifest=json_decode(file_get_contents(__DIR__.'/../config/service_input_modes_20261106.json'),true,64,JSON_THROW_ON_ERROR);$n=0;
function selectionCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
$defaults=['metadata/html','content/html','geo_readiness/html'];selectionCheck(P2ServiceFixture::selectedModes($manifest)===$defaults,'default bounded stage');selectionCheck(P2ServiceFixture::selectedModes($manifest,'')===$defaults,'empty environment bounded stage');selectionCheck(P2ServiceFixture::selectedModes($manifest,' metadata/html , content/html ')===['metadata/html','content/html'],'explicit trimmed selection');
foreach(['unknown/html'=>'UNKNOWN_P2_MODE',' , '=>'INVALID_P2_SELECTION','metadata/html,'=>'INVALID_P2_SELECTION','metadata/html,metadata/html'=>'INVALID_P2_SELECTION','page_seo/html,technical_seo/html,metadata/html,content/html,geo_readiness/html,schema/html'=>'P2_STAGE_TOO_LARGE'] as $raw=>$code){try{P2ServiceFixture::selectedModes($manifest,$raw);throw new LogicException('bad selection accepted');}catch(InvalidArgumentException $e){selectionCheck($e->getMessage()===$code,'fail closed '.$code);}}
$bad=$manifest;$bad['services'][0]['modes'][]=$bad['services'][0]['modes'][0];try{P2ServiceFixture::selectedModes($bad);throw new LogicException('duplicate registration accepted');}catch(InvalidArgumentException $e){selectionCheck($e->getMessage()==='DUPLICATE_P2_MODE','duplicate manifest rejected');}
try{new P2ServiceFixture(['service_id'=>'page_seo'],['service_id'=>'seo_copilot','id'=>'priorities'],[],[]);throw new RuntimeException('synthetic baseline accepted');}catch(LogicException $e){selectionCheck($e->getMessage()==='P2_COPILOT_REAL_BASELINE_REQUIRED','unverified consumer context cannot fabricate saved producer output');}
echo "PASS $n P2 stage-selection checks; no database fixture created\n";
