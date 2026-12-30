<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Conservative, evidence-triggered remediation. No outcome guarantees. */
final class FactorRecommendationRules {
 public static function forFactor(string $id,string $status,array $evidence):?array {
  if(in_array($id,['A21','E08'],true)&&($evidence['measurement_version']??null)==='link-response-factors-20261109'&&$status==='NEEDS_REVIEW'&&($evidence['not_found_observations']??0)>0)return self::action('Verify supplied404/410 against current authoritative evidence;review the source link andintended target before correcting it. Access restrictions ormissing captures do notprove a broken link.','not_found_observations',$evidence['not_found_observations']);
  // These signals show that a Schema.org entity exists but no optional field
  // was observed. Keep the factor NOT_MEASURED and present a neutral
  // applicability prompt instead of labelling an optional field as an error.
  $applicability=[
   'M03'=>['product_entities','product_specification_property_declarations','Confirm whether this product type has useful identifiers or specifications to publish; only add values supported by the catalog.'],
   'M07'=>['product_entities','review_or_rating_declarations','No review markup was observed. Confirm whether genuine, policy-compliant review data exists before considering a declaration.'],
   'M10'=>['product_group_entities','product_variant_property_declarations','No variant relationship was observed. Confirm that this catalog has variants before adding variant markup.'],
   'M16'=>['offer_entities','return_or_warranty_property_declarations','No return or warranty declaration was observed. Confirm the published policy and whether offer markup applies before adding it.'],
   'M19'=>['product_entities','compatibility_property_declarations','No compatibility declaration was observed. Confirm whether verified fitment data applies to these products.'],
   'N04'=>['business_entities','address_property_declarations','No address declaration was observed. Confirm whether a verified business address should be published for this entity.'],
   'N12'=>['offer_entities','offer_currency_property_declarations','No price currency declaration was observed. Confirm whether a currency applies to this offer and use the currency shown to customers.'],
  ];
  if($status==='NOT_MEASURED'&&isset($applicability[$id])){
   [$entityField,$propertyField,$message]=$applicability[$id];
   if(is_int($evidence[$entityField]??null)&&$evidence[$entityField]>0
    &&is_int($evidence[$propertyField]??null)&&$evidence[$propertyField]===0)
    return self::applicability($message,$propertyField,0);
  }
  if($status!=='NEEDS_REVIEW')return null;
  if($id==='D18'&&($evidence['measurement_version']??null)==='modified-dates-20261110')foreach(['invalid_declarations','conflicting_values','mixed_precision'] as $field)if(($field==='invalid_declarations'&&is_int($evidence[$field]??null)&&$evidence[$field]>0)||($field!=='invalid_declarations'&&($evidence[$field]??null)===true))return self::action('Review modification-date declarations against the actual editorial history. Resolve invalid dates, conflicting instants or mixed precision only after confirming the intended date, then reanalyze. Do not infer content freshness.',$field,$evidence[$field]);

  if($id==='A14'&&($evidence['measurement_version']??null)==='url-inventory-20261106'&&is_int($evidence['duplicate_occurrences']??null)&&$evidence['duplicate_occurrences']>0)return self::action('Review repeated inventory references and deduplicate the supplied list after confirming request-address equivalence. Do not change redirects, canonicals or indexing policy based on this list alone.','duplicate_occurrences',$evidence['duplicate_occurrences']);
  if($id==='A35'&&is_int($evidence['literal_opposition_count']??null)&&$evidence['literal_opposition_count']>0)return self::action('Review opposing robots directives in overlapping scopes; confirm the intended indexing policy before editing and reanalyze the same supplied HTML.','literal_opposition_count',$evidence['literal_opposition_count']);
  if($id==='A31')foreach(['conflicting_canonical_targets','invalid_canonical_declarations','fragment_declarations'] as $field)if(is_int($evidence[$field]??null)&&$evidence[$field]>0)return self::action('Review canonical declarations against the intended preferred URL, remove confirmed conflicts and validate targets separately, then reanalyze.',$field,$evidence[$field]);
  if($id==='B04'&&is_int($evidence['empty_secondary_headings']??null)&&$evidence['empty_secondary_headings']>0)return self::action('Review empty H2–H6 headings and supply meaningful section labels where applicable.','empty_secondary_headings',$evidence['empty_secondary_headings']);
  $positive=[
   'B01'=>['empty_title_count','Review empty title elements and provide a descriptive page title.'],
   'B02'=>['empty_description_count','Review empty meta descriptions and write a useful summary where appropriate.'],
   'B03'=>['empty_h1_count','Review empty H1 headings and make the main heading meaningful.'],
   'B14'=>['missing_alt_attribute','Review images without alt attributes; use meaningful alt text for informative images and empty alt for decorative images.'],
   'E01'=>['generic_internal_anchors','Review generic internal link anchors and use descriptive link text where appropriate.'],
   'B16'=>['generic_anchors','Review generic internal anchor text and make link purpose understandable in context.'],
   'A24'=>['invalid_json_blocks','Fix invalid JSON-LD syntax and validate structured-data semantics separately.'],
   'A11'=>['http_on_https_candidates','Review HTTP resources referenced on the HTTPS page; verify browser mixed-content behavior.'],
   'A26'=>['error_response_count','Investigate observed HTTP 4xx/5xx responses and correct confirmed failures.'],
   'G09'=>['declared_unnamed_entities','Review typed JSON-LD entities without a name where that property is relevant; validate the schema type and semantics.'],
   'G14'=>['duplicate_heading_texts','Review repeated heading text and make section labels distinct where appropriate.'],
   'B04'=>['heading_level_jumps','Review skipped heading levels for document structure and accessibility.'],
   'A27'=>['invalid_link_references','Review malformed internal link references in the supplied page; target status and crawlability still need a separate check.'],
   'B15'=>['generic_or_opaque_filename_count','Review generic or opaque image filenames and use descriptive names where they help identify image content.'],
   'C07'=>['synchronous_head_scripts','Review synchronous scripts in the document head and defer execution when the page behavior allows it.'],
   'C11'=>['bmp_or_tiff_references','Review BMP/TIFF image references and use an appropriate web image format when quality and browser support allow.'],
   'C19'=>['third_party_script_references','Inventory third-party script references and retain only necessary, approved dependencies.'],
   'G30'=>['structural_issue_count','Review JSON-LD structure findings and validate each declaration against the intended Schema.org type.'],
   'I06'=>['unlabelled_form_controls','Add a programmatic label to each form control and verify keyboard and error-state behavior.'],
  ];
  if(isset($positive[$id])){
   [$field,$message]=$positive[$id];$value=$evidence[$field]??null;
   if(is_int($value)&&$value>0)return self::action($message,$field,$value);
  }
  $missing=[
   'B01'=>['title_count','Add a descriptive title element when the page has none.'],
   'B02'=>['description_count','Consider adding a useful meta description when none is present.'],
   'B03'=>['h1_count','Add a meaningful primary heading if appropriate to the page.'],
  ];
  if(isset($missing[$id])){
   [$field,$message]=$missing[$id];
   if(($evidence[$field]??null)===0)return self::action($message,$field,0);
  }
  if(in_array($id,['B01','B02'],true)){
   $field=$id==='B01'?'title_count':'description_count';
   if(is_int($evidence[$field]??null)&&$evidence[$field]>1)
    return self::action($id==='B01'?'Review multiple title elements; keep a single descriptive HTML title.':'Review multiple meta description declarations; retain one appropriate description.',$field,$evidence[$field]);
  }
  if($id==='B14'&&is_int($evidence['missing_alt_attribute']??null)&&$evidence['missing_alt_attribute']>0)
   return self::action('Inspect images missing alt attributes; add an accessible alternative where appropriate.','missing_alt_attribute',$evidence['missing_alt_attribute']);
  if($id==='E01'&&is_int($evidence['empty_internal_anchors']??null)&&$evidence['empty_internal_anchors']>0)
   return self::action('Review internal links with empty anchor text.','empty_internal_anchors',$evidence['empty_internal_anchors']);
  if($id==='E01'&&is_int($evidence['internal_nofollow']??null)&&$evidence['internal_nofollow']>0)
   return self::action('Review internal nofollow links and whether they are intentional.','internal_nofollow',$evidence['internal_nofollow']);
  if($id==='B16'&&is_int($evidence['empty_text_anchors']??null)&&$evidence['empty_text_anchors']>0)
   return self::action('Review internal links with empty anchor text; provide an accessible link name where appropriate.','empty_text_anchors',$evidence['empty_text_anchors']);
  if($id==='G14'&&is_int($evidence['empty_headings']??null)&&$evidence['empty_headings']>0)
   return self::action('Review empty section headings and give meaningful headings to substantive sections.','empty_headings',$evidence['empty_headings']);
  if($id==='G15'&&($evidence['brand_reference_supplied']??false)===true&&is_array($evidence['nonmatching_title_fields']??null)&&count($evidence['nonmatching_title_fields'])>0)
   return self::action('Review brand-name consistency across the page title and social title declarations against the confirmed brand reference.','nonmatching_title_declarations',count($evidence['nonmatching_title_fields']));
  if($id==='B19'&&is_int($evidence['missing_nearby_answer_candidates']??null)&&$evidence['missing_nearby_answer_candidates']>0)
   return self::action('Review question headings without a nearby answer candidate; provide a clear relevant answer where useful.','missing_nearby_answer_candidates',$evidence['missing_nearby_answer_candidates']);
  if($id==='A24'&&is_int($evidence['structural_issue_count']??null)&&$evidence['structural_issue_count']>0)
   return self::action('Review JSON-LD structural issues (context, type, identifiers or nesting) and validate the markup against the intended schema separately.','structural_issue_count',$evidence['structural_issue_count']);
  if($id==='A03'&&($evidence['meta_noindex']??null)===true)
   return self::action('Verify whether the meta robots noindex directive is intentional; remove it only if the page should be indexed.','meta_noindex',true);
  if($id==='A07'&&($evidence['canonical_link_count']??null)===0)
   return self::action('Review whether this page needs an explicit canonical declaration; validate the preferred URL before adding one.','canonical_link_count',0);
  if($id==='A10'&&($evidence['declared_url_scheme']??null)==='http')
   return self::action('Check whether HTTPS is available and whether the HTTP URL redirects safely to it.','declared_url_scheme','http');
  if($id==='C07'&&is_int($evidence['head_stylesheet_references']??null)&&$evidence['head_stylesheet_references']>0)
   return self::action('Review critical CSS delivery and stylesheet loading order with a browser performance trace before changing the page.','head_stylesheet_references',$evidence['head_stylesheet_references']);
  if(in_array($id,['A28','G27','H16','I05'],true)&&is_int($evidence['automated_issue_count']??null)&&$evidence['automated_issue_count']>0)
   return self::action('Review the detected markup accessibility hints, then confirm the page with keyboard, screen-reader and rendered-visual checks.','automated_issue_count',$evidence['automated_issue_count']);
  // Commercial and international markup observations are presence checks only.
  // Recommendations target missing declarations, never claim that live catalog
  // data, legal policy, translations, or rich-result eligibility were verified.
  $markupRules=[
   'M01'=>['product_entities','product_name_declarations','Add a meaningful name to each relevant Product declaration, then compare it with the visible product title.'],
   'M02'=>['product_entities','product_description_declarations','Add a useful description to each relevant Product declaration and verify it matches visible product content.'],
   'M04'=>['offer_entities','availability_declarations','Declare availability for each relevant Offer only when it reflects the actual inventory source; verify freshness separately.'],
   'M05'=>['offer_entities','price_declarations','Review Offer price and priceCurrency declarations against the visible market price and checkout totals.'],
   'M06'=>['product_entities','product_image_property_declarations','Add representative image declarations to relevant Product entities and verify that the referenced images are accessible.'],
   'M18'=>['offer_entities','availability_declarations','Review missing Offer availability declarations against the authoritative inventory source.'],
   'N05'=>['local_business_entities','opening_hours_property_declarations','Add accurate opening hours to relevant LocalBusiness declarations, including the correct timezone and holiday handling.'],
   'N06'=>['local_business_entities','category_property_declarations','Review whether an accurate business category is available for the LocalBusiness declaration.'],
  ];
  if(isset($markupRules[$id])){
   [$entityField,$propertyField,$message]=$markupRules[$id];
   if(is_int($evidence[$entityField]??null)&&$evidence[$entityField]>0
    &&is_int($evidence[$propertyField]??null)&&$evidence[$propertyField]===0)
    return self::action($message,$propertyField,0);
  }
  if($id==='M03'&&is_int($evidence['product_entities']??null)&&$evidence['product_entities']>0
   &&is_int($evidence['product_specification_property_declarations']??null)&&$evidence['product_specification_property_declarations']===0)
   return self::action('Review whether relevant product identifiers or specifications should be declared; include only accurate values supported by the catalog.','product_specification_property_declarations',0);
  if($id==='M07'&&is_int($evidence['product_entities']??null)&&$evidence['product_entities']>0
   &&is_int($evidence['review_or_rating_declarations']??null)&&$evidence['review_or_rating_declarations']===0)
   return self::action('No review or rating declaration was observed; add review markup only when genuine, policy-compliant review data exists.','review_or_rating_declarations',0);
  if($id==='M10'&&is_int($evidence['product_entities']??null)&&$evidence['product_entities']>0
   &&is_int($evidence['product_variant_property_declarations']??null)&&$evidence['product_variant_property_declarations']===0)
   return self::action('Review whether this catalog has product variants that need explicit relationships; do not add variant markup when it does not apply.','product_variant_property_declarations',0);
  if($id==='M16'&&is_int($evidence['offer_entities']??null)&&$evidence['offer_entities']>0
   &&is_int($evidence['return_or_warranty_property_declarations']??null)&&$evidence['return_or_warranty_property_declarations']===0)
   return self::action('Review whether accurate return or warranty terms should be declared for these offers; keep markup consistent with the published policy.','return_or_warranty_property_declarations',0);
  if($id==='M19'&&is_int($evidence['product_entities']??null)&&$evidence['product_entities']>0
   &&is_int($evidence['compatibility_property_declarations']??null)&&$evidence['compatibility_property_declarations']===0)
   return self::action('If these products have compatibility relationships, declare them only from verified fitment data.','compatibility_property_declarations',0);
  if($id==='M21'&&is_int($evidence['product_entities']??null)&&$evidence['product_entities']>0
   &&is_int($evidence['offers_property_declarations']??null)&&$evidence['offers_property_declarations']===0
   &&is_int($evidence['offer_entities']??null)&&$evidence['offer_entities']===0)
   return self::action('Review whether this Product page supports a purchase offer; add Offer markup only when the price and transaction details are accurate.','offers_property_declarations',0);
  if($id==='H13'&&is_int($evidence['product_entities']??null)&&$evidence['product_entities']>0
   &&is_int($evidence['product_name_declarations']??null)&&is_int($evidence['product_description_declarations']??null)
   &&is_int($evidence['product_image_declarations']??null)
   &&($evidence['product_name_declarations']+$evidence['product_description_declarations']+$evidence['product_image_declarations'])===0)
   return self::action('Review whether the Product declaration can include accurate name, description and image properties that match visible page content.','product_content_property_declarations',0);
  if($id==='N04'&&is_int($evidence['business_entities']??null)&&$evidence['business_entities']>0
   &&is_int($evidence['address_property_declarations']??null)&&$evidence['address_property_declarations']===0)
   return self::action('Review whether an address belongs in this business declaration; publish only a verified address appropriate for the business.','address_property_declarations',0);
  if($id==='N10'&&is_int($evidence['declared_hreflang_links']??null)&&$evidence['declared_hreflang_links']>0
   &&is_int($evidence['declaration_issues']??null)&&$evidence['declaration_issues']>0)
   return self::action('Correct the detected hreflang declaration issues, then verify reciprocal links and target language pages separately.','declaration_issues',$evidence['declaration_issues']);
  if($id==='N11'&&($evidence['html_lang']??null)===null)
   return self::action('Add a valid lang attribute to the HTML root that matches the page’s primary language.','html_lang',0);
  if($id==='N11'&&is_string($evidence['html_lang']??null)&&!preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/i',$evidence['html_lang']))
   return self::action('Correct the HTML lang value to a valid language tag and verify it matches the visible page language.','html_lang',$evidence['html_lang']);
  if($id==='N12'&&is_int($evidence['offer_entities']??null)&&$evidence['offer_entities']>0
   &&is_int($evidence['offer_currency_property_declarations']??null)&&$evidence['offer_currency_property_declarations']===0)
   return self::action('Declare the correct ISO currency code for each relevant Offer and compare it with the visible price.','offer_currency_property_declarations',0);
  if($id==='N15'&&is_int($evidence['canonical_declarations']??null)&&is_int($evidence['hreflang_declarations']??null)
   &&($evidence['canonical_declarations']!==1||((int)($evidence['declaration_issues']??0)>0)))
   return self::action('Review canonical and hreflang declarations for this page, then verify regional targets and reciprocal links across pages.','canonical_declarations',$evidence['canonical_declarations']);
  if($id==='I01'&&is_int($evidence['viewport_meta_declarations']??null)&&$evidence['viewport_meta_declarations']===0)
   return self::action('Add a standard viewport declaration, then verify responsive layout, zoom and overflow in a browser.','viewport_meta_declarations',0);
  if(in_array($id,['C15','D12','H11'],true)){
   require_once __DIR__.'/PageElements.php';
   $fields=match($id){
    'C15'=>['font_bad_urls','font_duplicates','font_cors_review'],
    'D12'=>['citation_unlinked'],
    'H11'=>['menu_missing_names','menu_conflicts','menu_vague'],
   };
   foreach($fields as $field)if(is_int($evidence[$field]??null)&&$evidence[$field]>0)
    return self::action(PageElements::texts('en')[$id],$field,$evidence[$field]);
  }
  if($id==='A29'){
   $rules=[
    'mixed_content_candidates'=>'Review HTTP resource references on this HTTPS page and confirm the browser behavior.',
    'http_form_actions_on_https'=>'Change HTTP form actions to a secure same-origin endpoint after confirming the intended destination.',
    'password_forms_not_post'=>'Use a secure POST flow for password forms and verify the server-side authentication design.'
   ];
   foreach($rules as $field=>$message)if(is_int($evidence[$field]??null)&&$evidence[$field]>0)return self::action($message,$field,$evidence[$field]);
  }
  return null;
 }
 private static function action(string $message,string $field,int|bool|string $value):array {
  return ['type'=>'EVIDENCE_BASED_REVIEW','text'=>$message,'claim'=>'REVIEW_REQUIRED','priority'=>'UNASSESSED','trigger'=>['field'=>$field,'count'=>$value]];
 }
 private static function applicability(string $message,string $field,int $value):array {
  return ['type'=>'REVIEW_APPLICABILITY','text'=>$message,'claim'=>'UNVERIFIED','priority'=>'UNASSESSED','trigger'=>['field'=>$field,'count'=>$value]];
 }
}
