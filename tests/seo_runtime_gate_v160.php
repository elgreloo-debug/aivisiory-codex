<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/SeoRuntimeGate.php';
use AIVisiory\Seo\SeoRuntimeGate;
$all=['dom'=>true,'mbstring'=>true,'curl'=>true];
if(SeoRuntimeGate::missing($all)!==[])throw new RuntimeException('ready not recognized');
SeoRuntimeGate::assertReady($all);
foreach(array_keys($all) as $key){$bad=$all;$bad[$key]=false;if(SeoRuntimeGate::missing($bad)!==[$key])throw new RuntimeException('missing '.$key);try{SeoRuntimeGate::assertReady($bad);throw new LogicException('not blocked');}catch(RuntimeException $e){if($e->getMessage()!=='SEO_RUNTIME_UNAVAILABLE')throw $e;}}
$source=file_get_contents(dirname(__DIR__).'/public/page_check.php');
$gate=strpos($source,'SeoRuntimeGate::assertReady()');$limiter=strpos($source,'PageCheckLimiter::reserve(');$fetch=strpos($source,'SafePageFetcher::fetch(');
if($gate===false||$limiter===false||$fetch===false||!($gate<$limiter&&$limiter<$fetch))throw new RuntimeException('gate order invalid');
if(!str_contains($source,"'SEO_RUNTIME_UNAVAILABLE'"))throw new RuntimeException('public error missing');
echo "PASS: readiness matrix and pre-rate-limit gate ordering\n";
