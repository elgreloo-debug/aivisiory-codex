<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
use AIVisiory\Seo\FactorEvidence;
function assertG14(array $signals,string $expected):void {
 $result=FactorEvidence::fromSignals($signals);
 if(($result['factors']['G14']['status']??null)!==$expected) throw new RuntimeException('G14_STATUS_EXPECTED_'.$expected.'_GOT_'.($result['factors']['G14']['status']??'MISSING'));
}
$base=['source'=>'HTML_ONLY','content_evidence'=>['duplicate_heading_texts'=>0,'empty_headings'=>0]];
assertG14($base,'NOT_MEASURED');
assertG14($base+['headings'=>['total'=>0]],'NOT_MEASURED');
assertG14($base+['headings'=>['total'=>3]],'OBSERVED');
assertG14(['source'=>'HTML_ONLY','headings'=>['total'=>3],'content_evidence'=>['duplicate_heading_texts'=>1,'empty_headings'=>0]],'NEEDS_REVIEW');
assertG14(['source'=>'HTML_ONLY','headings'=>['total'=>3],'content_evidence'=>['duplicate_heading_texts'=>4,'empty_headings'=>0]],'NOT_MEASURED');
assertG14(['source'=>'HTML_ONLY','headings'=>['total'=>3],'content_evidence'=>['duplicate_heading_texts'=>0,'empty_headings'=>4]],'NOT_MEASURED');
assertG14(['source'=>'HTML_ONLY','headings'=>['total'=>3],'content_evidence'=>['duplicate_heading_texts'=>0]],'NOT_MEASURED');
echo "PASS G14 evidence integrity v433 cases=7\n";
