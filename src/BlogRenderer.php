<?php
declare(strict_types=1);
namespace AIVisiory\Blog;
final class BlogRenderer {
 public static function path(string $locale,string $slug='',string $base='/aivisiory'):string {
  BlogRepository::locale($locale);return rtrim($base,'/').($locale==='en'?'':'/'.($locale==='uk'?'ua':$locale)).'/blog'.($slug!==''?'/'.rawurlencode($slug):'');
 }
 public static function cards(array $items,string $locale,string $base='/aivisiory'): string {
  $locale=BlogRepository::locale($locale);$urlLocale=$locale==='uk'?'ua':$locale;$out='';
  foreach($items as $a){$slug=rawurlencode((string)$a['slug']);$title=htmlspecialchars((string)$a['title'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');$desc=htmlspecialchars((string)$a['meta_description'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
   $href=self::path($locale,(string)$a['slug'],$base); $out.='<article class="blog-card"><h2><a href="'.htmlspecialchars($href,ENT_QUOTES,'UTF-8').'">'.$title.'</a></h2><p>'.$desc.'</p></article>';
  }return $out;
 }
 public static function relatedCards(array $items,string $locale,string $base='/aivisiory'):string {
  $locale=BlogRepository::locale($locale);
  // Filter before the six-card limit; invalid legacy rows must not consume slots.
  $items=array_values(array_filter($items,static fn(array $item):bool=>is_string($item['slug']??null)&&preg_match('/^[a-z0-9][a-z0-9-]{0,179}$/D',$item['slug'])===1));
  $urlLocale=$locale==='uk'?'ua':$locale;
  $labels=['ru'=>['heading'=>'Читайте ещё полезные статьи','intro'=>'Практические материалы, которые помогут разобраться в теме глубже.','more'=>'Читать статью','fallback'=>'Иллюстрация статьи'], 'uk'=>['heading'=>'Читайте ще корисні статті','intro'=>'Практичні матеріали, які допоможуть краще розібратися в темі.','more'=>'Читати статтю','fallback'=>'Ілюстрація статті'], 'en'=>['heading'=>'Read more useful articles','intro'=>'Explore related practical guides and learn more about this topic.','more'=>'Read article','fallback'=>'Article illustration']];
  $l=$labels[$locale];$e=static fn($v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  if(!$items)return '';
  $out='<section class="related-articles" aria-labelledby="related-articles-heading"><div class="related-articles-heading"><h2 id="related-articles-heading">'.$e($l['heading']).'</h2><p>'.$e($l['intro']).'</p></div><div class="related-articles-grid">';
  foreach(array_slice($items,0,6) as $item){
   $slug=(string)($item['slug']??'');
   if(!preg_match('/^[a-z0-9][a-z0-9-]{0,179}$/D',$slug))continue;
   $href=self::path($locale,$slug,$base);
   $hero=(string)($item['hero_image_path']??'');
   $validHero=preg_match('~^/assets/blog/[a-z0-9-]+\.(?:svg|webp|png|jpe?g)$~iD',$hero);
   $date=(string)($item['published_at']??'');
   $timestamp=strtotime($date.' UTC');
   $dateLabel=$timestamp!==false?gmdate('d.m.Y',$timestamp):'';
   $datetime=$timestamp!==false?gmdate('Y-m-d',$timestamp):'';
   $image=$validHero?'<img src="'.$e(rtrim($base,'/').$hero).'" loading="lazy" decoding="async" width="600" height="340" alt="'.$e($item['hero_alt']?:$item['title']).'">':'<span class="related-articles-placeholder" aria-hidden="true">AIVisiory</span>';
   $out.='<article class="related-article-card"><a class="related-article-image" href="'.$e($href).'" aria-label="'.$e($item['title']).'">'.$image.'</a><div class="related-article-content">';
   if($dateLabel!=='')$out.='<time datetime="'.$e($datetime).'">'.$e($dateLabel).'</time>';
   $out.='<h3><a href="'.$e($href).'">'.$e($item['title']).'</a></h3><p>'.$e($item['meta_description']??'').'</p><a class="related-article-read" href="'.$e($href).'">'.$e($l['more']).' <span aria-hidden="true">→</span></a></div></article>';
  }
  return $out.'</div></section>';
 }

}
