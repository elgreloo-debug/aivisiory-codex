<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/LocalPageAnalyzer.php';
use AIVisiory\Services\LocalPageAnalyzer;
if(!class_exists('DOMDocument')||!class_exists('DOMXPath')){echo "SKIP: PHP DOM required for CSS visibility regression\n";exit(77);}
$html='<!doctype html><html><head><title>Example</title></head><body><h1>Heading</h1><p>visible words</p><p style="display : none !important">secret one</p><p style="color:red; visibility : hidden;">secret two</p><p style="display:block">shown words</p></body></html>';
$r=LocalPageAnalyzer::run('content',['url'=>'https://example.com','html'=>$html]);
if(($r['metrics']['word_count']??null)!==5)throw new RuntimeException('Inline CSS visibility parsing failed: '.json_encode($r['metrics']));
echo "PASS: spaced CSS declarations excluded, visible content retained\n";
