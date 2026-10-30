<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Recommendations/HtmlRecommendationBridge.php';
use AIVisiory\Recommendations\HtmlRecommendationBridge;
$signals=['source'=>'HTML_ONLY','on_page'=>['title_count'=>0,'meta_description_count'=>0,'h1_count'=>0],'images'=>['missing_alt_attribute'=>2],'content_structure'=>['anchors'=>['empty_text'=>1,'generic_text'=>3]]];
$items=HtmlRecommendationBridge::fromSignals($signals,1,2,'2026-10-26T09:00:00+00:00');
if(count($items)!==6)throw new RuntimeException('Expected 6 actionable findings');
if($items[0]['severity']!=='high')throw new RuntimeException('Priority sorting failed');
foreach($items as $r){if($r['evidence'][0]['type']!=='FACT'||$r['expected_effect']['value']!==null)throw new RuntimeException('Evidence contract violated');}
if(HtmlRecommendationBridge::fromSignals(['source'=>'HTML_ONLY'],1,2,'2026-10-26T09:00:00+00:00')!==[])throw new RuntimeException('Missing signals must not create findings');
try{HtmlRecommendationBridge::fromSignals(['source'=>'MOCK'],1,2,'2026-10-26T09:00:00+00:00');throw new RuntimeException('Expected provenance rejection');}catch(InvalidArgumentException $e){}
echo "PASS html recommendation bridge v295\n";
