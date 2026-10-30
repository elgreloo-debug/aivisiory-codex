<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/LocalPageAnalyzer.php';
use AIVisiory\Services\LocalPageAnalyzer;
if (!class_exists('DOMDocument') || !class_exists('DOMXPath')) {echo "SKIP: DOM extension required for HTML mutation test\n"; exit(0);}
$html='<!doctype html><html><head><title>Test</title><meta name="description" content="ok"><meta name="viewport" content="width=device-width"></head><body><h1>Hello</h1><p>visible text</p><script>secret1</script><script>secret2</script><style>secret3</style><div hidden>secret4</div><div hidden>secret5</div><div aria-hidden="TRUE">secret6</div></body></html>';
$r=LocalPageAnalyzer::run('content',['url'=>'https://example.org','html'=>$html]);
if(($r['metrics']['word_count']??null)!==3)throw new RuntimeException('Hidden/script nodes leaked into word count');
echo "PASS: all adjacent non-visible nodes removed\n";
