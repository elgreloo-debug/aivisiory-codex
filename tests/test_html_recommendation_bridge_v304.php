<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Recommendations/HtmlRecommendationBridge.php';
use AIVisiory\Recommendations\HtmlRecommendationBridge;
$signals=['source'=>'HTML_ONLY','on_page'=>['title_count'=>1,'empty_meta_description_count'=>1,'empty_h1_count'=>1,'h1_count'=>1], 'content_structure'=>['heading_level_jumps'=>[['from'=>1,'to'=>3]],'anchors'=>['empty_text'=>0]], 'internal_linking'=>['internal_nofollow_links'=>2,'repeated_raw_internal_hrefs'=>3]];
$out=HtmlRecommendationBridge::fromSignals($signals,1,2,'2026-10-26T09:00:00Z');
$ids=array_column($out,'check_id');
foreach(['empty_description','empty_h1','heading_level_jump','internal_nofollow','repeated_internal_links'] as $id){if(!in_array($id,$ids,true))throw new RuntimeException('Missing '.$id);}
$signals['internal_linking']=['internal_nofollow_links'=>0,'repeated_raw_internal_hrefs'=>0];
$signals['content_structure']['heading_level_jumps']=[];
$out=HtmlRecommendationBridge::fromSignals($signals,1,2,'2026-10-26T09:00:00Z');
$ids=array_column($out,'check_id');
foreach(['heading_level_jump','internal_nofollow','repeated_internal_links'] as $id){if(in_array($id,$ids,true))throw new RuntimeException('False positive '.$id);}
echo "PASS: expanded HTML recommendations v304\n";
