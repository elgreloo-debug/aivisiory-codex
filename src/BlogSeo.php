<?php
declare(strict_types=1);
namespace AIVisiory\Blog;
require_once __DIR__.'/BlogRepository.php';require_once __DIR__.'/BlogRenderer.php';
final class BlogSeo {
 public const ORIGIN='https://aivisiory.com',SITEMAP_SIZE=5000;
 public static function pageUrl(string $locale,int $page=1,string $base='/aivisiory'):string {
  if($page<1||$page>100000)throw new \InvalidArgumentException('INVALID_BLOG_PAGE');
  return BlogRenderer::path($locale,'',$base).($page>1?'?page='.$page:'');
 }
 public static function alternates(array $translations):string {
  $out='';foreach($translations as $row){if(!in_array($row['locale']??null,['en','ru','uk'],true)||!is_string($row['slug']??null)||!preg_match('/^[a-z0-9][a-z0-9-]{0,179}$/D',$row['slug']))continue;
   $lang=$row['locale']==='uk'?'uk-UA':$row['locale'];$href=BlogRenderer::path($row['locale'],$row['slug'],self::ORIGIN);$out.='<link rel="alternate" hreflang="'.$lang.'" href="'.htmlspecialchars($href,ENT_QUOTES,'UTF-8').'">';
  }return $out;
 }
 private static function xml(string $value):string{return htmlspecialchars($value,ENT_XML1|ENT_QUOTES,'UTF-8');}
 public static function urls(array $rows):string {
  if(count($rows)>self::SITEMAP_SIZE)throw new \InvalidArgumentException('SITEMAP_LIMIT');
  $xml='<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
  foreach($rows as $row){BlogRepository::locale($row['locale']);if(!preg_match('/^[a-z0-9][a-z0-9-]{0,179}$/D',$row['slug']))throw new \InvalidArgumentException('INVALID_SITEMAP_SLUG');
   $xml.='<url><loc>'.self::xml(BlogRenderer::path($row['locale'],$row['slug'],self::ORIGIN)).'</loc>';
   $date=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',(string)($row['updated_at']??''),new \DateTimeZone('UTC'));
   if($date&&$date->format('Y-m-d H:i:s')===$row['updated_at'])$xml.='<lastmod>'.$date->format('Y-m-d\TH:i:s\Z').'</lastmod>';
   $xml.='</url>';
  }return $xml.'</urlset>';
 }
 public static function index(int $total):string {
  if($total<0||$total>self::SITEMAP_SIZE*50000)throw new \InvalidArgumentException('SITEMAP_LIMIT');
  $xml='<?xml version="1.0" encoding="UTF-8"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
  for($i=1;$i<=max(1,(int)ceil($total/self::SITEMAP_SIZE));$i++)$xml.='<sitemap><loc>'.self::xml(self::ORIGIN.'/blog-sitemap.xml?page='.$i).'</loc></sitemap>';
  return $xml.'</sitemapindex>';
 }
}
