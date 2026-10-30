<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/HtmlSignals.php';require_once __DIR__.'/../src/Seo/FactorEvidence.php';
use AIVisiory\Seo\{HtmlSignals,FactorEvidence};
// Hand-counted fixture and expectations. Never generate expected values from analyzer output.
$url='https://example.org/a';
$html='<!doctype html><html lang="en"><head><title>Sample</title><meta name="description" content="Summary"><meta name="author" content="Editor"><meta name="viewport" content="width=device-width"><link rel="canonical" href="https://example.org/a"></head><body><h1>Topic</h1><p>One two three four.</p><img src="landscape.jpg" alt="" loading="lazy"><a href="/b">Related</a></body></html>';
$expected=[
 'A03'=>['meta_noindex'=>false], 'A07'=>['canonical_link_count'=>1,'canonical_hrefs'=>[$url]],'A10'=>['declared_url_scheme'=>'https'],'A11'=>['http_on_https_candidates'=>0],
 'A12'=>['url_path'=>'/a','path_length'=>2],'A13'=>['has_query'=>false,'query_length'=>0],'A23'=>['prev_count'=>0,'next_count'=>0],
 'A24'=>['json_ld_blocks'=>0,'invalid_json_blocks'=>0],'A27'=>['supplied_page_internal_links'=>1,'invalid_page_link_references'=>0,'targets_fetched'=>false],
 'A28'=>['automated_issue_count'=>0],'A29'=>['mixed_content_candidates'=>0,'http_form_actions_on_https'=>0,'password_forms_not_post'=>0],
 'B01'=>['title_count'=>1,'empty_title_count'=>0],'B02'=>['description_count'=>1,'empty_description_count'=>0],'B03'=>['h1_count'=>1,'empty_h1_count'=>0],
 'B04'=>['heading_level_jumps'=>0],'B10'=>['visible_word_count_estimate'=>6],'B14'=>['image_count'=>1,'missing_alt_attribute'=>0],
 'B15'=>['image_count'=>1,'generic_or_opaque_filename_count'=>0],
 'B16'=>['internal_links'=>1,'unique_internal_targets'=>1,'repeated_internal_links'=>0,'internal_nofollow'=>0,'empty_text_anchors'=>0,'generic_anchors'=>0],
 'B17'=>['external_links'=>0],'B18'=>['paragraphs'=>1,'lists'=>0,'list_items'=>0,'tables'=>0,'emphasis_nodes'=>0,'blockquote_nodes'=>0],
 'B22'=>['sentences_with_4plus_words'=>1,'average_sentence_words'=>4.0],
 'C07'=>['synchronous_head_scripts'=>0,'head_stylesheet_references'=>0],'C08'=>['stylesheet_references'=>0,'inline_style_blocks'=>0],
 'C09'=>['external_script_references'=>0,'inline_script_blocks'=>0],'C11'=>['bmp_or_tiff_references'=>0],
 'C12'=>['image_count'=>1,'lazy_loading_attribute_count'=>1],'C16'=>['supplied_html_bytes'=>strlen($html)],
 'C19'=>['third_party_script_references'=>0],'C20'=>['selected_resource_url_references_in_markup'=>1],'D05'=>['declared_author_count'=>1],
 'E01'=>['internal_links'=>1,'unique_internal_targets'=>1,'internal_nofollow'=>0,'empty_internal_anchors'=>0,'generic_internal_anchors'=>0],
 'G27'=>['automated_issue_count'=>0],'H16'=>['automated_issue_count'=>0],'I01'=>['viewport_meta_declarations'=>1],'I05'=>['automated_issue_count'=>0],
 'N11'=>['html_lang'=>'en','hreflang_declarations'=>0],'N15'=>['canonical_declarations'=>1,'hreflang_declarations'=>0,'declaration_issues'=>0]
];
$report=FactorEvidence::fromSignals(HtmlSignals::inspect($html,$url));$checks=[];
foreach($expected as $id=>$fields){$actual=$report['factors'][$id];$status=$id==='A24'?'NEEDS_REVIEW':'OBSERVED';if($actual['status']!==$status)throw new RuntimeException($id.' status '.$actual['status']);foreach($fields as $field=>$value)if(($actual['evidence'][$field]??null)!==$value)throw new RuntimeException($id.'.'.$field.' expected '.json_encode($value).' actual '.json_encode($actual['evidence'][$field]??null));if($actual['limitation']==='')throw new RuntimeException($id.' missing limitation');$checks[$id]=['status'=>$status,'expected'=>$fields,'result'=>'PASS_LOCAL_DECLARATION_ONLY'];}
// Independent counterexamples exercise observable semantics rather than ranking claims.
$bad=str_replace(['<title>Sample</title>','content="Summary"','<h1>Topic</h1>','alt=""','landscape.jpg','<a href="/b">Related</a>','<meta name="author" content="Editor">','<meta name="viewport" content="width=device-width">'],['<title></title>','content=""','<h1></h1><h3>Jump</h3>','','image123.bmp','<a href="/b" rel="nofollow"></a>','',''],$html);
$bad=str_replace('</head>','<meta name="robots" content="noindex"><script src="http://third.example/test.js"></script><link rel="stylesheet" href="/x.css"></head>',$bad);
$r=FactorEvidence::fromSignals(HtmlSignals::inspect($bad,$url))['factors'];
foreach(['A03','A11','A28','A29','B01','B02','B03','B04','B14','B15','B16','C07','C11','C19','D05','E01','G27','H16','I01','I05'] as $id)if($r[$id]['status']!=='NEEDS_REVIEW')throw new RuntimeException('negative '.$id.' '.$r[$id]['status']);
$missing=FactorEvidence::fromSignals(['source'=>'HTML_ONLY'])['factors'];foreach(array_keys($expected) as $id)if($missing[$id]['status']!=='NOT_MEASURED')throw new RuntimeException('missing evidence '.$id);
$out=['scope'=>'38 independently expected local HTML observations; not full SEO factor certification','expected_authoring'=>'Hand-counted fixture and semantic counterexamples; no snapshot generation','factors'=>$checks,'negative_review_cases'=>20,'missing_evidence_cases'=>38];
if(is_dir(__DIR__.'/../verification/v515'))file_put_contents(__DIR__.'/../verification/v515/factor-semantics.json',json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));echo 'PASS 38 local factors with independent counts,20 negative and38 missing evidence cases'.PHP_EOL;
