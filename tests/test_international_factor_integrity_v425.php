<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
use AIVisiory\Seo\FactorEvidence;
function expectFactor(array $signals,string $id,string $status):void {
 $actual=FactorEvidence::fromSignals(['source'=>'HTML_ONLY']+$signals)['factors'][$id]['status'];
 if($actual!==$status)throw new RuntimeException("$id expected $status, got $actual");
}
foreach (['javascript:alert(1)','https://user:pass@example.com/a','https://example.com/a b','https://',''] as $bad) {
 expectFactor(['canonical_links'=>[$bad]],'A07','NOT_MEASURED');
}
expectFactor(['canonical_links'=>['https://example.com/ok']],'A07','OBSERVED');
expectFactor(['canonical_links'=>[]],'A07','NEEDS_REVIEW');
expectFactor(['canonical_links'=>['https://example.com/a','https://example.com/b']],'A07','NEEDS_REVIEW');
expectFactor(['canonical_links'=>['https://example.com/a'],'international_seo_evidence'=>['issues'=>['INVALID_CANONICAL']]],'A07','NEEDS_REVIEW');
foreach ([['lang'=>'en','href'=>'javascript:alert(1)'],['lang'=>'???','href'=>'https://example.com/'],['lang'=>'en','href'=>'https://example.com/a b'],['href'=>'https://example.com/'],['lang'=>'en'], 'invalid'] as $bad) {
 expectFactor(['hreflang'=>[$bad]],'A22','NOT_MEASURED');
}
expectFactor(['hreflang'=>[['lang'=>'en','href'=>'https://example.com/']]],'A22','OBSERVED');
expectFactor(['hreflang'=>[['lang'=>'en','href'=>'https://example.com/']],'international_seo_evidence'=>['issues'=>['DUPLICATE_HREFLANG_LANGUAGE']]],'A22','NEEDS_REVIEW');
echo "PASS international factor integrity v425\n";
