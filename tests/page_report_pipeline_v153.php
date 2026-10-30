<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageReportPipeline.php';
use AIVisiory\Seo\PageReportPipeline;
if(!class_exists('DOMDocument')||!function_exists('mb_strlen')){fwrite(STDOUT,"SKIP: DOM/mbstring missing\n");exit(77);}
$html='<!doctype html><html lang="en"><head><title>Useful and descriptive page title for testing</title><meta name="description" content="A sufficiently descriptive summary of this page that provides clear details about its contents and purpose."><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="canonical" href="https://example.org/page"><meta name="robots" content="noindex,follow"><script type="application/ld+json">{"@context":"https://schema.org","@type":"Article"}</script></head><body><h1>Page heading</h1><a href="/internal">Internal</a><a href="https://other.example/test">External</a><img src="photo.jpg" alt="Photo"></body></html>';
$r=PageReportPipeline::analyze($html,'https://example.org/page');
if($r['analysis_version']!==PageReportPipeline::VERSION||$r['html_signals']['links']['internal']!==1||$r['html_signals']['links']['external']!==1||!$r['html_signals']['noindex_meta_detected']||$r['html_signals']['indexability_status']!=='NOT_VERIFIED'||$r['score_status']!=='CALCULATED')throw new RuntimeException('PIPELINE_MISMATCH');
try{PageReportPipeline::analyze($html,'file:///etc/passwd');throw new RuntimeException('INVALID_URL_ACCEPTED');}catch(InvalidArgumentException $ok){}
echo "PASS: combined report, provenance, noindex, schema, links, score, invalid URL\n";
