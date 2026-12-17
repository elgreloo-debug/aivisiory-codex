<?php
declare(strict_types=1);
namespace AIVisiory\PublicSite;
final class PublicUrls {
 public const ORIGIN='https://aivisiory.com';
 public static function canonical(string $lang,string $path):string {
  if(!in_array($lang,['en','ru','ua'],true))throw new \InvalidArgumentException('INVALID_LOCALE');
  return self::ORIGIN.($lang==='en'?'':'/'.$lang).'/'.ltrim($path,'/');
 }
 public static function pages(array $routes):array {
  $urls=[];
  foreach($routes as $route){
   if(($route['zone']??null)!=='public'||empty($route['seo']))continue;
   // Accounts have no indexable landing page. Published articles have their own sitemap.
   if(in_array($route['id'],['registration','blog_article','blog_sitemap'],true))continue;
   if(!str_starts_with($route['path'],'/{lang}/'))throw new \LogicException('UNEXPECTED_SEO_ROUTE');
   foreach(['en','ru','ua'] as $lang)$urls[]=self::canonical($lang,substr($route['path'],8));
  }
  return $urls;
 }
 /** Keep static assets and private links on the application mount. */
 public static function rootLinks(string $html):string {
  return str_replace(['href="/aivisiory/en/','href="/aivisiory/ua/','href="/aivisiory/ru/',
   'href="/aivisiory/blog','action="/aivisiory/blog','data-base="/aivisiory"'],
   ['href="/','href="/ua/','href="/ru/','href="/blog','action="/blog','data-base=""'],$html);
 }
}
