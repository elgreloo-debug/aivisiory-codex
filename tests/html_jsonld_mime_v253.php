<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/LocalPageAnalyzer.php';
use AIVisiory\Services\LocalPageAnalyzer;
if(!class_exists('DOMDocument')||!class_exists('DOMXPath')){echo "SKIP: PHP DOM required for JSON-LD MIME functional test\n";exit(0);}
$html='<!doctype html><html><head><title>T</title><script type="application/ld+json; charset=utf-8">{"@type":"Article"}</script><script type="APPLICATION/LD+JSON ">broken</script><script type="application/ld+jsonx">broken</script><script type="text/javascript">var x=1;</script></head><body><h1>H</h1></body></html>';
$r=LocalPageAnalyzer::run('schema',['url'=>'https://example.org','html'=>$html]);
if(($r['metrics']['json_ld_blocks']??null)!==2 || ($r['metrics']['invalid_json_ld_blocks']??null)!==1)throw new RuntimeException('JSON-LD MIME matching regression');
echo "PASS: JSON-LD MIME matching with parameters and case\n";
