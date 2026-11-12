<?php
declare(strict_types=1);
require_once __DIR__.'/../src/BlogSeo.php';require_once __DIR__.'/../src/BlogDraftImporter.php';require_once __DIR__.'/../src/BlogText.php';
use AIVisiory\Blog\{BlogSeo as S,BlogDraftImporter as I};
$n=0;function seoCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
function seoReject(callable $fn,string $code):void{try{$fn();throw new LogicException('BAD_INPUT_ACCEPTED');}catch(InvalidArgumentException $e){seoCheck($e->getMessage()===$code,'expected '.$code);}}
$doc=new DOMDocument();seoCheck($doc->loadXML(S::urls([]))&&$doc->getElementsByTagName('url')->length===0,'empty sitemap remains valid XML');$doc->loadXML(S::urls([['locale'=>'en','slug'=>'hello','updated_at'=>'2020-01-02 03:04:05'],['locale'=>'uk','slug'=>'pryvit','updated_at'=>'invalid']]));
seoCheck($doc->getElementsByTagName('loc')->item(0)->textContent==='https://aivisiory.com/blog/hello','English canonical');seoCheck($doc->getElementsByTagName('loc')->item(1)->textContent==='https://aivisiory.com/ua/blog/pryvit','UA canonical');
seoCheck($doc->getElementsByTagName('lastmod')->length===1&&$doc->getElementsByTagName('lastmod')->item(0)->textContent==='2020-01-02T03:04:05Z','actual valid UTC lastmod only');
$doc->loadXML(S::index(5001));seoCheck($doc->getElementsByTagName('sitemap')->length===2,'5001 URLs form two sitemap files');seoCheck(str_ends_with($doc->getElementsByTagName('loc')->item(1)->textContent,'?page=2'),'second sitemap location');
seoReject(fn()=>S::index(250000001),'SITEMAP_LIMIT');seoReject(fn()=>S::urls([['locale'=>'en','slug'=>'../private']]),'INVALID_SITEMAP_SLUG');
seoCheck(S::pageUrl('uk',2)==='/aivisiory/ua/blog?page=2','SSR page address');seoCheck(S::pageUrl('en',1)==='/aivisiory/blog','first page canonical');
seoCheck(substr_count(S::alternates([['locale'=>'en','slug'=>'a'],['locale'=>'uk','slug'=>'b'],['locale'=>'ru','slug'=>'../bad']]),'<link')===2,'only routable alternates');
$items=json_decode(file_get_contents(__DIR__.'/../content/blog/seed_18_drafts.json'),true,512,JSON_THROW_ON_ERROR);$normalized=I::normalize($items);seoCheck(count($normalized)===18,'existing corpus accepted without writes');
$item=$items[0];foreach([['published_at'=>'2020-01-01'],['editorial_status'=>'approved'],['slug'=>'../private'],['hero_image_path'=>'https://evil.test/x.svg'],['title'=>"\xff"]] as $bad)seoReject(fn()=>I::normalize([array_replace($item,$bad)]),'INVALID_BLOG_DRAFT');
seoReject(fn()=>I::normalize([$item,$item]),'DUPLICATE_BLOG_DRAFT');seoReject(fn()=>I::normalize(['unexpected'=>$item]),'BLOG_IMPORT_LIMIT');
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Independent sitemap/header/pagination and draft validation contracts; no writes/API']).PHP_EOL;
