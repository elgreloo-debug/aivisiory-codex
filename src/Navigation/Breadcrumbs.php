<?php
declare(strict_types=1);
namespace AIVisiory\Navigation;
/** Server-side, escaped, explicit-parent breadcrumb navigation. */
final class Breadcrumbs {
 public static function render(array $items, string $locale='ru'):string {
  if(!$items || count($items)>12) throw new \InvalidArgumentException('BREADCRUMB_COUNT');
  $home=['ru'=>'Главная','en'=>'Home','uk'=>'Головна'];
  $label=['ru'=>'Хлебные крошки','en'=>'Breadcrumbs','uk'=>'Навігаційний ланцюжок'];
  $locale=in_array($locale,['ru','en','uk'],true)?$locale:'ru';
  $e=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $html='<link rel="stylesheet" href="/aivisiory/assets/css/breadcrumbs.css"><nav class="av-breadcrumbs" aria-label="'.$e($label[$locale]).'"><ol>';
  foreach(array_values($items) as $i=>$item){
   if(!is_array($item)||!isset($item['label'])||!is_string($item['label'])||trim($item['label'])==='')throw new \InvalidArgumentException('BREADCRUMB_LABEL');
   $last=$i===count($items)-1;
   if($i>0)$html.='<li aria-hidden="true">›</li>';
   $html.='<li>';
   if($last){$html.='<span aria-current="page">'.$e($item['label']).'</span>';}
   else {
    $url=$item['url']??null;
    if(!is_string($url)||(!preg_match('~^/aivisiory/dashboard\?lang=(?:en|ru|uk|ua)&project_id=[1-9][0-9]*$~D',$url)&&!preg_match('~^/aivisiory/(?:[a-z0-9][a-z0-9/_-]*)?/?(?:\?lang=(?:en|ru|uk|ua))?$~D',$url))||str_contains($url,'//')||str_contains($url,'..'))throw new \InvalidArgumentException('BREADCRUMB_URL');
    $html.='<a href="'.$e($url).'">'.$e($item['label']).'</a>';
   }
   $html.='</li>';
  }
  return $html.'</ol></nav>';
 }
 public static function home(string $locale='ru'):array {
  $names=['ru'=>'Главная','en'=>'Home','uk'=>'Головна'];$loc=in_array($locale,['ru','en','uk'],true)?$locale:'ru';
  return ['label'=>$names[$loc],'url'=>'/aivisiory/'.($loc==='uk'?'ua':$loc).'/'];
 }
}
