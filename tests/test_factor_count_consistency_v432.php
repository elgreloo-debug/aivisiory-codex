<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
use AIVisiory\Seo\FactorEvidence;
function verify432(array $data,string $factor,string $expected):void {
 $result=FactorEvidence::fromSignals(['source'=>'HTML_ONLY']+$data);
 $actual=$result['factors'][$factor]['status'];
 if($actual!==$expected)throw new RuntimeException("$factor expected $expected got $actual");
}
verify432(['on_page'=>['h1_count'=>3],'headings'=>['total'=>2],'content_structure'=>['heading_level_jumps'=>[]]],'B04','NOT_MEASURED');
verify432(['on_page'=>['h1_count'=>1],'headings'=>['total'=>2],'content_structure'=>['heading_level_jumps'=>[]]],'B04','OBSERVED');
verify432(['headings'=>['total'=>2],'content_evidence'=>['duplicate_heading_texts'=>3,'empty_headings'=>0]],'G14','NOT_MEASURED');
verify432(['headings'=>['total'=>2],'content_evidence'=>['duplicate_heading_texts'=>0,'empty_headings'=>3]],'G14','NOT_MEASURED');
verify432(['headings'=>['total'=>2],'content_evidence'=>['duplicate_heading_texts'=>1,'empty_headings'=>0]],'G14','NEEDS_REVIEW');
$links=['normalized_internal_link_evidence'=>['counts'=>['internal'=>2,'internal_nofollow'=>0,'empty_internal_anchor'=>2,'generic_internal_anchor'=>1],'unique_internal_targets'=>2,'repeated_internal_links'=>0]];
verify432($links,'B16','NOT_MEASURED');verify432($links,'E01','NOT_MEASURED');
$links['normalized_internal_link_evidence']['counts']['generic_internal_anchor']=0;
verify432($links,'B16','NEEDS_REVIEW');
echo "PASS factor count consistency v432 (8 cases)\n";
