<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/PageReportPipeline.php';
use AIVisiory\Seo\PageReportPipeline;
$ready=PageReportPipeline::runtimeRequirements();
if(!isset($ready['ready'],$ready['requirements'])||!is_bool($ready['ready'])||$ready['external_api_required']!==false||$ready['database_required']!==false)throw new RuntimeException('BAD_RUNTIME_CONTRACT');
foreach(['dom','mbstring','libxml'] as $key)if(!is_bool($ready['requirements'][$key]??null))throw new RuntimeException('MISSING_REQUIREMENT');
if(!$ready['ready']){
 try{PageReportPipeline::analyze('<html></html>','https://example.test/');throw new RuntimeException('FAILED_TO_BLOCK_UNSUPPORTED_RUNTIME');}
 catch(RuntimeException $e){if(!str_starts_with($e->getMessage(),'PAGE_REPORT_RUNTIME_MISSING_'))throw $e;}
 echo "PASS runtime preflight; actual HTML pipeline BLOCKED by missing extensions\n";
}else echo "PASS runtime preflight; full HTML integration must be tested separately\n";
