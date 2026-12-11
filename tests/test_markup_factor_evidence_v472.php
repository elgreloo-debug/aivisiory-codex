<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageReportPipeline.php';
use AIVisiory\Seo\HtmlSignals;
use AIVisiory\Seo\MarkupFactorEvidence;

$html=<<<'HTML'
<!doctype html><html><head>
<title>Markup evidence fixture</title>
<link rel="stylesheet" href="/site.css">
<script src="https://cdn.example.test/vendor.js"></script>
<script type="application/ld+json">{"@context":"https://schema.org","@type":"WebPage"}</script>
<script>window.fixture = true;</script>
</head><body>
<nav aria-label="Breadcrumb"><a href="/">Home</a></nav>
<a href="/contact">Contact us</a>
<form method="get" action="http://example.test/submit">
  <label for="">Invalid empty id label</label><input id="" name="unlabelled">
  <span id="email-label">Email</span><input aria-labelledby="email-label" name="email">
  <input type="password" name="password">
</form>
<button aria-labelledby="run-label"></button><span id="run-label">Run</span>
<img src="/image-12.bmp">
</body></html>
HTML;
$signals=HtmlSignals::inspect($html,'https://example.test/page');
$markup=$signals['markup_observations'];
$assert=static function(bool $condition,string $name):void{if(!$condition)throw new RuntimeException('FAIL '.$name);};
$assert(($markup['contact_link_count']??null)===1,'contact_path_or_label_detected');
$assert(($markup['unlabelled_control_count']??null)===2,'empty_for_does_not_label_and_aria_labelledby_does');
$assert(($markup['unnamed_interactive_count']??null)===0,'aria_labelledby_names_button');
$assert(($markup['script_external_count']??null)===1,'jsonld_not_counted_as_executable_script');
$assert(($markup['script_inline_count']??null)===1,'inline_executable_script_counted');
$assert(($markup['third_party_script_count']??null)===1,'third_party_script_reference_counted');
$assert(($markup['legacy_image_format_count']??null)===1,'legacy_image_extension_counted');
$factorEvidence=MarkupFactorEvidence::fromSignals($signals);
$assert(($factorEvidence['D07']['status']??null)==='OBSERVED','contact_factor_observed');
$assert(($factorEvidence['I06']['status']??null)==='NEEDS_REVIEW','form_label_issue_reviewed');
$assert(($factorEvidence['I06']['evidence']['unlabelled_form_controls']??null)===2,'form_label_evidence_matches_markup');
$productHtml='<html><head><script type="application/ld+json">{"@context":"https://schema.org","@type":"Product","name":"Fixture"}</script></head><body><img src="/item.png" alt="Item"></body></html>';
$productReport=\AIVisiory\Seo\PageReportPipeline::analyze($productHtml,'https://example.test/item');
$productImage=$productReport['canonical_factor_report']['factors']['M06'];
$assert($productImage['evidence']===['product_entities'=>1,'product_image_property_declarations'=>0,'page_images'=>1],'page_image_does_not_replace_product_image_property');
$assert($productImage['status']==='NEEDS_REVIEW'&&$productImage['recommendation']['type']==='EVIDENCE_BASED_REVIEW','missing_product_image_gets_specific_recommendation');
$assert($productImage['recommendation']['trigger']===['field'=>'product_image_property_declarations','count'=>0],'product_image_recommendation_preserves_evidence');
foreach(['BreadcrumbList','https://schema.org/BreadcrumbList','http://schema.org/BreadcrumbList','https://example.test/BreadcrumbList'] as $type){
 $html='<html><head><script type="application/ld+json">'.json_encode(['@context'=>'https://schema.org','@type'=>$type],JSON_THROW_ON_ERROR).'</script></head><body><p>Fixture</p></body></html>';
 $report=\AIVisiory\Seo\PageReportPipeline::analyze($html,'https://example.test/item');
 $expected=str_starts_with($type,'https://example.test/')?0:1;
 foreach(['E03','M20'] as $id){
  $factor=$report['canonical_factor_report']['factors'][$id];
  $assert($factor['evidence']['breadcrumb_markup_candidates']===$expected&&$factor['status']===($expected?'OBSERVED':'NOT_MEASURED'),$id.' breadcrumb type '.$type);
 }
}
foreach(['prev','next'] as $direction){
 $html='<html><head><link rel="'.$direction.'" href="/catalog?page=2"></head><body>Fixture</body></html>';
 $pagination=MarkupFactorEvidence::fromSignals(HtmlSignals::inspect($html,'https://example.test/catalog'))['E17'];
 $expected=['rel_prev_count'=>$direction==='prev'?1:0,'rel_next_count'=>$direction==='next'?1:0];
 $assert($pagination['status']==='OBSERVED'&&$pagination['evidence']===$expected,'one_direction_pagination_'.$direction);
}
$missingPagination=MarkupFactorEvidence::fromSignals(['source'=>'HTML_ONLY'])['E17'];
$assert($missingPagination['status']==='NOT_MEASURED'&&$missingPagination['evidence']===['rel_prev_count'=>null,'rel_next_count'=>null],'absent_pagination_signal_has_unknown_counts');
echo "PASS markup factor evidence v472 (24 assertions)\n";
