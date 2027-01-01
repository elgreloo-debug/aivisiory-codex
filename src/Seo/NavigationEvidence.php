<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use AIVisiory\Crawl\UrlReference as Url;

/** Declared navigation in one HTML snapshot. No network or layout assumptions. */
final class NavigationEvidence {
 private const ACTIVE='not(ancestor-or-self::*[@hidden or @inert or @aria-hidden="true" or self::script or self::style or self::template or self::noscript])';
 public static function analyze(\DOMXPath $xp,string $url,string $base,callable $label,callable $add):void {
  $active=self::ACTIVE;
  $origin=Url::origin($url);
  $destination=static function(\DOMElement $a)use($origin,$base):?string{
   $ref=trim($a->getAttribute('href'));
   if($ref===''||$ref[0]==='#')return null;
   try{
    $to=Url::resolve($base,$ref);
    return Url::origin($to)===$origin?$to:null;
   }catch(\InvalidArgumentException){return null;}
  };
  $named=static fn($a)=>preg_match('/[^\s\p{Z}]/u',$a->getAttribute('aria-label').' '.$label($a))===1;
  $landmark="self::nav or @role='navigation'";
  // Start at the outer list of each landmark. Submenus are traversed by the stack.
  $trails=$xp->query("//ol[ancestor::*[$landmark or self::ol][1][$landmark] and $active and .//*[@aria-current='page' and $active]]");
  $menus=$xp->query("//ul[ancestor::*[$landmark or self::ul][1][$landmark] and $active]");
  $pages=['prev'=>[],'next'=>[]];
  foreach($xp->query("//head/link[@rel and $active] | //body//a[@rel and $active]") as $node){
   $tokens=preg_split('/\s+/',strtolower($node->getAttribute('rel')));
   foreach(['prev','next'] as $dir)if(in_array($dir,$tokens,true)){
    $dest=$destination($node);
    if($node->tagName==='a'&&!$named($node))$dest=null;
    $pages[$dir][$node->tagName][]=$dest;
   }
  }
  if(!$trails->length&&!$menus->length&&!array_filter($pages))return;

  $errors=$levels=null;
  if($trails->length===1){
   $items=$xp->query("./li[$active]",$trails->item(0));
   $levels=$items->length;
   $errors=(int)($levels<2);
   $seen=[];
   foreach($items as $i=>$item){
    $last=$i===$levels-1;
    $links=$xp->query(".//a[$active]",$item);
    $current=$xp->query("descendant-or-self::*[@aria-current='page' and $active]",$item);
    $target=$links->length===1?$destination($links->item(0)):null;
    $bad=$current->length!==(int)$last||!($links->length===1?$named($links->item(0)):$named($item));
    if(!$last)$bad=$bad||!$target||$target===$url||isset($seen[$target]);
    elseif($links->length)$bad=$bad||$target!==$url;
    if($bad)$errors++;
    if($target)$seen[$target]=true;
   }
  }
  $add('E03',$errors===null?null:$errors>0,['trail_candidates'=>$trails->length,'trail_levels'=>$levels,'trail_issues'=>$errors]);

  $issues=$nodes=$depth=0;
  foreach($menus as $menu){
   // Carry the current path only. A destination may occur on separate branches.
   $stack=[[$menu,[]]];
   while($stack){
    [$list,$path]=array_pop($stack);
    $children=$xp->query("./li[$active]",$list);
    if(!$children->length)$issues++;
    $siblings=[];
    foreach($children as $item){
     $nodes++;
     $depth=max($depth,count($path)+1);
     $links=$xp->query("./a[$active]",$item);
     $to=$links->length===1?$destination($links->item(0)):null;
     if(!$to||!$named($links->item(0))||isset($siblings[$to])||in_array($to,$path,true))$issues++;
     if($to)$siblings[$to]=true;
     foreach($xp->query("./ul[$active]",$item) as $sub)$stack[]=[$sub,[...$path,$to]];
    }
   }
  }
  $add('E04',$menus->length?$issues>0:null,['menu_entries'=>$nodes,'menu_depth'=>$depth,'menu_issues'=>$menus->length?$issues:null]);

  $bad=$directions=0;$targets=[];
  foreach($pages as $dir=>$set){
   if(!$set)continue;
   $directions++;
   $links=$set['a']??[];
   $to=$links[0]??null;
   if(!$to||$to===$url||count($links)!==1||isset($targets[$to])||
      (isset($set['link'])&&$set['link']!==[$to]))$bad++;
   if($to)$targets[$to]=true;
  }
  $add('E17',$directions?$bad>0:null,['pager_directions'=>$directions,'pager_issues'=>$directions?$bad:null]);
 }
}
