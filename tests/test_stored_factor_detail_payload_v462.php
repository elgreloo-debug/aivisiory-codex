<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageReportPipeline.php';
require_once __DIR__.'/../src/Seo/StoredFactorCoverage.php';
use AIVisiory\Seo\PageReportPipeline;
use AIVisiory\Seo\StoredFactorCoverage;

$html='<!doctype html><html lang="en"><head><title>Fixture page for coverage details</title><meta name="description" content="A sufficiently descriptive local test fixture page."><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="canonical" href="https://fixture.example.test/page"></head><body><h1>Fixture page</h1><p>Only synthetic content.</p></body></html>';
$report=PageReportPipeline::analyze($html,'https://fixture.example.test/page');
$coverage=StoredFactorCoverage::read($report);
if(!is_array($coverage)||count($coverage['factors']??[])!==349)throw new RuntimeException('DETAILS_NOT_AVAILABLE');
$byId=[];foreach($coverage['factors'] as $row)$byId[$row['factor_id']]=$row;
if(count($byId)!==349||!isset($byId['A01'],$byId['P01']))throw new RuntimeException('CANONICAL_FACTOR_DETAIL_LOSS');
foreach($byId as $row){foreach(['factor_id','category','name','status','source','evidence','limitation','recommendation'] as $key)if(!array_key_exists($key,$row))throw new RuntimeException('DETAIL_FIELD_MISSING_'.$key);}
if($coverage['measured']!==$report['factor_coverage_summary']['measured_total']||$coverage['not_measured']!==$report['factor_coverage_summary']['unmeasured_total'])throw new RuntimeException('COVERAGE_COUNT_DRIFT');
echo "PASS stored factor detail payload v462 (349 rows)\n";
