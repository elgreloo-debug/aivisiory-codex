<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

/**
 * Page-local evidence for factors that can be described from supplied HTML.
 * This deliberately never treats markup as proof of browser behavior, search
 * visibility, user outcomes, third-party availability or legal/security status.
 */
final class MarkupFactorEvidence {
 public const VERSION='markup-factor-evidence-20261105';
 public const WORKBENCH_SCHEMA_FACTORS=['L01','L02','L03','L04','L05','L06','L07','L08','L09','L10','L11','L12','L13','L14','L15','M01','M02','M03','M04','M05','M06','M07','M10','M16','M18','M19','M20','M21','H13','N04','N05','N06','N12','G30'];
 public static function fromSignals(array $signals):array {
  if(($signals['source']??null)!=='HTML_ONLY')throw new \InvalidArgumentException('HTML_EVIDENCE_REQUIRED');
  $markup=self::object($signals,'markup_observations');
  $images=self::object($signals,'images');
  $links=self::object($signals,'links');
  $pagination=is_array($signals['pagination_links']??null)?$signals['pagination_links']:null;
  $schema=self::object($signals,'structured_data');
  $diagnostics=self::object($signals,'structured_data_diagnostics');
  $propertyPresence=is_array($diagnostics['property_presence_by_type']??null)?$diagnostics['property_presence_by_type']:[];
  $entityCounts=is_array($diagnostics['entity_counts_by_type']??null)?$diagnostics['entity_counts_by_type']:[];
  $hasEntity=static fn(string $type):bool=>is_int($entityCounts[$type]??null)&&$entityCounts[$type]>0;
  $propertyCount=static fn(string $type,string $property):int=>is_int($propertyPresence[$type][$property]??null)?$propertyPresence[$type][$property]:0;
  $types=is_array($schema['types']??null)?array_values(array_filter($schema['types'],'is_string')):[];
  $items=[];
  $add=static function(string $id,string $status,array $evidence,string $limitation)use(&$items):void {
   $items[$id]=['factor_id'=>$id,'status'=>$status,'source'=>'HTML_ONLY','evidence'=>$evidence,'limitation'=>$limitation];
  };
  $n=static fn(array $a,string $key):?int=>is_int($a[$key]??null)&&$a[$key]>=0?$a[$key]:null;
  $markupAvailable=($markup['source']??null)==='SUPPLIED_HTML_MARKUP_ONLY';
  $internal=$n($links,'internal');$invalid=$n($links,'invalid');
  $add('A27',$internal===null||$invalid===null?'NOT_MEASURED':'OBSERVED',
   ['supplied_page_internal_links'=>$internal,'invalid_page_link_references'=>$invalid,'targets_fetched'=>false],
   'Page-local link references only; target responses, crawl discovery, site graph and indexability were not checked.');
  $missingAlt=$n($images,'missing_alt_attribute');$unlabelled=$markupAvailable?$n($markup,'unlabelled_control_count'):null;$unnamed=$markupAvailable?$n($markup,'unnamed_interactive_count'):null;
  $accessIssues=($missingAlt??0)+($unlabelled??0)+($unnamed??0);
  $accessValid=$missingAlt!==null&&$unlabelled!==null&&$unnamed!==null;
  $accessStatus=!$accessValid?'NOT_MEASURED':($accessIssues>0?'NEEDS_REVIEW':'OBSERVED');
  $accessEvidence=['images_missing_alt_attribute'=>$missingAlt,'unlabelled_form_controls'=>$unlabelled,'unnamed_links_or_buttons'=>$unnamed,'automated_issue_count'=>$accessIssues];
  foreach(['A28','G27','H16','I05'] as $id)$add($id,$accessStatus,$accessEvidence,'Detectable HTML accessibility hints only; no rendered, keyboard, screen-reader, contrast, motion, or WCAG conformance review.');

  $mixed=$n(self::object($signals,'transport_hints'),'mixed_content_candidates');
  $insecure=$markupAvailable?$n($markup,'insecure_form_action_count'):null;
  $passwordGet=$markupAvailable?$n($markup,'password_form_without_post_count'):null;
  $securityValid=$mixed!==null&&$insecure!==null&&$passwordGet!==null;
  $securityIssues=($mixed??0)+($insecure??0)+($passwordGet??0);
  $add('A29',!$securityValid?'NOT_MEASURED':($securityIssues>0?'NEEDS_REVIEW':'OBSERVED'),
   ['mixed_content_candidates'=>$mixed,'http_form_actions_on_https'=>$insecure,'password_forms_not_post'=>$passwordGet],
   'Markup risk hints only; response headers, TLS, server configuration, exploitable security and complete SEO security posture were not tested.');

  $imageTotal=$n($images,'total');$genericNames=$markupAvailable?$n($markup,'generic_image_filename_count'):null;
  $add('B15',$imageTotal===null||$genericNames===null?'NOT_MEASURED':($imageTotal===0?'NOT_MEASURED':($genericNames>0?'NEEDS_REVIEW':'OBSERVED')),
   ['image_count'=>$imageTotal,'generic_or_opaque_filename_count'=>$genericNames],
   'Filename heuristic only; image relevance, descriptive quality and search performance require human/context review.');

  $blockingScripts=$markupAvailable?$n($markup,'head_blocking_script_count'):null;
  $blockingStyles=$markupAvailable?$n($markup,'head_stylesheet_reference_count'):null;
  $add('C07',$blockingScripts===null||$blockingStyles===null?'NOT_MEASURED':(($blockingScripts+$blockingStyles)>0?'NEEDS_REVIEW':'OBSERVED'),
   ['synchronous_head_scripts'=>$blockingScripts,'head_stylesheet_references'=>$blockingStyles],
   'Potential render-blocking references in supplied markup; no CSS media evaluation beyond basic print exclusion, waterfall, rendering or performance trace.');
  $styleRefs=$markupAvailable?$n($markup,'stylesheet_reference_count'):null;
  $inlineStyles=$n(self::object($signals,'resource_hints'),'inline_styles');
  $add('C08',$styleRefs===null||$inlineStyles===null?'NOT_MEASURED':'OBSERVED',
   ['stylesheet_references'=>$styleRefs,'inline_style_blocks'=>$inlineStyles],
   'Reference counts only; CSS size, minification, unused rules and visual output were not measured.');
  $externalScripts=$markupAvailable?$n($markup,'script_external_count'):null;
  $inlineScripts=$markupAvailable?$n($markup,'script_inline_count'):null;
  $add('C09',$externalScripts===null||$inlineScripts===null?'NOT_MEASURED':'OBSERVED',
   ['external_script_references'=>$externalScripts,'inline_script_blocks'=>$inlineScripts],
   'Reference counts only; execution cost, bundle size, long tasks, errors and behavior were not measured.');
  $legacyFormats=$markupAvailable?$n($markup,'legacy_image_format_count'):null;
  $add('C11',$legacyFormats===null?'NOT_MEASURED':($legacyFormats>0?'NEEDS_REVIEW':'OBSERVED'),
   ['modern_srcset_count'=>$markupAvailable?$n($markup,'modern_srcset_count'):null,'bmp_or_tiff_references'=>$legacyFormats,'webp_src_references'=>$markupAvailable?$n($markup,'webp_src_count'):null,'avif_src_references'=>$markupAvailable?$n($markup,'avif_src_count'):null,'modern_picture_type_declarations'=>$markupAvailable?$n($markup,'modern_picture_type_count'):null],
   'Supplied src extensions, simple srcset candidates and picture MIME declarations only; no content negotiation, full srcset parsing, actual media type, bytes, compression or visual quality verification.');
  $lazy=$n($images,'lazy_loaded');
  $add('C12',$imageTotal===null||$lazy===null?'NOT_MEASURED':($imageTotal===0?'NOT_MEASURED':'OBSERVED'),
   ['image_count'=>$imageTotal,'lazy_loading_attribute_count'=>$lazy],
   'HTML loading attributes only; above-the-fold placement and actual loading behavior were not observed.');
  $htmlBytes=$markupAvailable?$n($markup,'html_bytes'):null;
  $add('C16',$htmlBytes===null?'NOT_MEASURED':'OBSERVED',['supplied_html_bytes'=>$htmlBytes],
   'Supplied document bytes only; transferred/compressed HTML, CSS, JavaScript, images and total page weight are not measured.');
  $thirdParty=$markupAvailable?$n($markup,'third_party_script_count'):null;
  $add('C19',$thirdParty===null?'NOT_MEASURED':($thirdParty>0||($markup['unresolved_script_count']??0)>0?'NEEDS_REVIEW':'OBSERVED'),
   ['unresolved_script_count'=>$markupAvailable?$n($markup,'unresolved_script_count'):null,'third_party_script_references'=>$thirdParty],
   'Host comparison for script URLs in supplied HTML only; privacy, runtime calls, dependencies and actual third-party behavior were not reviewed.');
  $requestRefs=$markupAvailable?$n($markup,'resource_reference_count'):null;
  $add('C20',$requestRefs===null?'NOT_MEASURED':'OBSERVED',['selected_resource_url_references_in_markup'=>$requestRefs],
   'Selected URL-bearing HTML elements only; no CSS URLs, complete srcset parsing, browser request log, redirects, caching or network waterfall.');

  $contact=$markupAvailable?$n($markup,'contact_link_count'):null;
  $add('D07',$contact===null?'NOT_MEASURED':($contact>0?'OBSERVED':'NOT_MEASURED'),['contact_link_candidates'=>$contact],
   'Contact link declaration only; contact validity, response, ownership and business identity are not verified.');
  foreach([['D08','privacy_link_count'],['D09','terms_link_count']] as [$id,$field]){
   $count=$markupAvailable?$n($markup,$field):null;
   $add($id,$count===null?'NOT_MEASURED':($count>0?'OBSERVED':'NOT_MEASURED'),[$field=>$count],
    'A matching link in the supplied page only; destination content, legal completeness and applicability were not reviewed.');
  }
  $crumbs=$markupAvailable?$n($markup,'breadcrumb_markup_count'):null;
  $add('E03',$crumbs===null?'NOT_MEASURED':($crumbs>0?'OBSERVED':'NOT_MEASURED'),['breadcrumb_markup_candidates'=>$crumbs],
   'Breadcrumb markup or JSON-LD declaration only; correctness, destination hierarchy and usability were not verified.');
  $nav=$markupAvailable?$n($markup,'navigation_count'):null;
  $add('E04',$nav===null||$nav===0?'NOT_MEASURED':'OBSERVED',['navigation_elements'=>$nav],
   'Navigation element count only; hierarchy clarity, keyboard use and destination coverage were not assessed.');
  $prev=is_array($pagination)&&!array_key_exists('prev',$pagination)?[]:($pagination['prev']??null);
  $next=is_array($pagination)&&!array_key_exists('next',$pagination)?[]:($pagination['next']??null);
  $prevCount=is_array($prev)?count($prev):null;$nextCount=is_array($next)?count($next):null;
  $add('E17',$prevCount===null||$nextCount===null?'NOT_MEASURED':(($prevCount+$nextCount)>0?'OBSERVED':'NOT_MEASURED'),
   ['rel_prev_count'=>$prevCount,'rel_next_count'=>$nextCount],
   'Declared rel=prev/next only; the user-visible pagination links and page sequence were not checked.');

  $formCount=$markupAvailable?$n($markup,'form_count'):null;$controlCount=$markupAvailable?$n($markup,'form_control_count'):null;$required=$markupAvailable?$n($markup,'required_control_count'):null;
  $missingRequired=$markupAvailable?$n($markup,'required_unlabelled'):null;
  $outside=array_key_exists('required_outside_forms',$markup)?$n($markup,'required_outside_forms'):0;
  $scope=$outside?['required_outside_forms'=>$outside]:[];
  $known=$formCount!==null&&$controlCount&&$outside!==null&&$outside<=$controlCount
   &&($formCount>0||$outside===$controlCount)&&(!$outside||($required!==null&&$outside<=$required&&$required<=$controlCount));
  $add('H05',!$known||$required===null||$missingRequired===null||$missingRequired>$required||$required>$controlCount?'NOT_MEASURED':($missingRequired?'NEEDS_REVIEW':'OBSERVED'),
   $scope+['form_count'=>$formCount,'visible_control_count'=>$controlCount,'required_control_count'=>$required,'required_unlabelled'=>$missingRequired],
   'Form field counts only; completion friction, validation behavior, abandonment and conversion were not measured.');
  $barriers=$markupAvailable?$n($markup,'contact_barriers'):null;
  $add('H10',!$contact||$barriers===null||$barriers>$contact?'NOT_MEASURED':($barriers?'NEEDS_REVIEW':'OBSERVED'),
   ['contact_link_candidates'=>$contact,'contact_barriers'=>$barriers],
   'Contact links only; availability, accessibility in rendered layouts and response time are not verified.');
  $unlabelled=$markupAvailable?$n($markup,'form_missing_labels'):null;
  $add('I06',!$known||$unlabelled===null||$unlabelled>$controlCount?'NOT_MEASURED':($unlabelled?'NEEDS_REVIEW':'OBSERVED'),
   $scope+['form_count'=>$formCount,'form_control_count'=>$controlCount,'unlabelled_form_controls'=>$unlabelled],
   'Static label association check only; form behavior, error handling, keyboard flow and task completion were not tested.');
  $viewportCount=$markupAvailable?$n($markup,'viewport_meta_count'):null;
  $add('I01',$viewportCount===null?'NOT_MEASURED':($viewportCount>0?'OBSERVED':'NEEDS_REVIEW'),
   ['viewport_meta_declarations'=>$viewportCount],
   'A viewport declaration is only a mobile-rendering hint; responsive layout, zoom, overflow and mobile performance require browser/device checks.');
  $searchControls=$markupAvailable?$n($markup,'search_control_count'):null;
  $filterControls=$markupAvailable?$n($markup,'filter_control_count'):null;
  $discovery=$markupAvailable?$n($markup,'discovery_unlabelled'):null;
  $add('I07',$discovery===null||$discovery>$searchControls+$filterControls||$searchControls===null||$filterControls===null?'NOT_MEASURED':(($searchControls+$filterControls)>0?($discovery?'NEEDS_REVIEW':'OBSERVED'):'NOT_MEASURED'),
   ['search_control_candidates'=>$searchControls,'filter_control_candidates'=>$filterControls,'discovery_unlabelled'=>$discovery],
   'Input type/name hints only; actual search, filtering, result quality and keyboard use were not exercised.');
  $ctaCandidates=$markupAvailable?$n($markup,'cta_candidate_count'):null;
  $inactive=$markupAvailable?$n($markup,'inactive_ctas'):null;
  $add('H02',$ctaCandidates===null||$inactive===null?'NOT_MEASURED':($ctaCandidates?'OBSERVED':($inactive?'NEEDS_REVIEW':'NOT_MEASURED')),
   ['cta_label_candidates'=>$ctaCandidates,'inactive_ctas'=>$inactive],
   'Text and button candidates only; visual prominence, placement and conversion behavior require rendered user-flow review.');
  $leads=$markupAvailable?$n($markup,'lead_forms'):null;
  $issues=$markupAvailable?$n($markup,'lead_issues'):null;
  $add('H18',!$leads||$leads>$formCount||$issues===null||$issues>$leads?'NOT_MEASURED':($issues?'NEEDS_REVIEW':'OBSERVED'),
   ['lead_forms'=>$leads,'lead_issues'=>$issues],
   'Email or telephone fields outside search and password forms only. Intent, submissions and CRM delivery are unverified.');

  $schemaIssues=is_array($diagnostics['issues']??null)?count($diagnostics['issues']):null;
  $schemaBlocks=$n($diagnostics,'blocks');$schemaEntities=$n($diagnostics,'entities');
  $add('G30',$schemaIssues===null||$schemaBlocks===null||$schemaEntities===null?'NOT_MEASURED':($schemaBlocks===0?'NOT_MEASURED':($schemaIssues>0?'NEEDS_REVIEW':'OBSERVED')),
   ['jsonld_blocks'=>$schemaBlocks,'typed_entities'=>$schemaEntities,'structural_issue_count'=>$schemaIssues],
   'Local JSON-LD structure signals only; semantic validity, factual accuracy and search or AI eligibility are not established.');

  $schemaMap=[
   'L01'=>['Organization','Corporation'],'L02'=>['LocalBusiness'],'L03'=>['Product'],'L04'=>['Offer'],
   'L05'=>['AggregateRating'],'L06'=>['BreadcrumbList'],'L07'=>['Article'],'L08'=>['BlogPosting'],
   'L09'=>['VideoObject'],'L10'=>['Recipe'],'L11'=>['Event'],'L12'=>['JobPosting'],
   'L13'=>['SoftwareApplication'],'L14'=>['FAQPage']
  ];
  foreach($schemaMap as $id=>$typesForFactor){
   $found=array_values(array_filter($types,static fn(string $type):bool=>in_array(preg_replace('~^https?://schema\\.org/~i','',$type),$typesForFactor,true)));
   $add($id,$found?'OBSERVED':'NOT_MEASURED',['declared_schema_types'=>$found,'jsonld_blocks'=>$schema['blocks']??null],
    'Declared JSON-LD type only; applicability, property completeness, schema semantics and rich-result eligibility are not confirmed.');
  }
  $known=array_merge(...array_values($schemaMap));$other=array_values(array_filter($types,static fn(string $type):bool=>!in_array(preg_replace('~^https?://schema\\.org/~i','',$type),$known,true)));
  $add('L15',$other?'OBSERVED':'NOT_MEASURED',['other_declared_types'=>array_slice($other,0,20),'other_type_count'=>count($other)],
   'Other declared types only; whether any type is appropriate or complete for this page is not assessed.');

  $product=$hasEntity('Product');$productGroup=$hasEntity('ProductGroup');$offer=$hasEntity('Offer');
  $productNames=$propertyCount('Product','name');$productDescriptions=$propertyCount('Product','description');
  $productImages=$propertyCount('Product','image');$productOffers=$propertyCount('Product','offers');
  $productSpecCount=$propertyCount('Product','additionalProperty')+$propertyCount('Product','sku')+$propertyCount('Product','gtin')+
   $propertyCount('Product','gtin8')+$propertyCount('Product','gtin12')+$propertyCount('Product','gtin13')+$propertyCount('Product','gtin14');
  $priceCount=$propertyCount('Offer','price');$currencyCount=$propertyCount('Offer','priceCurrency');
  $availabilityCount=$propertyCount('Offer','availability');
  $add('M01',!$product?'NOT_MEASURED':($productNames>0?'OBSERVED':'NEEDS_REVIEW'),
   ['product_entities'=>$entityCounts['Product']??0,'product_name_declarations'=>$productNames],
   'Product JSON-LD declaration only; product-page suitability, visible content and merchant feed consistency were not checked.');
  $add('M02',!$product?'NOT_MEASURED':($productDescriptions>0?'OBSERVED':'NEEDS_REVIEW'),
   ['product_entities'=>$entityCounts['Product']??0,'product_description_declarations'=>$productDescriptions],
   'Product description property presence only; uniqueness, factual accuracy, usefulness and page visibility were not verified.');
  $add('M03',!$product?'NOT_MEASURED':($productSpecCount>0?'OBSERVED':'NOT_MEASURED'),
   ['product_entities'=>$entityCounts['Product']??0,'product_specification_property_declarations'=>$productSpecCount],
   'Identifier/specification property candidates only; specification completeness and compatibility truth were not assessed.');
  $add('M04',!$product&&!$offer?'NOT_MEASURED':($availabilityCount>0?'OBSERVED':($offer?'NEEDS_REVIEW':'NOT_MEASURED')),
   ['offer_entities'=>$entityCounts['Offer']??0,'availability_declarations'=>$availabilityCount],
   'Availability property presence only; live stock, fulfillment and Merchant Center consistency were not verified.');
  $add('M05',!$offer?'NOT_MEASURED':($priceCount>0&&$currencyCount>0?'OBSERVED':'NEEDS_REVIEW'),
   ['offer_entities'=>$entityCounts['Offer']??0,'price_declarations'=>$priceCount,'currency_declarations'=>$currencyCount],
   'Offer price/currency declarations only; visible price agreement, currency conversion, taxes and checkout totals were not checked.');
  $add('M06',!$product?'NOT_MEASURED':($productImages>0?'OBSERVED':'NEEDS_REVIEW'),
   ['product_entities'=>$entityCounts['Product']??0,'product_image_property_declarations'=>$productImages,'page_images'=>$imageTotal],
   'Product image declaration and page image counts only; image quality, relevance, accessibility and fetching were not assessed.');
  $reviewDeclarations=$propertyCount('Product','aggregateRating')+$propertyCount('Product','review')+
   ($entityCounts['AggregateRating']??0);
  $add('M07',$reviewDeclarations>0?'OBSERVED':(!$product?'NOT_MEASURED':'NOT_MEASURED'),
   ['product_entities'=>$entityCounts['Product']??0,'review_or_rating_declarations'=>$reviewDeclarations],
   'Review markup declaration only; review authenticity, policy compliance and customer sentiment were not verified.');
  $variantDeclarations=$propertyCount('Product','hasVariant')+$propertyCount('Product','isVariantOf')+
   $propertyCount('ProductGroup','hasVariant')+$propertyCount('ProductGroup','variesBy');
  $add('M10',$variantDeclarations>0?'OBSERVED':(!$product&&!$productGroup?'NOT_MEASURED':'NOT_MEASURED'),
   ['product_entities'=>$entityCounts['Product']??0,'product_group_entities'=>$entityCounts['ProductGroup']??0,'product_variant_property_declarations'=>$variantDeclarations],
   'Variant property presence only; catalog variant relationships and canonical URL behavior were not checked.');
  $returnDeclarations=$propertyCount('Offer','hasMerchantReturnPolicy')+$propertyCount('Offer','warranty')+
   $propertyCount('Product','warranty');
  $add('M16',$returnDeclarations>0?'OBSERVED':'NOT_MEASURED',
   ['product_entities'=>$entityCounts['Product']??0,'offer_entities'=>$entityCounts['Offer']??0,'return_or_warranty_property_declarations'=>$returnDeclarations],
   'Return/warranty markup candidates only; policy text, legal validity and actual fulfillment were not reviewed.');
  $add('M18',!$offer?'NOT_MEASURED':($availabilityCount>0?'OBSERVED':'NEEDS_REVIEW'),
   ['offer_entities'=>$entityCounts['Offer']??0,'availability_declarations'=>$availabilityCount],
   'Availability property presence only; inventory freshness and live stock correctness require a connected source.');
  $compatibility=$propertyCount('Product','isAccessoryOrSparePartFor')+$propertyCount('Product','isConsumableFor');
  $add('M19',$compatibility>0?'OBSERVED':(!$product?'NOT_MEASURED':'NOT_MEASURED'),
   ['product_entities'=>$entityCounts['Product']??0,'compatibility_property_declarations'=>$compatibility],
   'Compatibility-related property presence only; fitment accuracy and supported vehicle/product coverage were not validated.');
  $catalogNav=$n($markup,'navigation_count');$breadcrumbCount=$n($markup,'breadcrumb_markup_count');
  $add('M20',$catalogNav===null||$breadcrumbCount===null?'NOT_MEASURED':(($catalogNav+$breadcrumbCount)>0?'OBSERVED':'NOT_MEASURED'),
   ['navigation_elements'=>$catalogNav,'breadcrumb_markup_candidates'=>$breadcrumbCount,'product_schema_entities'=>$entityCounts['Product']??0],
   'Page navigation and breadcrumb declarations only; complete catalog hierarchy and category coverage were not crawled.');
  $add('M21',!$product?'NOT_MEASURED':($productOffers>0||$offer?'OBSERVED':'NEEDS_REVIEW'),
   ['product_entities'=>$entityCounts['Product']??0,'offers_property_declarations'=>$productOffers,'offer_entities'=>$entityCounts['Offer']??0],
   'Product/Offer markup hints only; transactional intent, visible purchase controls and actual checkout were not tested.');
  $add('H13',!$product?'NOT_MEASURED':(($productNames+$productDescriptions+$productImages+$productSpecCount)>0?'OBSERVED':'NEEDS_REVIEW'),
   ['product_entities'=>$entityCounts['Product']??0,'product_name_declarations'=>$productNames,'product_description_declarations'=>$productDescriptions,'product_image_declarations'=>$productImages,'product_specification_property_declarations'=>$productSpecCount],
   'Declared product fields only; visible accuracy, completeness, variants, availability and user comprehension were not verified.');
  $localBusiness=$hasEntity('LocalBusiness');$organization=$hasEntity('Organization')||$hasEntity('Corporation');
  $addressDeclarations=$propertyCount('LocalBusiness','address')+$propertyCount('Organization','address')+$propertyCount('Corporation','address');
  $hoursDeclarations=$propertyCount('LocalBusiness','openingHours')+$propertyCount('LocalBusiness','openingHoursSpecification');
  $categoryDeclarations=$propertyCount('LocalBusiness','additionalType');
  $add('N04',$addressDeclarations>0?'OBSERVED':'NOT_MEASURED',
   ['business_entities'=>($entityCounts['LocalBusiness']??0)+($entityCounts['Organization']??0)+($entityCounts['Corporation']??0),'address_property_declarations'=>$addressDeclarations],
   'Address property presence only; real-world location, consistency, privacy and service-area validity were not verified.');
  $add('N05',!$localBusiness?'NOT_MEASURED':($hoursDeclarations>0?'OBSERVED':'NEEDS_REVIEW'),
   ['local_business_entities'=>$entityCounts['LocalBusiness']??0,'opening_hours_property_declarations'=>$hoursDeclarations],
   'Declared business hours only; timezone, holiday schedules and actual opening status were not checked.');
  $add('N06',!$localBusiness?'NOT_MEASURED':($categoryDeclarations>0?'OBSERVED':'NOT_MEASURED'),
   ['local_business_entities'=>$entityCounts['LocalBusiness']??0,'category_property_declarations'=>$categoryDeclarations],
   'additionalType property presence only; Google Business Profile category and local ranking were not checked.');
  $hreflangEvidence=self::object($signals,'international_seo_evidence');
  $hreflangCount=$n($hreflangEvidence,'hreflang_count');$hreflangIssues=is_array($hreflangEvidence['issues']??null)?count($hreflangEvidence['issues']):null;
  $hreflangOnlyIssues=$hreflangIssues===null?null:count(array_intersect($hreflangEvidence['issues'],['INVALID_HREFLANG_ENTRY','INVALID_LANGUAGE_TAG','INVALID_HREFLANG_URL','DUPLICATE_HREFLANG_LANGUAGE']));
  $add('N10',$hreflangCount===null||$hreflangOnlyIssues===null?'NOT_MEASURED':($hreflangCount===0?'NOT_MEASURED':($hreflangOnlyIssues>0?'NEEDS_REVIEW':'OBSERVED')),
   ['declared_hreflang_links'=>$hreflangCount,'declaration_issues'=>$hreflangOnlyIssues],
   'Only this page’s hreflang/canonical declarations; reciprocal links, language content and target responses were not fetched.');
  $htmlLanguage=trim((string)(self::object($signals,'technical')['html_lang']??''));
  $add('N11',!$markupAvailable?'NOT_MEASURED':($htmlLanguage===''?'NEEDS_REVIEW':(preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/i',$htmlLanguage)?'OBSERVED':'NEEDS_REVIEW')),
   ['html_lang'=>$htmlLanguage!==''?$htmlLanguage:null,'hreflang_declarations'=>$hreflangCount],
   'Language declarations only; translation quality and whether visible content matches the declaration were not assessed.');
  $currencyDeclarations=$propertyCount('Offer','priceCurrency');
  $add('N12',$currencyDeclarations>0?'OBSERVED':'NOT_MEASURED',
   ['offer_entities'=>$entityCounts['Offer']??0,'offer_currency_property_declarations'=>$currencyDeclarations],
   'Currency property presence only; market-specific currency suitability and localized prices were not verified.');
  $canonicalCount=count(is_array($signals['canonical_links']??null)?$signals['canonical_links']:[]);
  $internationalIssues=$hreflangIssues??0;
  $add('N15',!is_array($signals['canonical_links']??null)||$hreflangCount===null?'NOT_MEASURED':($canonicalCount===0&&$hreflangCount===0?'NOT_MEASURED':(($canonicalCount!==1||$internationalIssues>0)?'NEEDS_REVIEW':'OBSERVED')),
   ['canonical_declarations'=>$canonicalCount,'hreflang_declarations'=>$hreflangCount,'declaration_issues'=>$hreflangIssues],
   'Canonical/hreflang declarations only; regional target pages, reciprocal links and cross-page canonical conflicts were not checked.');

  return $items;
 }
 private static function object(array $source,string $key):array{return is_array($source[$key]??null)?$source[$key]:[];}
}
