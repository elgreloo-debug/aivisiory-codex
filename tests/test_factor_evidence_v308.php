<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
use AIVisiory\Seo\FactorEvidence;
$signals=['source'=>'HTML_ONLY','on_page'=>['title_count'=>1,'empty_title_count'=>0,'meta_description_count'=>0,'empty_meta_description_count'=>0,'h1_count'=>2,'empty_h1_count'=>0],'content_structure'=>['heading_level_jumps'=>[['from'=>1,'to'=>3]]],'images'=>['total'=>2,'missing_alt_attribute'=>1],'normalized_internal_link_evidence'=>['counts'=>['internal'=>2,'internal_nofollow'=>0,'empty_internal_anchor'=>0,'generic_internal_anchor'=>1],'unique_internal_targets'=>2,'repeated_internal_links'=>0],'content'=>['visible_word_count_estimate'=>100]];
$r=FactorEvidence::fromSignals($signals);
assert(count($r['factors'])>=8);
if($r['factors']['B01']['status']!=='OBSERVED'||$r['factors']['B02']['status']!=='NEEDS_REVIEW'||$r['factors']['B03']['status']!=='OBSERVED'||$r['factors']['B04']['status']!=='NEEDS_REVIEW'||$r['factors']['B14']['status']!=='NEEDS_REVIEW'||$r['factors']['B16']['status']!=='NEEDS_REVIEW')throw new RuntimeException('BAD_EVIDENCE');
if($r['coverage']['certified']!==0)throw new RuntimeException('FALSE_CERTIFICATION');
$partial=FactorEvidence::fromSignals(['source'=>'HTML_ONLY']);
if($partial['factors']['B01']['status']!=='NOT_MEASURED')throw new RuntimeException('MISSING_EVIDENCE_NOT_HANDLED');
try{FactorEvidence::fromSignals(['source'=>'MOCK']);throw new RuntimeException('MOCK_ACCEPTED');}catch(InvalidArgumentException $e){}
echo "PASS factor evidence v308\n";
