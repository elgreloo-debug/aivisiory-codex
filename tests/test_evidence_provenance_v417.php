<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
$g=new OfflineServiceGateway(dirname(__DIR__).'/config/services.json');
$gap=$g->evaluateContentGaps('https://example.org/',['existing'],[['url'=>'https://competitor.org/','keywords'=>['missing','existing']]]);
$items=$gap['result']['gaps'];
if(count($items)!==1||$items[0]['keyword']!=='missing'||$items[0]['evidence']['independent_serp_verification']!==false||$items[0]['evidence']['observed_competitor_urls']!==['https://competitor.org/'])throw new RuntimeException('Gap provenance invalid');
if(!str_contains($items[0]['recommendation'],'Validate'))throw new RuntimeException('Missing cautionary recommendation');
$c=$g->evaluateCannibalization([['url'=>'https://example.org/a','keywords'=>['shared']],['url'=>'https://example.org/b','keywords'=>['shared']]]);
$pair=$c['result']['page_pairs'][0]??null;
if(($pair['evidence']['serp_overlap_verified']??null)!==false||($pair['evidence']['shared_keywords']??null)!==['shared']||!str_contains($pair['recommendation'],'SERP'))throw new RuntimeException('Cannibalization provenance invalid');
echo "PASS v417 evidence provenance\n";
