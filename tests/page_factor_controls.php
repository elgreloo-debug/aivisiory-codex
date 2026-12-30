<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageReportPipeline.php';
use AIVisiory\Seo\{PageReportPipeline,HttpFactorEvidence};
// Two contrasting documents. Assert the exact evidence, not just a nonempty row.
// OBSERVED means the value was measured, not that it meets a target.
$a='<html lang="en"><head><title>Example booking service</title><meta name="description" content="Visit us to book a suitable workshop appointment today."><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="author" content="Maria"><meta name="robots" content="index, follow"><link rel="canonical" href="https://example.org/path/"><link rel="alternate" hreflang="uk" href="https://example.org/ua/"><link rel="next" href="/next"></head><body><h1>Workshop</h1><h2>FAQ</h2><p>How can I book?</p><ul><li>Book online</li></ul><a href="/pricing">View prices</a><a href="/privacy">Privacy policy</a><a href="/terms">Terms of service</a><a href="mailto:test@example.org">Contact</a><a href="https://other.example.org/a">References</a><img alt="engine" loading="lazy" src="/engine.webp"><button>Buy now</button><input aria-label="Search"></body></html>';
$b='<html><head><link rel="alternate" hreflang="uk" href="https://example.org/uk/"><link rel="alternate" hreflang="uk" href="https://example.org/uk2/"><meta name="robots" content="index,noindex"><script type="application/ld+json">{</script><script src="http://other.example.org/a.js"></script><link rel="stylesheet" href="/a.css"></head><body><h1> </h1><h4>Skip</h4><a href="/pricing"></a><img src="http://example.org/image.jpg"><input></body></html>';
function pairReport($html,$url){return PageReportPipeline::analyze($html,$url)['canonical_factor_report']['factors'];}
$x=pairReport($a,'https://example.org/path/');$y=pairReport($b,'https://example.org/other/?x=1');
const O='OBSERVED', R='NEEDS_REVIEW', N='NOT_MEASURED';
$seen=[];
function controls(array $left,array $right,array $rows,string $source='HTML_ONLY'):void{
 global $seen;
 foreach($rows as $id=>[$field,$first,$second,$state1,$state2]){
  if(isset($seen[$id])||$first===$second)throw new RuntimeException("Invalid pair $id");
  foreach([[$left,$first,$state1],[$right,$second,$state2]] as [$report,$value,$state]){
   $item=$report[$id]??[];
   if(($item['status']??null)!==$state||($item['source']??null)!==$source||
      !array_key_exists($field,$item['evidence']??[])||$item['evidence'][$field]!==$value)
    throw new RuntimeException("$id $field expected ".json_encode([$value,$state])." got ".json_encode([$item['evidence'][$field]??null,$item['status']??null,$item['source']??null]));
  }
  $seen[$id]=true;
 }
}
controls($x,$y,[
 'A03'=>['meta_noindex',false,true,O,R],
 'A07'=>['canonical_link_count',1,0,O,R],
 'A11'=>['http_on_https_candidates',0,2,O,R],
 'A12'=>['url_path','/path/','/other/',O,O],
 'A13'=>['has_query',false,true,O,O],
 'A22'=>['hreflang_entries',1,2,O,R],
 'A23'=>['next_count',1,0,O,O],
 'A24'=>['invalid_json_blocks',0,1,R,R],
 'A27'=>['supplied_page_internal_links',3,1,O,O],
 'A28'=>['unlabelled_form_controls',0,1,O,R],
 'A29'=>['mixed_content_candidates',0,2,O,R],
 'A31'=>['resolved_unique_targets',1,0,O,N],
 'A35'=>['literal_opposition_count',0,2,O,R],
 'B01'=>['title_count',1,0,O,R],
 'B02'=>['description_count',1,0,O,R],
 'B03'=>['empty_h1_count',0,1,O,R],
 'B04'=>['heading_level_jumps',0,1,O,R],
 'B10'=>['visible_word_count_estimate',14,1,O,O],
 'B14'=>['missing_alt_attribute',0,1,O,R],
 'B15'=>['generic_or_opaque_filename_count',0,1,O,R],
 'B16'=>['empty_text_anchors',0,1,O,R],
 'B17'=>['external_links',1,0,O,O],
 'B18'=>['paragraphs',1,0,O,O],
 'B22'=>['sentences_with_4plus_words',2,0,O,N],
 'C07'=>['synchronous_head_scripts',0,1,O,R],
 'C08'=>['stylesheet_references',0,1,O,O],
 'C09'=>['external_script_references',0,1,O,O],
 'C11'=>['webp_src_references',1,0,O,O],
 'C12'=>['lazy_loading_attribute_count',1,0,O,O],
 'C16'=>['supplied_html_bytes',strlen($a),strlen($b),O,O],
 'C19'=>['third_party_script_references',0,1,O,R],
 'C20'=>['selected_resource_url_references_in_markup',1,3,O,O],
 'D05'=>['declared_author_count',1,0,O,R],
 'D07'=>['contact_link_candidates',1,0,O,N],
 'D08'=>['privacy_link_count',1,0,O,N],
 'D09'=>['terms_link_count',1,0,O,N],
 'E01'=>['empty_internal_anchors',0,1,O,R],
 'E17'=>['rel_next_count',1,0,O,N],
 'G14'=>['empty_headings',0,1,O,R],
 'G27'=>['automated_issue_count',0,3,O,R],
 'G30'=>['structural_issue_count',0,1,N,R],
 'H02'=>['cta_label_candidates',2,0,O,N],
 'H10'=>['contact_link_candidates',1,0,O,N],
 'H16'=>['unnamed_links_or_buttons',0,1,O,R],
 'I01'=>['viewport_meta_declarations',1,0,O,R],
 'I02'=>['sentences_with_4plus_words',2,0,O,N],
 'I03'=>['heading_level_jumps',0,1,O,R],
 'I05'=>['unlabelled_form_controls',0,1,O,R],
 'I07'=>['search_control_candidates',1,0,O,N],
 'N10'=>['declared_hreflang_links',1,2,O,R],
 'N11'=>['hreflang_declarations',1,2,O,R],
 'N15'=>['canonical_declarations',1,0,O,R],
]);
$plain=pairReport($a,'http://example.org/path/');
controls($x,$plain,['A10'=>['declared_url_scheme','https','http',O,R]]);
$url='https://example.org/';
$http=static fn($responses)=>HttpFactorEvidence::fromCapture(['source'=>'HTTP_CAPTURE','responses'=>$responses])['factors'];
$ok=$http([['url'=>$url,'status'=>200,'ttfb_ms'=>0]]);
$bad=$http([['url'=>$url,'status'=>302,'headers'=>['Location'=>'/other']],
 ['url'=>$url.'other','status'=>301,'headers'=>['Location'=>'/']],
 ['url'=>$url,'status'=>503,'headers'=>['X-Robots-Tag'=>'noindex']]]);
controls($ok,$bad,[
 'A01'=>['terminal_success',true,false,O,R],
 'A04'=>['potential_restrictions',[],['noindex'],O,R],
 'A08'=>['redirect_hops',0,2,O,O],
 'A09'=>['repeated_url_in_capture',false,true,O,R],
 'A26'=>['error_response_count',0,1,O,R],
 'C04'=>['captured_ttfb_ms',0,null,O,N],
],'HTTP_CAPTURE');
foreach([false,true] as $bad){
 $record=['@context'=>'https://schema.org','@type'=>'Organization','name'=>$bad?'Other':'Example','dateModified'=>$bad?'not-a-date':'2026-01-02','citation'=>$bad?'javascript:invalid':'https://example.org/sources'];
 if($bad)unset($record['name']);
 $label=$bad?'Other':'Example';
 $html='<html><head><title>'.$label.' customer support</title><meta property="og:site_name" content="'.$label.'"><meta property="article:modified_time" content="'.$record['dateModified'].'"><script type="application/ld+json">'.json_encode($record).'</script></head><body>'
 .($bad?'<nav><a href=""></a></nav><form><input type="email" required><button></button></form><h2>Why?</h2>':'<nav></nav><nav aria-label="breadcrumb"><a href="/">Home</a></nav><blockquote cite="https://example.org/source">Text</blockquote><form><input type="email" required name="email" aria-label="Email"><button>Subscribe</button></form><h2>Why?</h2><p>Here is our sample answer for this service and all our customers.</p><h2>How?</h2><p>Use this form to book your visit.</p><a href="/test">Details</a><a href="/about">About</a><a href="/contact">Contact</a>').'</body></html>';
 $f=PageReportPipeline::analyze($html,'https://example.org/page',200,null,'Example')['canonical_factor_report']['factors'];
 $documents[]=$f;
}
controls($documents[0],$documents[1],[
 'B19'=>['nearby_answer_candidates',2,0,O,R],
 'D06'=>['named_organizations',1,0,O,R],
 'D18'=>['invalid_declarations',0,1,O,R],
 'E03'=>['breadcrumb_markup_candidates',1,0,O,N],
 'E04'=>['navigation_elements',2,1,O,O],
 'G09'=>['declared_named_entities',1,0,O,R],
 'G15'=>['matching_title_declarations',1,0,O,R],
 'G16'=>['citation_markup_count',1,0,O,N],
 'G18'=>['timeline_issues',0,1,O,R],
 'H05'=>['required_unlabelled',0,1,O,R],
 'H18'=>['lead_issues',0,1,O,R],
 'I04'=>['nav_faults',0,1,O,R],
 'I06'=>['unlabelled_form_controls',0,1,O,R],
]);
foreach(['<meta property="article:modified_time" content="'.str_repeat('x',65).'">',
 str_repeat('<meta property="article:modified_time" content="2026-01-02">',101)] as $large){
 $f=pairReport(str_replace('</head>',$large.'</head>',$a),$url);
 if($f['D18']['status']!==N||$f['B01']['status']!==O)throw new RuntimeException('Date evidence limit isolation');
}
$schemaTypes=['Organization','LocalBusiness','Product','Offer','AggregateRating','BreadcrumbList','Article','BlogPosting','VideoObject','Recipe','Event','JobPosting','SoftwareApplication','FAQPage','Book'];
function schemaPage(array $list):array{
 $data=['@context'=>'https://schema.org','@graph'=>$list];
 return PageReportPipeline::analyze('<html><head><script type="application/ld+json">'.json_encode($data,JSON_THROW_ON_ERROR).'</script></head><body><h1>Brake disc</h1></body></html>','https://example.org/catalog/disc')['canonical_factor_report']['factors'];
}
$product=['@type'=>'Product','name'=>'Brake disc','description'=>'Steel disc','image'=>'https://example.org/disc.jpg','additionalProperty'=>'Steel','isAccessoryOrSparePartFor'=>'Example car','isVariantOf'=>'Disc group','review'=>'Good','offers'=>['@id'=>'#offer']];
$offer=['@type'=>'Offer','@id'=>'#offer','price'=>15,'priceCurrency'=>'USD','availability'=>'https://schema.org/InStock','hasMerchantReturnPolicy'=>'https://example.org/returns'];
$full=schemaPage(array_map(static fn($t)=>match($t){'Product'=>$product,'Offer'=>$offer,default=>['@type'=>$t]},$schemaTypes));
$minimal=schemaPage([['@type'=>'Product'],['@type'=>'Offer']]);
// A declaration is not evidence of eligibility for a rich search result.
$none=schemaPage([]);
$typeCases=[];
foreach(array_slice($schemaTypes,0,14) as $i=>$type)
 $typeCases[sprintf('L%02d',$i+1)]=['declared_schema_types',[$type],[],O,N];
$typeCases['L15']=['other_declared_types',['Book'],[],O,N];
controls($full,$none,$typeCases);
controls($full,$minimal,[
 'M01'=>['product_name_declarations',1,0,O,R],
 'M02'=>['product_description_declarations',1,0,O,R],
 'M03'=>['product_specification_property_declarations',1,0,O,N],
 'M04'=>['availability_declarations',1,0,O,R],
 'M05'=>['price_declarations',1,0,O,R],
 'M06'=>['product_image_property_declarations',1,0,O,R],
 'M07'=>['review_or_rating_declarations',2,0,O,N],
 'M10'=>['product_variant_property_declarations',1,0,O,N],
 'M16'=>['return_or_warranty_property_declarations',1,0,O,N],
 'M18'=>['availability_declarations',1,0,O,R],
 'M19'=>['compatibility_property_declarations',1,0,O,N],
 'M20'=>['breadcrumb_markup_candidates',1,0,O,N],
 'M21'=>['offers_property_declarations',1,0,O,O],
]);
// These checks must work from ordinary HTML without a rendering capture.
$extras=static fn(string $head,string $body)=>pairReport('<html><head><title>Guide</title>'.$head.'</head><body><h1>Guide</h1>'.$body.'</body></html>','https://example.org/docs/page');
$font='<link rel="preload" as="font" href="a.woff2" crossorigin>';
$extraOk=$extras($font,'<nav><a href="/">Home</a></nav><blockquote cite="/source">Quote</blockquote>');
$extraBad=$extras('<base href="/font/">'.$font.'<link rel="preload" as="font" href="/font/a.woff2">',
 '<nav><a href="/">Home</a><a href="/contact">Home</a></nav><cite>Unlinked</cite>');
$extraAbsent=$extras('', '<template>'.$font.'</template><nav hidden><a href="/">Home</a></nav><div inert><cite>X</cite></div>');
$extraRules=['C15'=>['font_duplicates',0,1,O,R],'D12'=>['citation_unlinked',0,1,O,R],'H11'=>['menu_conflicts',0,1,O,R]];
controls($extraOk,$extraBad,$extraRules);
require_once __DIR__.'/../src/Seo/FactorPresentation.php';
foreach($extraRules as $code=>[$field]){
 if($extraAbsent[$code]['status']!==N||($extraBad[$code]['recommendation']['trigger']??null)!==['field'=>$field,'count'=>1])
  throw new RuntimeException('Unexpected evidence trigger '.$code);
 $advice=[];
 foreach(['en','ru','uk'] as $locale){
  $row=AIVisiory\Seo\FactorPresentation::check(['code'=>$code]+$extraBad[$code],$locale);
  if(empty($row['display_status'])||empty($row['limitation'])||empty($row['recommendation']))throw new RuntimeException('Missing advice '.$code);
  $advice[]=$row['recommendation'];
 }
 if(count(array_unique($advice))!==3)throw new RuntimeException('Untranslated advice '.$code);
}
$article=pairReport('<article><p><a href="/a">Guide</a></p></article>','https://example.org/docs/page');
controls($article,$y,['E14'=>['in_body_paragraphs',1,0,O,O]]);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
$placementAdvice=[];
foreach(['en','uk','ru'] as $locale){
 $input=['html'=>'<html><head><title>Guide</title>'.$font.$font.'</head><body><nav><a href="/a">More</a></nav><cite>Text</cite></body></html>'];
 $work=AIVisiory\ServiceWorkbench\Executor::run('page_seo',$input,1,$locale,['url'=>'https://example.org/docs/page']);
 $placed=array_values(array_filter($work['checks'],static fn($row)=>$row['code']==='E14'));
 if(count($placed)!==1||$placed[0]['status']!==O||$placed[0]['evidence']['in_body_paragraphs']!==0)
  throw new RuntimeException('Invalid placement observation');
 $placementAdvice[]=AIVisiory\Seo\FactorPresentation::check($placed[0],$locale)['recommendation'];
 foreach(array_keys($extraRules) as $code){
  $matches=array_values(array_filter($work['checks'],static fn($row)=>$row['code']===$code));
  if(count($matches)!==1||$matches[0]['status']!==R||$work['detail']['html_factor_observations'][$code]['evidence']!==$matches[0]['evidence'])
   throw new RuntimeException('Workbench mismatch '.$code);
 }
}
if(count(array_unique($placementAdvice))!==3)throw new RuntimeException('Missing E14 translation');
$ghost='<meta name="robots" content="noindex"><img src="/ghost.jpg"><a href="/ghost">Test</a>';
foreach([true,false] as $inert){
 $markup='<html><head><title>Example</title></head><body><h1>Title</h1>'.
     ($inert?'<template><template>'.$ghost.'</template></template>':$ghost).'</body></html>';
 $url='https://example.org/docs/';
 $analysis=PageReportPipeline::analyze($markup,$url);
 $facts=$analysis['canonical_factor_report']['factors'];
 $size=$inert?0:1;
 if($analysis['noindex_meta_detected']!==!$inert||$facts['A03']['evidence']['meta_noindex']!==!$inert
    ||$facts['B14']['evidence']['missing_alt_attribute']!==$size
    ||$facts['A27']['evidence']['supplied_page_internal_links']!==$size)
  throw new RuntimeException('Template changed page diagnostics');
 $work=AIVisiory\ServiceWorkbench\Executor::run('page_seo',['html'=>$markup],1,'ru',['url'=>$url]);
 $checks=array_column($work['checks'],null,'code');
 if($checks['MISSING_ALT_ATTRIBUTE']['evidence']['images']!==$size
    ||$checks['A03']['evidence']['meta_noindex']!==!$inert)throw new RuntimeException('Template leaked into workbench');
}
echo 'PASS '.count($seen).' factor pairs '.implode(',',array_keys($seen))."\n";
