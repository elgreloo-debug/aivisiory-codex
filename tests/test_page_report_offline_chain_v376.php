<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/FactorEvidence.php';
require_once dirname(__DIR__).'/src/Seo/FactorReportAssembler.php';
require_once dirname(__DIR__).'/src/Seo/FactorCoverageSummary.php';
require_once dirname(__DIR__).'/src/Seo/PageReportPresenter.php';
require_once dirname(__DIR__).'/src/Seo/PageReportContract.php';
use AIVisiory\Seo\{FactorEvidence,FactorReportAssembler,FactorCoverageSummary,PageReportPresenter,PageReportContract};
function ok(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
// This test begins with verified-shaped signal fixtures, NOT parsed HTML. PHP DOM is unavailable here.
$signals=[
 'source'=>'HTML_ONLY','url'=>'https://example.test/article',
 'on_page'=>['title_count'=>1,'empty_title_count'=>0,'meta_description_count'=>1,'empty_meta_description_count'=>0,'h1_count'=>1,'empty_h1_count'=>0],
 'headings'=>['h1'=>1], 'images'=>['total'=>1,'missing_alt_attribute'=>0],
 'content_structure'=>['heading_level_jumps'=>[]],
 'normalized_internal_link_evidence'=>['counts'=>['internal'=>3,'internal_nofollow'=>0,'empty_internal_anchor'=>1,'generic_internal_anchor'=>1], 'unique_internal_targets'=>2,'repeated_internal_links'=>1],
 'internal_linking'=>['external_links'=>2],
 'content_evidence'=>['question_form_headings'=>1,'duplicate_heading_texts'=>0,'empty_headings'=>0,'sentence_count_with_4plus_words'=>2,'average_sentence_words'=>12.0],
 'answer_structure_evidence'=>['question_headings'=>1,'nearby_answer_candidates'=>0,'missing_nearby_answer_candidates'=>1],
 'content'=>['visible_word_count_estimate'=>100],
 'robots_directives'=>[],'noindex_meta_detected'=>false,'canonical_links'=>['https://example.test/article'],
 'hreflang'=>[], 'international_seo_evidence'=>['issues'=>[]],
 'structured_data'=>['blocks'=>0,'invalid_json'=>0],
 'structured_data_diagnostics'=>['blocks'=>0,'invalid_json'=>0,'issues'=>[],'entities'=>0],
 'entity_evidence'=>['counts'=>['typed_entities'=>0,'named_entities'=>0,'unnamed_entities'=>0,'valid_blocks'=>0],'declared_types'=>[]],
 'trust_provenance_evidence'=>['author_declarations'=>0,'publication_date_declarations'=>[],'modification_date_declarations'=>[],'citation_markup_count'=>0,'explicit_reference_links'=>0],
 'content_formatting'=>['paragraphs'=>2,'lists'=>0,'list_items'=>0,'tables'=>0,'emphasis_nodes'=>0,'blockquote_nodes'=>0],
 'pagination_links'=>['prev'=>[],'next'=>[]], 'transport_hints'=>['mixed_content_candidates'=>0],
];
$evidence=FactorEvidence::fromSignals($signals);
$factor=FactorReportAssembler::build($evidence);
$report=['source'=>'LIVE_HTML','checks'=>[],'html_signals'=>$signals,'canonical_factor_report'=>$factor];
$report['factor_coverage_summary']=FactorCoverageSummary::build($factor);
$report['actionable_summary']=PageReportPresenter::build($report);
PageReportContract::assertConsistent($report);
ok($factor['factors']['B16']['status']==='NEEDS_REVIEW','internal link factor not measured');
ok($factor['factors']['B19']['status']==='NEEDS_REVIEW','FAQ factor not measured');
ok($factor['factors']['G15']['status']==='NOT_MEASURED','brand consistency falsely measured');
ok($factor['factors']['B20']['status']==='NOT_MEASURED','cross-page duplication falsely measured');
$ids=array_column($report['actionable_summary']['findings'],'id');
ok(in_array('factor_B16',$ids,true),'internal link action missing');
ok(in_array('factor_B19',$ids,true),'FAQ action missing');
ok(!in_array('factor_G15',$ids,true),'unmeasured brand consistency became action');
ok(count($ids)===count(array_unique($ids)),'duplicate actions');
// Missing input must not turn into a passed factor or an action.
unset($signals['normalized_internal_link_evidence'],$signals['answer_structure_evidence']);
$factor2=FactorReportAssembler::build(FactorEvidence::fromSignals($signals));
$report2=['source'=>'LIVE_HTML','checks'=>[],'html_signals'=>$signals,'canonical_factor_report'=>$factor2];
$report2['factor_coverage_summary']=FactorCoverageSummary::build($factor2);
$report2['actionable_summary']=PageReportPresenter::build($report2);
PageReportContract::assertConsistent($report2);
ok($factor2['factors']['B16']['status']==='NOT_MEASURED','missing link evidence treated as measured');
ok($factor2['factors']['B19']['status']==='NOT_MEASURED','missing FAQ evidence treated as measured');
$ids2=array_column($report2['actionable_summary']['findings'],'id');
ok(!in_array('factor_B16',$ids2,true)&&!in_array('factor_B19',$ids2,true),'missing evidence became action');
echo "PASS offline signals -> 349 factors -> recommendations -> action plan -> contract (2 scenarios)\n";
