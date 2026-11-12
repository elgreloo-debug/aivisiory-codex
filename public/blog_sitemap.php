<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/BlogSeo.php';require_once __DIR__.'/../src/Security.php';
use AIVisiory\Blog\{BlogRepository,BlogSeo};
AIVisiory\Security\Security::headers();header('Content-Type: application/xml; charset=utf-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(405);header('Allow: GET');echo '<?xml version="1.0"?><error>Method not allowed</error>';exit;}
try{
 if(array_diff(array_keys($_GET),['page']))throw new InvalidArgumentException('INVALID_SITEMAP_PAGE');
 $page=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>50000]]);if($page===false)throw new InvalidArgumentException('INVALID_SITEMAP_PAGE');
 $repo=new BlogRepository(AIVisiory\Infrastructure\Db::connect());$total=$repo->publishedCount();
 if(!isset($_GET['page'])&&$total>BlogSeo::SITEMAP_SIZE){echo BlogSeo::index($total);exit;}
 if($page>max(1,(int)ceil($total/BlogSeo::SITEMAP_SIZE))){http_response_code(404);echo '<?xml version="1.0"?><error>Page not found</error>';exit;}
 echo BlogSeo::urls($repo->sitemapPage($page));
}catch(InvalidArgumentException){http_response_code(400);echo '<?xml version="1.0"?><error>Invalid request</error>';}
catch(Throwable $e){http_response_code(503);error_log('BLOG_SITEMAP_ERROR: '.get_class($e));echo '<?xml version="1.0"?><error>Temporarily unavailable</error>';}
