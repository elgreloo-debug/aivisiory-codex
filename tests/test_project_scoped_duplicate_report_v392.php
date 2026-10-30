<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/ProjectScopedDuplicateReport.php';
require_once dirname(__DIR__).'/src/Seo/CanonicalFactorCatalog.php';
require_once dirname(__DIR__).'/src/Seo/FactorCoverageSummary.php';
use AIVisiory\Seo\ProjectScopedDuplicateReport as P;
use AIVisiory\Seo\CanonicalFactorCatalog as C;
use AIVisiory\Seo\FactorCoverageSummary as S;
$scope=['tenant_id'=>3,'project_id'=>7,'user_id'=>11];
$text=str_repeat('The useful product information includes technical compatibility and details. ',15);
$target=$scope+['url'=>'https://example.org/a','text'=>$text];
$comparison=$scope+['url'=>'https://example.org/b','text'=>$text];
$registry=C::load(dirname(__DIR__).'/config/factors.json');
$factor=C::report($registry,['factors'=>[]]);
$report=['source'=>'LIVE_HTML','url'=>$target['url'],'checks'=>[], 'canonical_factor_report'=>$factor,
 'factor_coverage_summary'=>S::build($factor)];
$updated=P::attach($report,$scope,$target,[$comparison]);
assert(($updated['canonical_factor_report']['factors']['B20']['status']??null)==='NEEDS_REVIEW');
assert(($updated['canonical_factor_report']['counts']['NEEDS_REVIEW']??0)===1);
assert(($updated['actionable_summary']['findings'][0]['id']??null)==='factor_B20');
assert(count($updated['actionable_summary']['action_plan'])===1);
assert(($report['canonical_factor_report']['factors']['B20']['status']??null)==='NOT_MEASURED');
$short=P::attach($report,$scope,$scope+['url'=>$target['url'],'text'=>'short'],[$comparison]);
assert(($short['canonical_factor_report']['factors']['B20']['status']??null)==='NOT_MEASURED');
assert(count($short['actionable_summary']['findings'])===0);
$bad=$comparison;$bad['project_id']=8;
try {P::attach($report,$scope,$target,[$bad]);throw new RuntimeException('CROSS_PROJECT_ALLOWED');}
catch(DomainException $e){assert($e->getMessage()==='CROSS_PROJECT_SNAPSHOT_REJECTED');}
try {P::attach($report,$scope,$target,[$target]);throw new RuntimeException('DUPLICATE_TARGET_ALLOWED');}
catch(InvalidArgumentException $e){assert($e->getMessage()==='DUPLICATE_PAGE_URL');}
echo "PASS project-scoped B20 report integration\n";
