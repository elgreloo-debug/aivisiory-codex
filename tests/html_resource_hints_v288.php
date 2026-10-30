<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/HtmlSignals.php';
if(!class_exists('DOMDocument')){fwrite(STDOUT,"BLOCKED: PHP DOM extension unavailable\n");exit(77);}
$html='<!doctype html><html><head><link rel="stylesheet" href="/main.css"><style>body{color:red}</style></head><body><script src="/app.js"></script><script>var a=1;</script><img src="a.png"><img src="b.png" loading="lazy" srcset="b2.png 2x"><a href="https://example.net" target="_blank">out</a></body></html>';
$r=AIVisiory\Seo\HtmlSignals::inspect($html,'https://example.org/');
$expected=['scripts_external'=>1,'scripts_inline'=>1,'stylesheets_external'=>1,'inline_styles'=>1,'images_without_lazy_loading'=>1,'images_with_srcset'=>1,'external_scripts_without_integrity'=>1,'blank_target_links_without_noopener'=>1];
foreach($expected as $k=>$v){if(($r['resource_hints'][$k]??null)!==$v)throw new RuntimeException("resource_hints $k mismatch");}
if(($r['resource_hints']['status']??null)!=='HTML_ONLY_NOT_LIVE_MEASURED')throw new RuntimeException('missing evidence scope');
echo "PASS: HTML resource hints\n";
