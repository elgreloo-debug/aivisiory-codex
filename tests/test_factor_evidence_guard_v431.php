<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
use AIVisiory\Seo\FactorEvidence;
function check431(array $data,string $id,string $expected):void {
 $r=FactorEvidence::fromSignals(['source'=>'HTML_ONLY']+$data);
 $got=$r['factors'][$id]['status'];
 if($got!==$expected)throw new RuntimeException("$id: expected $expected, got $got");
}
check431(['content_structure'=>['heading_level_jumps'=>[]],'on_page'=>['h1_count'=>0]],'B04','NOT_MEASURED');
check431(['content_structure'=>['heading_level_jumps'=>[]],'headings'=>['total'=>0]],'B04','NOT_MEASURED');
check431(['content_structure'=>['heading_level_jumps'=>[]],'headings'=>['total'=>2]],'B04','OBSERVED');
check431(['content_structure'=>['heading_level_jumps'=>[['from'=>1,'to'=>3]]],'headings'=>['total'=>2]],'B04','NEEDS_REVIEW');
$faq=['content_evidence'=>['question_form_headings'=>1],'answer_structure_evidence'=>['question_headings'=>1,'missing_nearby_answer_candidates'=>0]];
check431($faq,'B19','NOT_MEASURED');
$faq['answer_structure_evidence']['nearby_answer_candidates']=1;
check431($faq,'B19','OBSERVED');
$faq['answer_structure_evidence']['nearby_answer_candidates']=0;
check431($faq,'B19','NOT_MEASURED');
$faq['answer_structure_evidence']['missing_nearby_answer_candidates']=1;
check431($faq,'B19','NEEDS_REVIEW');
echo "PASS factor evidence guard v431 (8 cases)\n";
