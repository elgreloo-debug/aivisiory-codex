<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/HtmlSignals.php';
if(!class_exists('DOMDocument')){echo "SKIP: DOM extension missing\n";exit(77);}
$html='<html><body><main>Alpha beta<script>should never count</script><p>Gamma</p></main><main>Decoy outside selected main</main></body></html>';
$r=AIVisiory\Seo\HtmlSignals::inspect($html,'https://example.org/test');
if($r['content']['visible_word_count_estimate']!==3)throw new RuntimeException('Main content must be scoped to first main element');
echo "PASS: first-main text scope and script exclusion\n";
