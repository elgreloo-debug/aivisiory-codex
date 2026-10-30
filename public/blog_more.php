<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/BlogRepository.php';require_once __DIR__.'/../src/BlogRenderer.php';require_once __DIR__.'/../src/Security.php';
use AIVisiory\Infrastructure\Db;use AIVisiory\Blog\BlogRepository;use AIVisiory\Blog\BlogRenderer;use AIVisiory\Security\Security;
Security::headers();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
try {$urlLocale=(string)($_GET['lang']??'ru');$locale=$urlLocale==='ua'?'uk':$urlLocale;
 if(!in_array($urlLocale,['ru','en','ua'],true))throw new InvalidArgumentException('LOCALE');
 $page=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);if($page===false)throw new InvalidArgumentException('PAGE');
 $repo=new BlogRepository(Db::connect());$result=$repo->page($locale,(int)$page,6);
 echo json_encode(['html'=>BlogRenderer::cards($result['items'],$locale,'/aivisiory'),'has_more'=>$result['has_more'],'next_page'=>$page+1],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
} catch(InvalidArgumentException $e){http_response_code(400);echo json_encode(['error'=>'INVALID_REQUEST']);}
catch(Throwable $e){error_log('BLOG_MORE_ERROR: '.$e->getMessage());http_response_code(503);echo json_encode(['error'=>'SERVICE_UNAVAILABLE']);}
