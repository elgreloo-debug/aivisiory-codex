<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
use AIVisiory\Seo\FactorEvidence;
function expectFactor(array $s,string $id,string $expected):void {
 $actual=FactorEvidence::fromSignals($s)['factors'][$id]['status'];
 if($actual!==$expected)throw new RuntimeException("$id expected $expected got $actual");
}
$base=['source'=>'HTML_ONLY','content_structure'=>['heading_level_jumps'=>[]]];
expectFactor($base,'B04','NOT_MEASURED');
$s=$base;$s['on_page']=['h1_count'=>0];expectFactor($s,'B04','NOT_MEASURED');
$s=$base;$s['headings']=['total'=>2];expectFactor($s,'B04','OBSERVED');
$s=$base;$s['content_structure']['heading_level_jumps']=[['from'=>1,'to'=>3]];$s['headings']=['total'=>2];expectFactor($s,'B04','NEEDS_REVIEW');
$s=['source'=>'HTML_ONLY','structured_data'=>['blocks'=>0,'invalid_json'=>0]];
expectFactor($s,'A24','NEEDS_REVIEW');
$s['structured_data']=['blocks'=>1,'invalid_json'=>0];expectFactor($s,'A24','OBSERVED');
$s['structured_data']=['blocks'=>1,'invalid_json'=>2];expectFactor($s,'A24','NOT_MEASURED');
$s=['source'=>'HTML_ONLY','structured_data'=>['blocks'=>0,'invalid_json'=>0], 'structured_data_diagnostics'=>['blocks'=>0,'invalid_json'=>0,'issues'=>[]]];
expectFactor($s,'A24','NEEDS_REVIEW');
$s['structured_data']=['blocks'=>1,'invalid_json'=>0];$s['structured_data_diagnostics']['blocks']=1;expectFactor($s,'A24','OBSERVED');
echo "PASS factor presence v421 (9 cases)\n";
