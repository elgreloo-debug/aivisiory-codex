<?php
declare(strict_types=1);

require_once __DIR__.'/../src/Services/OfflineResultMetadata.php';
require_once __DIR__.'/../src/Finance/DemoQuote.php';
require_once __DIR__.'/../src/Recommendations/RecommendationEngine.php';
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
require_once __DIR__.'/../src/Finance/CanonicalJson.php';

use AIVisiory\Finance\DemoQuote;
use AIVisiory\Finance\CanonicalJson;
use AIVisiory\Finance\TargetMarginPolicy;
use AIVisiory\Recommendations\RecommendationEngine;
use AIVisiory\Services\OfflineResultMetadata;
use AIVisiory\Services\OfflineServiceGateway;

function check479(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$local = OfflineResultMetadata::attach(['source'=>'USER_SUPPLIED_HTML'], 'LOCAL_TEST');
check479($local['result_metadata']['classification'] === 'USER_SUPPLIED_INPUT', 'local source classification');
check479($local['result_metadata']['verified_for_production'] === false && $local['billing_eligible'] === false, 'local output is unverified and nonbillable');
$fixture = OfflineResultMetadata::attach(['source'=>'DATAFORSEO_FIXTURE','fixture_only'=>true], 'FIXTURE_TEST');
check479($fixture['result_metadata']['classification'] === 'SYNTHETIC_FIXTURE', 'fixture classification');
try {
    OfflineResultMetadata::attach(['result_metadata'=>['billing_eligible'=>true]], 'CONFLICT_TEST');
    throw new RuntimeException('metadata conflict accepted');
} catch (DomainException $expected) {
    check479($expected->getMessage() === 'RESULT_METADATA_CONFLICT', 'metadata conflict code');
}

$margin = TargetMarginPolicy::calculate(10_000_000, 3334, 7000);
check479($margin['minimum_price_cents_for_target'] === 3334 && $margin['target_met'] === true, '70% target rounding');
check479($margin['can_confirm'] === false && $margin['can_reserve'] === false && $margin['can_charge'] === false, 'margin policy cannot authorize payment');
check479(CanonicalJson::storedValueMatches('{"a":1,"b":{"x":2,"y":3}}',['b'=>['y'=>3,'x'=>2],'a'=>1]), 'MySQL JSON object member order is irrelevant');
check479(!CanonicalJson::storedValueMatches('{"a":[1,2]}',['a'=>[2,1]]), 'JSON array order remains significant');
$catalogue = DemoQuote::catalogue(__DIR__.'/../config/demo_prices_v61.json');
$quote = DemoQuote::calculate(2, ['page_seo'], $catalogue);
check479($quote['status'] === 'DEMO_NOT_PAYABLE' && $quote['currency'] === 'USD', 'quote demo status');
check479($quote['target_margin_bps'] === 7000 && $quote['margin_audit']['target_met'] === true, 'quote margin audit');
check479(!$quote['can_confirm'] && !$quote['can_reserve'] && !$quote['can_charge'], 'quote payment gates remain closed');

$recommendation = RecommendationEngine::create([
    'id'=>'rec-479','project_id'=>1,'page_id'=>2,'check_id'=>'title_missing','severity'=>'high',
    'title'=>'Add a page title','problem'=>'Title is absent','why'=>'Search snippets need a clear label',
    'action'=>'Write an accurate title','verification'=>'Re-run title check',
    'evidence'=>[['type'=>'FACT','source'=>'USER_SUPPLIED_HTML','observed_at'=>'2026-10-28T00:00:00Z','value'=>'missing']],
    'implementation_steps'=>['Add a unique title element'],'suggested_code_or_content'=>'<title>Page topic</title>',
    'confidence'=>0.9,'factor'=>'A05','service'=>'metadata','analysis_version'=>'v479',
]);
check479($recommendation['implementation_steps'][0] === 'Add a unique title element', 'recommendation steps');
check479($recommendation['auto_apply'] === false && $recommendation['expected_effect']['value'] === null, 'recommendation avoids automation and invented forecast');
$rechecked = RecommendationEngine::recheck($recommendation, true, '2026-10-28T01:00:00Z', [['type'=>'FACT','source'=>'USER_SUPPLIED_HTML','observed_at'=>'2026-10-28T01:00:00Z','value'=>'present']]);
check479($rechecked['status'] === 'VERIFIED_FIXED', 'recommendation recheck status');

$gateway = new OfflineServiceGateway(__DIR__.'/../config/services.json');
$html = '<!doctype html><html><head><title>Virtual test</title><meta name="description" content="A sufficiently long useful summary for the page."></head><body><h1>Example</h1><p>Supplied offline content.</p></body></html>';
$analysis = $gateway->executeVerified('metadata', ['url'=>'https://example.org/page','html'=>$html]);
check479(($analysis['result_metadata']['verified_for_production'] ?? null) === false, 'local analysis trust label');
check479(($analysis['billing_eligible'] ?? null) === false, 'local analysis not billable');

$pageSpeedFixture = json_decode((string)file_get_contents(__DIR__.'/../verification/v478/provider_fixtures/pagespeed_success.json'), true, 512, JSON_THROW_ON_ERROR);
$pageSpeedUrl = $pageSpeedFixture['lighthouseResult']['requestedUrl'] ?? null;
check479(is_string($pageSpeedUrl), 'pagespeed fixture URL');
$pageSpeed = $gateway->executePageSpeedMock(['url'=>$pageSpeedUrl]);
check479(($pageSpeed['network_called'] ?? true) === false && ($pageSpeed['billing_eligible'] ?? true) === false, 'pagespeed fixture has no network or billing');
try {
    $gateway->executePageSpeedMock(['url'=>'https://different.example/']);
    throw new RuntimeException('unbound PageSpeed fixture accepted');
} catch (DomainException $expected) {
    check479($expected->getMessage() === 'PAGESPEED_FIXTURE_SUBJECT_MISMATCH', 'PageSpeed binding failure');
}

echo "PASS v479 virtual acceptance: offline metadata, estimate-only finance, recommendations, local analysis and bound PageSpeed fixture\n";
