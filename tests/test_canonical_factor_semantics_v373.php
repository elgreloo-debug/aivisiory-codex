<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/FactorEvidence.php';
require_once dirname(__DIR__).'/src/Seo/FactorReportAssembler.php';
use AIVisiory\Seo\FactorEvidence;
use AIVisiory\Seo\FactorReportAssembler;
function check373(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
$signals=['source'=>'HTML_ONLY','content_evidence'=>['question_form_headings'=>2],
 'answer_structure_evidence'=>['question_headings'=>2,'nearby_answer_candidates'=>1,'missing_nearby_answer_candidates'=>1],
 'entity_evidence'=>['declared_types'=>['Organization'],'counts'=>['typed_entities'=>1,'named_entities'=>1,'unnamed_entities'=>0,'valid_blocks'=>1]]];
$e=FactorEvidence::fromSignals($signals);
check373(($e['factors']['G15']['status']??null)==='NOT_MEASURED','G15 must not represent FAQ; canonical meaning is Brand Consistency');
check373($e['factors']['B19']['status']==='NEEDS_REVIEW','B19 should flag missing answer');
check373($e['factors']['D06']['status']==='OBSERVED','D06 organization declaration');
$r=FactorReportAssembler::build($e);
check373($r['factors']['G15']['status']==='NOT_MEASURED','brand consistency must remain unmeasured');
check373(($r['factors']['B19']['recommendation']['trigger']['count']??null)===1,'B19 actionable count');
check373($r['factors']['D06']['name']==='Company information','D06 canonical label');
check373($r['counts']['OBSERVED']+$r['counts']['NEEDS_REVIEW']+$r['counts']['NOT_MEASURED']===349,'catalog completeness');
$signals['answer_structure_evidence']=['question_headings'=>0,'nearby_answer_candidates'=>0,'missing_nearby_answer_candidates'=>0];
$e=FactorEvidence::fromSignals($signals);
check373($e['factors']['B19']['status']==='NOT_MEASURED','absence of FAQ is not an SEO error');
echo "PASS canonical factor semantics v373\n";
