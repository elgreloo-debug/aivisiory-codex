<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/RobotsMetaPolicy.php';
use AIVisiory\Seo\RobotsMetaPolicy;
$cases=[
 ['robots'=>'index','googlebot'=>'noindex'],
 ['robots'=>'nofollow, index','googlebot'=>'follow'],
 ['robots'=>'none, index'],
 ['robots'=>'noindex, follow'],
];
foreach($cases as $meta){$p=RobotsMetaPolicy::inspect($meta);if(!is_bool($p['noindex'])||!is_bool($p['nofollow']))throw new RuntimeException('POLICY_TYPE');}
$analyzer=file_get_contents(__DIR__.'/../src/Seo/PageAnalyzer.php');
$signals=file_get_contents(__DIR__.'/../src/Seo/HtmlSignals.php');
$pipeline=file_get_contents(__DIR__.'/../src/Seo/PageReportPipeline.php');
foreach([$analyzer,$signals] as $source){if(!str_contains($source,'RobotsMetaPolicy::fromDom(')||!str_contains($source,'RobotsMetaPolicy::inspect('))throw new RuntimeException('PARSER_DRIFT');}
if(!str_contains($pipeline,'ROBOTS_POLICY_MISMATCH'))throw new RuntimeException('CONSISTENCY_GATE_MISSING');
if(class_exists('DOMDocument')&&function_exists('mb_strlen')){
 $html='<html><head><meta name="ROBOTS" content="index"><meta name="robots" content="nofollow"><meta name="GOOGLEBOT" content="noindex"></head><body><h1>Example</h1></body></html>';
 require_once __DIR__.'/../src/Seo/PageAnalyzer.php';
 require_once __DIR__.'/../src/Seo/HtmlSignals.php';
 $a=AIVisiory\Seo\PageAnalyzer::analyze($html,'https://example.com');
 $b=AIVisiory\Seo\HtmlSignals::inspect($html,'https://example.com');
 foreach(['robots_meta','noindex_meta_detected','nofollow_meta_detected'] as $key)if($a[$key]!==$b[$key])throw new RuntimeException('PARSER_DIFFERENCE_'.$key);
 if(!$a['noindex_meta_detected']||!$a['nofollow_meta_detected'])throw new RuntimeException('MISSED_DIRECTIVES');
 echo "PASS robots consistency DOM integration\n";
}else echo "PASS robots parser shared and pipeline guard; DOM integration SKIPPED\n";
