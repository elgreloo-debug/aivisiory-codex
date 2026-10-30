<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/HtmlSignals.php';
if(!class_exists('DOMDocument')){fwrite(STDERR,"BLOCKED: DOM_EXTENSION_REQUIRED\n");exit(2);}
$html='<html><body><a href="/products">Products</a><a href="/products" rel="nofollow">Read more</a><a href="https://example.org/about"><img src="a.jpg" alt="About"></a><a href="https://outside.org">Outside</a><a href="/empty"></a></body></html>';
$r=\AIVisiory\Seo\HtmlSignals::inspect($html,'https://example.org/');
$got=$r['internal_linking'];
foreach(['internal_links'=>4,'unique_raw_internal_hrefs'=>3,'repeated_raw_internal_hrefs'=>1,'internal_nofollow_links'=>1,'internal_generic_anchor_links'=>1,'internal_image_only_links'=>1,'internal_empty_text_links'=>1,'external_links'=>1] as $key=>$expected){if($got[$key]!==$expected)throw new RuntimeException($key.' expected '. $expected.' got '.var_export($got[$key],true));}
echo "PASS internal linking v294\n";
