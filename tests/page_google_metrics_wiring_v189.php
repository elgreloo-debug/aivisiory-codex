<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Google/GoogleMetrics.php';
require_once __DIR__.'/../src/Google/PageMetricsScope.php';
use AIVisiory\Google\GoogleMetrics;
use AIVisiory\Google\PageMetricsScope;
function check189(bool $value,string $why):void{if(!$value)throw new RuntimeException($why);}
check189(method_exists(GoogleMetrics::class,'fetchPage'),'Missing page fetch method');
$method=new ReflectionMethod(GoogleMetrics::class,'fetchPage');
check189(count($method->getParameters())>=8,'Unexpected fetchPage contract');
$src=file_get_contents(__DIR__.'/../src/Google/GoogleMetrics.php');
$endpoint=file_get_contents(__DIR__.'/../public/google_metrics.php');
check189(str_contains($src,'PageMetricsScope::gsc($page,$from,$to)'),'GSC page scope not used');
check189(str_contains($src,'PageMetricsScope::ga4($page,$from,$to'),'GA4 page scope not used');
check189(str_contains($src,'Security::urlAccess($db,$tenant,$project,$urlId)'),'URL authorization missing');
check189(str_contains($src,'GOOGLE_BINDING_CHANGED'),'Provider revalidation missing');
check189(str_contains($endpoint,'GoogleMetrics::fetchPage('),'Endpoint not wired');
check189(str_contains($endpoint,'FILTER_VALIDATE_INT'),'URL ID validation missing');
$payload=PageMetricsScope::gsc('https://example.org/a','2026-09-01','2026-09-28');
check189($payload['dimensionFilterGroups'][0]['filters'][0]['expression']==='https://example.org/a','Exact page filter missing');
$db=(new ReflectionClass(PDO::class))->newInstanceWithoutConstructor(); // Validation must fire before any database access.
try{GoogleMetrics::fetchPage($db,1,1,1,0,'GSC');throw new RuntimeException('Accepted invalid url ID');}catch(InvalidArgumentException $e){check189($e->getMessage()==='INVALID_REQUEST','Unexpected validation error');}
echo "PASS page-scoped Google metrics wiring and validation\n";
