<?php
declare(strict_types=1);
namespace AIVisiory\PageSet;
require_once __DIR__.'/../Crawl/UrlReference.php';
require_once __DIR__.'/../Seo/HtmlEvidenceInput.php';
require_once __DIR__.'/../Seo/HtmlTextEvidence.php';
use AIVisiory\Crawl\UrlReference;
/** Static supplied markup only; never fetched/rendered. Persist fingerprints and annotations, never main text. */
final class PageFeatures {
 public const METHOD=\AIVisiory\Seo\HtmlTextEvidence::VERSION;
 public static function extract(string $html,string $url,int $urlId):array {
  if($urlId<1||trim($html)===''||strlen($html)>1048576||!preg_match('//u',$html)||str_contains($html,"\0"))throw new \InvalidArgumentException('INVALID_SET_HTML');
  $url=UrlReference::absolute($url);\AIVisiory\Seo\HtmlEvidenceInput::validate($html,$url);$doc=new \DOMDocument();$old=libxml_use_internal_errors(true);
  try{$doc->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);}finally{libxml_clear_errors();libxml_use_internal_errors($old);}
  $xp=new \DOMXPath($doc);if($xp->query('//*')->length>50000)throw new \InvalidArgumentException('HTML_COMPLEXITY_LIMIT');
  $shared=\AIVisiory\Seo\HtmlTextEvidence::fromDocument($doc);$text=$shared['text'];$scope=$shared['scope'];$chars=$shared['chars'];
  $links=$xp->query('//link[@hreflang]');if($links->length>100)throw new \InvalidArgumentException('HREFLANG_LIMIT');$annotations=[];$invalid=0;$unknown=0;
  foreach($links as $link){
   $lang=strtolower(trim($link->getAttribute('hreflang')));$href=trim($link->getAttribute('href'));$rel=preg_split('/\s+/',strtolower(trim($link->getAttribute('rel'))));$head=false;for($p=$link->parentNode;$p;$p=$p->parentNode)if($p instanceof \DOMElement&&strtolower($p->tagName)==='head'){$head=true;break;}
   $valid=$head&&in_array('alternate',$rel,true)&&self::language($lang)!=='INVALID';$codeState=self::language($lang);
   try{if(isset(parse_url($href)['fragment']))throw new \InvalidArgumentException('FRAGMENT');$target=UrlReference::absolute($href);}catch(\InvalidArgumentException $e){$valid=false;$target=null;}
   if(!$valid){$invalid++;continue;}if($codeState==='UNVALIDATED'){$unknown++;continue;}
   $annotations[]=['language'=>$lang,'url'=>$target];
  }
  $anchors=$xp->query('//a[@href]');if($anchors->length>10000)throw new \InvalidArgumentException('INTERNAL_LINK_LIMIT');$internal=[];$queryTargets=0;$emptyAnchors=0;$genericAnchors=0;$badLinks=0;$origin=UrlReference::origin($url);
  foreach($anchors as $anchor){
   $reference=trim($anchor->getAttribute('href'));$referenceParts=parse_url($reference);if(is_array($referenceParts)&&isset($referenceParts['scheme'])&&!in_array(strtolower($referenceParts['scheme']),['http','https'],true))continue;
   try{$target=UrlReference::resolve($url,$reference);if(UrlReference::origin($target)!==$origin)continue;$parts=parse_url($target);if(isset($parts['query'])){$queryTargets++;continue;}$internal[$target]=true;$name=trim(preg_replace('/[\p{Z}\s]+/u',' ',(string)$anchor->textContent)??'');if($name==='')$emptyAnchors++;elseif(in_array(mb_strtolower($name,'UTF-8'),['click here','read more','more','here','learn more','нажмите здесь','подробнее','тут'],true))$genericAnchors++;}
   catch(\InvalidArgumentException $e){$badLinks++;}
  }
  $internal=array_keys($internal);sort($internal,SORT_STRING);
  // The unnormalized text and raw HTML leave scope here and are never returned.
  return ['url_id'=>$urlId,'url'=>$url,'content_sha256'=>$chars>0?hash('sha256',$text):null,'content_chars'=>$chars,'content_scope'=>$scope,'content_method'=>self::METHOD,'content_comparable'=>$chars>=40&&!$shared['ambiguous_main'],'ambiguous_main'=>$shared['ambiguous_main'],'annotations'=>$annotations,'invalid_annotations'=>$invalid,'unvalidated_annotations'=>$unknown,'internal_links'=>$internal,'internal_link_counts'=>['unique_same_origin_targets'=>count($internal),'query_targets_not_compared'=>$queryTargets,'empty_anchor_instances'=>$emptyAnchors,'generic_anchor_instances'=>$genericAnchors,'malformed_or_unresolvable'=> $badLinks]];
 }
 private static function language(string $s):string {
  if($s==='x-default')return 'VALID';
  if(!preg_match('/^([a-z]{2})(?:-([a-z]{4}))?(?:-([a-z]{2}))?$/D',$s,$m))return 'INVALID';
  $languages=explode(' ','aa ab ae af ak am an ar as av ay az ba be bg bh bi bm bn bo br bs ca ce ch co cr cs cu cv cy da de dv dz ee el en eo es et eu fa ff fi fj fo fr fy ga gd gl gn gu gv ha he hi ho hr ht hu hy hz ia id ie ig ii ik io is it iu ja jv ka kg ki kj kk kl km kn ko kr ks ku kv kw ky la lb lg li ln lo lt lu lv mg mh mi mk ml mn mr ms mt my na nb nd ne ng nl nn no nr nv ny oc oj om or os pa pi pl ps pt qu rm rn ro ru rw sa sc sd se sg si sk sl sm sn so sq sr ss st su sv sw ta te tg th ti tk tl tn to tr ts tt tw ty ug uk ur uz ve vi vo wa wo xh yi yo za zh zu');
  $regions=explode(' ','ad ae af ag ai al am ao aq ar as at au aw ax az ba bb bd be bf bg bh bi bj bl bm bn bo bq br bs bt bv bw by bz ca cc cd cf cg ch ci ck cl cm cn co cr cu cv cw cx cy cz de dj dk dm do dz ec ee eg eh er es et fi fj fk fm fo fr ga gb gd ge gf gg gh gi gl gm gn gp gq gr gs gt gu gw gy hk hm hn hr ht hu id ie il im in io iq ir is it je jm jo jp ke kg kh ki km kn kp kr kw ky kz la lb lc li lk lr ls lt lu lv ly ma mc md me mf mg mh mk ml mm mn mo mp mq mr ms mt mu mv mw mx my mz na nc ne nf ng ni nl no np nr nu nz om pa pe pf pg ph pk pl pm pn pr ps pt pw py qa re ro rs ru rw sa sb sc sd se sg sh si sj sk sl sm sn so sr ss st sv sx sy sz tc td tf tg th tj tk tl tm tn to tr tt tv tw tz ua ug um us uy uz va vc ve vg vi vn vu wf ws ye yt za zm zw');
  if(!in_array($m[1],$languages,true)||(!empty($m[3])&&!in_array($m[3],$regions,true)))return 'INVALID';
  if(!empty($m[2])&&!in_array($m[2],['hans','hant','latn','cyrl','arab','deva','grek','hebr','jpan','kore','thai','armn','geor'],true))return 'UNVALIDATED';
  return 'VALID';
 }
}
