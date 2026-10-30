<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/LocalPageAnalyzer.php';
use AIVisiory\Services\LocalPageAnalyzer;
if(!class_exists('DOMDocument') || !class_exists('DOMXPath')) {echo "SKIP: ext-dom unavailable for JSON-LD and CSS visibility functional test\n";exit(0);}
$html='<!doctype html><html><head><title>Test</title><meta name="description" content="ok"><meta name="viewport" content="width=device-width"><script type="application/ld+json">{"@context":"https://schema.org","@type":"Article"}</script><script type="application/ld+json">{invalid}</script><script type="application/ld+json">[]</script></head><body><h1>Hello</h1><p>visible words</p><div style="display: none">hidden secret</div><div style="VISIBILITY : HIDDEN">another secret</div></body></html>';
$r=LocalPageAnalyzer::run('schema',['url'=>'https://example.org/','html'=>$html]);
if(($r['metrics']['json_ld_blocks']??null)!==3 || ($r['metrics']['invalid_json_ld_blocks']??null)!==2)throw new RuntimeException('JSON-LD counts incorrect');
if(!in_array('INVALID_JSON_LD',array_column($r['findings'],'code'),true))throw new RuntimeException('Missing JSON-LD finding');
$c=LocalPageAnalyzer::run('content',['url'=>'https://example.org/','html'=>$html]);
if(($c['metrics']['word_count']??null)!==3)throw new RuntimeException('CSS-hidden text counted');
if(in_array('INVALID_JSON_LD',array_column($c['findings'],'code'),true))throw new RuntimeException('Schema finding leaked into content service');
echo "PASS: JSON-LD syntax and hidden CSS functional assertions\n";
