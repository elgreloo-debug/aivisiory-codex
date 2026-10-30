<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageReportPipeline.php';
if(!class_exists('DOMDocument')||!function_exists('mb_strlen')){fwrite(STDOUT,"SKIP: DOM and mbstring required\n");exit(77);}
use AIVisiory\Seo\PageReportPipeline;
$html='<!doctype html><html lang="ru"><head><title>Пример страницы с качественным заголовком</title><meta name="description" content="Описание страницы для проверки SEO метаданных и разных возможностей анализатора на тестовом HTML документе."><meta name="robots" content="noindex, follow"><link rel="canonical" href="https://example.org/a"><link rel="canonical" href="https://example.org/b"><meta property="og:title" content="OG title"><script type="application/ld+json">{"@type":"Article"}</script></head><body><h1>Первый</h1><h1>Второй</h1><h2>Раздел</h2><a href="/a">A</a><a href="https://outside.org">B</a><img src="/a.png"><main>Тестовая статья для анализа</main></body></html>';
$r=PageReportPipeline::analyze($html,'https://example.org/a');$s=$r['html_signals'];
foreach(['h1'=>($s['headings']['h1']===2),'canonical'=>(count($s['canonical_links'])===2),'external'=>($s['links']['external']===1),'alt'=>($s['images']['missing_alt_attribute']===1),'noindex'=>($s['noindex_meta_detected']===true),'jsonld'=>($s['structured_data']['valid_json']===1),'critical'=>(($r['actionable_summary']['priorities']['critical']??0)>0)] as $key=>$ok){if(!$ok)throw new RuntimeException('HTML_AUDIT_FAILED:'.$key);} echo "PASS: expanded HTML signals and recommendations\n";
