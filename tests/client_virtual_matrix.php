<?php
declare(strict_types=1);
// Independent expected outcomes for all combinations, with no provider calls.
if (PHP_SAPI !== 'cli') exit(77);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\Executor;

$count = 0;
foreach (['en', 'ru', 'uk'] as $lang) {
    for ($mask = 0; $mask < 32; ++$mask) {
        $url = "https://example.org/$lang/page-$mask";
        $html = '<html lang="'.$lang.'"><head>'
            . (($mask & 1) ? '' : '<title>Workshop guide</title>')
            . (($mask & 2) ? '' : '<meta name="description" content="How to choose parts">')
            . (($mask & 4) ? '<meta name="robots" content="noindex">' : '')
            . '</head><body>'
            . (($mask & 8) ? '' : '<h1>Workshop guide</h1>')
            . '<img src="/part.png" width="60" height="40"'
            . (($mask & 16) ? '' : ' alt="Brake pads"')
            . '></body></html>';
        $result = Executor::run('page_seo', ['html'=>$html], 7, $lang, ['url'=>$url]);
        $states = array_column($result['checks'], 'status', 'code');
        foreach (['MISSING_TITLE','MISSING_DESCRIPTION','NOINDEX_META','H1_COUNT','MISSING_ALT_ATTRIBUTE'] as $bit=>$code) {
            $expected = ($mask & (1 << $bit)) ? 'ISSUE' : 'PASS';
            if (($states[$code] ?? null) !== $expected) {
                throw new RuntimeException("$lang/$mask $code expected $expected got ".($states[$code] ?? 'missing'));
            }
            ++$count;
        }
    }
}
echo "PASS 96 virtual pages, $count independent check outcomes\n";
