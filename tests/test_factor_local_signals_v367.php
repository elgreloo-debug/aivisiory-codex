<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
require_once __DIR__.'/../src/Seo/CanonicalFactorCatalog.php';
use AIVisiory\Seo\FactorEvidence;
use AIVisiory\Seo\CanonicalFactorCatalog;
$signals=['source'=>'HTML_ONLY','normalized_internal_link_evidence'=>['counts'=>['internal'=>4,'internal_nofollow'=>1,'empty_internal_anchor'=>1,'generic_internal_anchor'=>2],'unique_internal_targets'=>2,'repeated_internal_links'=>2],'headings'=>['total'=>4],'content_evidence'=>['question_form_headings'=>3,'duplicate_heading_texts'=>2,'empty_headings'=>1],'answer_structure_evidence'=>['question_headings'=>3,'nearby_answer_candidates'=>3,'missing_nearby_answer_candidates'=>0]];
$e=FactorEvidence::fromSignals($signals);
if(($e['factors']['B16']['status']??null)!=='NEEDS_REVIEW'||($e['factors']['B16']['evidence']['unique_internal_targets']??null)!==2)throw new RuntimeException('LINK_EVIDENCE_MISSING');
if(($e['factors']['B19']['status']??null)!=='OBSERVED'||($e['factors']['B19']['evidence']['question_form_headings']??null)!==3)throw new RuntimeException('FAQ_EVIDENCE_MISSING');
if(($e['factors']['G14']['status']??null)!=='NEEDS_REVIEW')throw new RuntimeException('GEO_STRUCTURE_MISSING');
$r=CanonicalFactorCatalog::report(CanonicalFactorCatalog::load(__DIR__.'/../config/factors.json'),$e);
if(($r['factors']['G14']['recommendation']['trigger']['field']??null)!=='duplicate_heading_texts')throw new RuntimeException('GEO_RECOMMENDATION_MISSING');
$empty=FactorEvidence::fromSignals(['source'=>'HTML_ONLY']);
foreach(['B19','G14'] as $id)if($empty['factors'][$id]['status']!=='NOT_MEASURED')throw new RuntimeException('FALSE_MEASUREMENT_'.$id);
echo "PASS v367 local factor signals\n";
