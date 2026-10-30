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
echo "PASS markup factor evidence v472 (10 assertions)\n";
