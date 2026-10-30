<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/LocalPageAnalyzer.php';
use AIVisiory\Services\LocalPageAnalyzer;
if(!class_exists('DOMDocument')){echo "SKIP: DOM extension required\n";exit(77);}
foreach([
 ['<h1>Heading</h1><p>visible words</p><div>more words</div>',5],
 ['<p>auto<strong>parts</strong> store</p>',2],
 ['<div hidden><p>do not count</p></div><p>one<br>two</p>',2],
 ['<p>Запчастини для авто</p><p>деталі двигуна</p>',5],
] as [$body,$expected]){
 $r=LocalPageAnalyzer::run('content',['url'=>'https://example.org','html'=>'<!doctype html><html><body>'.$body.'</body></html>']);
 if($r['metrics']['word_count']!==$expected)throw new RuntimeException('Word boundary mismatch: '.json_encode($r['metrics']));
}
echo "PASS block boundaries, inline word continuity, hidden subtrees and Unicode words\n";
