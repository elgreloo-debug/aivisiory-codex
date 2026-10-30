<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
use AIVisiory\Seo\FactorEvidence;
$checks=0;
function checkStatus(array $s,string $factor,string $expected):void {
 global $checks;
 $actual=FactorEvidence::fromSignals($s)['factors'][$factor]['status']??null;
 if($actual!==$expected)throw new RuntimeException("$factor expected $expected got ".(string)$actual);
 ++$checks;
}
$base=['source'=>'HTML_ONLY','headings'=>['total'=>2],
 'content_evidence'=>['duplicate_heading_texts'=>0,'empty_headings'=>0,'question_form_headings'=>2],
 'answer_structure_evidence'=>['question_headings'=>2,'nearby_answer_candidates'=>2,'missing_nearby_answer_candidates'=>0]];
checkStatus($base,'G14','OBSERVED');
checkStatus($base,'B19','OBSERVED');
$over=$base;$over['content_evidence']['question_form_headings']=3;$over['answer_structure_evidence']['question_headings']=3;$over['answer_structure_evidence']['nearby_answer_candidates']=3;
checkStatus($over,'G14','NOT_MEASURED');
checkStatus($over,'B19','NOT_MEASURED');
$over2=$base;$over2['answer_structure_evidence']['question_headings']=3;$over2['answer_structure_evidence']['nearby_answer_candidates']=3;
checkStatus($over2,'B19','NOT_MEASURED');
$noTotal=$base;unset($noTotal['headings']);
checkStatus($noTotal,'G14','NOT_MEASURED');
checkStatus($noTotal,'B19','OBSERVED');
echo "PASS heading question bounds v434 cases=$checks\n";
