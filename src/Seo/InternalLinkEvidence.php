<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Deterministic single-page link evidence. No crawling, HTTP requests or ranking claims. */
final class InternalLinkEvidence {
 public static function inspect(string $pageUrl,array $links):array {
  if(count($links)>20000)throw new \InvalidArgumentException('LINK_LIMIT');
  $base=parse_url($pageUrl);
  if(!is_array($base)||!isset($base['scheme'],$base['host'])||!in_array(strtolower((string)$base['scheme']),['http','https'],true)||isset($base['user'])||isset($base['pass']))throw new \InvalidArgumentException('INVALID_PAGE_URL');
  $origin=strtolower(rtrim((string)$base['host'],'.'));$counts=['internal'=>0,'external'=>0,'fragment_only'=>0,'non_http'=>0,'invalid'=>0,'internal_nofollow'=>0,'empty_internal_anchor'=>0,'generic_internal_anchor'=>0];
  $targets=[];$issues=[];$generic=['click here','read more','learn more','here','more','подробнее','детальніше','читати далі'];
  foreach($links as $link){
   if(!is_array($link)||!is_string($link['href']??null)||!is_string($link['text']??null)||!is_string($link['rel']??'')){$counts['invalid']++;continue;}
   $href=trim($link['href']);if($href===''||strlen($href)>4096||preg_match('/[\x00-\x1f\x7f]/',$href)){$counts['invalid']++;continue;}
   if($href[0]==='#'){$counts['fragment_only']++;continue;}
   if(preg_match('~^(?:mailto|tel|javascript|data):~i',$href)){$counts['non_http']++;continue;}
   if(str_starts_with($href,'//'))$href=$base['scheme'].':'.$href;
   $p=parse_url($href);if($p===false||isset($p['user'])||isset($p['pass'])||(isset($p['scheme'])&&!in_array(strtolower((string)$p['scheme']),['http','https'],true))||(isset($p['scheme'])&&!isset($p['host']))){$counts['invalid']++;continue;}
   if(isset($p['scheme'])&&!isset($p['host'])){$counts['invalid']++;continue;}
   $host=strtolower(rtrim((string)($p['host']??$origin),'.'));if($host===''){$counts['invalid']++;continue;}
   if($host!==$origin){$counts['external']++;continue;}
   $counts['internal']++;
   $path=$p['path']??'';
   if(!isset($p['host'])){
    if($path===''||$path[0]!=='/'){$directory=preg_replace('~/[^/]*$~','/',(string)($base['path']??'/'));$path=$directory.$path;}
   }
   if($path==='')$path='/';
   $segments=[];foreach(explode('/',$path) as $segment){if($segment===''||$segment==='.')continue;if($segment==='..'){array_pop($segments);continue;}$segments[]=$segment;}
   $normalized='/'.implode('/',$segments);if(str_ends_with($path,'/')&&$normalized!=='/')$normalized.='/';
   $target=strtolower((string)($p['scheme']??$base['scheme'])).'://'.$host.(isset($p['port'])?':'.$p['port']:'').$normalized.(isset($p['query'])?'?'.$p['query']:'');
   $targets[$target]=($targets[$target]??0)+1;
   if(preg_match('/(?:^|\s)nofollow(?:$|\s)/i',$link['rel']))$counts['internal_nofollow']++;
   $anchor=trim(preg_replace('/\s+/u',' ',$link['text'])??'');if($anchor==='')$counts['empty_internal_anchor']++;
   elseif(in_array(function_exists('mb_strtolower')?mb_strtolower($anchor,'UTF-8'):strtolower($anchor),$generic,true))$counts['generic_internal_anchor']++;
  }
  $duplicates=array_filter($targets,static fn(int $count):bool=>$count>1);arsort($duplicates);$duplicates=array_slice($duplicates,0,20,true);
  if($counts['empty_internal_anchor']>0)$issues[]='EMPTY_INTERNAL_ANCHORS';
  if($counts['generic_internal_anchor']>0)$issues[]='GENERIC_INTERNAL_ANCHORS';
  if($counts['internal_nofollow']>0)$issues[]='INTERNAL_NOFOLLOW_PRESENT';
  return ['counts'=>$counts,'unique_internal_targets'=>count($targets),'repeated_internal_links'=>$counts['internal']-count($targets),'most_repeated_targets'=>$duplicates,'issues'=>$issues,'status'=>'HTML_ONLY_TARGETS_NOT_CRAWLED'];
 }
}
