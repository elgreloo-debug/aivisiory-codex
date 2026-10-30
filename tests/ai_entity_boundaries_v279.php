<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Analyses.php';
use AIVisiory\ServiceWorkbench\Analyses;
function checkMention(string $entity,string $answer,bool $expected):void {
 $r=Analyses::run('ai_mentions',['entity'=>$entity,'responses'=>[['provider'=>'fixture','model'=>'fixture','observed_at'=>'2026-10-26T08:00:00Z','prompt'=>'Test','answer'=>$answer]]]);
 if(($r['metrics']['entity_matches']===1)!==$expected)throw new RuntimeException('Mismatch: '.$entity.' / '.$answer);
}
checkMention('AIVisiory','AIVisiory helps',true);
checkMention('AIVisiory','Visit AIVisiory.com',true);
checkMention('AIVisiory','SuperAIVisioryPlus',false);
checkMention('AIVisiory','AIVisiory2',false);
checkMention('Київ','У Києві та Київ',true);
checkMention('SEO tool','An SEO tool works',true);
checkMention('SEO tool','SEO toolkit',false);
echo "PASS 7 Unicode entity boundary cases\n";
