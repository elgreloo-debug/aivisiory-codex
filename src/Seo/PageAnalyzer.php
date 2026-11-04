<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/OnPageMetadata.php';
require_once __DIR__.'/RobotsMetaPolicy.php';
/** Deterministic checks on the actual downloaded HTML; no invented ranking metrics. */
final class PageAnalyzer {
 public static function analyze(string $html,string $url,int $status=200):array {
  if(strlen($html)>2097152)throw new \InvalidArgumentException('HTML_TOO_LARGE');
  if(!class_exists('DOMDocument'))throw new \RuntimeException('DOM_EXTENSION_REQUIRED');
  if(!function_exists('mb_strlen'))throw new \RuntimeException('MBSTRING_EXTENSION_REQUIRED');
  $doc=new \DOMDocument();$previous=libxml_use_internal_errors(true);
  try {$doc->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);}
  finally {libxml_clear_errors();libxml_use_internal_errors($previous);}
  $xpath=new \DOMXPath($doc);
  $text=static function(string $expression)use($xpath):string{$n=$xpath->query($expression)->item(0);return $n?trim(preg_replace('/\s+/u',' ',$n->textContent)??''):'';};
  $attr=static function(string $expression,string $name)use($xpath):string{$n=$xpath->query($expression)->item(0);return $n instanceof \DOMElement?trim($n->getAttribute($name)):'';};
  $metadata=OnPageMetadata::fromDom($xpath);$title=$metadata['title_texts'][0]??'';$description=$metadata['description_texts'][0]??'';
  $h1Count=count($metadata['h1_texts']);$canonical=$attr('//link[contains(concat(" ",normalize-space(translate(@rel,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"))," ")," canonical ")]','href');
  $robotsMeta=RobotsMetaPolicy::fromDom($xpath);
  $robotsPolicy=RobotsMetaPolicy::inspect($robotsMeta);
  $robots=implode(', ',array_values($robotsMeta));
  $images=$xpath->query('//img');$missingAlt=0;foreach($images as $img)if(!$img->hasAttribute('alt'))$missingAlt++;
  $lang=$attr('//html','lang');$viewport=$attr('//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="viewport"]','content');
  $checks=[];
  $add=static function(string $id,bool $pass,string $evidence,string $recommendation)use(&$checks):void{$checks[]=['id'=>$id,'status'=>$pass?'PASS':'ISSUE','evidence'=>$evidence,'recommendation'=>$pass?null:$recommendation,'evidence_type'=>'FACT'];};
  $add('http_status',$status>=200&&$status<300,'HTTP '.$status,'Проверьте HTTP-статус и доступность страницы.');
  $add('title',$title!==''&&count($metadata['title_texts'])===1,'Title: '.($title===''?'отсутствует':$title),'Проверьте наличие одного содержательного title; уникальность и эффективность в поиске требуют отдельных данных.');
  $add('meta_description',$description!==''&&count($metadata['description_texts'])===1,'Description: '.($description===''?'отсутствует':$description),'Проверьте наличие одного содержательного description; его показ поисковой системой не гарантирован.');
  $add('h1',$h1Count>=1&&!in_array('', $metadata['h1_texts'],true),'Количество H1: '.$h1Count,'Проверьте наличие содержательного основного заголовка и пустые H1; несколько H1 сами по себе не доказывают SEO-ошибку.');
  $add('canonical',$canonical!=='','Canonical: '.($canonical===''?'отсутствует':$canonical),'Проверьте необходимость и добавьте корректный canonical URL.');
  $add('image_alt',$missingAlt===0,'Изображений: '.$images->length.', без атрибута alt: '.$missingAlt,'Добавьте осмысленный alt информативным изображениям; декоративным допустим пустой alt.');
  $add('html_lang',$lang!=='','Язык HTML: '.($lang===''?'не указан':$lang),'Укажите lang на элементе html.');
  $add('viewport',$viewport!=='','Viewport: '.($viewport===''?'отсутствует':$viewport),'Добавьте meta viewport для адаптивного отображения.');
  $issues=count(array_filter($checks,static fn($c)=>$c['status']==='ISSUE'));
  return ['url'=>$url,'checked_at'=>gmdate('c'),'source'=>'LIVE_HTML','http_status'=>$status,'title'=>$title,'description'=>$description,'metadata_guidance'=>['title_length'=>mb_strlen($title,'UTF-8'),'description_length'=>mb_strlen($description,'UTF-8'),'title_reference'=>[15,65],'description_reference'=>[50,170],'interpretation'=>'EDITORIAL_HINT_ONLY_NOT_A_RANKING_THRESHOLD'],'h1'=>$h1Count,'robots'=>$robots,'robots_meta'=>$robotsMeta,'noindex_meta_detected'=>$robotsPolicy['noindex'],'nofollow_meta_detected'=>$robotsPolicy['nofollow'],'checks'=>$checks,'checks_total'=>count($checks),'issues'=>$issues,'passed'=>count($checks)-$issues,'score'=>null,'score_status'=>'NOT_CALCULATED','note'=>'Эвристические проверки HTML. Не являются данными о позициях, индексации или гарантией SEO-результата.'];
 }
}
