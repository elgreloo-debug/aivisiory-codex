<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/SiteInternalLinkGraph.php';
require_once dirname(__DIR__).'/src/Services/LocalContentGapEvaluator.php';
require_once dirname(__DIR__).'/src/Services/LocalCannibalizationEvaluator.php';
use AIVisiory\Seo\SiteInternalLinkGraph as Graph;
use AIVisiory\Services\LocalContentGapEvaluator as Gap;
use AIVisiory\Services\LocalCannibalizationEvaluator as Cannibal;
function check399(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
$pages=[['url'=>'https://example.com/','is_root'=>true,'links'=>['https://example.com/a']],['url'=>'https://example.com/a','links'=>['https://example.com/b']],['url'=>'https://example.com/b','links'=>[]],['url'=>'https://example.com/island','links'=>[]]];
$r=Graph::analyze($pages)['result'];
check399($r['component_count']===2,'components');check399($r['depth_from_root']['https://example.com/b']===2,'depth');check399($r['unreachable_from_root']===['https://example.com/island'],'unreachable');
$noRoot=$pages;unset($noRoot[0]['is_root']);check399(Graph::analyze($noRoot)['result']['depth_from_root']===[],'no guessed root');
$g=Gap::evaluate('https://example.com/',['car parts'],[['url'=>'https://other.com/','keywords'=>['brake pads front','brake pads rear','engine oil']]])['result'];
check399($g['lexical_cluster_count']===2,'lexical groups');check399(count($g['lexical_clusters']['brake pads'])===2,'lexical grouping');
$c=Cannibal::evaluate([['url'=>'https://example.com/a','keywords'=>['brake pads'],'intent'=>'informational'],['url'=>'https://example.com/b','keywords'=>['brake pads'],'intent'=>'transactional']])['result'];
check399($c['overlaps'][0]['declared_intent_status']==='DIFFERENT_DECLARED_INTENTS','intent status');
print "PASS v399 graph depth, components, lexical gap, declared intent\n";
