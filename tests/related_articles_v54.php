<?php
declare(strict_types=1);
require_once __DIR__.'/../src/BlogRepository.php';
require_once __DIR__.'/../src/BlogRenderer.php';
use AIVisiory\Blog\BlogRenderer;
use AIVisiory\Blog\BlogRepository;
function check(bool $condition,string $message):void {if(!$condition)throw new RuntimeException($message);}
$rows=[];for($i=1;$i<=6;$i++)$rows[]=['id'=>$i,'slug'=>'article-'.$i,'title'=>'Useful guide '.$i,'meta_description'=>'Description '.$i,'hero_image_path'=>'/assets/blog/seo-page-audit.svg','hero_alt'=>'Illustration '.$i,'published_at'=>'2026-10-20 09:00:00'];
foreach(['ru','uk','en'] as $locale){$html=BlogRenderer::relatedCards($rows,$locale);check(substr_count($html,'class="related-article-card"')===6,'Six cards');check(substr_count($html,'<time ')===6,'Dates');check(substr_count($html,'<img ')===6,'Images');check(str_contains($html,($locale==='en'?'':'/'.($locale==='uk'?'ua':$locale)).'/blog/article-1'),'Localized link');check(str_contains($html,'<h2 id="related-articles-heading">'),'Heading');}
check(BlogRenderer::relatedCards([],'ru')==='','Empty result');
$bad=[['slug'=>'../../secret','title'=>'<script>alert(1)</script>','meta_description'=>'test','hero_image_path'=>'https://evil.test/img.jpg','published_at'=>'2026-10-20']];
$html=BlogRenderer::relatedCards($bad,'en');check(!str_contains($html,'<script>')&&!str_contains($html,'evil.test'),'No unsafe HTML or image');
$source=file_get_contents(__DIR__.'/../src/BlogRepository.php');check(str_contains($source,"editorial_status='approved'")&&str_contains($source,'translation_group<>:grp'),'Published and translation filter');
$css=file_get_contents(__DIR__.'/../public/assets/css/blog-editorial.css');check(str_contains($css,'repeat(3,minmax(0,1fr))')&&str_contains($css,'max-width:980px')&&str_contains($css,'max-width:640px'),'Responsive breakpoints');
echo "PASS related articles rendering, locale, safety and breakpoints\n";
