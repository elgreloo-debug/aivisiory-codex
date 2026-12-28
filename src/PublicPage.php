<?php
declare(strict_types=1);
namespace AIVisiory\PublicSite;
require_once __DIR__.'/ApprovedHome.php';
final class PublicPage {
 public static function render(string $page,string $lang,string $base='/aivisiory'):string {
  if(!in_array($lang,['ru','en','ua'],true))throw new \InvalidArgumentException('Unsupported language');
  $all=json_decode((string)file_get_contents(__DIR__.'/../content/public/pages.json'),true,512,JSON_THROW_ON_ERROR);
  if(!isset($all[$page][$lang]))throw new \OutOfBoundsException('Page content missing');
  $t=$all[$page][$lang];$htmlLang=$lang==='ua'?'uk':$lang;$e=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $base='/'.trim($base,'/');$path=$page==='home'?'':($page==='competitor'?'features/competitor-analysis':(str_starts_with($page,'feature_')?'features/'.substr($page,8):$page));
  $url=static fn(string $l,string $p):string=>$base.'/'.$l.'/'.($p===''?'':$p);
  $canonical=PublicUrls::canonical($lang,$path);
  $links='';foreach(['en','ua','ru'] as $l){$links.='<link rel="alternate" hreflang="'. ($l==='ua'?'uk-UA':$l) .'" href="'.$e(PublicUrls::canonical($l,$path)).'">';}
  $nav='';foreach(['home','features','pricing','about','contact'] as $id){$nav.='<a href="'.$e($url($lang,$id==='home'?'':$id)).'">'.$e($all[$id][$lang]['title']).'</a>';}
  $switch='';foreach(['en'=>'EN','ua'=>'UA','ru'=>'RU'] as $l=>$label){$switch.='<a href="'.$e($url($l,$path)).'" lang="'.($l==='ua'?'uk':$l).'">'.$label.'</a>';}
  $crumbLabels=['ru'=>['home'=>'Главная','features'=>'Инструменты'],'en'=>['home'=>'Home','features'=>'Tools'],'ua'=>['home'=>'Головна','features'=>'Інструменти']];
  $crumbs='<nav class="breadcrumbs" aria-label="Breadcrumb"><ol><li><a href="'.$e($url($lang,'')).'">'.$e($crumbLabels[$lang]['home']).'</a></li>';
  if($page!=='home'){
   if($page==='competitor'||str_starts_with($page,'feature_'))$crumbs.='<li><a href="'.$e($url($lang,'features')).'">'.$e($crumbLabels[$lang]['features']).'</a></li>';
   $crumbs.='<li aria-current="page">'.$e($t['title']).'</li>';
  }
  $crumbs.='</ol></nav>';
  $features='';foreach($all as $id=>$loc){if($id==='competitor'||str_starts_with($id,'feature_')){$slug=$id==='competitor'?'competitor-analysis':substr($id,8);$features.='<a class="tile" href="'.$e($url($lang,'features/'.$slug)).'"><strong>'.$e($loc[$lang]['title']).'</strong><span>'.$e($loc[$lang]['description']).'</span></a>';}}
  if($page==='home')return ApprovedHome::render($lang,$base,$t,$features);
  $intro=['ru'=>'Что можно сделать','en'=>'What you can do','ua'=>'Що можна зробити'];
  $disclaimer=['ru'=>'Доступность отдельных инструментов и источников данных зависит от подключения сервисов. Результаты не гарантируют рост позиций.','en'=>'Availability depends on connected data sources. Results do not guarantee rankings.','ua'=>'Доступність залежить від підключених джерел даних. Результати не гарантують зростання позицій.'];
  $steps=['ru'=>['Анализ','Обнаружение','Рекомендации','Действия','Измерение','Улучшение'],'en'=>['Analyze','Detect','Recommend','Act','Measure','Improve'],'ua'=>['Аналіз','Виявлення','Рекомендації','Дії','Вимірювання','Поліпшення']];
  $process='';foreach($steps[$lang] as $step){$process.='<div class="step">'.$e($step).'</div>';}
  $details='';foreach(($t['sections']??[]) as $section){$details.='<section class="detail"><h2>'.$e($section['heading']).'</h2><p>'.$e($section['body']).'</p></section>';}
  if(!empty($t['faq'])){$details.='<section class="faq"><h2>'.$e(['ru'=>'Частые вопросы','en'=>'Frequently asked questions','ua'=>'Поширені запитання'][$lang]).'</h2>';foreach($t['faq'] as $faq){$details.='<details><summary>'.$e($faq['q']).'</summary><p>'.$e($faq['a']).'</p></details>';}$details.='</section>';}
  // Service landing pages link to relevant published tools, not to every tool or themselves.
  require_once __DIR__.'/ServiceWorkbench/ServicePageCopy.php';
  $servicePages=['competitor'=>'competitor_analysis','feature_seo-page-analysis'=>'page_seo','feature_keyword-recommendations'=>'keyword_recommendations','feature_content-analysis'=>'content','feature_pagespeed'=>'pagespeed','feature_google-search-console'=>'gsc','feature_google-analytics'=>'ga4','feature_ai-visibility'=>'geo_readiness','feature_post-fix-impact'=>'post_fix_impact','feature_keyword-research'=>'keyword_research','feature_ai-seo-analysis'=>'ai_page_analysis','feature_backlink-analysis'=>'backlinks','feature_internal-linking'=>'internal_links','feature_keyword-rank-tracking'=>'rank_tracking','feature_meta-tags'=>'metadata','feature_seo-monitoring'=>'monitoring','feature_seo-reports'=>'reports','feature_technical-seo'=>'technical_seo'];
  $related='';
  if(isset($servicePages[$page])){
   $service=$servicePages[$page];$byService=array_flip($servicePages);
   $copy=\AIVisiory\ServiceWorkbench\ServicePageCopy::forService($service,$lang);
   $candidates=$copy['related']??[];
   // Use second-order related tools if a specific internal mode has no public landing.
   foreach($copy['related']??[] as $id){$further=\AIVisiory\ServiceWorkbench\ServicePageCopy::forService($id,$lang);$candidates=array_merge($candidates,$further['related']??[]);}
   $tiles='';$count=0;
   foreach(array_unique($candidates) as $id){
    if($id===$service||!isset($byService[$id]))continue;
    $dest=$byService[$id];$slug=$dest==='competitor'?'competitor-analysis':substr($dest,8);
    $tiles.='<a class="tile" href="'.$e($url($lang,'features/'.$slug)).'"><strong>'.$e($all[$dest][$lang]['title']).'</strong><span>'.$e($all[$dest][$lang]['description']).'</span></a>';
    if(++$count===3)break;
   }
   if($tiles)$related='<section><h2>'.$e(['ru'=>'Связанные инструменты','en'=>'Related tools','ua'=>'Пов’язані інструменти'][$lang]).'</h2><div class="tiles">'.$tiles.'</div></section>';
  }elseif($page!=='features')$related='<section><h2>'.$e(['ru'=>'Связанные инструменты','en'=>'Related tools','ua'=>'Пов’язані інструменти'][$lang]).'</h2><div class="tiles">'.$features.'</div></section>';
  $body=$page==='features'?'<section><h2>'.$e($intro[$lang]).'</h2><div class="tiles">'.$features.'</div></section>':'<section><h2>'.$e($intro[$lang]).'</h2><div class="steps">'.$process.'</div><p>'.$e($disclaimer[$lang]).'</p></section>';
  $footerLabels=['ru'=>['privacy'=>'Конфиденциальность','terms'=>'Условия'],'en'=>['privacy'=>'Privacy','terms'=>'Terms'],'ua'=>['privacy'=>'Конфіденційність','terms'=>'Умови']];
  $legacy='<!doctype html><html lang="'.$htmlLang.'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$e($t['title']).' | AIVisiory</title><meta name="description" content="'.$e($t['description']).'"><link rel="canonical" href="'.$e($canonical).'">'.$links.'<link rel="stylesheet" href="'.$e($base.'/assets/css/public.css').'"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"></head><body><header><a class="brand" href="'.$e($url($lang,'')).'">AIVisiory<span>.com</span></a><nav>'.$nav.'</nav><div class="languages">'.$switch.'</div></header><main>'.$crumbs.'<div class="hero"><p class="eyebrow">AIVisiory.com</p><h1>'.$e($t['title']).'</h1><p>'.$e($t['description']).'</p><a class="primary" href="'.$e($base.'/login?lang='.($lang==='ua'?'uk':$lang)).'">'.$e(['ru'=>'Войти в кабинет','en'=>'Open dashboard','ua'=>'Увійти в кабінет'][$lang]).'</a></div>'.$body.$details.$related.'</main><footer>© AIVisiory.com · <a href="'.$e($url($lang,'faq')).'">'.$e($all['faq'][$lang]['title']).'</a> · <a href="'.$e($url($lang,'privacy')).'">'.$e($footerLabels[$lang]['privacy']).'</a> · <a href="'.$e($url($lang,'terms')).'">'.$e($footerLabels[$lang]['terms']).'</a></footer></body></html>';
  return ApprovedHome::interior($legacy,$lang,$base,$path);
 }
}
