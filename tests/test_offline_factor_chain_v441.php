<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
use AIVisiory\Seo\FactorEvidence;
function ensure441(bool $condition,string $message):void {if(!$condition)throw new RuntimeException($message);}
$base=['source'=>'HTML_ONLY','url'=>'https://example.test/article','on_page'=>['title_count'=>1,'empty_title_count'=>0,'meta_description_count'=>1,'empty_meta_description_count'=>0,'h1_count'=>1,'empty_h1_count'=>0], 'headings'=>['total'=>2], 'content_structure'=>['heading_level_jumps'=>[]], 'images'=>['total'=>1,'missing_alt_attribute'=>0], 'normalized_internal_link_evidence'=>['counts'=>['internal'=>1,'internal_nofollow'=>0,'empty_internal_anchor'=>0,'generic_internal_anchor'=>0],'unique_internal_targets'=>1,'repeated_internal_links'=>0], 'content'=>['visible_word_count_estimate'=>240], 'content_evidence'=>['question_form_headings'=>1,'duplicate_heading_texts'=>0,'empty_headings'=>0], 'answer_structure_evidence'=>['question_headings'=>1,'nearby_answer_candidates'=>1,'missing_nearby_answer_candidates'=>0]];
$cases=[
 'valid_page'=>[$base,['B01'=>'OBSERVED','B02'=>'OBSERVED','B14'=>'OBSERVED','B19'=>'OBSERVED','A10'=>'OBSERVED']],
 'missing_title'=>[array_replace_recursive($base,['on_page'=>['title_count'=>0]]),['B01'=>'NEEDS_REVIEW']],
 'image_missing_alt'=>[array_replace_recursive($base,['images'=>['missing_alt_attribute'=>1]]),['B14'=>'NEEDS_REVIEW']],
 'faq_without_answer'=>[array_replace_recursive($base,['answer_structure_evidence'=>['nearby_answer_candidates'=>0,'missing_nearby_answer_candidates'=>1]]),['B19'=>'NEEDS_REVIEW']],
 'conflicting_faq_evidence'=>[array_replace_recursive($base,['answer_structure_evidence'=>['nearby_answer_candidates'=>1,'missing_nearby_answer_candidates'=>1]]),['B19'=>'NOT_MEASURED']],
 'http_url'=>[array_replace($base,['url'=>'http://example.test/article']),['A10'=>'NEEDS_REVIEW']],
 'missing_input'=>[['source'=>'HTML_ONLY'],['B01'=>'NOT_MEASURED','B14'=>'NOT_MEASURED','B19'=>'NOT_MEASURED','A10'=>'NOT_MEASURED']],
];
$assertions=0;$results=[];
foreach($cases as $name=>[$input,$expected]){
 $result=FactorEvidence::fromSignals($input);
 ensure441(($result['coverage']['certified']??null)===0,"$name falsely certified");$assertions++;
 foreach($expected as $id=>$status){$factor=$result['factors'][$id]??null;ensure441(is_array($factor),"$name missing $id");ensure441($factor['status']===$status,"$name $id expected $status got ".($factor['status']??'null'));ensure441(($factor['source']??null)==='HTML_ONLY',"$name $id wrong source");ensure441(is_array($factor['evidence']??null),"$name $id no evidence");ensure441(is_string($factor['limitation']??null)&&$factor['limitation']!=='',"$name $id no limitation");$assertions+=5;}
 $results[$name]=['status'=>'PASS','checked_factors'=>array_keys($expected)];
}
try{FactorEvidence::fromSignals(['source'=>'REMOTE_API']);throw new RuntimeException('REMOTE_API source accepted');}catch(InvalidArgumentException $e){$assertions++;}
$report=['scope'=>'OFFLINE FactorEvidence from supplied normalized signals, not DOM extraction, recommendations, persistence, billing, tenant or end-to-end','cases'=>$results,'assertions'=>$assertions,'certified_factors'=>0];
file_put_contents(__DIR__.'/../verification/v441/offline_factor_chain_results.json',json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n");
echo "PASS v441 offline evidence scenarios: ".count($cases)."; assertions=$assertions\n";
