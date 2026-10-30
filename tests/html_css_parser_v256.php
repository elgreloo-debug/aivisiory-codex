<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/LocalPageAnalyzer.php';
use AIVisiory\Services\LocalPageAnalyzer;
$cases=['display:none'=>true,'display : none !important'=>true,'color:red; visibility : hidden;'=>true,'DISPLAY : NONE;'=>true,'display:block'=>false,'color:red; display: inline'=>false,'display:noneish'=>false,'background: url(display:none)'=>false,'visibility:visible'=>false];
foreach($cases as $css=>$expected){if(LocalPageAnalyzer::hasHiddenInlineStyle($css)!==$expected)throw new RuntimeException('CSS parsing mismatch: '.$css);}
echo 'PASS: '.count($cases).' real PHP CSS visibility parsing cases' . "\n";
