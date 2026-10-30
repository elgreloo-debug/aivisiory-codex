<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/TrustedVisibleText.php';
require_once __DIR__.'/../src/Seo/HtmlSignals.php';
require_once __DIR__.'/../src/PageSet/PageFeatures.php';
use AIVisiory\Seo\{TrustedVisibleText,HtmlSignals};
use AIVisiory\PageSet\PageFeatures;
require_once __DIR__.'/../src/Services/LocalPageAnalyzer.php';
foreach([
 '<body><nav>Ignored</nav><main><p>One <em>two</em> three.</p><p hidden>Hidden</p><p style="display: none !important">Hidden</p><p aria-hidden="true">Hidden</p><script>Hidden</script></main></body>',
 '<body><article><p>One <em>two</em> three.</p></article><footer>Ignored</footer></body>',
 '<body><main>One two three.</main><main>Ambiguous ignored source</main></body>'
] as $html){
 $text=TrustedVisibleText::extract($html);assert($text==='One two three.');
 $one=HtmlSignals::inspect($html,'https://example.org/a');$set=PageFeatures::extract($html,'https://example.org/a',1);
 assert($one['content']['visible_word_count_estimate']===3);
 $local=\AIVisiory\Services\LocalPageAnalyzer::run('page_seo',['url'=>'https://example.org/a','html'=>$html]);assert($local['metrics']['word_count']===3);
 assert($one['content']['text_sha256']===$set['content_sha256']);
 assert($one['content']['text_method']===$set['content_method']);
 assert($one['content']['text_scope']===$set['content_scope']);
 if($set['ambiguous_main'])assert(!$set['content_comparable']);
}
echo "PASS same static text/scope/hash/version across single-page and PageSet; hidden/ambiguous content handled\n";
