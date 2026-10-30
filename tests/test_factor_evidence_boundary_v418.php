<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
use AIVisiory\Seo\FactorEvidence;
function assertStatus(array $signals,string $factor,string $status):void {
 $got=FactorEvidence::fromSignals($signals)['factors'][$factor]['status']??'MISSING';
 if($got!==$status)throw new RuntimeException("$factor: expected $status got $got");
}
$base=['source'=>'HTML_ONLY','url'=>'https://example.org/'];
assertStatus($base+['hreflang'=>[]],'A22','NOT_MEASURED');
assertStatus($base+['hreflang'=>[['lang'=>'en','href'=>'https://example.org/']]],'A22','OBSERVED');
$fmt=['paragraphs'=>2,'lists'=>0,'list_items'=>1,'tables'=>0,'emphasis_nodes'=>0,'blockquote_nodes'=>0];
assertStatus($base+['content_formatting'=>$fmt],'B18','NOT_MEASURED');
$fmt['lists']=1;
assertStatus($base+['content_formatting'=>$fmt],'B18','OBSERVED');
echo "PASS factor evidence boundary v418\n";
