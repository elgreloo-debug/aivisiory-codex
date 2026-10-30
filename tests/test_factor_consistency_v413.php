<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
use AIVisiory\Seo\FactorEvidence;
function assertStatus(array $s,string $id,string $expected):void {
 $actual=FactorEvidence::fromSignals($s)['factors'][$id]['status'];
 if($actual!==$expected)throw new RuntimeException("$id expected $expected, got $actual");
}
$base=['source'=>'HTML_ONLY','normalized_internal_link_evidence'=>['counts'=>['internal'=>3,'internal_nofollow'=>0,'empty_internal_anchor'=>0,'generic_internal_anchor'=>0],'unique_internal_targets'=>2], 'content_evidence'=>['question_form_headings'=>2],'answer_structure_evidence'=>['question_headings'=>2,'missing_nearby_answer_candidates'=>0,'nearby_answer_candidates'=>2],'structured_data'=>['blocks'=>2,'invalid_json'=>0]];
assertStatus($base,'B16','OBSERVED');assertStatus($base,'E01','OBSERVED');assertStatus($base,'B19','OBSERVED');assertStatus($base,'A24','OBSERVED');
$bad=$base;$bad['normalized_internal_link_evidence']['unique_internal_targets']=4;
assertStatus($bad,'B16','NOT_MEASURED');assertStatus($bad,'E01','NOT_MEASURED');
foreach(['internal_nofollow','empty_internal_anchor','generic_internal_anchor'] as $key){$bad=$base;$bad['normalized_internal_link_evidence']['counts'][$key]=4;assertStatus($bad,'B16','NOT_MEASURED');assertStatus($bad,'E01','NOT_MEASURED');}
$bad=$base;$bad['answer_structure_evidence']['missing_nearby_answer_candidates']=3;assertStatus($bad,'B19','NOT_MEASURED');
$bad=$base;$bad['structured_data']['invalid_json']=3;assertStatus($bad,'A24','NOT_MEASURED');
$bad=$base;$bad['structured_data_diagnostics']=['blocks'=>2,'invalid_json'=>3,'issues'=>[]];assertStatus($bad,'A24','OBSERVED'); // legacy counters remain valid, inconsistent diagnostics ignored
$bad['structured_data']['invalid_json']=3;assertStatus($bad,'A24','NOT_MEASURED');
echo "PASS factor consistency v413\n";
