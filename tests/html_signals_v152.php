<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/HtmlSignals.php';
use AIVisiory\Seo\HtmlSignals;
if(!class_exists('DOMDocument')){echo "SKIP: DOM extension missing\n";exit(77);}
$html=<<<'HTML'
<html><head><meta name="robots" content="nofollow, noindex"><script type="application/ld+json">{"@context":"https://schema.org","@graph":[{"@type":"Organization"},{"@type":["WebSite","Thing"]}]}</script><script type="application/ld+json">{broken</script></head><body><a href="/relative">A</a><a href="https://example.com/path">B</a><a href="//other.test/x">C</a><a href="#id">D</a><a href="mailto:a@example.com">E</a></body></html>
HTML;
$a=HtmlSignals::inspect($html,'https://example.com/start');
if($a['links']!==['internal'=>2,'external'=>1,'fragment'=>1,'non_http'=>1,'invalid'=>0])throw new RuntimeException('links mismatch');
if($a['structured_data']['valid_json']!==1||$a['structured_data']['invalid_json']!==1||$a['structured_data']['types']!==['Organization','Thing','WebSite'])throw new RuntimeException('schema mismatch');
if(!$a['noindex_meta_detected']||$a['indexability_status']!=='NOT_VERIFIED'||$a['broken_links_status']!=='NOT_CHECKED')throw new RuntimeException('overclaim');
try{HtmlSignals::inspect('<html/>','file:///etc/passwd');throw new RuntimeException('bad url accepted');}catch(InvalidArgumentException $e){}
echo "PASS: HTML signals fixtures\n";
