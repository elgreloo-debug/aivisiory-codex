<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
use AIVisiory\Seo\FactorEvidence;
function status(array $s,string $id):string{return FactorEvidence::fromSignals($s)['factors'][$id]['status'];}
$s=['source'=>'HTML_ONLY','content_evidence'=>['question_form_headings'=>3],
'answer_structure_evidence'=>['question_headings'=>3,'nearby_answer_candidates'=>2,'missing_nearby_answer_candidates'=>1],
'structured_data'=>['blocks'=>2,'invalid_json'=>0],
'structured_data_diagnostics'=>['blocks'=>2,'invalid_json'=>0,'issues'=>[]],
'entity_evidence'=>['counts'=>['typed_entities'=>3,'named_entities'=>2,'unnamed_entities'=>1,'valid_blocks'=>2]]];
foreach(['B19'=>'NEEDS_REVIEW','A24'=>'OBSERVED','G09'=>'NEEDS_REVIEW'] as $id=>$expected){if(status($s,$id)!==$expected)throw new RuntimeException("valid $id: ".status($s,$id));}
$x=$s;$x['answer_structure_evidence']['nearby_answer_candidates']=3;if(status($x,'B19')!=='NOT_MEASURED')throw new RuntimeException('B19 inconsistent');
$x=$s;$x['structured_data_diagnostics']['blocks']=3;if(status($x,'A24')!=='NOT_MEASURED')throw new RuntimeException('A24 blocks inconsistent');
$x=$s;$x['structured_data_diagnostics']['invalid_json']=1;if(status($x,'A24')!=='NOT_MEASURED')throw new RuntimeException('A24 invalid inconsistent');
$x=$s;$x['entity_evidence']['counts']['named_entities']=3;if(status($x,'G09')!=='NOT_MEASURED')throw new RuntimeException('G09 names inconsistent');
$x=$s;$x['entity_evidence']['counts']['valid_blocks']=3;if(status($x,'G09')!=='NOT_MEASURED')throw new RuntimeException('G09 block count inconsistent');
echo "PASS factor cross analyzer v415\n";
