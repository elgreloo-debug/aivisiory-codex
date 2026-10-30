<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/PageAnalyzer.php';
require_once dirname(__DIR__).'/src/Seo/HtmlSignals.php';
use AIVisiory\Seo\PageAnalyzer;
use AIVisiory\Seo\HtmlSignals;
$checks=0;
foreach ([[PageAnalyzer::class,'analyze'],[HtmlSignals::class,'inspect']] as [$class,$method]) {
 try {$class::$method(str_repeat('x',2097153),'https://example.org/');throw new RuntimeException('Accepted oversized HTML');}
 catch (InvalidArgumentException $e) {if($e->getMessage()!=='HTML_TOO_LARGE')throw $e;$checks++;}
}
if(!class_exists('DOMDocument')){
 try {PageAnalyzer::analyze('<html></html>','https://example.org/');throw new RuntimeException('Missing DOM not detected');}
 catch (RuntimeException $e) {if($e->getMessage()!=='DOM_EXTENSION_REQUIRED')throw $e;$checks++;}
 try {HtmlSignals::inspect('<html></html>','https://example.org/');throw new RuntimeException('Missing DOM not detected');}
 catch (RuntimeException $e) {if($e->getMessage()!=='DOM_EXTENSION_REQUIRED')throw $e;$checks++;}
} elseif(!function_exists('mb_strlen')) {
 try {PageAnalyzer::analyze('<html></html>','https://example.org/');throw new RuntimeException('Missing mbstring not detected');}
 catch (RuntimeException $e) {if($e->getMessage()!=='MBSTRING_EXTENSION_REQUIRED')throw $e;$checks++;}
}
echo "PASS: $checks input/runtime precondition checks\n";
