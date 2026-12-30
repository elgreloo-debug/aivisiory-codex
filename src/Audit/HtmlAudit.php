<?php
declare(strict_types=1);
namespace AIVisiory\Audit;
require_once __DIR__.'/../Seo/RobotsMetaPolicy.php';require_once __DIR__.'/../Seo/OnPageMetadata.php';
require_once __DIR__.'/SchemaAudit.php';
/** Bounded single-page observations. No network, JS rendering, ranking or index verification. */
final class HtmlAudit {
 public const VERSION='html-diagnostics-v272';
 public static function run(string $html,string $url):array {
  if(trim($html)===''||strlen($html)>1048576||!preg_match('//u',$html))throw new \InvalidArgumentException('INVALID_HTML');
  if(strlen($url)>2048||!filter_var($url,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['https','http'],true)||parse_url($url,PHP_URL_USER)!==null||parse_url($url,PHP_URL_PASS)!==null||preg_match('/[\x00-\x1f\x7f]/',$url))throw new \InvalidArgumentException('INVALID_URL');
  $old=libxml_use_internal_errors(true);$doc=new \DOMDocument();
  try{$doc->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);}finally{libxml_clear_errors();libxml_use_internal_errors($old);}
  $xp=\AIVisiory\Seo\OnPageMetadata::analysisDom($doc);$checks=[];
  $add=static function(string $code,array $factors,string $status,array $evidence,string $severity='medium')use(&$checks):void{$checks[]=['code'=>$code,'factors'=>$factors,'status'=>$status,'evidence'=>$evidence,'severity'=>$severity,'source'=>'USER_SUPPLIED_HTML'];};
  $clip=static fn(string $v):string=>mb_substr(trim($v),0,300,'UTF-8');
  $headValues=static function(string $query,string $attribute='')use($xp,$clip):array{$a=[];foreach($xp->query($query) as $n)$a[]=trim($attribute!==''?$n->getAttribute($attribute):$n->textContent);return $a;};
  $canon=$headValues('//link[contains(concat(" ",normalize-space(translate(@rel,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"))," ")," canonical ")]','href');
  $add('CANONICAL_CONFLICT',['A07','A31'],count(array_unique($canon))>1?'ISSUE':(count($canon)?'PASS':'NOT_MEASURED'),['count'=>count($canon),'distinct'=>count(array_unique($canon))], 'high');
  $invalidCanonical=0;foreach($canon as $value)if($value===''||preg_match('~^(?:javascript|data|file):~i',$value)||str_contains($value,'#'))$invalidCanonical++;
  $add('CANONICAL_TARGET',['A07','A31'],!$canon?'NOT_MEASURED':($invalidCanonical?'ISSUE':'PASS'),['invalid_targets'=>$invalidCanonical,'scope'=>'syntax_only_no_target_fetch'],'high');
  $robots=\AIVisiory\Seo\RobotsMetaPolicy::inspect(\AIVisiory\Seo\RobotsMetaPolicy::fromDom($xp));
  $conflict=count(array_intersect($robots['directives'],['index','all']))>0&&$robots['noindex']
   ||count(array_intersect($robots['directives'],['follow','all']))>0&&$robots['nofollow'];
  $add('ROBOTS_CONFLICT',['A03','A35'],$conflict?'ISSUE':'PASS',['directives'=>implode(',',$robots['directives']),'scope'=>'HTML_meta_only'],'high');
  $metadata=\AIVisiory\Seo\OnPageMetadata::fromDom($xp);$title=$metadata['title_texts'];$description=$metadata['description_texts'];
  $add('DUPLICATE_TITLE',['B01'],count($title)>1?'ISSUE':'PASS',['elements'=>count($title)]);
  $add('DUPLICATE_DESCRIPTION',['B02'],count($description)>1?'ISSUE':'PASS',['elements'=>count($description)]);
  $skips=count($metadata['heading_level_jumps']);$emptyHeadings=$metadata['empty_headings'];$headings=count($metadata['heading_sequence']);
  $add('HEADING_STRUCTURE',['B04','B18'],($skips||$emptyHeadings)?'ISSUE':($headings?'PASS':'NOT_MEASURED'),['headings'=>$headings,'skipped_levels'=>$skips,'empty'=>$emptyHeadings],'low');
  $language=trim($doc->documentElement?->getAttribute('lang')??'');
  $add('HTML_LANGUAGE',['N11'],preg_match('/^[a-zA-Z]{2,3}(?:-[a-zA-Z0-9]{2,8})*$/D',$language)?'PASS':'ISSUE',['lang'=>$clip($language)]);
  $mixed=0;$scheme=strtolower((string)parse_url($url,PHP_URL_SCHEME));$resourceCount=0;
  foreach($xp->query('//script[@src]|//img[@src]|//iframe[@src]|//link[@href]|//video[@src]|//audio[@src]|//source[@src]|//form[@action]') as $n){
   if($n->nodeName==='link'&&!preg_match('/(?:^|\s)(?:stylesheet|preload|modulepreload)(?:\s|$)/i',$n->getAttribute('rel')))continue;
   $resourceCount++;$target=$n->getAttribute($n->hasAttribute('src')?'src':($n->hasAttribute('action')?'action':'href'));if(preg_match('~^http://~i',trim($target)))$mixed++;
  }
  // srcset contains a list of URLs and descriptors; observe HTTP candidates without fetching.
  foreach($xp->query('//img[@srcset]|//source[@srcset]') as $n)if(preg_match('~(?:^|[,\s])http://~i',$n->getAttribute('srcset')))$mixed++;
  $add('MIXED_CONTENT',['A11'],$scheme!=='https'?'NOT_APPLICABLE':($mixed?'ISSUE':'PASS'),['http_resource_references'=>$mixed,'resources'=>$resourceCount],'high');
  $images=0;$missingAlt=0;$emptyAlt=0;$missingDimensions=0;$legacy=0;$eager=0;
  foreach($xp->query('//img') as $n){$images++;if(!$n->hasAttribute('alt'))$missingAlt++;elseif(trim($n->getAttribute('alt'))==='')$emptyAlt++;if(!preg_match('/^\d+$/D',$n->getAttribute('width'))||!preg_match('/^\d+$/D',$n->getAttribute('height'))||(int)$n->getAttribute('width')<1||(int)$n->getAttribute('height')<1)$missingDimensions++;if(preg_match('/\.(?:bmp|tiff?)(?:[?#]|$)/i',$n->getAttribute('src')))$legacy++;if(strtolower($n->getAttribute('loading'))==='lazy')$eager++;}
  $add('MISSING_ALT_ATTRIBUTE',['B14'],!$images?'NOT_APPLICABLE':($missingAlt?'ISSUE':'PASS'),['images'=>$images,'missing_attribute'=>$missingAlt,'empty_alt_requires_context'=>$emptyAlt]);
  $add('IMAGE_DIMENSIONS',['C03'],!$images?'NOT_APPLICABLE':($missingDimensions?'ISSUE':'PASS'),['images'=>$images,'missing_dimensions'=>$missingDimensions,'scope'=>'HTML_attributes_only_not_measured_CLS'],'low');
  $add('IMAGE_FORMAT',['C11'],!$images?'NOT_APPLICABLE':($legacy?'ISSUE':'PASS'),['legacy_formats'=>$legacy,'scope'=>'URL_extension_only_no_compression_measurement'],'low');
  $labels=[];foreach($xp->query('//label[@for]') as $n)if(trim($n->textContent)!=='')$labels[$n->getAttribute('for')]=true;
  $controls=0;$unlabelled=0;$formCount=$xp->query('//form')->length;$insecureForms=0;$passwordGet=0;
  foreach($xp->query('//input|//textarea|//select') as $n){$type=strtolower($n->getAttribute('type'));if($n->nodeName==='input'&&in_array($type,['hidden','submit','reset','button','image'],true))continue;$controls++;$wrap=$xp->query('ancestor::label[normalize-space(.)!=""]',$n)->length>0;$labelledBy=trim($n->getAttribute('aria-labelledby'));$hasReference=false;
   if($labelledBy!=='')foreach(preg_split('/\s+/',$labelledBy) as $ref){$node=$doc->getElementById($ref);if($node&&trim($node->textContent)!=='')$hasReference=true;}
   if(!$wrap&&!isset($labels[$n->getAttribute('id')])&&trim($n->getAttribute('aria-label'))===''&&!$hasReference)$unlabelled++;
  }
  foreach($xp->query('//form') as $n){if($scheme==='https'&&preg_match('~^http://~i',trim($n->getAttribute('action'))))$insecureForms++;if(strtolower($n->getAttribute('method'))!=='post'&&$xp->query('.//input[translate(@type,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="password"]',$n)->length)$passwordGet++;}
  $add('FORM_LABELS',['H05','H16','I05','I06'],!$controls?'NOT_APPLICABLE':($unlabelled?'ISSUE':'PASS'),['controls'=>$controls,'without_detectable_label'=>$unlabelled]);
  $add('FORM_SECURITY',['A29','H05'],!$formCount?'NOT_APPLICABLE':(($insecureForms||$passwordGet)?'ISSUE':'PASS'),['insecure_actions'=>$insecureForms,'password_forms_without_post'=>$passwordGet],'high');
  $buttons=0;$unnamed=0;
  foreach($xp->query('//button|//a[@href]') as $n){$buttons++;if(trim($n->textContent)===''&&trim($n->getAttribute('aria-label'))===''&&trim($n->getAttribute('title'))===''&&$xp->query('.//img[normalize-space(@alt)!=""]',$n)->length===0)$unnamed++;}
  $add('INTERACTIVE_NAMES',['H16','I05'],!$buttons?'NOT_APPLICABLE':($unnamed?'ISSUE':'PASS'),['interactive_elements'=>$buttons,'without_detectable_name'=>$unnamed]);
  $newTargets=0;$unsafe=0;$emptyAnchors=0;
  foreach($xp->query('//a') as $n){$href=trim($n->getAttribute('href'));if($href===''||$href==='#')$emptyAnchors++;if(strtolower($n->getAttribute('target'))==='_blank'){$newTargets++;if(!preg_match('/(?:^|\s)(?:noopener|noreferrer)(?:\s|$)/i',$n->getAttribute('rel')))$unsafe++;}}
  $add('LINK_TARGET_REL',['A29'],!$newTargets?'NOT_APPLICABLE':($unsafe?'ISSUE':'PASS'),['blank_targets'=>$newTargets,'missing_explicit_rel'=>$unsafe,'scope'=>'defence_in_depth_modern_browsers_may_imply_noopener'],'low');
  $add('EMPTY_ANCHORS',['E08'],($emptyAnchors?'ISSUE':'PASS'),['empty_targets'=>$emptyAnchors,'scope'=>'not_remote_link_health'],'low');
  $alternates=0;$invalidAlternates=0;$langs=[];$duplicateLang=0;
  foreach($xp->query('//link[@hreflang]') as $n){$alternates++;$lang=strtolower(trim($n->getAttribute('hreflang')));$target=trim($n->getAttribute('href'));if($lang!=='x-default'&&!preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/D',$lang))$invalidAlternates++;if(!filter_var($target,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($target,PHP_URL_SCHEME)),['https','http'],true))$invalidAlternates++;if(isset($langs[$lang])&&$langs[$lang]!==$target)$duplicateLang++;$langs[$lang]=$target;}
  $add('HREFLANG_SYNTAX',['A22','N10'],!$alternates?'NOT_APPLICABLE':(($invalidAlternates||$duplicateLang)?'ISSUE':'PASS'),['alternates'=>$alternates,'invalid'=>$invalidAlternates,'conflicting_languages'=>$duplicateLang,'scope'=>'syntax_only_not_reciprocity']);
  $viewports=$headValues('//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="viewport"]','content');$zoomBlocked=false;foreach($viewports as $v)if(preg_match('/user-scalable\s*=\s*no|maximum-scale\s*=\s*(?:0(?:\.\d+)?|1(?:\.0+)?)(?:\s*[,;]|\s*$)/i',$v))$zoomBlocked=true;
  $add('VIEWPORT_ZOOM',['I05','I16'],!$viewports?'NOT_MEASURED':($zoomBlocked?'ISSUE':'PASS'),['zoom_restricted'=>$zoomBlocked,'scope'=>'markup_only_not_mobile_rendering']);
  $ids=[];$duplicateIds=0;foreach($xp->query('//*[@id]') as $n){$id=$n->getAttribute('id');if($id==='')continue;if(isset($ids[$id]))$duplicateIds++;$ids[$id]=true;}
  $add('DUPLICATE_IDS',['I05'],($duplicateIds?'ISSUE':'PASS'),['duplicate_id_occurrences'=>$duplicateIds],'low');
  $schema=SchemaAudit::run($xp);foreach($schema['checks'] as $c)$checks[]=$c;
  return ['version'=>self::VERSION,'source'=>'USER_SUPPLIED_HTML','url'=>$url,'checks'=>$checks,'schema_types'=>$schema['types'],'draft_sources'=>['title'=>$clip((string)$xp->evaluate('string(//meta[translate(@property,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="og:title"]/@content)')),'description'=>$clip((string)$xp->evaluate('string(//meta[translate(@property,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="og:description"]/@content)')),'h1'=>$clip((string)$xp->evaluate('string(//title[1])'))],'limits'=>['Markup observations only, not rendered accessibility, remote indexing, actual conversion, ranking or measured performance.','A passing local rule does not certify the complete factor. JSON-LD profiles are advisory, not Google rich-result eligibility.']];
 }
}
