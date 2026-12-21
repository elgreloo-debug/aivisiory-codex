<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/ServiceWorkbench/View.php';
require_once __DIR__."/../../src/ServiceWorkbench/Catalog.php";
require_once __DIR__.'/../../src/ServiceWorkbench/SavedMetricComparison.php';
$services=['gsc','gsc_queries','ga4',...\AIVisiory\ServiceWorkbench\SavedMetricComparison::SERVICES];
require_once __DIR__.'/../../src/ServiceWorkbench/DatasetComparisonView.php';
$standalone=array_values(array_diff(array_keys(\AIVisiory\ServiceWorkbench\Catalog::all()),$services));
$services=array_merge($services,$standalone);
$forms=[];
foreach(['en','ru','uk','ua'] as $lang)$forms[$lang]=\AIVisiory\ServiceWorkbench\DatasetComparisonView::render($lang);
$items=[];foreach($services as $i=>$service)$items[]=['id'=>$i+1,'service_id'=>$service,'created_at'=>'2026-11-22 00:00:00','state'=>'SUCCEEDED'];
$out=[];foreach(['en','ru','uk','ua'] as $lang)$out[$lang]=\AIVisiory\ServiceWorkbench\View::rows($items,7,$lang);
echo json_encode(['rows'=>$out,'forms'=>$forms,'standalone'=>$standalone,'metricServices'=>\AIVisiory\ServiceWorkbench\SavedMetricComparison::SERVICES],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
