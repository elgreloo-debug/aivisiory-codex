<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/CrossPageFactorIntegration.php';
require_once dirname(__DIR__).'/src/Seo/TrustedVisibleText.php';
require_once dirname(__DIR__).'/src/Seo/CanonicalFactorCatalog.php';
require_once dirname(__DIR__).'/src/Seo/FactorCoverageSummary.php';
use AIVisiory\Seo\CrossPageFactorIntegration as I;
use AIVisiory\Seo\CanonicalFactorCatalog as C;
use AIVisiory\Seo\FactorCoverageSummary as S;
$factor=C::report(C::load(dirname(__DIR__).'/config/factors.json'),['factors'=>[]]);
$report=['source'=>'LIVE_HTML','url'=>'https://example.org/a','checks'=>[], 'canonical_factor_report'=>$factor,'factor_coverage_summary'=>S::build($factor)];
$can=['service'=>'cannibalization','source'=>'USER_SUPPLIED_KEYWORD_TARGETS','result'=>['overlap_count'=>2]];
$gap=['service'=>'content_gaps','source'=>'USER_SUPPLIED_DATA','result'=>['target_url'=>'https://example.org/a','gap_count'=>3]];
$updated=I::attach($report,$can,$gap);
assert($updated['canonical_factor_report']['factors']['B26']['status']==='NEEDS_REVIEW');
assert($updated['canonical_factor_report']['factors']['B27']['status']==='NEEDS_REVIEW');
assert($updated['factor_coverage_summary']['measured_total']===2);
assert(count($updated['actionable_summary']['findings'])===2);
assert($report['canonical_factor_report']['factors']['B26']['status']==='NOT_MEASURED');
$bad=$gap;$bad['result']['target_url']='https://example.org/b';
try{I::attach($report,null,$bad);throw new RuntimeException('WRONG_TARGET_ACCEPTED');}catch(InvalidArgumentException $e){assert($e->getMessage()==='INVALID_CONTENT_GAP_EVIDENCE');}
assert(!class_exists('DOMDocument')||is_string(\AIVisiory\Seo\TrustedVisibleText::extract('<html><body><main><p>Text</p><script>secret</script></main></body></html>')));
echo "PASS canonical B26/B27 report integration\n";
