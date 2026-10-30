<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
use AIVisiory\Seo\FactorEvidence;
function check(array $s,string $id,string $expected):void { $actual=FactorEvidence::fromSignals($s)['factors'][$id]['status']; if($actual!==$expected)throw new RuntimeException("$id: $actual != $expected"); }
$base=['source'=>'HTML_ONLY','normalized_internal_link_evidence'=>['counts'=>['internal'=>4,'internal_nofollow'=>0,'empty_internal_anchor'=>0,'generic_internal_anchor'=>0],'unique_internal_targets'=>3,'repeated_internal_links'=>1],'content_evidence'=>['question_form_headings'=>2,'sentence_count_with_4plus_words'=>2,'average_sentence_words'=>9.5],'answer_structure_evidence'=>['question_headings'=>2,'missing_nearby_answer_candidates'=>0,'nearby_answer_candidates'=>2]];
foreach(['B16','E01','B19','B22'] as $id)check($base,$id,'OBSERVED');
foreach([0,2,5] as $v){$s=$base;$s['normalized_internal_link_evidence']['repeated_internal_links']=$v;check($s,'B16','NOT_MEASURED');check($s,'E01','NOT_MEASURED');}
$s=$base;$s['content_evidence']['question_form_headings']=3;check($s,'B19','NOT_MEASURED');
foreach([0,-1,INF,NAN,'9'] as $v){$s=$base;$s['content_evidence']['average_sentence_words']=$v;check($s,'B22','NOT_MEASURED');}
$s=$base;$s['answer_structure_evidence']['missing_nearby_answer_candidates']=1;$s['answer_structure_evidence']['nearby_answer_candidates']=1;check($s,'B19','NEEDS_REVIEW');
echo "PASS factor integrity v414\n";
