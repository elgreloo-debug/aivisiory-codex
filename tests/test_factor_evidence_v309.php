<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
use AIVisiory\Seo\FactorEvidence;
$signals=['source'=>'HTML_ONLY','noindex_meta_detected'=>true,'robots_directives'=>['noindex'],'canonical_links'=>['https://example.com/a'],'hreflang'=>[['lang'=>'uk','href'=>'https://example.com/ua']],'structured_data'=>['blocks'=>2,'invalid_json'=>1],'content_formatting'=>['paragraphs'=>2,'lists'=>1,'list_items'=>3,'tables'=>0,'emphasis_nodes'=>2,'blockquote_nodes'=>0], 'pagination_links'=>[]];
$r=FactorEvidence::fromSignals($signals)['factors'];
if(count($r)<14)throw new RuntimeException('COUNT');
foreach(['A03'=>'NEEDS_REVIEW','A07'=>'OBSERVED','A22'=>'OBSERVED','A24'=>'NEEDS_REVIEW','B18'=>'OBSERVED','A23'=>'OBSERVED'] as $id=>$status){if($r[$id]['status']!==$status)throw new RuntimeException($id);}
$partial=FactorEvidence::fromSignals(['source'=>'HTML_ONLY'])['factors'];
foreach(['A03','A07','A22','A24','B18','A23'] as $id)if($partial[$id]['status']!=='NOT_MEASURED')throw new RuntimeException('UNSUPPORTED '.$id);
echo "PASS factor evidence v309\n";
