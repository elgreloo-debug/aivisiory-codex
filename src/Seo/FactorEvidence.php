<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/../Crawl/UrlReference.php';
require_once __DIR__.'/ModifiedDateEvidence.php';require_once __DIR__.'/DeclarationFactorEvidence.php';require_once __DIR__.'/MarkupFactorEvidence.php';
/** Typed page-local evidence for the bounded HTML-observable subset of canonical factors.
 * No Google ranking, uniqueness, page speed or live target claims.
 */
final class FactorEvidence {
 public const VERSION='factor-evidence-20261219-access';
 public const WORKBENCH_PAGE_FACTORS=['C11','C12','C19','D18','A22','B19','D05','D06','G09','G14','G15','G16','G18','D07','H10','D08','D09','E03','E04','E17','H02','H05','H18','B18','I01','I06','I07','N10','A03','A07','A10','A12','A11','A13','A23','N15','N11','A24','A28','G27','H16','I05','A27','E01'];
 public static function fromSignals(array $signals):array {
  if(($signals['source']??null)!=='HTML_ONLY')throw new \InvalidArgumentException('HTML_EVIDENCE_REQUIRED');
  $on=self::obj($signals,'on_page');$head=self::obj($signals,'headings');
  $images=self::obj($signals,'images');$links=self::obj($signals,'internal_linking');
  $structure=self::obj($signals,'content_structure');
  $items=[];
  $add=static function(string $id,string $status,array $evidence,string $note)use(&$items):void{
   $items[$id]=['factor_id'=>$id,'status'=>$status,'source'=>'HTML_ONLY','evidence'=>$evidence,'limitation'=>$note];
  };
  $count=self::number($on,'title_count');$empty=self::number($on,'empty_title_count');
  $add('B01',$count===null||$empty===null||$empty>$count?'NOT_MEASURED':($count===1&&$empty===0?'OBSERVED':'NEEDS_REVIEW'),['title_count'=>$count,'empty_title_count'=>$empty],'Presence only; title uniqueness and search performance not measured.');
  $count=self::number($on,'meta_description_count');$empty=self::number($on,'empty_meta_description_count');
  $add('B02',$count===null||$empty===null||$empty>$count?'NOT_MEASURED':($count===1&&$empty===0?'OBSERVED':'NEEDS_REVIEW'),['description_count'=>$count,'empty_description_count'=>$empty],'Presence only; snippet selection is controlled by search engines.');
  $count=self::number($on,'h1_count');$empty=self::number($on,'empty_h1_count');
  $add('B03',$count===null||$empty===null||$empty>$count?'NOT_MEASURED':($count>=1&&$empty===0?'OBSERVED':'NEEDS_REVIEW'),['h1_count'=>$count,'empty_h1_count'=>$empty],'Multiple H1 headings are not automatically an SEO error.');
  $jumps=$structure['heading_level_jumps']??null;
  $validJumps=is_array($jumps) && array_is_list($jumps);
  if($validJumps){
   foreach($jumps as $jump){
    if(!is_array($jump)||!is_int($jump['from']??null)||!is_int($jump['to']??null)
      ||$jump['from']<1||$jump['from']>6||$jump['to']<1||$jump['to']>6
      ||$jump['to']<=$jump['from']+1){$validJumps=false;break;}
   }
  }
  // A jump-free list is meaningful only when heading counts are actually supplied.
  $headingCount=self::number($on,'h1_count');
  $allHeadings=self::number($head,'total');
  $emptySecondary=self::number($structure,'empty_secondary_headings');
  $invalidSecondary=array_key_exists('empty_secondary_headings',$structure)&&$emptySecondary===null;
  $headingConflict=$invalidSecondary||($validJumps&&$allHeadings!==null&&count($jumps)>max(0,$allHeadings-1))||($emptySecondary!==null&&$allHeadings!==null&&$headingCount!==null&&$emptySecondary+$headingCount>$allHeadings)||($emptySecondary!==null&&$allHeadings!==null&&$emptySecondary>$allHeadings)||$allHeadings!==null&&$headingCount!==null&&$headingCount>$allHeadings;
  $add('B04',!$validJumps||$headingConflict||(($allHeadings===null&&($headingCount===null||$headingCount===0))||$allHeadings===0)?'NOT_MEASURED':(count($jumps)===0&&($emptySecondary??0)===0?'OBSERVED':'NEEDS_REVIEW'),
   ['heading_level_jumps'=>$validJumps?count($jumps):null,'empty_secondary_headings'=>$emptySecondary],
   'Heading jumps merit editorial/accessibility review; malformed heading evidence is not accepted.');
  $total=self::number($images,'total');$missing=self::number($images,'missing_alt_attribute');
  $add('B14',$total===null||$missing===null||$missing>$total?'NOT_MEASURED':($missing===0?'OBSERVED':'NEEDS_REVIEW'),['image_count'=>$total,'missing_alt_attribute'=>$missing],'Decorative images may legitimately use an empty alt attribute.');
  // v367: use the normalized single-page link analyzer, not guessed target crawl results.
  $normalized=self::obj($signals,'normalized_internal_link_evidence');
  $linkCounts=self::obj($normalized,'counts');
  $internal=self::number($linkCounts,'internal');
  $unique=self::number($normalized,'unique_internal_targets');
  $nofollow=self::number($linkCounts,'internal_nofollow');
  $badAnchors=self::number($linkCounts,'empty_internal_anchor');
  $genericAnchors=self::number($linkCounts,'generic_internal_anchor');
  $repeated=self::number($normalized,'repeated_internal_links');
  $linkInvalid=$internal!==null&&($unique!==null&&$unique>$internal||$repeated!==null&&($repeated>$internal||$unique!==null&&$unique+$repeated!==$internal)||$nofollow!==null&&$nofollow>$internal||$badAnchors!==null&&$badAnchors>$internal||$genericAnchors!==null&&$genericAnchors>$internal||$badAnchors!==null&&$genericAnchors!==null&&$badAnchors+$genericAnchors>$internal);
  $add('B16', $linkInvalid||$internal===null||$unique===null||$nofollow===null||$badAnchors===null||$genericAnchors===null
   ?'NOT_MEASURED':($badAnchors+$genericAnchors>0?'NEEDS_REVIEW':'OBSERVED'),
   ['internal_links'=>$internal,'unique_internal_targets'=>$unique,'repeated_internal_links'=>$repeated,
    'internal_nofollow'=>$nofollow,'empty_text_anchors'=>$badAnchors,'generic_anchors'=>$genericAnchors],
   'Single supplied HTML page only; link targets, crawl paths, PageRank and destination status not verified.');
  // E01 is the canonical Internal linking factor. Page-local link structure only,
  // not a crawl graph or an assessment of destination availability.
  $add('E01',$linkInvalid||$internal===null||$unique===null||$nofollow===null||$badAnchors===null||$genericAnchors===null
   ?'NOT_MEASURED':($badAnchors+$genericAnchors+$nofollow>0?'NEEDS_REVIEW':'OBSERVED'),
   ['internal_links'=>$internal,'unique_internal_targets'=>$unique,'internal_nofollow'=>$nofollow,
    'empty_internal_anchors'=>$badAnchors,'generic_internal_anchors'=>$genericAnchors],
   'Only the analyzed HTML page was inspected; crawl depth, orphan pages and destination responses were not checked.');
  $external=self::number($links,'external_links');
  $add('B17',$external===null?'NOT_MEASURED':'OBSERVED',['external_links'=>$external],'Reference quality and destination availability not verified.');
  $contentEvidence=self::obj($signals,'content_evidence');
  $questionHeadings=self::number($contentEvidence,'question_form_headings');
  $answers=self::obj($signals,'answer_structure_evidence');
  $answerQuestions=self::number($answers,'question_headings');
  $answerMissing=self::number($answers,'missing_nearby_answer_candidates');
  $answerNearby=self::number($answers,'nearby_answer_candidates');
  $answerInconsistent=$answerQuestions!==null&&$answerNearby!==null&&$answerMissing!==null&&$answerNearby+$answerMissing!==$answerQuestions;
  // FAQ-like question headings are a subset of all headings, when a total is supplied.
  $questionCountConflict=$allHeadings!==null&&(($questionHeadings!==null&&$questionHeadings>$allHeadings)||($answerQuestions!==null&&$answerQuestions>$allHeadings));
  // B19 is FAQ Content in the canonical registry; G15 is Brand Consistency,
  // which cannot be inferred from nearby question/answer HTML.
  $add('B19',$questionHeadings===null||$answerQuestions===null||$answerMissing===null||$answerMissing>$answerQuestions||$answerNearby===null||$answerInconsistent||$questionCountConflict||$questionHeadings!==$answerQuestions
   ?'NOT_MEASURED':($answerQuestions===0?'NOT_MEASURED':($answerMissing>0?'NEEDS_REVIEW':'OBSERVED')),
   ['question_form_headings'=>$questionHeadings,'question_headings'=>$answerQuestions,
    'nearby_answer_candidates'=>$answerNearby,
    'missing_nearby_answer_candidates'=>$answerMissing],
   'Only FAQ-like HTML structure and nearby text are inspected; answer accuracy, FAQ eligibility and search visibility not verified.');
  $duplicateHeadings=self::number($contentEvidence,'duplicate_heading_texts');
  $emptyHeadings=self::number($contentEvidence,'empty_headings');
  $add('G14',$duplicateHeadings===null||$emptyHeadings===null||$allHeadings===null||$allHeadings===0||$duplicateHeadings>$allHeadings||$emptyHeadings>$allHeadings||($questionHeadings!==null&&$questionHeadings>$allHeadings)?'NOT_MEASURED':($duplicateHeadings+$emptyHeadings>0?'NEEDS_REVIEW':'OBSERVED'),
   ['duplicate_heading_texts'=>$duplicateHeadings,'empty_headings'=>$emptyHeadings,'question_form_headings'=>$questionHeadings],
   'HTML heading organization only; AI retrieval, comprehension, citation or ranking outcomes not measured.');
  $words=self::number(self::obj($signals,'content'),'visible_word_count_estimate');
  $add('B10',$words===null?'NOT_MEASURED':'OBSERVED',['visible_word_count_estimate'=>$words],'Word count is not a content-quality or search-intent score.');
  // B22 (Content Readability): observable sentence-length evidence only. No language-agnostic grade or SEO verdict.
  $sentenceCount=self::number($contentEvidence,'sentence_count_with_4plus_words');
  $averageSentence=$contentEvidence['average_sentence_words']??null;
  $readabilityMeasured=$sentenceCount!==null&&$sentenceCount>0&&(is_int($averageSentence)||is_float($averageSentence))
   &&$averageSentence>0&&is_finite((float)$averageSentence);
  $add('B22',$readabilityMeasured?'OBSERVED':'NOT_MEASURED',
   ['sentences_with_4plus_words'=>$sentenceCount,'average_sentence_words'=>$readabilityMeasured?$averageSentence:null],
   'Sentence length is a descriptive proxy, not a validated readability grade, language assessment or ranking signal.');
  $longest=self::number($contentEvidence,'longest_sentence_words');
  $add('I02',$readabilityMeasured&&$longest!==null&&$longest>=$averageSentence?'OBSERVED':'NOT_MEASURED',
   ['sentences_with_4plus_words'=>$sentenceCount,'longest_sentence_words'=>$longest],
   'Sentence length in the supplied text only. Comprehension was not tested.');
  $add('I03',!$validJumps||$headingConflict||!$allHeadings||$headingCount===null||$emptyHeadings===null||$emptyHeadings>$allHeadings?'NOT_MEASURED':
   ($jumps||!$headingCount||$emptyHeadings?'NEEDS_REVIEW':'OBSERVED'),
   ['heading_level_jumps'=>$validJumps?count($jumps):null,'empty_headings'=>$emptyHeadings,'h1_count'=>$headingCount],
   'Heading hierarchy in HTML only. Visual prominence requires a rendered page.');
  $menu=self::obj($signals,'markup_observations');
  $targets=self::number($menu,'nav_targets');$faults=self::number($menu,'nav_faults');
  $add('I04',($menu['source']??null)!=='SUPPLIED_HTML_MARKUP_ONLY'||!$targets||$faults===null||$faults>$targets?'NOT_MEASURED':($faults?'NEEDS_REVIEW':'OBSERVED'),
   ['nav_targets'=>$targets,'nav_faults'=>$faults],
   'Link names and placeholders in HTML navigation only. Destinations and keyboard operation were not tested.');
  // B20 (Duplicate Content) requires comparison across pages; same-page repeated sentences do not establish it.
  // Technical SEO: distinguish static HTML evidence from server-side and Google evidence.
  $robots=self::obj($signals,'robots_directives');
  $noindex=$signals['noindex_meta_detected']??null;
  $add('A03',!is_bool($noindex)?'NOT_MEASURED':($noindex?'NEEDS_REVIEW':'OBSERVED'),['meta_noindex'=>$noindex,'directives'=>$robots],'Meta robots only; HTTP X-Robots-Tag, robots.txt and actual indexability not checked.');
  $international=self::obj($signals,'international_seo_evidence');
  $internationalIssues=$international['issues']??null;
  $canon=$signals['canonical_links']??null;
  $canonCount=is_array($canon)?count($canon):null;
  $canonHref=$canonCount===1&&array_is_list($canon)&&is_string($canon[0])?trim($canon[0]):null;
  $canonValid=$canonHref!==null&&$canonHref!==''&&!preg_match('/[\x00-\x20\x7f]/',$canonHref)
   &&self::safeHttpHref($canonHref);
  $canonIssues=is_array($internationalIssues)&&count(array_intersect($internationalIssues,
   ['INVALID_CANONICAL','CANONICAL_COUNT','DUPLICATE_CANONICAL']))>0;
  $add('A07',$canonCount===null||($canonCount===1&&!$canonValid)?'NOT_MEASURED':($canonCount===1&&!$canonIssues?'OBSERVED':'NEEDS_REVIEW'),
   ['canonical_link_count'=>$canonCount,'canonical_hrefs'=>is_array($canon)?array_slice($canon,0,10):null],
   'Canonical declarations only; malformed URLs cannot establish valid canonical evidence. Target response and Google-selected canonical not checked.');
  $alternates=$signals['hreflang']??null;
  $alternatesValid=is_array($alternates)&&array_is_list($alternates)&&count($alternates)>0;
  if($alternatesValid){
   foreach($alternates as $entry){
    if(!is_array($entry)||!is_string($entry['lang']??null)||!is_string($entry['href']??null)
     ||!preg_match('/^(?:[a-z]{2,3}(?:-[a-z0-9]{2,8})*|x-default)$/Di',trim($entry['lang']))
     ||!self::safeHttpHref(trim($entry['href']))){$alternatesValid=false;break;}
   }
  }
  $hreflangIssues=is_array($internationalIssues)&&count(array_intersect($internationalIssues,
   ['INVALID_HREFLANG_ENTRY','INVALID_LANGUAGE_TAG','INVALID_HREFLANG_URL','DUPLICATE_HREFLANG_LANGUAGE']))>0;
  $add('A22',!$alternatesValid?'NOT_MEASURED':($hreflangIssues?'NEEDS_REVIEW':'OBSERVED'),
   ['hreflang_entries'=>is_array($alternates)?count($alternates):null,'declaration_issues'=>is_array($internationalIssues)?$internationalIssues:[]],
   'Valid local declaration shapes only; reciprocal links, target responses and language suitability not verified.');
  $schema=self::obj($signals,'structured_data');
  $blocks=self::number($schema,'blocks');$invalid=self::number($schema,'invalid_json');
  // Prefer the bounded JSON-LD structural parser over the legacy syntax-only counters.
  $diagnostics=self::obj($signals,'structured_data_diagnostics');
  $diagnosticBlocks=self::number($diagnostics,'blocks');
  $diagnosticInvalid=self::number($diagnostics,'invalid_json');
  $issues=$diagnostics['issues']??null;
  if($diagnosticBlocks!==null&&$diagnosticInvalid!==null&&$diagnosticInvalid<=$diagnosticBlocks&&is_array($issues)){
   // A disagreement between two analyzers cannot be promoted to observed evidence.
   if(($blocks!==null&&$blocks!==$diagnosticBlocks)||($invalid!==null&&$invalid!==$diagnosticInvalid)){
    $add('A24','NOT_MEASURED',['legacy_blocks'=>$blocks,'diagnostic_blocks'=>$diagnosticBlocks,'legacy_invalid'=>$invalid,'diagnostic_invalid'=>$diagnosticInvalid],
     'Conflicting JSON-LD counts between independent local analyzers; inspect input and extraction.');
   }else{
   $codes=[];foreach($issues as $issue){if(is_array($issue)&&is_string($issue['code']??null))$codes[$issue['code']]=($codes[$issue['code']]??0)+1;}
   ksort($codes);
   $add('A24',$diagnosticBlocks===0?'NEEDS_REVIEW':($diagnosticInvalid>0||count($issues)>0?'NEEDS_REVIEW':'OBSERVED'),
    ['json_ld_blocks'=>$diagnosticBlocks,'invalid_json_blocks'=>$diagnosticInvalid,'structural_issue_count'=>count($issues),'structural_issue_codes'=>$codes,'entity_count'=>self::number($diagnostics,'entities')],
    'Local JSON-LD syntax and structure only; schema.org semantics, Google eligibility and live rendering not verified.');
   }
  }else{
   $add('A24',$blocks===null||$invalid===null||$invalid>$blocks?'NOT_MEASURED':($blocks===0||$invalid>0?'NEEDS_REVIEW':'OBSERVED'),['json_ld_blocks'=>$blocks,'invalid_json_blocks'=>$invalid],'JSON parsing only; schema.org vocabulary and rich-result eligibility not validated.');
  }
  $entity=self::obj($signals,'entity_evidence');
  $entityCounts=self::obj($entity,'counts');
  $typed=self::number($entityCounts,'typed_entities');
  $named=self::number($entityCounts,'named_entities');
  $unnamed=self::number($entityCounts,'unnamed_entities');
  $validBlocks=self::number($entityCounts,'valid_blocks');
  $entityInconsistent=$typed!==null&&$named!==null&&$unnamed!==null&&($named+$unnamed!==$typed)
   ||$validBlocks!==null&&$diagnosticBlocks!==null&&$validBlocks>$diagnosticBlocks;
  $add('G09',$entityInconsistent||$typed===null||$named===null||$unnamed===null||$validBlocks===null||$typed===0?'NOT_MEASURED':($unnamed>0?'NEEDS_REVIEW':'OBSERVED'),
   ['declared_typed_entities'=>$typed,'declared_named_entities'=>$named,'declared_unnamed_entities'=>$unnamed,'jsonld_valid_blocks'=>$validBlocks,'declared_types'=>$entity['declared_types']??[]],
   'Only JSON-LD name declarations are inspected; actual entity clarity, identity, correctness and AI understanding are not established.');
  $declaredTypes=$entity['declared_types']??null;
  $hasOrg=is_array($declaredTypes)&&count(array_intersect($declaredTypes,['Organization','Corporation','LocalBusiness']))>0;
  $orgEvidenceConsistent=$typed!==null&&$typed>0&&$validBlocks!==null&&$validBlocks>0&&!$entityInconsistent;
  $orgs=self::number($entityCounts,'organizations');
  $orgNames=self::number($entityCounts,'named_organizations');
  if($orgs!==null){
   $orgEvidenceConsistent=$orgEvidenceConsistent&&!($entity['truncated']??false)&&$orgs<=$typed
    &&$orgNames!==null&&$orgNames<=$orgs&&$orgNames<=$named;
   $hasOrg=$orgs>0;
  }
  $add('D06',!is_array($declaredTypes)||!$orgEvidenceConsistent?'NOT_MEASURED':($hasOrg?($orgNames<$orgs?'NEEDS_REVIEW':'OBSERVED'):'NOT_MEASURED'),
   ['organization_type_declared'=>$hasOrg,'organizations'=>$orgs,'named_organizations'=>$orgNames,'measurement_version'=>'page-elements-20261218'],
   'Only JSON-LD organization type declarations; real company identity and contact details are not verified.');
  $trust=self::obj($signals,'trust_provenance_evidence');
  $authors=self::number($trust,'author_declarations');
  $published=$trust['publication_date_declarations']??null;
  $modified=$trust['modification_date_declarations']??null;
  $citations=self::number($trust,'citation_markup_count');
  $refs=self::number($trust,'explicit_reference_links');
  $add('D05',$authors===null?'NOT_MEASURED':($authors>0?'OBSERVED':'NEEDS_REVIEW'),['declared_author_count'=>$authors],
   'Only HTML author declarations; author identity, qualifications and credibility are not verified.');
  $dateState='NOT_MEASURED';$issues=null;
  if(is_array($published)&&is_array($modified)&&array_is_list($published)&&array_is_list($modified)&&($published||$modified)
    &&max(count($published),count($modified))<=20&&($trust['date_overflow']??false)===false){
   $issues=0;$dates=[[],[]];$precision=[];
   foreach([$published,$modified] as $kind=>$list)foreach($list as $raw){
    $date=is_string($raw)&&strlen($raw)<=64?ModifiedDateEvidence::normalize(trim($raw)):null;
    if(!$date){$issues++;continue;}
    $dates[$kind][$date['value']]=true;$precision[$date['precision']]=true;
   }
   if(count($precision)>1||count($dates[0])>1||count($dates[1])>1)$issues++;
   elseif($dates[0]&&$dates[1]&&array_key_first($dates[0])>array_key_first($dates[1]))$issues++;
   $dateState=$issues?'NEEDS_REVIEW':'OBSERVED';
  }
  $add('G18',$dateState,
   ['publication_date_declarations'=>is_array($published)?count($published):null,'modification_date_declarations'=>is_array($modified)?count($modified):null,'timeline_issues'=>$issues],
   'Dates are declared, not externally verified; content freshness cannot be inferred from markup.');
  $invalid=array_key_exists('invalid_citations',$trust)?self::number($trust,'invalid_citations'):0;
  $add('G16',$invalid===null||$citations===null||$refs===null||$invalid>$citations+$refs||!($citations+$refs)?'NOT_MEASURED':($invalid?'NEEDS_REVIEW':'OBSERVED'),
   ['citation_markup_count'=>$citations,'explicit_reference_links'=>$refs,'invalid_citations'=>$invalid],
   'HTML reference markup only; neither source reliability nor AI citation likelihood is established.');
  // G15 Brand Consistency needs an explicit brand reference, not a guessed name.
  $brandEvidence=self::obj($signals,'brand_consistency_evidence');
  $brandStatus=$brandEvidence['status']??'NOT_MEASURED';
  if(!in_array($brandStatus,['OBSERVED','NEEDS_REVIEW'],true))$brandStatus='NOT_MEASURED';
  $brandChecked=self::number($brandEvidence,'checked_title_declarations');
  $brandMatched=self::number($brandEvidence,'matching_title_declarations');
  $brandReference=$brandEvidence['brand_reference_supplied']??null;
  $brandInvalid=$brandReference!==true||$brandChecked===null||$brandChecked===0||$brandMatched===null||$brandMatched>$brandChecked;
  if($brandInvalid)$brandStatus='NOT_MEASURED';
  elseif($brandMatched<$brandChecked&&$brandStatus==='OBSERVED')$brandStatus='NEEDS_REVIEW';
  $add('G15',$brandStatus,['brand_reference'=>$brandEvidence['brand_reference']??null,'brand_reference_supplied'=>$brandEvidence['brand_reference_supplied']??false,
   'checked_title_declarations'=>self::number($brandEvidence,'checked_title_declarations'),
   'matching_title_declarations'=>self::number($brandEvidence,'matching_title_declarations'),
   'nonmatching_title_fields'=>$brandEvidence['nonmatching_title_fields']??[]],
   'Requires a separately confirmed brand label; compares only HTML and social title declarations, not full brand identity.');
  $format=$signals['content_formatting']??null;
  $keys=['paragraphs','lists','list_items','tables','emphasis_nodes','blockquote_nodes'];
  $valid=is_array($format);
  $observations=[];
  foreach($keys as $key){$n=$valid?self::number($format,$key):null;$observations[$key]=$n;if($n===null)$valid=false;}
  if($valid&&($observations['list_items']>0&&$observations['lists']===0))$valid=false;
  $add('B18',$valid?'OBSERVED':'NOT_MEASURED',$observations,'HTML formatting elements counted; readability, quality and accessibility not automatically established.');
  $pagination=$signals['pagination_links']??null;
  $valid=is_array($pagination);
  $prev=$valid?($pagination['prev']??[]):[];$next=$valid?($pagination['next']??[]):[];
  if(!is_array($prev)||!is_array($next))$valid=false;
  $prev=is_array($prev)?$prev:[];$next=is_array($next)?$next:[];
  $broken=false;
  foreach(array_merge($prev,$next) as $href){if(!is_string($href)||trim($href)==='')$broken=true;}
  $add('A23',!$valid?'NOT_MEASURED':($broken||count($prev)>1||count($next)>1?'NEEDS_REVIEW':'OBSERVED'),['prev_count'=>count($prev),'next_count'=>count($next)],'HTML link rel prev/next only; pagination traversal, crawl and indexing not verified.');
  // URL-only and HTML-declared transport evidence: not a live HTTP audit.
  $url=$signals['url']??null;
  $parts=false;
  if(is_string($url)){
   try{
    $normalized=\AIVisiory\Crawl\UrlReference::absolute($url);
    if(!preg_match('/%(?![0-9a-f]{2})/i',$normalized))$parts=parse_url($normalized);
   }catch(\InvalidArgumentException){/* An invalid address is not a zero-length measurement. */}
  }
  $validUrl=is_array($parts)&&($parts['port']??1)>0;
  $scheme=$validUrl?strtolower((string)$parts['scheme']):null;
  $add('A10',!$validUrl?'NOT_MEASURED':($scheme==='https'?'OBSERVED':'NEEDS_REVIEW'),['declared_url_scheme'=>$scheme],'Only the input URL scheme is observed; TLS, redirects and final response are not checked.');
  $path=$validUrl?(string)($parts['path']??'/'):null;
  $add('A12',!$validUrl?'NOT_MEASURED':'OBSERVED',['url_path'=>$path,'path_length'=>$path===null?null:strlen($path)],'Path is described only; URL quality is context dependent.');
  $query=$validUrl?(string)($parts['query']??''):null;
  $add('A13',!$validUrl?'NOT_MEASURED':'OBSERVED',['has_query'=>$query===null?null:$query!=='','query_length'=>$query===null?null:strlen($query)],'Query string presence does not establish duplicate content or crawl waste.');
  $transport=$signals['transport_hints']??null;
  $mixed=is_array($transport)?self::number($transport,'mixed_content_candidates'):null;
  $add('A11',$mixed===null?'NOT_MEASURED':($mixed>0?'NEEDS_REVIEW':'OBSERVED'),['http_on_https_candidates'=>$mixed],'Only literal http:// resource references in HTML; browser mixed-content behavior not tested.');
  foreach(MarkupFactorEvidence::fromSignals($signals) as $id=>$observation){
   if(isset($items[$id]))throw new \DomainException('DUPLICATE_HTML_FACTOR_EVIDENCE');
   if(in_array($id,['G27','H16','I05','H02','H05','H18','I06','I07','H10','C11','C12','C19','D07','D08','D09'],true))$observation['evidence']['measurement_version']='page-elements-20261218';
   $items[$id]=$observation;
  }
  foreach(DeclarationFactorEvidence::fromSignals($signals) as $id=>$observation){if(isset($items[$id]))throw new \DomainException('DUPLICATE_HTML_FACTOR_EVIDENCE');$items[$id]=$observation;}
  foreach(['G09','G14','G15','G16','G18','B10','I02','I03','I04'] as $id)$items[$id]['evidence']['measurement_version']='page-elements-20261218';
  $extra=self::obj($signals,'page_extras');
  foreach([
   'C15'=>['font_preloads',['font_bad_urls','font_duplicates','font_cors_review'],'Preload declarations only. Font downloads and timing are unknown.'],
   'D12'=>['citation_refs',['citation_unlinked'],'Citation links only. The sources and claims have not been verified.'],
   'H11'=>['menu_links_checked',['menu_missing_names','menu_vague','menu_conflicts'],'Menu labels in markup only. Layout and interactions have not been tested.'],
  ] as $id=>[$totalKey,$fields,$scope]){
   $facts=self::obj($extra,$id);
   $total=self::number($facts,$totalKey);
   if(!$total)continue;
   $proof=[$totalKey=>$total,'measurement_version'=>'page-elements-20261218'];
   $review=false;
   foreach($fields as $field){
    $value=self::number($facts,$field);
    if($value===null||$value>$total)continue 2;
    $proof[$field]=$value;
    $review=$review||$value>0;
   }
   if($id==='D12'){
    $targets=self::number($facts,'citation_targets');
    $linked=$total-$proof['citation_unlinked'];
    if($targets===null||$targets>$linked||($linked>0&&$targets===0))continue;
    $proof['citation_targets']=$targets;
   }
   $add($id,$review?'NEEDS_REVIEW':'OBSERVED',$proof,$scope);
  }
  $placement=self::obj($extra,'E14');
  $inside=self::number($placement,'internal_count');
  $body=self::number($placement,'in_body_paragraphs');
  $invalid=self::number($placement,'unresolved_hrefs');
  if($inside>0&&$body!==null&&$body<=$inside&&$invalid!==null){
   $add('E14','OBSERVED',['internal_count'=>$inside,'in_body_paragraphs'=>$body,'unresolved_hrefs'=>$invalid,
    'measurement_version'=>'page-elements-20261218'],'Same-origin links in supplied markup only. Relevance and rendered visibility were not verified.');
  }
  $items['D18']=ModifiedDateEvidence::fromSignals($signals);
  return ['version'=>self::VERSION,'source'=>'HTML_ONLY','coverage'=>['evidenced'=>count($items),'canonical_total'=>349,'certified'=>0],'factors'=>$items];
 }
 private static function safeHttpHref(string $href):bool {
  if($href===''||strlen($href)>2048||preg_match('/[\x00-\x20\x7f]/',$href))return false;
  $parts=parse_url($href);
  return is_array($parts)&&isset($parts['scheme'],$parts['host'])
   &&in_array(strtolower((string)$parts['scheme']),['http','https'],true)
   &&$parts['host']!==''&&!isset($parts['user'])&&!isset($parts['pass']);
 }
 private static function obj(array $a,string $key):array{return is_array($a[$key]??null)?$a[$key]:[];}
 private static function number(array $a,string $key):?int{$v=$a[$key]??null;return is_int($v)&&$v>=0?$v:null;}
}
