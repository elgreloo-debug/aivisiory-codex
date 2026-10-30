<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageAnalyzer.php';require_once __DIR__.'/../src/SafeUrlPolicy.php';
use AIVisiory\Seo\PageAnalyzer;use AIVisiory\Security\SafeUrlPolicy;
if(!class_exists('DOMDocument')||!function_exists('mb_strlen')){echo "SKIP: DOM/mbstring missing\n";exit(0);}
$html='<!doctype html><html lang="ru"><head><title>Пример информативного заголовка страницы</title><meta name="description" content="Это достаточно длинное описание для поисковых систем, объясняющее содержание страницы и ее преимущества."><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="canonical" href="https://example.com/a"></head><body><h1>Главная тема</h1><img src="a.png" alt="Товар"></body></html>';
$a=PageAnalyzer::analyze($html,'https://example.com/a');if($a['issues']!==0||$a['checks_total']!==8||$a['score']!==null)throw new RuntimeException('valid HTML failed');
$b=PageAnalyzer::analyze('<html><body><img src="x"><h1>One</h1><h1>Two</h1></body></html>','https://example.com/b');if($b['issues']<5)throw new RuntimeException('missing checks failed');
foreach(['http://127.0.0.1/','http://localhost/','https://example.com:8080/'] as $bad){try{SafeUrlPolicy::parse($bad);throw new RuntimeException('unsafe URL accepted');}catch(InvalidArgumentException $e){}}
if(SafeUrlPolicy::publicIp('169.254.169.254'))throw new RuntimeException('metadata IP allowed');
echo "OK: page analyzer + URL guard\n";
