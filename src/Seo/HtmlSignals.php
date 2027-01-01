<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Offline, deterministic page-local signals. No remote link checking, indexing or ranking claims. */
require_once __DIR__.'/ModifiedDateEvidence.php';require_once __DIR__.'/DeclarationFactorEvidence.php';require_once __DIR__.'/RobotsMetaPolicy.php';require_once __DIR__.'/OnPageMetadata.php';
require_once __DIR__.'/StructuredDataDiagnostics.php';
require_once __DIR__.'/ContentEvidence.php';
require_once __DIR__.'/HtmlTextEvidence.php';
require_once __DIR__.'/InternationalSeoEvidence.php';
require_once __DIR__.'/InternalLinkEvidence.php';
require_once __DIR__.'/EntityEvidence.php';
require_once __DIR__.'/TrustProvenanceEvidence.php';
require_once __DIR__.'/AnswerStructureEvidence.php';
require_once __DIR__.'/BrandConsistencyEvidence.php';
require_once __DIR__.'/CaptureSignals.php';
require_once __DIR__.'/ContextualLinks.php';
final class HtmlSignals {
 // Run last on the private DOM. No extra parse, copy or network requests.
 private static function pageExtras(\DOMXPath $xp,string $base):array {
  $remove=static function(string $query)use($xp):void{
   foreach(iterator_to_array($xp->query($query)) as $node)$node->parentNode?->removeChild($node);
  };
  $url=$base;
  $remove('//noscript');
  $ref=trim($xp->evaluate('string(//base[@href]/@href)'));
  if($ref!=='')try{$base=\AIVisiory\Crawl\UrlReference::resolve($base,$ref);}
  catch(\InvalidArgumentException){return [];}
  $fonts=CaptureSignals::fonts($xp,$base);
  $remove('//script|//style|//*[@hidden or @aria-hidden="true" or @inert]');
  return ['E14'=>ContextualLinks::inspect($xp,$url,$base),'C15'=>$fonts[1],'D12'=>CaptureSignals::citations($xp,$base)[1],
          'H11'=>CaptureSignals::navigation($xp,$base)[1]];
 }
 public static function inspect(string $html,string $url,?string $verifiedBrand=null,?string $effectiveUrl=null,bool $inspectModificationDates=false,bool $allowUnavailableDates=false):array {
  if(strlen($html)>2097152)throw new \InvalidArgumentException('HTML_TOO_LARGE');
  if(!class_exists('DOMDocument'))throw new \RuntimeException('DOM_EXTENSION_REQUIRED');
  $baseUrl=$effectiveUrl??$url;$base=parse_url($baseUrl);if(!is_array($base)||!isset($base['scheme'],$base['host'])||trim((string)$base['host'])===''||isset($base['user'])||isset($base['pass'])||!in_array(strtolower($base['scheme']),['https','http'],true))throw new \InvalidArgumentException('INVALID_BASE_URL');
  $doc=new \DOMDocument();$old=libxml_use_internal_errors(true);
  try{$doc->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);}finally{libxml_clear_errors();libxml_use_internal_errors($old);}
  $xp=\AIVisiory\Seo\OnPageMetadata::analysisDom($doc);$links=['internal'=>0,'external'=>0,'fragment'=>0,'non_http'=>0,'invalid'=>0];$origin=strtolower(rtrim($base['host'],'.'));
  foreach($xp->query('//a[@href]') as $a){$href=trim($a->getAttribute('href'));
   if($href===''||preg_match('/[\x00-\x1f\x7f]/',$href)){$links['invalid']++;continue;}
   if($href[0]==='#'){$links['fragment']++;continue;}
   if(preg_match('~^(mailto:|tel:|javascript:|data:)~i',$href)){$links['non_http']++;continue;}
   if(str_starts_with($href,'//'))$href=$base['scheme'].':'.$href;
   $parts=parse_url($href);if($parts===false){$links['invalid']++;continue;}
   if(isset($parts['scheme'])&&!in_array(strtolower($parts['scheme']),['http','https'],true)){$links['non_http']++;continue;}
   if(isset($parts['user'])||isset($parts['pass'])){$links['invalid']++;continue;}
   if(isset($parts['scheme'])&&!isset($parts['host'])){$links['invalid']++;continue;}
   if(isset($parts['host'])&&trim((string)$parts['host'])===''){$links['invalid']++;continue;}
   $host=strtolower(rtrim($parts['host']??$origin,'.'));$links[$host===$origin?'internal':'external']++;
  }
  // Page-local internal linking evidence. Raw href counts are not a crawl graph:
  // relative variants may point to the same URL, and targets are not fetched.
  $internalLinking=['internal_links'=>0,'unique_raw_internal_hrefs'=>0,'repeated_raw_internal_hrefs'=>0,'internal_nofollow_links'=>0,'internal_empty_text_links'=>0,'internal_image_only_links'=>0,'internal_generic_anchor_links'=>0,'external_links'=>0,'status'=>'HTML_ONLY_TARGETS_NOT_CRAWLED'];
  $internalHrefs=[];$genericAnchors=['click here','read more','learn more','here','more','подробнее','детальніше','читати далі'];
  foreach($xp->query('//a[@href]') as $node){
   $href=trim($node->getAttribute('href'));
   if($href===''||preg_match('/[\x00-\x1f\x7f]/',$href)||$href[0]==='#'||preg_match('~^(mailto:|tel:|javascript:|data:)~i',$href))continue;
   $candidate=str_starts_with($href,'//')?$base['scheme'].':'.$href:$href;
   $parts=parse_url($candidate);
   if($parts===false||isset($parts['user'],$parts['pass'])||(isset($parts['scheme'])&&!in_array(strtolower($parts['scheme']),['http','https'],true))||(isset($parts['scheme'])&&!isset($parts['host'])))continue;
   if(isset($parts['host'])&&trim((string)$parts['host'])==='')continue;
   $host=strtolower(rtrim((string)($parts['host']??$origin),'.'));
   if($host!==$origin){$internalLinking['external_links']++;continue;}
   $internalLinking['internal_links']++;$internalHrefs[$href]=true;
   if(preg_match('/(?:^|\s)nofollow(?:$|\s)/i',$node->getAttribute('rel')))$internalLinking['internal_nofollow_links']++;
   $label=trim(preg_replace('/\s+/u',' ',$node->textContent)??'');
   if($label===''){
    if($xp->query('.//img[@alt]',$node)->length>0)$internalLinking['internal_image_only_links']++;
    else $internalLinking['internal_empty_text_links']++;
   }elseif(in_array(function_exists('mb_strtolower')?mb_strtolower($label,'UTF-8'):strtolower($label),$genericAnchors,true))$internalLinking['internal_generic_anchor_links']++;
  }
  $internalLinking['unique_raw_internal_hrefs']=count($internalHrefs);
  $internalLinking['repeated_raw_internal_hrefs']=$internalLinking['internal_links']-count($internalHrefs);
  $linkEntries=[];foreach($xp->query('//a[@href]') as $node)$linkEntries[]=['href'=>$node->getAttribute('href'),'text'=>ContextualLinks::linkText($node),'rel'=>$node->getAttribute('rel')];
  $normalizedInternalLinks=InternalLinkEvidence::inspect($baseUrl,$linkEntries);
  $scripts=[];
  foreach($xp->query('//script[@type and not(ancestor::template or ancestor::noscript)]') as $node){
   if(preg_match('~^application/ld\+json(?:\s*;|\s*$)~i',trim($node->getAttribute('type'))))$scripts[]=$node;
  }
  $schema=['blocks'=>0,'valid_json'=>0,'invalid_json'=>0,'types'=>[]];
  foreach($scripts as $node){$schema['blocks']++;$data=json_decode($node->textContent,true);if(json_last_error()!==JSON_ERROR_NONE||!is_array($data)){$schema['invalid_json']++;continue;}$schema['valid_json']++;self::collectTypes($data,$schema['types'],0);}
  $schema['types']=array_values(array_unique($schema['types']));sort($schema['types']);
  $jsonLdBlocks=[];foreach($scripts as $node)$jsonLdBlocks[]=$node->textContent;
  $schemaDiagnostics=StructuredDataDiagnostics::inspect($jsonLdBlocks);
  $entityEvidence=EntityEvidence::inspect($jsonLdBlocks);
  $robots=RobotsMetaPolicy::fromDom($xp);
  $robotsPolicy=RobotsMetaPolicy::inspect($robots);$noindex=$robotsPolicy['noindex'];
  // Expanded, page-local audit. These observations do not claim live SERP or indexing status.
  $headings=[];foreach(range(1,6) as $level){$nodes=$xp->query('//h'.$level);$headings['h'.$level]=$nodes->length;}$headings['total']=array_sum($headings);
  $meta=[];foreach($xp->query('//meta[@property or @name]') as $node){$key=strtolower(trim($node->getAttribute('property')?:$node->getAttribute('name')));if(in_array($key,['og:title','og:description','og:image','og:url','twitter:card','twitter:title','twitter:description','twitter:image','description','viewport'],true))$meta[$key]=trim($node->getAttribute('content'));}
  $alternates=[];foreach($xp->query('//link[@hreflang]') as $node){$language=trim($node->getAttribute('hreflang'));$href=trim($node->getAttribute('href'));if($language!==''&&$href!=='')$alternates[]=['lang'=>$language,'href'=>$href];}
  $canonical=[];foreach($xp->query('//link[@rel]') as $node){if(preg_match('/(?:^|\s)canonical(?:$|\s)/i',$node->getAttribute('rel')))$canonical[]=trim($node->getAttribute('href'));}
  $images=['total'=>0,'missing_alt_attribute'=>0,'empty_alt'=>0,'lazy_loaded'=>0,'missing_dimensions'=>0];
  foreach($xp->query('//img') as $img){$images['total']++;if(!$img->hasAttribute('alt'))$images['missing_alt_attribute']++;elseif(trim($img->getAttribute('alt'))==='')$images['empty_alt']++;if(strtolower(trim($img->getAttribute('loading')))==='lazy')$images['lazy_loaded']++;if(!$img->hasAttribute('width')||!$img->hasAttribute('height'))$images['missing_dimensions']++;}
  $sharedText=HtmlTextEvidence::fromDocument($doc);$joined=$sharedText['text'];$wordCount=$sharedText['word_count'];
  // On-page diagnostics are observations, not universal ranking thresholds.
  $metadataEvidence=OnPageMetadata::fromDom($xp);$headings=array_fill_keys(['h1','h2','h3','h4','h5','h6'],0);foreach($metadataEvidence['heading_sequence'] as $heading)$headings['h'.$heading['level']]++;$headings['total']=count($metadataEvidence['heading_sequence']);$titleTexts=$metadataEvidence['title_texts'];$descriptions=$metadataEvidence['description_texts'];$h1Texts=$metadataEvidence['h1_texts'];
  $onpage=['title_count'=>count($titleTexts),'title_text'=>$titleTexts[0]??null,'empty_title_count'=>count(array_filter($titleTexts,static fn($v)=>$v==='')),'meta_description_count'=>count($descriptions),'meta_description_text'=>$descriptions[0]??null,'empty_meta_description_count'=>count(array_filter($descriptions,static fn($v)=>$v==='')),'h1_count'=>count($h1Texts),'h1_texts'=>$h1Texts,'empty_h1_count'=>count(array_filter($h1Texts,static fn($v)=>$v==='')),'status'=>'HTML_ONLY_NOT_RANKING_VERIFIED'];
  // Deterministic content-structure diagnostics. These are observations, not ranking verdicts.
  $headingSequence=$metadataEvidence['heading_sequence'];$headingSkips=$metadataEvidence['heading_level_jumps'];
  $anchorSignals=['total'=>0,'empty_text'=>0,'image_only'=>0,'generic_text'=>0];
  $genericLabels=['click here','read more','learn more','here','more','подробнее','детальніше','читати далі'];
  foreach($xp->query('//a[@href]') as $node){
   $anchorSignals['total']++;
   $label=trim(preg_replace('/\s+/u',' ',$node->textContent)??'');
   if($label===''){
    if($xp->query('.//img[@alt]',$node)->length>0)$anchorSignals['image_only']++;
    else $anchorSignals['empty_text']++;
   }elseif(in_array(function_exists('mb_strtolower')?mb_strtolower($label,'UTF-8'):strtolower($label),$genericLabels,true))$anchorSignals['generic_text']++;
  }
  $contentStructure=['empty_secondary_headings'=>$metadataEvidence['empty_secondary_headings'],'heading_sequence'=>$headingSequence,'heading_level_jumps'=>$headingSkips,'anchors'=>$anchorSignals,'status'=>'HTML_ONLY_OBSERVATION'];
  $technical=['html_lang'=>trim($doc->documentElement?->getAttribute('lang')??''),'charset_meta_detected'=>$xp->query('//meta[@charset]')->length>0,'favicon_detected'=>$xp->query('//link[contains(translate(@rel,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"),"icon")]')->length>0,'forms'=>$xp->query('//form')->length,'iframes'=>$xp->query('//iframe')->length];
  // Explicit HTML content formatting evidence (not the document language).
  $formatting=['paragraphs'=>$xp->query('//main//p | //body//p[not(ancestor::main)]')->length,
   'lists'=>$xp->query('//ul | //ol')->length,
   'list_items'=>$xp->query('//li')->length,
   'tables'=>$xp->query('//table')->length,
   'emphasis_nodes'=>$xp->query('//strong | //em | //b | //i')->length,
   'blockquote_nodes'=>$xp->query('//blockquote')->length];
  $pagination=[];
  foreach($xp->query('//head/link[@rel]') as $node){
   $rel=strtolower(trim($node->getAttribute('rel')));
   foreach(['prev','next'] as $direction){
    if(preg_match('/(?:^|\s)'. $direction .'(?:$|\s)/',$rel))$pagination[$direction][]=trim($node->getAttribute('href'));
   }
  }
  // Transport hints are restricted to URLs literally present in the supplied HTML.
  // They do not prove that any remote resource can be fetched or rendered.
  $transport=['http_resource_references'=>0,'https_resource_references'=>0,'protocol_relative_references'=>0,'mixed_content_candidates'=>0];
  $securePage=strtolower((string)$base['scheme'])==='https';
  foreach($xp->query('//*[@src or @href or @action or @poster]') as $node){
   foreach(['src','href','action','poster'] as $attribute){
    if(!$node->hasAttribute($attribute))continue;
    $value=trim($node->getAttribute($attribute));
    if(preg_match('~^http://~i',$value)){
     $transport['http_resource_references']++;
     if($securePage)$transport['mixed_content_candidates']++;
    }elseif(preg_match('~^https://~i',$value))$transport['https_resource_references']++;
    elseif(str_starts_with($value,'//'))$transport['protocol_relative_references']++;
   }
  }
  $transport['status']='HTML_ONLY_NOT_BROWSER_VERIFIED';
  // Static, HTML-only diagnostics: no claims about browser execution or live performance.
  $resource=['scripts_external'=>0,'scripts_inline'=>0,'stylesheets_external'=>0,'inline_styles'=>0,'images_without_lazy_loading'=>0,'images_with_srcset'=>0,'external_scripts_without_integrity'=>0,'blank_target_links_without_noopener'=>0];
  foreach($xp->query('//script') as $node){if(trim($node->getAttribute('src'))!==''){$resource['scripts_external']++;if(!$node->hasAttribute('integrity'))$resource['external_scripts_without_integrity']++;}elseif(trim($node->textContent)!=='')$resource['scripts_inline']++;}
  foreach($xp->query('//link[@rel]') as $node){if(preg_match('/(?:^|\s)stylesheet(?:$|\s)/i',$node->getAttribute('rel'))&&trim($node->getAttribute('href'))!=='')$resource['stylesheets_external']++;}
  $resource['inline_styles']=$xp->query('//style')->length;
  foreach($xp->query('//img') as $node){if(strtolower(trim($node->getAttribute('loading')))!=='lazy')$resource['images_without_lazy_loading']++;if(trim($node->getAttribute('srcset'))!=='')$resource['images_with_srcset']++;}
  foreach($xp->query('//a[@target]') as $node){if(strtolower(trim($node->getAttribute('target')))==='_blank'&&!preg_match('/(?:^|\s)noopener(?:$|\s)/i',$node->getAttribute('rel')))$resource['blank_target_links_without_noopener']++;}
  $resource['status']='HTML_ONLY_NOT_LIVE_MEASURED';
  // Bounded markup observations for factors that can be described from the
  // supplied HTML. These are not browser, network, performance or compliance
  // measurements; consumers must preserve this limitation.
  $markup=['html_bytes'=>strlen($html),'script_external_count'=>0,'script_inline_count'=>0,
   'head_blocking_script_count'=>0,'stylesheet_reference_count'=>0,'head_stylesheet_reference_count'=>0,
   'third_party_script_count'=>0,'resource_reference_count'=>0,'generic_image_filename_count'=>0,
   'legacy_image_format_count'=>0,'webp_src_count'=>0,'avif_src_count'=>0,'modern_picture_type_count'=>0,'breadcrumb_markup_count'=>0,
   'navigation_count'=>$xp->query('//*[self::nav or @role="navigation"][not(ancestor-or-self::*[@hidden or @inert or @aria-hidden="true" or self::template or self::noscript])]')->length,
   'contact_link_count'=>0,'privacy_link_count'=>0,'terms_link_count'=>0,
   'form_count'=>$xp->query('//form')->length,'form_control_count'=>0,'required_control_count'=>0,
   'unlabelled_control_count'=>0,'unnamed_interactive_count'=>0,'insecure_form_action_count'=>0,
   'password_form_without_post_count'=>0,'search_control_count'=>0,'filter_control_count'=>0,'cta_candidate_count'=>0,
   'viewport_meta_count'=>$xp->query('//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="viewport"]')->length];
  $genericImageNames=['image','img','photo','picture','banner','download','untitled'];
  foreach($xp->query('//img[@src]') as $node){
   $src=trim($node->getAttribute('src'));if($src!=='')$markup['resource_reference_count']++;
   $path=parse_url($src,PHP_URL_PATH);$baseName=is_string($path)?strtolower(pathinfo($path,PATHINFO_FILENAME)):'';
   if($baseName!==''&&(in_array($baseName,$genericImageNames,true)||preg_match('/^(?:img|image|photo)[-_]?\d+$/',$baseName)||preg_match('/^[a-f0-9]{16,}$/',$baseName)))$markup['generic_image_filename_count']++;
   if(is_string($path)&&preg_match('/\.webp$/i',$path))$markup['webp_src_count']++;
   if(is_string($path)&&preg_match('/\.avif$/i',$path))$markup['avif_src_count']++;
   if(is_string($path)&&preg_match('/\.(?:bmp|tiff?)$/i',$path))$markup['legacy_image_format_count']++;
  }
  $markup['modern_srcset_count']=0;
  foreach($xp->query('//picture/source[@srcset]|//img[@srcset]') as $node){
   // Count explicit candidates only, excluding inline data URLs.
   $srcset=trim($node->getAttribute('srcset'));
   if(preg_match('~(?:^|,\\s*)data:~i',$srcset))continue;
   foreach(preg_split('/\\s*,\\s*/',$srcset) as $candidate){
    if(preg_match('~^([^\s]+)(?:\s+(?:[1-9]\d*w|\d+(?:\.\d+)?x))?$~D',$candidate,$m)
      &&preg_match('~\.(?:webp|avif)$~i',(string)parse_url($m[1],PHP_URL_PATH)))$markup['modern_srcset_count']++;
   }
  }
  foreach($xp->query('//picture/source[@type]') as $node)if(in_array(strtolower(trim($node->getAttribute('type'))),['image/webp','image/avif'],true))$markup['modern_picture_type_count']++;
  require_once __DIR__.'/../Crawl/UrlReference.php';
  $scriptBase=$baseUrl;
  $markup['unresolved_script_count']=0;
  $ref=trim($xp->evaluate('string(//base[@href]/@href)'));
  if($ref!=='')try{$scriptBase=\AIVisiory\Crawl\UrlReference::resolve($baseUrl,$ref);}catch(\InvalidArgumentException){}
  foreach($xp->query('//script') as $node){
   $src=trim($node->getAttribute('src'));
   if(str_starts_with(strtolower(trim($node->getAttribute('type'))),'application/ld+json'))continue;
   if($src===''){$markup['script_inline_count']++;continue;}
   $markup['script_external_count']++;$markup['resource_reference_count']++;
   if($xp->query('ancestor::head',$node)->length>0&&!$node->hasAttribute('async')&&!$node->hasAttribute('defer')&&strtolower(trim($node->getAttribute('type')))!=='module')$markup['head_blocking_script_count']++;
   try{
    $absolute=\AIVisiory\Crawl\UrlReference::resolve($scriptBase,$src);
    if(strtolower(rtrim((string)parse_url($absolute,PHP_URL_HOST),'.'))!==$origin)$markup['third_party_script_count']++;
   }catch(\InvalidArgumentException){$markup['unresolved_script_count']++;}
  }
  foreach($xp->query('//link[@href]') as $node){
   $rel=strtolower(trim($node->getAttribute('rel')));$href=trim($node->getAttribute('href'));
   if(preg_match('/(?:^|\s)(?:stylesheet|preload|modulepreload|icon)(?:$|\s)/',$rel)&&$href!=='')$markup['resource_reference_count']++;
   if(preg_match('/(?:^|\s)stylesheet(?:$|\s)/',$rel)&&$href!==''){
    $markup['stylesheet_reference_count']++;
    if($xp->query('ancestor::head',$node)->length>0&&strtolower(trim($node->getAttribute('media')))!=='print'&&!$node->hasAttribute('disabled'))$markup['head_stylesheet_reference_count']++;
   }
  }
  foreach($xp->query('//iframe[@src]|//video[@src]|//audio[@src]|//source[@src]') as $node)if(trim($node->getAttribute('src'))!=='')$markup['resource_reference_count']++;
  $markup['breadcrumb_markup_count']=$xp->query('//nav[contains(translate(@aria-label,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"),"breadcrumb")] | //*[@typeof and contains(translate(@typeof,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"),"breadcrumblist")]')->length;
  $markup['breadcrumb_markup_count']+=count(array_filter($schema['types'],static fn(string $type):bool=>preg_match('~^(?:https?://schema\.org/)?BreadcrumbList$~iD',trim($type))===1));
  $markup['contact_barriers']=0;
  $recordContact=static function(\DOMElement $node)use(&$markup,$xp):void{
   $markup['contact_link_count']++;
   $blocked=$xp->evaluate('boolean(ancestor-or-self::*[@hidden or @inert or @aria-hidden="true" or self::template or self::noscript])',$node);
   $name=trim($node->getAttribute('aria-label'));
   foreach(preg_split('/\s+/',trim($node->getAttribute('aria-labelledby')),-1,PREG_SPLIT_NO_EMPTY) as $id){
    if(preg_match('/\S/u',$node->ownerDocument->getElementById($id)?->textContent??'')){$name='label';break;}
   }
   if($name===''){
    foreach($xp->query('.//text() | .//img/@alt',$node) as $part){
     if(!$xp->evaluate('boolean(ancestor::*[@hidden or @inert or @aria-hidden="true" or self::script or self::style])',$part)
      &&preg_match('/\S/u',$part->textContent)){$name='content';break;}
    }
   }
   if($blocked||preg_match('/^-\d+$/D',trim($node->getAttribute('tabindex')))||!preg_match('/\S/u',$name))$markup['contact_barriers']++;
  };
  foreach($xp->query('//a[@href]') as $node){
   $href=strtolower(trim($node->getAttribute('href')));$label=function_exists('mb_strtolower')?mb_strtolower(trim($node->textContent),'UTF-8'):strtolower(trim($node->textContent));
   if($href===''||$href==='#'||strlen($href)>2048||preg_match('/[\x00-\x20\x7f]/',$href)||str_contains($href,'\\'))continue;
   if(str_starts_with($href,'tel:')){
    if(preg_match('~^tel:\+?[0-9().-]*[0-9][0-9().-]*(?:;ext=\d+)?$~D',$href))$recordContact($node);
    continue;
   }
   if(str_starts_with($href,'mailto:')){
    if(filter_var(rawurldecode(explode('?',substr($href,7),2)[0]),FILTER_VALIDATE_EMAIL))$recordContact($node);
    continue;
   }
   $linkParts=parse_url($href);if($linkParts===false||isset($linkParts['user'])||isset($linkParts['pass']))continue;
   $scheme=$linkParts['scheme']??'';
   if($scheme!==''&&!in_array($scheme,['http','https'],true))continue;
   if(($scheme!==''||str_starts_with($href,'//'))&&empty($linkParts['host']))continue;
   // Match a destination leaf or a whole caption, never search terms in a query.
   $leaf=rawurldecode(basename(rtrim($linkParts['path']??'','/')));
   $leaf=preg_replace('/\.(?:html?|php)$/i','',$leaf);
   $label=preg_replace('/\s+/u',' ',trim($label));
   foreach([
    'contact'=>'contacts?|contact us|get in touch|контакты|контакти|связаться с нами|зв’язатися з нами',
    'privacy'=>'privacy(?: policy| notice)?|(?:политика )?конфиденциальности|(?:політика )?конфіденційності',
    'terms'=>'terms(?: (?:of (?:use|service)|and conditions|& conditions))?|условия(?: использования| обслуживания)?|умови(?: використання| обслуговування)?',
   ] as $type=>$pattern){
    $match='~^(?:'.$pattern.')$~iuD';
    if(preg_match($match,str_replace(['-','_'],' ',$leaf))||preg_match($match,$label)){
     if($type==='contact')$recordContact($node);else $markup[$type.'_link_count']++;
    }
   }
  }
  $available=static function(\DOMElement $node)use($xp):bool{
   return !$node->hasAttribute('disabled')&&!$xp->query('ancestor-or-self::*[@hidden or @inert or self::template or self::noscript or self::fieldset[@disabled] or translate(@aria-hidden,"TRUE","true")="true" or translate(@aria-disabled,"TRUE","true")="true"]',$node)->length;
  };
  $markup+=['form_missing_labels'=>0,'required_unlabelled'=>0,'discovery_unlabelled'=>0,'lead_forms'=>0,'lead_issues'=>0,'inactive_ctas'=>0];
  $lead=[];$exclude=[];
  $searchPattern='~(?:^|[\s_-])(?:search|find|query|поиск|знайти|пошук)(?:$|[\s_-])~iu';
  $filterPattern='~(?:^|[\s_-])(?:filter|category|price|sort|фильтр|категория|категорія|ціна|цена|сорт)(?:$|[\s_-])~iu';
  // A label names one target. Its options and current field value are not label text.
  $knownLabels=new \SplObjectStorage();
  $labelable='self::input[not(translate(@type,"HIDDEN","hidden")="hidden")] or self::select or self::textarea or self::button or self::meter or self::output or self::progress';
  foreach($xp->query('//label[not(ancestor::template or ancestor::noscript)]') as $label){
   $target=$label->hasAttribute('for')?$doc->getElementById($label->getAttribute('for')):$xp->query("(.//*[$labelable])[1]",$label)->item(0);
   if(!$target)continue;
   foreach($xp->query(".//text()[normalize-space()] | .//img/@alt",$label) as $part){
    if(!preg_match('/\S/u',$part->nodeValue)||$xp->evaluate("boolean(ancestor::*[$labelable or self::script or self::style or self::template or self::noscript])",$part))continue;
    $knownLabels[$target]=true;
    break;
   }
  }
  foreach($xp->query('//input|//textarea|//select') as $node){
   if(!$available($node))continue;
   $type=strtolower(trim($node->getAttribute('type')));if($node->nodeName==='input'&&in_array($type,['hidden','submit','reset','button','image'],true))continue;
   $id=$node->getAttribute('id');
   $labelledBy=trim($node->getAttribute('aria-labelledby'));$ariaReference=false;
   if($labelledBy!=='')foreach(preg_split('/\s+/',$labelledBy) as $reference){$label=$doc->getElementById($reference);if($label&&preg_match('/\S/u',$label->textContent)){$ariaReference=true;break;}}
   $missing=!$ariaReference&&!preg_match('/\S/u',$node->getAttribute('aria-label'))&&!isset($knownLabels[$node]);
   if($missing)$markup['unlabelled_control_count']++;
   $hint=trim($node->getAttribute('name').' '.$id.' '.$node->getAttribute('placeholder').' '.$node->getAttribute('aria-label'));
   $search=$type==='search'||preg_match($searchPattern,$hint);
   $filter=$node->nodeName==='select'&&preg_match($filterPattern,$hint);
   if($search)$markup['search_control_count']++;
   if($filter)$markup['filter_control_count']++;
   if(($search||$filter)&&$missing)$markup['discovery_unlabelled']++;
   $form=$node->hasAttribute('form')?$doc->getElementById($node->getAttribute('form')):$xp->query('ancestor::form[1]',$node)->item(0);
   if(!$form||$form->nodeName!=='form'||!$available($form))continue;
   $markup['form_control_count']++;
   if($missing)$markup['form_missing_labels']++;
   if($node->hasAttribute('required')||strtolower($node->getAttribute('aria-required'))==='true'){
    $markup['required_control_count']++;
    if($missing)$markup['required_unlabelled']++;
   }
   $path=$form->getNodePath();
   if($type==='password'||$search||strtolower($form->getAttribute('role'))==='search')$exclude[$path]=true;
   if(in_array($type,['email','tel'],true))$lead[$path]=($lead[$path]??false)||$missing||trim($node->getAttribute('name'))==='';
  }
  $lead=array_diff_key($lead,$exclude);
  $markup['lead_forms']=count($lead);
  $markup['lead_issues']=count(array_filter($lead));
  foreach($xp->query('//form') as $node){
   if(strtolower((string)$base['scheme'])==='https'&&preg_match('~^http://~i',trim($node->getAttribute('action'))))$markup['insecure_form_action_count']++;
   if($xp->query('.//input[translate(@type,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="password"]',$node)->length&&strtolower($node->getAttribute('method'))!=='post')$markup['password_form_without_post_count']++;
  }
  $markup['nav_targets']=$markup['nav_faults']=0;
  foreach($xp->query('//a[@href]|//button') as $node){
   if(!$available($node))continue;
   $labelledBy=trim($node->getAttribute('aria-labelledby'));$ariaReference=false;
   if($labelledBy!=='')foreach(preg_split('/\s+/',$labelledBy) as $reference){$label=$doc->getElementById($reference);if($label&&preg_match('/\S/u',$label->textContent)){$ariaReference=true;break;}}
   $name=trim($node->textContent)!==''||trim($node->getAttribute('aria-label'))!==''||$ariaReference||trim($node->getAttribute('title'))!==''||$xp->query('.//img[normalize-space(@alt)!=""]',$node)->length>0;
   if(!$name)$markup['unnamed_interactive_count']++;
   if($node->nodeName==='a'&&$xp->evaluate('boolean(ancestor::nav|ancestor::*[@role="navigation"])',$node)){
    $markup['nav_targets']++;
    $href=trim($node->getAttribute('href'));
    if(!$name||$href===''||$href==='#'||preg_match('/^javascript:/i',$href))$markup['nav_faults']++;
   }
  }
  $ctaPattern='~(?:\\b(?:start|get started|book|contact|buy|purchase|checkout|subscribe|request|quote|analyze|analyse|run analysis|add to cart|sign up|send request|submit)\\b|начать|почати|купить|купити|заказать|замовити|заявк|аналіз|анализ|проаналіз|проанализ|связаться|зв.?язатися)~iu';
  foreach($xp->query('//a[@href]|//button|//input[translate(@type,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="submit"]') as $node){
   $label=trim(preg_replace('/\\s+/u',' ',$node->textContent.' '.$node->getAttribute('aria-label').' '.$node->getAttribute('value'))??'');
   if($label!==''&&preg_match($ctaPattern,$label)){
    if(!$available($node)||($node->nodeName==='a'&&in_array(trim($node->getAttribute('href')),['','#'],true)))$markup['inactive_ctas']++;
    else $markup['cta_candidate_count']++;
   }
  }
  $markup['source']='SUPPLIED_HTML_MARKUP_ONLY';
  $modifiedDates=null;
  if($inspectModificationDates){
   try{$modifiedDates=ModifiedDateEvidence::inspect($xp);}
   catch(\InvalidArgumentException $failure){
    // Do not reject the other page measurements or partially accept truncated dates.
    if(!$allowUnavailableDates||!in_array($failure->getMessage(),['DECLARATION_LIMIT','MODIFICATION_DATE_LIMIT'],true))throw $failure;
   }
  }
  $result=['modified_date_evidence'=>$modifiedDates,'declaration_factor_evidence'=>DeclarationFactorEvidence::inspect($xp,$baseUrl),'url'=>$url,'source'=>'HTML_ONLY','links'=>$links,'internal_linking'=>$internalLinking,'normalized_internal_link_evidence'=>$normalizedInternalLinks,'structured_data'=>$schema,'structured_data_diagnostics'=>$schemaDiagnostics,'entity_evidence'=>$entityEvidence,'trust_provenance_evidence'=>TrustProvenanceEvidence::inspect($xp,$baseUrl),'answer_structure_evidence'=>AnswerStructureEvidence::inspect($xp),'brand_consistency_evidence'=>BrandConsistencyEvidence::inspect($verifiedBrand,['html_title'=>$onpage['title_text']??null,'og_title'=>$meta['og:title']??null,'twitter_title'=>$meta['twitter:title']??null]),'robots_meta'=>$robots,'headings'=>$headings,'metadata'=>$meta,'hreflang'=>$alternates,'canonical_links'=>$canonical,'international_seo_evidence'=>InternationalSeoEvidence::inspect($url,$canonical,$alternates),'images'=>$images,'resource_hints'=>$resource,'markup_observations'=>$markup,'on_page'=>$onpage,'content_structure'=>$contentStructure,'content_evidence'=>ContentEvidence::inspect($joined,$headingSequence,$sharedText['sentence_text']),'content'=>['visible_word_count_estimate'=>$wordCount,'text_method'=>$sharedText['method'],'text_scope'=>$sharedText['scope'],'text_sha256'=>$sharedText['sha256'],'ambiguous_main'=>$sharedText['ambiguous_main'],'limitation'=>$sharedText['limitation']],'technical'=>$technical,'content_formatting'=>$formatting,'pagination_links'=>$pagination,'transport_hints'=>$transport,'noindex_meta_detected'=>$noindex,'nofollow_meta_detected'=>$robotsPolicy['nofollow'],'robots_directives'=>$robotsPolicy['directives'],'indexability_status'=>'NOT_VERIFIED','broken_links_status'=>'NOT_CHECKED','sitemap_status'=>'NOT_CHECKED'];
  $result['page_extras']=self::pageExtras($xp,$baseUrl);
  return $result;
 }
 private static function collectTypes(array $data,array &$types,int $depth):void {if($depth>12)return;if(isset($data['@type'])){foreach((array)$data['@type'] as $type)if(is_string($type)&&strlen($type)<=120)$types[]=$type;}foreach($data as $value)if(is_array($value)){if(array_is_list($value)){foreach($value as $entry)if(is_array($entry))self::collectTypes($entry,$types,$depth+1);}else self::collectTypes($value,$types,$depth+1);}}
}
