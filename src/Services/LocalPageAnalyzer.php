<?php
declare(strict_types=1);
namespace AIVisiory\Services;
/** Deterministic analysis of user-supplied HTML, never a remote crawl or live observation. */
require_once __DIR__.'/../Seo/RobotsMetaPolicy.php';require_once __DIR__.'/../Seo/OnPageMetadata.php';
require_once __DIR__.'/../Seo/HtmlEvidenceInput.php';
require_once __DIR__.'/../Seo/HtmlTextEvidence.php';
final class LocalPageAnalyzer {
 public const VERSION='local-html-metadata-20261103';
 public const SUPPORTED=['page_seo','technical_seo','metadata','content','search_intent','geo_readiness','mobile','schema','images','internal_links','broken_links','indexability','robots_sitemap','fix_verification'];
 /** Inspect only explicit inline declarations; never claim computed CSS visibility. */
 public static function hasHiddenInlineStyle(string $style):bool {
  return preg_match('/(?:^|;)\s*(?:display\s*:\s*none|visibility\s*:\s*hidden)\s*(?:!\s*important)?\s*(?:;|$)/i',$style)===1;
 }
 public static function run(string $service,array $input):array {
  if(!in_array($service,self::SUPPORTED,true))throw new \InvalidArgumentException('LOCAL_PROCESSOR_UNAVAILABLE');
  $url=$input['url']??null;$html=$input['html']??null;
  if(!is_string($url))throw new \InvalidArgumentException('INVALID_URL');
  if(!is_string($html))throw new \InvalidArgumentException('INVALID_HTML');
  \AIVisiory\Seo\HtmlEvidenceInput::validate($html,$url);
  $queryTerms=[];
  if($service==='search_intent'){
   $query=$input['query']??null;
   if(!is_string($query)||trim($query)===''||strlen($query)>500||preg_match('//u',$query)!==1)throw new \InvalidArgumentException('INVALID_QUERY');
   if(!function_exists('mb_strtolower'))throw new \RuntimeException('PHP_MBSTRING_EXTENSION_REQUIRED');
   preg_match_all('/[\p{L}\p{N}]{2,}/u',mb_strtolower($query,'UTF-8'),$matches);
   $queryTerms=array_values(array_unique($matches[0]??[]));
   if($queryTerms===[]||count($queryTerms)>30)throw new \InvalidArgumentException('INVALID_QUERY_TERMS');
  }
  // Validate the baseline before loading/parsing HTML, including on hosts without ext-dom.
  if($service==='fix_verification'){
   $baseline=$input['baseline']??null;
   if(!is_array($baseline)||array_is_list($baseline))throw new \InvalidArgumentException('INVALID_BASELINE');
   $hasField=false;
   foreach(['title','h1_count','description'] as $field){
    if(!array_key_exists($field,$baseline))continue;
    $hasField=true;$value=$baseline[$field];
    if($field==='h1_count'){
     if(!is_int($value)||$value<0||$value>10000)throw new \InvalidArgumentException('INVALID_BASELINE');
    }elseif(!is_string($value)||strlen($value)>4096)throw new \InvalidArgumentException('INVALID_BASELINE');
   }
   if(!$hasField)throw new \InvalidArgumentException('INVALID_BASELINE');
  }
  if(!class_exists('DOMDocument')||!class_exists('DOMXPath'))throw new \RuntimeException('PHP_DOM_EXTENSION_REQUIRED');
  $previous=libxml_use_internal_errors(true);
  try {$doc=new \DOMDocument();$doc->loadHTML('<?xml encoding="utf-8"?>'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);$xp=\AIVisiory\Seo\OnPageMetadata::analysisDom($doc);
   $metadata=\AIVisiory\Seo\OnPageMetadata::fromDom($xp);$title=$metadata['title_texts'][0]??'';$description=$metadata['description_texts'][0]??'';
   $h1=count($metadata['h1_texts']);$images=(int)$xp->evaluate('count(//img)');$missingAlt=(int)$xp->evaluate(!empty($input['decorative_alt_allowed'])?'count(//img[not(@alt)])':'count(//img[not(@alt) or normalize-space(@alt)=""])');
   $links=(int)$xp->evaluate('count(//a)');$emptyLinks=(int)$xp->evaluate('count(//a[not(@href) or normalize-space(@href)="" or @href="#"])');
   $viewport=(int)$xp->evaluate('count(//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="viewport"])')>0;
   $robotsMeta=\AIVisiory\Seo\RobotsMetaPolicy::fromDom($xp);
   $robotsPolicy=\AIVisiory\Seo\RobotsMetaPolicy::inspect($robotsMeta);
   $robots=strtolower(implode(', ',array_values($robotsMeta)));
   $canonical=trim((string)$xp->evaluate('string(//link[contains(concat(" ",normalize-space(translate(@rel,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"))," ")," canonical ")]/@href)'));
   $jsonLd=0;$invalidJsonLd=0;
   foreach($xp->query('//script[@type]') as $jsonNode){
    // MIME type parameters (e.g. charset=utf-8) are allowed, but near-matches are not.
    if(!preg_match('~^application/ld\+json(?:\s*;|\s*$)~i',trim((string)$jsonNode->getAttribute('type'))))continue;
    $jsonLd++;
    $decoded=json_decode(trim((string)$jsonNode->textContent),true);
    if(json_last_error()!==JSON_ERROR_NONE || !is_array($decoded) || $decoded===[]){$invalidJsonLd++;}
   }
   // Exclude non-visible script/style/template and SVG text from on-page word counts.
   foreach(iterator_to_array($xp->query('//body//script | //body//style | //body//noscript | //body//template | //body//svg')) as $node){$node->parentNode?->removeChild($node);}
   // Parse inline visibility declarations instead of comparing raw CSS text: spaces around
   // colons, !important and multiple declarations are all valid CSS syntax.
   // This is a conservative HTML-only heuristic, not computed-style evaluation.
   foreach(iterator_to_array($xp->query('//body//*')) as $node){
    if(!$node->parentNode)continue;
    $style=(string)$node->getAttribute('style');
    $inlineHidden=self::hasHiddenInlineStyle($style);
    $ariaHidden=strtolower(trim((string)$node->getAttribute('aria-hidden')))==='true';
    if($node->hasAttribute('hidden')||$ariaHidden||$inlineHidden)$node->parentNode->removeChild($node);
   }
   $textEvidence=\AIVisiory\Seo\HtmlTextEvidence::fromDocument($doc);$body=$textEvidence['text'];
   // Keep Page SEO preview within the same heading budget as saved ContentEvidence.
   if($service==='page_seo'&&count($metadata['heading_sequence'])>2000)throw new \InvalidArgumentException('CONTENT_LIMIT_EXCEEDED');
   $queryAlignment=null;
   if($service==='search_intent'){
    $fields=['title'=>$title,'description'=>$description,'h1'=>trim(implode(' ',array_map(static fn($node):string=>trim((string)$node->textContent),iterator_to_array($xp->query('//body//h1'))))),'body'=>$body];
    $fieldCoverage=[];
    foreach($fields as $name=>$text){
     $haystack=mb_strtolower($text,'UTF-8');$matched=[];$missing=[];
     foreach($queryTerms as $term){$pattern='/(?<![\\p{L}\\p{N}])'.preg_quote($term,'/').'(?![\\p{L}\\p{N}])/u';if(preg_match($pattern,$haystack)===1)$matched[]=$term;else $missing[]=$term;}
     $fieldCoverage[$name]=['matched_terms'=>$matched,'missing_terms'=>$missing,'coverage_percent'=>(int)round(count($matched)*100/count($queryTerms))];
    }
    $queryAlignment=['query'=>$query,'terms'=>$queryTerms,'fields'=>$fieldCoverage,'method'=>'CASE_INSENSITIVE_EXACT_TOKEN_OVERLAP','interpretation'=>'Lexical evidence only; it does not determine query intent, semantic relevance, rankings, or whether the page satisfies the searcher.'];
   }
   $words=$body===''?0:count(preg_split('/\s+/u',$body,-1,PREG_SPLIT_NO_EMPTY));
   $facts=['title'=>$title,'description'=>$description,'h1_count'=>$h1,'image_count'=>$images,'images_missing_alt'=>$missingAlt,'link_count'=>$links,'empty_links'=>$emptyLinks,'viewport_present'=>$viewport,'robots_meta'=>$robots,'canonical'=>$canonical,'json_ld_blocks'=>$jsonLd,'invalid_json_ld_blocks'=>$invalidJsonLd,'word_count'=>$words];
   $findings=[];
   if($title==='')$findings[]=['code'=>'MISSING_TITLE','severity'=>'high'];
   if($h1!==1)$findings[]=['code'=>'H1_COUNT','severity'=>'medium'];
   if($description==='')$findings[]=['code'=>'MISSING_DESCRIPTION','severity'=>'medium'];
   if($missingAlt>0)$findings[]=['code'=>'MISSING_IMAGE_ALT','severity'=>'low'];
   if(!$viewport)$findings[]=['code'=>'MISSING_VIEWPORT','severity'=>'medium'];
   if($robotsPolicy['noindex'])$findings[]=['code'=>'NOINDEX_META','severity'=>'high'];
   if($emptyLinks>0)$findings[]=['code'=>'EMPTY_LINKS','severity'=>'low'];
   if($invalidJsonLd>0)$findings[]=['code'=>'INVALID_JSON_LD','severity'=>'medium'];
   $focus=match($service){'metadata'=>['title','description','canonical'],'content'=>['word_count','h1_count'],'mobile'=>['viewport_present'],'images'=>['image_count','images_missing_alt'],'internal_links','broken_links'=>['link_count','empty_links'],'schema'=>['json_ld_blocks','invalid_json_ld_blocks'],'indexability','robots_sitemap'=>['robots_meta','canonical'],'technical_seo'=>['canonical','robots_meta','viewport_present'],'geo_readiness'=>['h1_count','json_ld_blocks','word_count'],'search_intent'=>['title','description','word_count'],'fix_verification'=>['title','h1_count','description'],default=>array_keys($facts)};
   // Report only findings the selected service can actually substantiate.
   $findingFields=['MISSING_TITLE'=>'title','H1_COUNT'=>'h1_count','MISSING_DESCRIPTION'=>'description','MISSING_IMAGE_ALT'=>'images_missing_alt','MISSING_VIEWPORT'=>'viewport_present','NOINDEX_META'=>'robots_meta','EMPTY_LINKS'=>'empty_links','INVALID_JSON_LD'=>'invalid_json_ld_blocks'];
   $findings=array_values(array_filter($findings,static fn(array $f):bool=>in_array($findingFields[$f['code']]??'', $focus,true)));
   $selected=array_intersect_key($facts,array_flip($focus));
   $baselineComparison=null;
   if($service==='fix_verification'){
    $baseline=$input['baseline']??null;
    if(!is_array($baseline)||array_is_list($baseline))throw new \InvalidArgumentException('INVALID_BASELINE');
    $supported=['title','h1_count','description'];
    $comparison=[];
    foreach($supported as $field){
     if(!array_key_exists($field,$baseline))continue;
     $before=$baseline[$field];$after=$facts[$field];
     if($field==='h1_count'){
      if(!is_int($before)||$before<0||$before>10000)throw new \InvalidArgumentException('INVALID_BASELINE');
     }elseif(!is_string($before)||strlen($before)>4096)throw new \InvalidArgumentException('INVALID_BASELINE');
     $comparison[$field]=['before'=>$before,'after'=>$after,'changed'=>$before!==$after];
    }
    if($comparison===[])throw new \InvalidArgumentException('INVALID_BASELINE');
    $baselineComparison=['fields'=>$comparison,'changed_count'=>count(array_filter($comparison,static fn(array $c):bool=>$c['changed'])),'verification_scope'=>'USER_SUPPLIED_HTML_COMPARISON_ONLY'];
   }
   $actions=[
    'MISSING_TITLE'=>['priority'=>'P0','action'=>'ADD_UNIQUE_PAGE_TITLE','evidence_field'=>'title'],
    'H1_COUNT'=>['priority'=>'P1','action'=>'REVIEW_PRIMARY_HEADING','evidence_field'=>'h1_count'],
    'MISSING_DESCRIPTION'=>['priority'=>'P1','action'=>'ADD_META_DESCRIPTION','evidence_field'=>'description'],
    'MISSING_IMAGE_ALT'=>['priority'=>'P2','action'=>'ADD_MEANINGFUL_IMAGE_ALT','evidence_field'=>'images_missing_alt'],
    'MISSING_VIEWPORT'=>['priority'=>'P1','action'=>'ADD_VIEWPORT_META','evidence_field'=>'viewport_present'],
    'NOINDEX_META'=>['priority'=>'P0','action'=>'REVIEW_NOINDEX_DIRECTIVE','evidence_field'=>'robots_meta'],
    'EMPTY_LINKS'=>['priority'=>'P2','action'=>'REPAIR_EMPTY_LINK_TARGETS','evidence_field'=>'empty_links'],
    'INVALID_JSON_LD'=>['priority'=>'P1','action'=>'FIX_INVALID_JSON_LD','evidence_field'=>'invalid_json_ld_blocks']
   ];
   $recommendations=[];
   foreach($findings as $finding){
    $definition=$actions[$finding['code']];
    $recommendations[]=['finding_code'=>$finding['code'],'priority'=>$definition['priority'],'action_code'=>$definition['action'],'evidence'=>[$definition['evidence_field']=>$facts[$definition['evidence_field']]]];
   }
   if($service==='search_intent')$selected['query_term_count']=count($queryTerms);
   return ['service'=>$service,'analysis_version'=>self::VERSION,'source'=>'USER_SUPPLIED_HTML','status'=>'LOCAL_ANALYSIS_NOT_LIVE','observed_at'=>null,'execution_kind'=>'LOCAL_HTML_PROCESSOR','url'=>$url,'metrics'=>$selected,'findings'=>$findings,'recommendations'=>$recommendations,'query_alignment'=>$queryAlignment,'baseline_comparison'=>$baselineComparison,'limits'=>['No remote fetch, no external search, no live rankings or verified broken-link HTTP status. JSON-LD check validates JSON syntax and nonempty structure only, not schema.org semantics. HTML-only heuristic; no performance or mobile usability measurement.','Search-intent output, when present, reports exact token overlap only: no stemming, synonyms, semantic model, intent classification, SERP, index, or ranking evidence.']];
  } finally {libxml_clear_errors();libxml_use_internal_errors($previous);}
 }
}
